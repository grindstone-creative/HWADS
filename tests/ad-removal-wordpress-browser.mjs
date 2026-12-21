import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '@wp-playground/cli');
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const port = Number(process.env.HIVERTISE_REMOVAL_PORT || 9596);
const base = 'http://127.0.0.1:' + port;
const server = await runCLI({
    command:'server', php:'8.3', wp:'6.8', port, workers:3, login:true, skipBrowser:true,
    mount:[{hostPath:process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise'),vfsPath:'/wordpress/wp-content/plugins/hivertise'}],
    blueprint:{steps:[{step:'activatePlugin',pluginPath:'hivertise/hpads.php'}]},
});
let browser;
const wp = async code => (await server.playground.run({code:`<?php require '/wordpress/wp-load.php'; wp_set_current_user(1); ${code}`})).text;
try {
    await server.playground.writeFile('/wordpress/ad-save-fixture.php',readFileSync(resolve('tests/qr-position-save-fixture.php'),'utf8'));
    const f = JSON.parse(await wp(`
        $_GET=['mode'=>'managed','native_published'=>'1'];
        ob_start(); require '/wordpress/ad-save-fixture.php'; $f=json_decode(ob_get_clean(),true);
        $data=HPADS_Core::get($f['ad'],'creative')['data'];
        unset($data['menu_binding']);
        $ids=[];$posts=[];
        foreach (['unused'=>'Unused ad','used'=>'Ad with scans','booked'=>'Previously booked ad','past'=>'Past unpublished playback','late'=>'Ad gaining history','draft'=>'Draft playlist ad','trashed'=>'Legacy Trash ad'] as $key=>$title) {
            $ids[$key]=fixture_ok(HPADS_Core::put('creative',$title,0,$data));
            $posts[$key]=HPADS_Storage::post_id($ids[$key]);
        }
        fixture_ok(wp_update_post(['ID'=>$posts['unused'],'post_content'=>'Previous revision'],true));
        $revision=fixture_ok(_wp_put_post_revision(get_post($posts['unused'])));
        global $wpdb;
        $approval=fixture_ok(HPADS_Ad_Slots::capture(HPADS_Core::get($ids['unused'],'creative'),$data['locations'][0]));
        if (!HPADS_Event_Ledger::store('qr_legacy',['placement_id'=>$ids['used']])) { wp_die('Could not seed tracking.'); }
        if (!HPADS_Ad_Slots::audit(123,'replacement_requested',['ad_id'=>$ids['booked']])) { wp_die('Could not seed booking history.'); }
        if (!$wpdb->insert(HPADS_Core::table(true),['playlist_id'=>$f['playlist'],'manifest'=>wp_json_encode([
            'items'=>[],'hidden_items'=>[['placement_id'=>$ids['past']]],
        ]),'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>1])) { wp_die('Could not seed playlist history.'); }
        fixture_ok(HPADS_Core::put('playlist','Draft playlist',$data['locations'][0],['purpose'=>'primary','items'=>[['creative_id'=>$ids['draft']]]]));
        if (!wp_trash_post($posts['trashed']) || !HPADS_Event_Ledger::store('qr_legacy',['placement_id'=>$ids['trashed']])) { wp_die('Could not seed legacy Trash.'); }
        update_option('hwads_ad_slots_enabled','0');
        echo wp_json_encode($f+compact('ids','posts','revision','approval'));
    `));
    assert(f.revision>0);
    browser = await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
    const page = await browser.newPage({viewport:{width:1280,height:800}});
    await page.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
    const ads = base+'/wp-admin/edit.php?post_type=hpads_placement&adpoc_ads=all';
    const navigate = action => Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),action()]);
    const open = async (pid,view='') => {
        await page.goto(ads+view,{waitUntil:'domcontentloaded'});
        const row=page.locator('#post-'+pid);
        await row.hover();
        await navigate(()=>row.getByRole('link',{name:'Delete…',exact:true}).click());
        await page.getByRole('heading',{name:'Remove ad'}).waitFor();
    };
    await open(f.posts.unused);
    assert.equal(await wp(`echo (int)(bool)get_post(${f.posts.unused});`),'1','Opening confirmation does not delete');
    await page.setViewportSize({width:390,height:820});
    const button=page.getByRole('button',{name:'Delete permanently',exact:true});
    assert(await button.isVisible());
    const screenshots=process.env.HIVERTISE_REMOVAL_SCREENSHOTS;
    if(screenshots){mkdirSync(screenshots,{recursive:true});await page.screenshot({path:resolve(screenshots,'delete-mobile.png')});}
    await navigate(()=>page.getByRole('link',{name:'Cancel',exact:true}).click());
    assert.equal(await wp(`echo (int)(bool)get_post(${f.posts.unused});`),'1','Cancel leaves the ad in place');
    await page.setViewportSize({width:1280,height:800});
    await open(f.posts.unused);
    await navigate(()=>button.click());
    await page.getByText('Ad permanently deleted.',{exact:true}).waitFor();
    const remaining=JSON.parse(await wp(`echo wp_json_encode([
        'ad'=>(bool)get_post(${f.posts.unused}), 'record'=>(bool)HPADS_Core::get(${f.ids.unused},'creative'),
        'revision'=>(bool)get_post(${Number(f.revision)||0}), 'attachment'=>get_post_type(${f.attachment}),
        'approval'=>(bool)HPADS_Ad_Slots::approval(${f.approval}),
    ]);`));
    assert.deepEqual(remaining,{ad:false,record:false,revision:false,attachment:'attachment',approval:false});

    for(const [key,reason,view] of [['used','tracking data'],['booked','booking history'],['past','playlist history'],['draft','playlist history'],['trashed','tracking data','&post_status=trash']]) {
        await open(f.posts[key],view);
        assert(await page.getByText('This ad has '+reason+'. Archive it to preserve its history.',{exact:true}).isVisible());
        assert.equal(await button.count(),0);
        if(screenshots&&key==='used'){await page.screenshot({path:resolve(screenshots,'archive-desktop.png')});}
        await navigate(()=>page.getByRole('button',{name:'Archive ad',exact:true}).click());
        await page.getByText('Ad archived. Its history is preserved.',{exact:true}).waitFor();
        assert.equal(await wp(`echo (int)!empty(HPADS_Core::get(${f.ids[key]},'creative')['data']['archived']);`),'1');
    }
    assert.equal(await wp(`global $wpdb; echo (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.HPADS_Visit_Metrics::table().' WHERE placement_id=%d',${f.ids.used}));`),'1');
    assert.notEqual(await wp(`echo get_post_status(${f.posts.trashed});`),'trash');
    await open(f.posts.draft,'&hivertise_status=archived');
    assert(await page.getByText('This ad is already archived to preserve its playlist history.',{exact:true}).isVisible());
    assert.equal(await button.count(),0);

    await open(f.posts.late);
    assert(await button.isVisible());
    await wp(`HPADS_Event_Ledger::store('qr_legacy',['placement_id'=>${f.ids.late}]);`);
    await navigate(()=>button.click());
    await page.getByText('Ad archived. Its history is preserved.',{exact:true}).waitFor();
    assert.equal(await wp(`echo (int)!empty(HPADS_Core::get(${f.ids.late},'creative')['data']['archived']);`),'1');

    await open(f.pid);
    assert(await page.getByText(/This ad has current or scheduled playback/).isVisible());
    assert.equal(await page.getByRole('button',{name:/^(Delete permanently|Archive ad)$/}).count(),0);
    console.log('PASS confirmation and cancel, permanent deletion, shared media, tracking, hidden playlist history, past bookings, late history and active playback');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
