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
        foreach (['new'=>$new,'control'=>$control,'pending'=>$pending,'scheduled'=>$scheduled] as $name=>$id) {
            $posts[$name]=HPADS_Storage::post_id($id);
            fixture_ok(wp_update_post(['ID'=>$posts[$name],'post_status'=>'publish'],true));
        }
        $historical=HPADS_Visit_Metrics::landing_url($fixture['ad'],$old);
        echo wp_json_encode($fixture+compact('device','new','control','old','date','end','pending','scheduled','posts','historical','paid','approval','reservation'));
    ` });
    const f = JSON.parse(result.text);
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

    await display.clock.fastForward(61000);
    await card('Long-running placement').waitFor();
    await card('Ad with a movable QR').waitFor({ state: 'detached' });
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

    const archive=expiredRow.getByRole('link',{name:'Archive ad',exact:true});
    await expiredRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),archive.click()]);
    const archivedList=new URL(page.url());
    archivedList.searchParams.set('hivertise_status','archived');
    await page.goto(archivedList.href,{waitUntil:'domcontentloaded'});
    const restore=expiredRow.getByRole('link',{name:'Restore ad',exact:true});
    await restore.waitFor({state:'attached'});
    assert.match(await expiredRow.innerText(),/Archived/);
    assert.equal((await community()).metrics.version,updated.metrics.version,'Archiving an expired placement must not republish the playlist');
    const historyResponse=await guest.request.get(f.historical);
    assert.equal(historyResponse.status(),200);
    assert.match(await historyResponse.text(),/QR placement landing page/);
    const membership=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        $playlist=HPADS_Core::get(${f.playlist},'playlist');
        echo wp_json_encode(array_column($playlist['data']['items'],'creative_id'));`});
    assert(JSON.parse(membership.text).includes(f.ad),'Archiving should retain the membership for reuse');
    const reserved=await server.playground.run({code:`<?php require '/wordpress/wp-load.php';
        wp_set_current_user(1);
        $slot=HPADS_Ad_Slots::get(${f.reservation});
        $version=HPADS_Ad_Slots::publish(${f.paid});
        echo wp_json_encode(['status'=>$slot['status'],'approval'=>(int)$slot['approval_id'],
            'items'=>HPADS_Core::version($version)['items']]);`});
    assert.deepEqual(JSON.parse(reserved.text), {status:'active',approval:f.approval,items:[]},
        'Archiving should retain the paid booking and skip the archived creative on a later publication');
    await expiredRow.hover();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),restore.click()]);
    await expiredRow.getByRole('link',{name:'Archive ad',exact:true}).waitFor({state:'attached'});
    assert.match(await expiredRow.innerText(),/Expired/);
    assert.equal((await community()).metrics.version,updated.metrics.version,'Restoring must respect the expired schedule');

    await page.goto(base + '/wp-admin/admin.php?page=hpads-device-exports&device=' + f.device, { waitUntil: 'domcontentloaded' });
    await page.getByText('Saved exports', { exact: false }).first().waitFor();
    await page.getByRole('button', { name: 'Generate updated export' }).click();
    const link = page.getByRole('link', { name: 'Download latest recommended export' });
    await link.waitFor({timeout:120000});
    const [download] = await Promise.all([page.waitForEvent('download'),link.click()]);
    const zip = await download.path();
    const manifest = JSON.parse(execFileSync('unzip', ['-p', zip, 'adpoc-export.json'], { encoding: 'utf8' }));
    assert.deepEqual(manifest.placement_ids, [f.control,f.pending]);
    assert.deepEqual(manifest.published_version_ids, [updated.metrics.version]);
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
    assert.equal(item(reused,f.ad).end,null,'A restored ad can be scheduled again in its original playlist');
    console.log('PASS schedule repair, archive and restore with playlist membership, live/future protection, historical landing, reuse, and USB export');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
