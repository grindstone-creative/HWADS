import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js');
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const port = Number(process.env.HIVERTISE_EXPIRY_PORT || 9591);
const base = 'http://127.0.0.1:' + port;
const server = await runCLI({
    command: 'server', php: '8.3', wp: '6.8', port, workers: 3, login: true, skipBrowser: true,
    mount: [{ hostPath: process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise'), vfsPath: '/wordpress/wp-content/plugins/hivertise' }],
    blueprint: { steps: [
        { step: 'defineWpConfigConsts', consts: { HIVERTISE_USB_BATCH_DIR: '/tmp/expiry-usb', WP_DEBUG_DISPLAY: false } },
        { step: 'activatePlugin', pluginPath: 'hivertise/hpads.php' },
    ] },
});
let browser;
try {
    await server.playground.mkdir('/tmp/expiry-usb');
    await server.playground.writeFile('/wordpress/ad-save-fixture.php', readFileSync(resolve('tests/qr-position-save-fixture.php'), 'utf8'));
    const result = await server.playground.run({ code: `<?php
        require '/wordpress/wp-load.php';
        wp_set_current_user(1);
        update_option('timezone_string','America/Chicago');
        $_GET=['mode'=>'managed','native_published'=>'1'];
        ob_start();
        require '/wordpress/ad-save-fixture.php';
        $fixture=json_decode(ob_get_clean(),true);
        $p=HPADS_Core::get($fixture['playlist'],'playlist');
        $location=(int)$p['parent_id'];
        $ad=HPADS_Core::get($fixture['ad'],'creative');
        $data=$ad['data'];
        $data['qr_enabled']=false;
        $control=fixture_ok(HPADS_Core::put('creative','Long-running placement',0,$data));
        $new=fixture_ok(HPADS_Core::put('creative','Placement saved today',0,$data));
        $unscheduled=fixture_ok(HPADS_Core::put('creative','Unscheduled placement',0,$data));
        $priorArchive=fixture_ok(HPADS_Core::put('creative','Archived in the previous release',0,array_replace($data,['archived'=>true])));
        $draft=fixture_ok(HPADS_Core::put('playlist','Draft archive test playlist',$location,[
            'purpose'=>'primary','items'=>[['creative_id'=>$unscheduled],['creative_id'=>$priorArchive]],
        ]));
        $scheduled=fixture_ok(HPADS_Core::put('creative','Scheduled placement',0,array_replace($data,[
            'start'=>substr(gmdate('c',time()+2*DAY_IN_SECONDS),0,16),
        ])));
        $venue=HPADS_Core::get($data['owner_id'],'company');
        $policy=$venue['data'];$policy['ad_approval_policy']=['required'=>true,'mode'=>'any','reviewers'=>[]];
        fixture_ok(HPADS_Core::put('company',$venue['title'],0,$policy,$venue['id'],$venue['revision']));
        $advertiser=fixture_ok(HPADS_Core::put('advertiser','Review fixture advertiser',0,[
            'venues'=>[$venue['id']],'approved_placements'=>[$location],
        ]));
        $approvedData=array_replace($data,['owner_type'=>'advertiser','owner_id'=>$advertiser,
            'approval_override'=>['revision'=>1,'by'=>1],'approved_locations'=>[$location],
        ]);
        $pending=fixture_ok(HPADS_Core::put('creative','Unapproved end date', $advertiser,$approvedData));
        $d=$p['data'];
        foreach([$control,$new,$pending,$scheduled] as $id) {
            $d['items'][]=['creative_id'=>$id,'snapshot'=>fixture_ok(HPADS_Playlist_Manager::snapshot(HPADS_Core::get($id,'creative'),$p))];
        }
        fixture_ok(HPADS_Core::put('playlist',$p['title'],$location,$d,$p['id'],$p['revision']));
        $old=fixture_ok(HPADS_Core::publish($p['id']));
        $date=wp_date('Y-m-d',time()-2*DAY_IN_SECONDS);
        $end=fixture_ok(HPADS_Core::local_date($date.'T23:59'));
        $community=fixture_ok(HPADS_Core::put('playlist','Community archive test',$location,['purpose'=>'primary','category'=>'community']));
        $flyer=fixture_ok(wp_insert_post(['post_type'=>HPADS_Community_Sections::TYPE,'post_status'=>'private',
            'post_title'=>'Expired Community flyer','post_parent'=>$community],true));
        $flyerAd=fixture_ok(HPADS_Core::put('creative','Expired Community flyer',0,array_replace($data,[
            'slot_library'=>0,'rotation_id'=>$community,'community_submission'=>$flyer,'end'=>$end,
        ])));
        update_post_meta($flyer,HPADS_Community_Sections::META,[
            'status'=>'approved','start'=>substr(gmdate('c',time()-4*DAY_IN_SECONDS),0,16),'end'=>$end,
            'item'=>['placement_id'=>$flyerAd],
        ]);
        // Simulate an approved ad written before the publication hook shipped.
        // Its saved record is at revision 6 while the playlist still uses revision 1.
        $d=$ad['data'];$d['end']=$end;$d['content_revision']=6;
        $d=HPADS_Approvals::authored($d,$ad,$ad['title']);
        fixture_ok(HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$d,$ad['id'],$ad['revision']));
        global $wpdb;
        $paid=fixture_ok(HPADS_Core::put('playlist','Paid test slots',$location,['purpose'=>'primary','ad_slots'=>1]));
        $approval=fixture_ok(HPADS_Ad_Slots::capture(HPADS_Core::get($ad['id'],'creative'),$location));
        $inserted=$wpdb->insert(HPADS_Ad_Slots::table(),[
            'playlist_id'=>$paid,'location_id'=>$location,'advertiser_id'=>$advertiser,'month_key'=>wp_date('Y-m'),
            'slot_no'=>1,'status'=>'active','approval_id'=>$approval,'assignment_id'=>wp_generate_uuid4(),
            'pending_ad_id'=>$scheduled,'pending_revision'=>1,'pending_by'=>1,'pending_token'=>wp_generate_uuid4(),
            'starts_at'=>time()-4*DAY_IN_SECONDS,'ends_at'=>time()+4*DAY_IN_SECONDS,'created_at'=>gmdate('Y-m-d H:i:s'),
        ]);
        if (!$inserted) { wp_die('Could not create the paid test reservation.'); }
        $reservation=(int)$wpdb->insert_id;
        $paidVersion=fixture_ok(HPADS_Ad_Slots::publish($paid));
        if (count(HPADS_Core::version($paidVersion)['items'])!==1) { wp_die('Expected an expired ad in the paid publication.'); }
        $review=HPADS_Core::get($pending,'creative');
        $d=$review['data'];$d['end']=$end;$d['content_revision']=2;unset($d['approval_override']);
        $d['approved_revisions'][1]=['title'=>$review['title'],'parent_id'=>$advertiser,'data'=>$approvedData];
        fixture_ok(HPADS_Core::put('creative',$review['title'],$advertiser,$d,$pending,$review['revision']));
        $device=fixture_ok(HPADS_Core::put('device','Expiry test TV',$location,[
            'type'=>'mixed','enabled'=>true,'orientation'=>'horizontal','primary_playlist'=>$p['id'],'playback_mix_mode'=>'legacy',
        ]));
        $posts=[];
        foreach (['new'=>$new,'control'=>$control,'pending'=>$pending,'scheduled'=>$scheduled,'unscheduled'=>$unscheduled,'priorArchive'=>$priorArchive,'flyer'=>$flyerAd] as $name=>$id) {
            $posts[$name]=HPADS_Storage::post_id($id);
            fixture_ok(wp_update_post(['ID'=>$posts[$name],'post_status'=>'publish'],true));
        }
        $historical=HPADS_Visit_Metrics::landing_url($fixture['ad'],$old);
        $playlistPost=HPADS_Storage::post_id($fixture['playlist']);
        echo wp_json_encode($fixture+compact('device','new','control','old','date','end','pending','scheduled','posts','historical','paid','approval','reservation','paidVersion','draft','unscheduled','priorArchive','playlistPost','flyer','flyerAd'));
    ` });
    const f = JSON.parse(result.text);
    await server.playground.mkdir('/wordpress/wp-content/mu-plugins');
    await server.playground.writeFile('/wordpress/wp-content/mu-plugins/archive-test-failure.php', `<?php
        add_filter('query',static function($sql){
            if (($_GET['action']??'')==='hivertise_archive_ad' && !empty($_GET['test_fail_slot_update']) &&
                strpos($sql,'UPDATE \`wp_hwads_slot_reservations\` SET')===0) {
                return 'UPDATE archive_test_missing_table SET value=0';
            }
            return $sql;
        });
    `);

    await server.playground.writeFile('/wordpress/archive-test.php', `<?php
        require __DIR__.'/wp-load.php';
        if (!current_user_can('manage_options')) { wp_die('Local test only.',null,['response'=>403]); }
        $id=absint($_GET['id']??0);
        $ad=HPADS_Core::get($id,'creative');
        echo wp_nonce_url(add_query_arg(['action'=>'hivertise_archive_ad','ad'=>$id,'revision'=>$ad['revision']],admin_url('admin-post.php')),'hivertise_archive_'.$id);
    `);
    const embed = f.frame.match(/src="([^"]+)"/)[1].replaceAll('&#038;', '&').replaceAll('&amp;', '&');
    const feed = embed + '&format=json';

    browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
    const guest = await browser.newContext();
    await guest.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', url: base }]);
    await guest.addInitScript(()=>{
        Math.random=()=>0;
        Object.defineProperty(document,'visibilityState',{get:()=> 'visible'});
    });
    const display = await guest.newPage();
    const admin = await browser.newContext();
    for (const context of [guest,admin]) {
        await context.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
    }
    const page = await admin.newPage();
    page.setDefaultTimeout(60000);
    page.setDefaultNavigationTimeout(120000);
    const community = async () => {
        const response = await guest.request.get(feed);
        assert.equal(response.status(), 200);
        const payload = await response.json();
        return payload.groups.find(group => group.id === f.playlist);
    };
    const item = (group, id) => group.items.find(placement => placement.id === id);
    const card = title => display.getByRole('link', { name: title, exact: true });

    const old = await community();
    assert.equal(item(old, f.ad).end, null);
    await display.clock.install();
    await display.goto(embed, { waitUntil: 'domcontentloaded' });
    await card('Ad with a movable QR').waitFor();

    // Merely entering the admin after upgrading should repair the old snapshot.
    await page.goto(base + '/wp-admin/profile.php', { waitUntil: 'domcontentloaded' });
    const repaired = await community();
    assert.equal(item(repaired, f.ad).end, f.end + ':00Z', 'Already approved end dates must be published on upgrade');
    assert.equal(item(repaired, f.ad).revision, 6);
    assert.equal(item(repaired, f.pending).end, null, 'Unapproved end dates must stay out of the published schedule');
    const repairedVersion = repaired.metrics.version;
    await page.reload({ waitUntil: 'domcontentloaded' });
    assert.equal((await community()).metrics.version, repairedVersion, 'Repair must be idempotent');

    await page.goto(base + '/wp-admin/post.php?post=' + f.posts.new + '&action=edit', { waitUntil: 'domcontentloaded' });
    await page.getByLabel('End date', { exact: true }).fill(f.date);
    await page.getByLabel('End time', { exact: true }).fill('23:59');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#publish').click(),
    ]);
    assert.doesNotMatch(page.url(), /adpoc_editor_error/);
    const updated = await community();
    assert.notEqual(updated.metrics.version, repairedVersion);
    assert.equal(item(updated, f.new).end, f.end + ':00Z');

    await display.bringToFront();
    await Promise.all([
        display.waitForResponse(response=>new URL(response.url()).searchParams.get('format')==='json'&&response.ok()),
        display.clock.fastForward(61000),
    ]);
    await card('Long-running placement').waitFor();
    await card('Ad with a movable QR').waitFor({ state: 'detached' });
    await card('Placement saved today').waitFor({state:'detached'});
    assert.equal(await card('Ad with a movable QR').count(), 0);
    assert.equal(await card('Placement saved today').count(), 0);
    await display.setViewportSize({ width: 390, height: 844 });
    await card('Long-running placement').waitFor();
    assert.equal(await card('Ad with a movable QR').count(), 0);
    assert.equal(await card('Placement saved today').count(), 0);

    const ads = page.locator('#adminmenu').getByRole('link', { name: 'Ads', exact: true });
    const adsUrl = await ads.getAttribute('href');
    await page.goto(new URL(adsUrl, page.url()).href, { waitUntil: 'domcontentloaded' });
    const expiredRow = page.locator('#post-' + f.pid);
    const runningRow = page.locator('#post-' + f.posts.control);
    const pendingRow = page.locator('#post-' + f.posts.pending);
    assert.match(await expiredRow.innerText(), /Expired/);
    assert.match(await runningRow.innerText(), /Active \/ Running/);
    assert.match(await pendingRow.innerText(), /Running · saved end date passed/);
    assert.equal(await runningRow.getByRole('link',{name:'Archive ad',exact:true}).count(),0);
    assert.equal(await pendingRow.getByRole('link',{name:'Archive ad',exact:true}).count(),0);
    assert.equal(await page.locator('#post-'+f.posts.scheduled).getByRole('link',{name:'Archive ad',exact:true}).count(),0);
    for (const id of [f.pending,f.scheduled]) {
        const signed=await admin.request.get(base+'/archive-test.php?id='+id);
        assert.equal(signed.status(),200);
        const url=(await signed.text()).replaceAll('&amp;','&');
        const response=await admin.request.get(url);
        assert.equal(response.status(),400);
        assert.match(await response.text(), /current or scheduled playback/);
    }
    const screens = process.env.HIVERTISE_EXPIRY_SCREENSHOTS;
    if (screens) {
        mkdirSync(screens, { recursive: true });
        await expiredRow.hover();
        await expiredRow.screenshot({ path: resolve(screens, 'ads-list-desktop.png') });
        await page.setViewportSize({ width: 390, height: 844 });
        await expiredRow.locator('.toggle-row').click();
        await expiredRow.getByText('Expired', { exact: true }).waitFor();
        await expiredRow.screenshot({ path: resolve(screens, 'ads-list-mobile.png') });
        await page.setViewportSize({ width: 1280, height: 720 });
    }

    const allAds=page.url();
    const unscheduledRow=page.locator('#post-'+f.posts.unscheduled);
    await unscheduledRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),unscheduledRow.getByRole('link',{name:'Archive ad',exact:true}).click()]);
    assert.match(page.url(), /hivertise_status=archived/);
    assert.match(await unscheduledRow.innerText(), /Archived/);
    const drafts=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        $draft=HPADS_Core::get(${f.draft},'playlist');
        echo wp_json_encode($draft['data']);`});
    assert.deepEqual(JSON.parse(drafts.text).items,[[],[]], 'Undated and previously archived ads free their draft positions');
    assert.equal(JSON.parse(drafts.text).published_version,undefined,'Archiving from a draft must not publish it');

    await page.goto(allAds,{waitUntil:'domcontentloaded'});
    assert.equal(await unscheduledRow.count(),0);
    assert.equal(await page.locator('#post-'+f.posts.priorArchive).count(),0);
    const flyerRow=page.locator('#post-'+f.posts.flyer);
    await flyerRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),flyerRow.getByRole('link',{name:'Archive ad',exact:true}).click()]);
    const communityArchive=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        $data=HPADS_Core::get(${f.flyerAd},'creative')['data'];
        echo wp_json_encode(['status'=>HPADS_Community_Sections::info(${f.flyer})['status'],
            'membership'=>(int)$data['rotation_id'],'former'=>(int)$data['former_community_submission']]);`});
    assert.deepEqual(JSON.parse(communityArchive.text),{status:'removed',membership:0,former:f.flyer});
    await flyerRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),flyerRow.getByRole('link',{name:'Restore ad',exact:true}).click()]);
    await page.goto(base+'/wp-admin/post.php?post='+f.posts.flyer+'&action=edit',{waitUntil:'domcontentloaded'});
    assert.equal(await page.locator('select[name="hwads[rotation_id]"]').inputValue(),'0',
        'A restored legacy ad can choose its next playlist');
    await page.goto(allAds,{waitUntil:'domcontentloaded'});
    const archive=expiredRow.getByRole('link',{name:'Archive ad',exact:true});
    const failureUrl=new URL(await archive.getAttribute('href'));
    failureUrl.searchParams.set('test_fail_slot_update','1');
    const failure=await admin.request.get(failureUrl.href);
    assert.equal(failure.status(),409,'A paid slot write failure must abort the archive');
    assert.equal((await community()).metrics.version,updated.metrics.version,
        'A failed slot write must roll back both playlist and publication changes');
    await page.reload({waitUntil:'domcontentloaded'});
    assert.match(await expiredRow.innerText(), /Expired/);
    await expiredRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),archive.click()]);
    assert.match(page.url(), /hivertise_status=archived/);
    const restore=expiredRow.getByRole('link',{name:'Restore ad',exact:true});
    await restore.waitFor({state:'attached'});
    assert.match(await expiredRow.innerText(),/Archived/);
    const detached=await community();
    assert.notEqual(detached.metrics.version,updated.metrics.version);
    assert.equal(item(detached,f.ad),undefined,'The current manifest must no longer carry the archived ad');
    assert.deepEqual(detached.items.map(entry=>entry.id),updated.items.filter(entry=>entry.id!==f.ad).map(entry=>entry.id),
        'Removing the archived ad must preserve other published positions');
    const historyResponse=await guest.request.get(f.historical);
    assert.equal(historyResponse.status(),200);
    assert.match(await historyResponse.text(),/QR placement landing page/);
    const membership=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        $playlist=HPADS_Core::get(${f.playlist},'playlist');
        echo wp_json_encode($playlist['data']['items']);`});
    const positions=JSON.parse(membership.text);
    assert.deepEqual(positions[0],[]);
    assert.equal(positions[1].creative_id,f.control);
    const reserved=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        wp_set_current_user(1);
        $slot=HPADS_Ad_Slots::get(${f.reservation});
        $paid=HPADS_Core::get(${f.paid},'playlist');
        $prior=HPADS_Core::version(${f.paidVersion});
        echo wp_json_encode(['status'=>$slot['status'],'approval'=>(int)$slot['approval_id'],
            'pending'=>(int)$slot['pending_ad_id'],'prior'=>(int)$prior['items'][0]['placement_id'],
            'items'=>HPADS_Core::version($paid['data']['published_version'])['items']]);`});
    assert.deepEqual(JSON.parse(reserved.text), {status:'active',approval:0,pending:f.scheduled,prior:f.ad,items:[]},
        'Archiving should open the reserved slot and keep its booking, unrelated pending replacement, and history');
    await expiredRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),restore.click()]);
    await expiredRow.getByRole('link',{name:'Archive ad',exact:true}).waitFor({state:'attached'});
    assert.match(await expiredRow.innerText(),/Expired/);
    assert.equal((await community()).metrics.version,detached.metrics.version,'Restoring must leave the playlist untouched');

    await page.goto(base + '/wp-admin/admin.php?page=hpads-device-exports&device=' + f.device, { waitUntil: 'domcontentloaded' });
    await page.getByText('Saved exports', { exact: false }).first().waitFor();
    await page.getByRole('button', { name: 'Generate updated export' }).click();
    const link = page.getByRole('link', { name: 'Download latest recommended export' });
    await link.waitFor({timeout:120000});
    const [download] = await Promise.all([page.waitForEvent('download'),link.click()]);
    const zip = await download.path();
    const manifest = JSON.parse(execFileSync('unzip', ['-p', zip, 'adpoc-export.json'], { encoding: 'utf8' }));
    assert.deepEqual(manifest.placement_ids, [f.control,f.pending]);
    assert.deepEqual(manifest.published_version_ids, [detached.metrics.version]);
    const files = execFileSync('unzip', ['-Z1', zip], {encoding: 'utf8'}).trim().split('\n');
    assert.equal(files.filter(name => name.endsWith('.jpg')).length, 2);

    const history = await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        $before=HPADS_Core::version(${f.old});
        echo wp_json_encode(array_column($before['items'],'end_utc','placement_id'));
    `});
    assert.equal(JSON.parse(history.text)[f.ad], null);
    await page.goto(base+'/wp-admin/post.php?post='+f.pid+'&action=edit',{waitUntil:'domcontentloaded'});
    await page.getByLabel('End date',{exact:true}).fill('');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#publish').click()]);
    assert.doesNotMatch(page.url(),/adpoc_editor_error/);
    const reused=await community();
    assert.equal(item(reused,f.ad),undefined,'A schedule change after restoring must not assign the ad automatically');
    const playlistEdit=base+'/wp-admin/post.php?post='+f.playlistPost+'&action=edit';
    await page.goto(playlistEdit,{waitUntil:'domcontentloaded'});
    const code=await page.evaluate(()=>HivertiseSlots);
    const chosen=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        $ad=HPADS_Core::get(${f.ad},'creative');$playlist=HPADS_Core::get(${f.playlist},'playlist');
        echo wp_json_encode(['revision'=>$ad['data']['content_revision'],'record_revision'=>$ad['revision'],'token'=>$playlist['revision']]);`});
    const params=JSON.parse(chosen.text);
    const reassigned=await admin.request.post(code.ajax,{form:{
        action:code.action,nonce:code.nonce,playlist:String(f.playlist),operation:'choose',reservation:'1',
        ad:String(f.ad),orientation:'horizontal', ...params,
    }});
    const choice=await reassigned.json();
    assert.equal(choice.success,true,JSON.stringify(choice));
    assert.equal(item(await community(),f.ad).end,null,'The restored ad can be assigned again when chosen explicitly');

    await page.goto(allAds,{waitUntil:'domcontentloaded'});
    const options = name => page.locator('#bulk-action-selector-'+name+' option').allTextContents();
    assert.deepEqual(await options('top'),['Bulk actions','Archive ads']);
    assert.deepEqual(await options('bottom'),['Bulk actions','Archive ads']);
    const endedRow=page.locator('#post-'+f.posts.new);
    await endedRow.getByRole('checkbox').check();
    await runningRow.getByRole('checkbox').check();
    await page.locator('#bulk-action-selector-top').selectOption({label:'Archive ads'});
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#doaction').click()]);
    const resultNotice=page.locator('.notice').filter({hasText:'1 ad archived.'});
    await resultNotice.getByText('1 skipped',{exact:true}).waitFor();
    assert.equal(await resultNotice.getByText(/Long-running placement.*current or scheduled playback/).isVisible(),true);
    assert.match(await resultNotice.innerText(),/Long-running placement.*current or scheduled playback/);
    assert.equal(await endedRow.count(),0);
    assert.match(await runningRow.innerText(),/Active \/ Running/);
    if (screens) {
        await page.screenshot({path:resolve(screens,'ads-bulk-desktop.png')});
        await page.setViewportSize({width:390,height:844});
        await page.locator('#bulk-action-selector-top').scrollIntoViewIfNeeded();
        await page.screenshot({path:resolve(screens,'ads-bulk-mobile.png')});
        await page.setViewportSize({width:1280,height:720});
    }

    await Promise.all([
        page.waitForNavigation({waitUntil:'domcontentloaded'}),
        page.getByRole('link',{name:'Archived',exact:true}).click(),
    ]);
    assert.match(page.url(),/hivertise_status=archived/);
    await endedRow.waitFor({state:'visible'});
    assert.deepEqual(await options('top'),['Bulk actions','Restore ads']);
    await endedRow.getByRole('checkbox').check();
    await unscheduledRow.getByRole('checkbox').check();
    await page.locator('#bulk-action-selector-bottom').selectOption({label:'Restore ads'});
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#doaction2').click()]);
    await page.getByText('2 ads restored.',{exact:true}).waitFor();
    assert.equal(await endedRow.count(),0);
    await page.goto(allAds,{waitUntil:'domcontentloaded'});
    assert.match(await endedRow.innerText(),/Expired/);
    assert.match(await unscheduledRow.innerText(),/Inactive/);
    assert.equal(item(await community(),f.new),undefined,'Bulk restore must leave the ad out of published playback');
    console.log('PASS expired and undated archive, booking preservation, restore, explicit reuse, history, and playback protection');
    console.log('PASS native Ads bulk menus, mixed archive results, and bulk restore');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
