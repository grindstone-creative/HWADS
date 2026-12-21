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
    const fixture=JSON.parse(await wp(`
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
            if ($title==='Main Bar TV') { update_option('hwads_player_update_'.$box,['status'=>'failed']); }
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
        wp_set_current_user($f['author']['id']);
        foreach (array_slice($ads,0,5) as $id) { review_fixture_check(HPADS_Approvals::submit(HPADS_Core::get($id,'creative'))); }
        wp_set_current_user($manager['id']);
        review_fixture_check(HPADS_Approvals::review(HPADS_Core::get($ads['Weekly specials'],'creative'),$location['id'],'rejected','Please update the dates.'));
        echo wp_json_encode($f+compact('manager','designer','sales','ads'));
    `));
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
        if (role==='Advertiser Admin'||role==='Designer') {
            assert.equal(await dashboard.locator('.hive-dash-playback').count(),0);
            assert.equal(await dashboard.locator('.hive-dash-updates').count(),0);
        }
        if (role==='Advertiser Admin') {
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
