import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const {runCLI}=await import(process.env.HIVERTISE_PLAYGROUND||'@wp-playground/cli');
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE||'/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const port=Number(process.env.HIVERTISE_DASHBOARD_PORT||9597);
const base='http://127.0.0.1:'+port;
const server=await runCLI({
    command:'server',php:'8.3',wp:'6.8',port,workers:3,login:true,skipBrowser:true,
    mount:[{hostPath:process.env.HIVERTISE_TEST_PLUGIN||resolve('plugin/hivertise'),vfsPath:'/wordpress/wp-content/plugins/hivertise'}],
    blueprint:{steps:[{step:'activatePlugin',pluginPath:'hivertise/hpads.php'}]},
});
let browser;
const wp=async code=>(await server.playground.run({code:`<?php require_once '/wordpress/wp-load.php'; wp_set_current_user(1); ${code}`})).text;

try {
    await server.playground.writeFile('/wordpress/dashboard-fixture.php',readFileSync(resolve('tests/ad-review-drafts-fixture.php'),'utf8').replace("require __DIR__.'/wp-load.php';","require_once __DIR__.'/wp-load.php';"));
    const seed=await wp(`
        $_GET=['mode'=>'managed'];
        ob_start(); require '/wordpress/dashboard-fixture.php'; $f=json_decode(ob_get_clean(),true);
        $location=HPADS_Core::get($f['location'],'location');
        $venue=HPADS_Core::get($location['parent_id'],'company');
        $manager=fixture_user('hpads_venue_admin','hpads_companies',[$venue['id']]);
        $designer=fixture_user('hpads_designer','hpads_locations',[$location['id']]);
        $sales=fixture_user('hpads_sales','hpads_companies',[]);
        $settings=$venue['data'];
        $settings['ad_approval_policy']=['required'=>true,'mode'=>'all','reviewers'=>[1,$manager['id']]];
        review_fixture_check(HPADS_Core::put('company','Maple Street Social',0,$settings,$venue['id'],$venue['revision']));
        review_fixture_check(HPADS_Core::put('location','Main Room',$venue['id'],$location['data'],$location['id'],$location['revision']));
        $foreign=review_fixture_check(HPADS_Core::put('company','Other Venue',0,['active'=>true]));
        $foreign_room=review_fixture_check(HPADS_Core::put('location','Private Room',$foreign,['duration'=>10]));
        update_user_meta($f['outsider']['id'],'hpads_companies',[$foreign]);
        global $wpdb;
        foreach ([
            ['Main Bar TV',$location['id'],'player',true,time()-HPADS_Core::interval()*4],
            ['Dining Room TV',$location['id'],'player',true,time()-12],
            ['Patio TV',$location['id'],'player',true,0],
            ['Pool Room TV',$location['id'],'player',true,time()-20],
            ['Backup TV',$location['id'],'player',false,0],
            ['Front Desk USB Writer',$location['id'],'usb_writer',true,0],
            ['Private Room TV',$foreign_room,'player',true,0],
        ] as [$title,$lid,$type,$enabled,$last_seen]) {
            $box=review_fixture_check(HPADS_Core::put('device',$title,$lid,compact('type','enabled')));
            if ($last_seen) { $wpdb->insert($wpdb->prefix.'hpads_status',['device_id'=>$box,'last_seen'=>$last_seen,'payload'=>'{}']); }
            if ($title==='Main Bar TV') {
                update_option('hwads_player_update_'.$box,['status'=>'failed']);
                update_option('hive_exports_'.$box,[['id'=>'179aff54f322','location_id'=>$location['id'],'company_id'=>$venue['id']]]);
                update_option('hive_usb_delivery_'.$box,['location_id'=>$location['id'],'company_id'=>$venue['id'],
                    'installed'=>['export'=>'179aff54f322','at'=>gmdate('c',time()-600)]]);
            }
        }
        $ad=HPADS_Core::get($f['id'],'creative');
        $data=$ad['data'];
        unset($data['approval_override']);
        $ads=[];
        foreach (['Friday live music','Weekend brunch','Patio happy hour','Spring specials','Weekly specials','Game night poster','Archived poster'] as $title) {
            $saved=$data;
            if ($title==='Archived poster') { $saved['archived']=true; }
            $ads[$title]=review_fixture_check(HPADS_Core::put('creative',$title,$f['owner'],$saved));
        }
        review_fixture_check(HPADS_Core::put('advertiser','Unconnected account',0,['venues'=>[]]));
        review_fixture_check(HPADS_Core::put('playlist','Review-stage playlist',$location['id'],['purpose'=>'primary','items'=>[
            ['pending_id'=>$ads['Game night poster'],'pending_by'=>$f['author']['id'],'pending_revision'=>1],
        ]]));
        $published=HPADS_Core::get($f['playlist'],'playlist');
        $version=(int)$published['data']['published_version'];
        if (!HPADS_Event_Ledger::store('qr',['placement_id'=>$f['id'],'playlist_id'=>$f['playlist'],'version_id'=>$version],['source'=>'client','origin'=>'qr'])) wp_die('Could not seed engagement.');
        $manifest=HPADS_Core::version($version);
        $manifest['items'][0]['start_utc']=gmdate('c',time()+2*DAY_IN_SECONDS);
        $manifest['items'][0]['end_utc']=gmdate('c',time()+3*DAY_IN_SECONDS);
        if (!$wpdb->insert(HPADS_Core::table(true),['playlist_id'=>$f['playlist'],'manifest'=>wp_json_encode($manifest),'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>1])) wp_die('Could not seed future schedule.');
        $scheduled=(int)$wpdb->insert_id;
        $manifest['items'][0]['placement_id']=$ads['Archived poster'];
        if (!$wpdb->insert(HPADS_Core::table(true),['playlist_id'=>$f['playlist'],'manifest'=>wp_json_encode($manifest),'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>1])) wp_die('Could not seed archived engagement.');
        if (!HPADS_Event_Ledger::store('qr',['placement_id'=>$ads['Archived poster'],'playlist_id'=>$f['playlist'],'version_id'=>(int)$wpdb->insert_id],['source'=>'client','origin'=>'qr'])) wp_die('Could not record archived engagement.');
        $published['data']['published_version']=$scheduled;
        review_fixture_check(HPADS_Core::put('playlist',$published['title'],$published['parent_id'],$published['data'],$published['id'],$published['revision']));
        wp_set_current_user($f['author']['id']);
        foreach (array_slice($ads,0,5) as $id) { review_fixture_check(HPADS_Approvals::submit(HPADS_Core::get($id,'creative'))); }
        wp_set_current_user($manager['id']);
        review_fixture_check(HPADS_Approvals::review(HPADS_Core::get($ads['Weekly specials'],'creative'),$location['id'],'rejected','Please update the dates.'));
        echo wp_json_encode($f+compact('manager','designer','sales','ads'));
    `);
    if (!seed.trimStart().startsWith('{')) { throw new Error(seed.split(/\n(?=\{)/,1)[0].slice(0,900)); }
    const fixture=JSON.parse(seed);
    browser=await chromium.launch({executablePath:process.env.CHROME_BIN||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
    const screens=process.env.HIVERTISE_DASHBOARD_SCREENSHOTS;
    if (screens) { mkdirSync(screens,{recursive:true}); }
    const dashboardUrl=base+'/wp-admin/admin.php?page=hpads-dashboard';

    for (const [role,account] of Object.entries({
        'SuperAdmin':null,'Venue Admin':fixture.manager,'Advertiser Admin':fixture.author,
        'Designer':fixture.designer,'Venue User':fixture.outsider,'Sales':fixture.sales,
    })) {
        const context=await browser.newContext({viewport:{width:1440,height:940}});
        await context.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
        if (account) {
            await context.addCookies([
                {name:'playground_auto_login_already_happened',value:'1',url:base},
                ...Object.entries(account.cookies).map(([name,value])=>({name,value,url:base})),
            ]);
        }
        const page=await context.newPage();
        const errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        const response=await page.goto(dashboardUrl);
        assert.equal(response.status(),200);
        const dashboard=page.locator('.hwads-role-dashboard');
        assert.equal(await dashboard.getAttribute('data-dashboard-role'),role);
        assert(await page.getByRole('heading',{name:'Hivertise Dashboard',exact:true}).isVisible());
        assert.equal(await dashboard.locator('table').count(),0);
        assert.equal(await dashboard.evaluate(el=>getComputedStyle(el).getPropertyValue('--hive-accent').trim()),'#146353');
        if (role==='SuperAdmin'||role==='Venue Admin') {
            const queue=dashboard.locator('.hive-dash-queue');
            assert(await queue.getByText('4 ads awaiting your decision').isVisible());
            assert.equal(await queue.locator('.hive-dash-approvals li').count(),3);
            assert.equal(await queue.getByText('Weekly specials',{exact:true}).count(),0);
            const playback=dashboard.locator('.hive-dash-playback');
            assert(await playback.getByText('Main Bar TV',{exact:true}).isVisible());
            assert(await playback.getByText('Patio TV',{exact:true}).isVisible());
            assert.equal(await playback.getByText('Front Desk USB Writer').count(),0);
            assert.equal(await playback.getByText('Private Room TV').count(),role==='SuperAdmin'?1:0);
            assert(await playback.getByText('1 Box disabled').isVisible());
            const review=queue.locator('.hive-dash-approvals a').first();
            assert.equal((await page.request.get(await review.getAttribute('href'))).status(),200);
            for (const label of ['Engagement','Playlists','Open devices']) {
                const link=dashboard.getByRole('link',{name:label,exact:true});
                assert.equal((await page.request.get(await link.getAttribute('href'))).status(),200);
            }
        }
        if (role==='Venue Admin') {
            assert(await dashboard.getByRole('heading',{name:'Upcoming schedule',exact:true}).isVisible());
            assert(await dashboard.locator('[data-hive-widget="schedule"]').getByText(/Starts.*Draft workflow playlist/).isVisible());
            assert(await dashboard.locator('[data-hive-widget="playlists"]').getByText(/Version #/).first().isVisible());
            assert(await dashboard.locator('[data-hive-widget="usb"]').getByText('Latest export 179aff54f322',{exact:true}).isVisible());
            assert(await dashboard.locator('[data-hive-widget="usb"]').getByText(/Last verified USB write/).isVisible());
            const editor=dashboard.locator('.hive-layout-editor');
            await editor.locator('summary').click();
            await editor.getByRole('checkbox',{name:'Show Upcoming schedule',exact:true}).uncheck();
            await editor.getByRole('checkbox',{name:'Pin USB exports & writes',exact:true}).check();
            await editor.getByRole('button',{name:'Move Playlist publications up',exact:true}).click();
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),editor.getByRole('button',{name:'Save layout',exact:true}).click()]);
            assert.equal(await dashboard.locator('[data-hive-widget="schedule"]').count(),0);
            assert.equal(await dashboard.locator('.hive-dash-stack').last().locator('[data-hive-widget]').first().getAttribute('data-hive-widget'),'usb');
            await page.reload();
            assert.equal(await dashboard.locator('[data-hive-widget="schedule"]').count(),0);
            await editor.locator('summary').click();
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),editor.getByRole('button',{name:'Restore defaults',exact:true}).click()]);
            assert(await dashboard.getByRole('heading',{name:'Upcoming schedule',exact:true}).isVisible());
        }
        if (role==='Designer') {
            assert(await dashboard.getByRole('heading',{name:'Playlists needing attention',exact:true}).isVisible());
            assert(await dashboard.locator('[data-hive-widget="attention"]').getByText('Review-stage playlist',{exact:true}).isVisible());
        }
        if (role==='Advertiser Admin'||role==='Designer') {
            assert.equal(await dashboard.locator('.hive-dash-playback').count(),0);
            assert.equal(await dashboard.locator('.hive-dash-updates').count(),0);
        }
        if (role==='Advertiser Admin') {
            const recent=dashboard.locator('[data-hive-widget="ad_engagement"]');
            assert.equal(await recent.locator('dd').first().textContent(),'2','Archived placements retain their recent engagement');
            const recentLink=await recent.getByRole('link',{name:'Open Engagement',exact:true}).getAttribute('href');
            assert(recentLink.includes('owned=1'));
            const report=await context.newPage();
            await report.goto(recentLink+'&rank=qr',{waitUntil:'domcontentloaded'});
            assert(await report.getByText('My placements',{exact:true}).isVisible());
            assert(await report.locator('[data-hive-widget="rankings"]').getByRole('link',{name:'Archived poster',exact:true}).isVisible());
            await report.close();
            assert(await dashboard.locator('[data-hive-widget="schedule"]').getByText(/Ends/).first().isVisible());
            const changes=dashboard.getByRole('link',{name:/Changes requested/});
            assert.equal(await changes.locator('.hive-dash-count').textContent(),'1');
            const drafts=dashboard.getByRole('link',{name:/Drafts/});
            assert.equal(await drafts.locator('.hive-dash-count').textContent(),'1','Archived drafts are excluded');
            const create=dashboard.getByRole('link',{name:'Create ad',exact:true});
            assert.equal((await page.request.get(await create.getAttribute('href'))).status(),200);
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),changes.click()]);
            assert.equal(new URL(page.url()).searchParams.get('work_status'),'rejected');
            await page.locator('.wp-list-table').waitFor();
            assert((await page.locator('.wp-list-table tbody').innerText()).includes('Weekly specials'),'Changes requested filter should show the ad: '+await page.locator('.wp-list-table tbody').innerText());
            await page.goto(dashboardUrl);
        }
        if (role==='Venue User') {
            assert.equal(await dashboard.getByText('Main Bar TV',{exact:true}).count(),0);
            assert.equal(await dashboard.locator('.hive-dash-approvals li').count(),0);
        }
        if (role==='Sales') {
            assert(await dashboard.getByRole('heading',{name:'Advertiser accounts',exact:true}).isVisible());
            assert(await dashboard.getByRole('link',{name:'Unconnected account',exact:true}).isVisible());
            assert(await dashboard.locator('[data-hive-widget="bookings"]').getByText('Draft workflow advertiser',{exact:true}).isVisible());
            assert(await dashboard.locator('[data-hive-widget="availability"]').getByText(/slots available/).first().isVisible());
            assert.equal(await dashboard.locator('[data-hive-widget="usb"]').count(),0);
        }
        const file=role.toLowerCase().replaceAll(' ','-');
        if (screens && ['SuperAdmin','Venue Admin','Advertiser Admin'].includes(role)) {
            await page.screenshot({path:resolve(screens,file+'-desktop.png'),fullPage:true});
        }
        await page.setViewportSize({width:390,height:850});
        assert(!await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2),'mobile overflow for '+role);
        if (screens && ['SuperAdmin','Advertiser Admin'].includes(role)) {
            await page.screenshot({path:resolve(screens,file+'-mobile.png'),fullPage:true});
        }
        await page.setViewportSize({width:320,height:760});
        assert(!await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2),'narrow mobile overflow for '+role);
        assert.deepEqual(errors,[]);
        console.log('PASS dashboard routes, scope and responsive layout for '+role);
        await context.close();
    }
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
