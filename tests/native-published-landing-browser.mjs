import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const playgroundPath = process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js';
const { runCLI } = await import(playgroundPath);
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const root = resolve('.');
const server = await runCLI({
    command: 'server', php: '8.3', wp: '6.8', port: 9518,
    login: true, skipBrowser: true, workers: 1,
    mount: [
        { hostPath: root + '/plugin/hivertise', vfsPath: '/wordpress/wp-content/plugins/hivertise' },
        { hostPath: root + '/themes/hwads-base', vfsPath: '/wordpress/wp-content/themes/hwads-base' },
    ],
    blueprint: { steps: [{ step: 'activatePlugin', pluginPath: 'hivertise/hpads.php' }] },
});

let browser;
try {
    await server.playground.writeFile('/wordpress/landing-fixture.php', readFileSync(root + '/tests/native-published-landing-fixture.php', 'utf8'));
    await server.playground.mkdir('/wordpress/wp-content/mu-plugins');
    await server.playground.writeFile('/wordpress/wp-content/mu-plugins/landing-fixture.php', `<?php
        add_filter('body_class',fn($classes)=>array_merge($classes,['fixture-wordpress-theme']));
        add_shortcode('et_pb_section',fn($attrs,$body)=>'<section class="fixture-divi-section">'.do_shortcode($body).'</section>');
        add_action('wp_footer',function(){if(is_singular('hpads_placement'))echo '<span hidden id="fixture-single-placement"></span>';});
    `);
    await server.playground.writeFile('/wordpress/test-creative.svg', readFileSync(root + '/tests/fixtures/shared-ad-creative.svg', 'utf8'));
    browser = await chromium.launch({
        executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        headless: true,
    });
    const base = 'http://127.0.0.1:9518';
    const admin = await browser.newContext();
    await (await admin.newPage()).goto(base + '/wp-admin/');
    const response = await admin.request.get(base + '/landing-fixture.php');
    assert.equal(response.status(), 200, await response.text());
    const f = await response.json();
    const guest = await browser.newContext();
    await guest.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', url: base }]);
    const page = await guest.newPage({ viewport: { width: 1366, height: 900 } });
    const reviewDir = process.env.HWADS_UI_REVIEW_DIR;

    const ads = await admin.newPage({viewport:{width:1366,height:900}});
    await ads.goto(base+'/wp-admin/edit.php?post_type=hpads_placement&adpoc_ads=all');
    const list = ads.locator('.wp-list-table');
    const adRow = title => list.getByRole('row').filter({has:ads.locator('.row-title').filter({hasText:new RegExp('^'+title+'$')})});
    const status = adRow('Public Placement').locator('.column-hpads_state');
    assert.equal(await list.getByRole('columnheader',{name:'Record type',exact:true}).count(),0);
    const filter = ads.getByRole('button',{name:'Filter',exact:true});
    const owner = ads.getByRole('combobox',{name:'Ad owner',exact:true});
    const destination = ads.getByRole('combobox',{name:'Venue or location',exact:true});
    for (const name of ['Work','Approval']) {
        assert(await ads.getByRole('combobox',{name,exact:true}).isVisible());
        assert(await ads.locator('label.screen-reader-text').filter({hasText:new RegExp('^'+name+'$')}).evaluate(el=>el.getBoundingClientRect().width===1));
    }
    if (reviewDir) await ads.screenshot({path:reviewDir+'/ads-filters-desktop.png'});
    await destination.selectOption('location:'+f.location);
    await filter.click();
    await ads.waitForLoadState('domcontentloaded');
    if (reviewDir) await ads.screenshot({path:reviewDir+'/ads-filters-location.png'});
    assert.equal(new URL(ads.url()).searchParams.get('adpoc_ads_destination'),'location:'+f.location);
    assert.equal(await adRow('Guest Ad').count(),1,JSON.stringify(await list.locator('.row-title').allTextContents()));
    assert.equal(await adRow('Other Ad').count(),0);
    await owner.selectOption('company:'+f.venue);
    await filter.click();
    await status.waitFor();
    assert.match(await status.textContent(),/Last updated .+Last approved .+revision 1/);
    assert.equal(await adRow('Guest Ad').count(),0);
    await ads.setViewportSize({width:390,height:844});
    assert(await filter.isVisible());
    assert(await owner.isVisible());
    assert(await destination.isVisible());
    if (reviewDir) await ads.screenshot({path:reviewDir+'/ads-filters-mobile.png'});
    await ads.close();
    console.log('PASS Ads update and approval dates, accessible filter labels, and combined owner and location filters');

    const show = async (url, body, { media = false, title = false, divi = false } = {}) => {
        const r = await page.goto(url);
        assert.equal(r.status(), 200, page.url());
        await page.locator('body.fixture-wordpress-theme #fixture-single-placement').waitFor({ state: 'attached' });
        assert.equal(await page.getByText(body, { exact: true }).count(), 1, page.url());
        assert.equal(await page.getByText('PRIVATE WORKING COPY', { exact: true }).count(), 0);
        assert.equal(await page.getByRole('heading', { name: 'Public Placement', exact: true }).count(), Number(title));
        assert.equal(await page.locator('img[alt="Frozen ad media"]').count(), Number(media));
        assert.equal(await page.locator('.fixture-divi-section').count(), Number(divi));
        if (media) await page.locator('img[alt="Frozen ad media"]').evaluate(img => img.decode());
    };
    const checkLandingUrl = (url, version) => {
        assert.equal(url.pathname, new URL(f.url).pathname);
        assert.match(url.pathname, /\/ads\/public-placement\/$/);
        assert.equal(Number(url.searchParams.get('pla')), f.placement);
        assert.equal(Number(url.searchParams.get('pub')), version);
        assert.match(url.searchParams.get('lan'), /^[a-f0-9]{64}$/);
        for (const key of ['adpoc_ad', 'adpoc_publication', 'adpoc_landing']) assert(!url.searchParams.has(key));
    };

    for (const theme of ['hwads-base', 'twentytwentyfive']) {
        const switched = await admin.request.get(base + '/landing-fixture.php?theme=' + theme);
        assert.equal(await switched.text(), theme);
        await show(f.url, 'Published Classic editor text');
        await show(f.historical, 'Published Divi editor text', { media: true, title: true, divi: true });
        await show(f.block, 'Published WordPress block text');
        assert.equal((await guest.request.get(f.draft)).status(), 404);
        console.log('PASS native WordPress theme, frozen Classic/Divi/block content and display toggles on ' + theme);
    }
    if (reviewDir) {
        await show(f.historical, 'Published Divi editor text', { media: true, title: true, divi: true });
        await page.screenshot({ path: reviewDir + '/native-landing-desktop.png', fullPage: true });
    }

    // The generated venue iframe must send a guest through the real embed click route.
    await guest.route(base + '/venue-fixture.html', route => route.fulfill({ contentType: 'text/html', body: f.iframe }));
    await page.goto(base + '/venue-fixture.html');
    const ad = page.frameLocator('iframe').locator('a[href*="adpoc_embed_click"]');
    const [popup] = await Promise.all([page.waitForEvent('popup'), ad.first().click()]);
    await popup.waitForLoadState('domcontentloaded');
    const clicked = new URL(popup.url());
    checkLandingUrl(clicked, f.currentVersion);
    assert.equal(clicked.searchParams.get('visit_source'), 'client');
    assert.equal(clicked.searchParams.get('visit_origin'), 'embed');
    assert.equal(await popup.getByText('Published Classic editor text', { exact: true }).count(), 1);
    assert.equal(await popup.getByText('PRIVATE WORKING COPY', { exact: true }).count(), 0);
    assert.match(await popup.getByRole('link', { name: 'Read more' }).getAttribute('href'), /adpoc_landing_click=/);
    console.log('PASS generated venue iframe opens the same WordPress landing and preserves attribution and link tracking');

    await guest.route(/\/fixture-(info|prices)\//, route => route.fulfill({body:'Test destination'}));
    for (const [label,destination] of [['Read more','info'],['Read more','info'],['See prices','prices']]) {
        await Promise.all([
            popup.waitForURL(base+'/fixture-'+destination+'/'),
            popup.getByRole('link',{name:label,exact:true}).click(),
        ]);
        await popup.goto(clicked.href,{waitUntil:'domcontentloaded'});
    }
    await popup.close();
    const report=await admin.newPage({viewport:{width:1280,height:850}});
    const reportErrors=[];
    report.on('pageerror',error=>reportErrors.push(error.message));
    await report.goto(base+'/wp-admin/admin.php?page=hwads-engagement&tab=visits&paged=2',{waitUntil:'domcontentloaded'});
    for(const tab of ['playback','web','visits']){
        const rows=report.locator('[data-engagement-panel="'+tab+'"] table > tbody > tr');
        assert.equal(await rows.count(),35);
        assert.match(await rows.first().textContent(),/Placement 01/);
        assert.match(await rows.last().textContent(),/Public Placement/);
    }
    const placementReport=report.locator('.hwads-engagement-placement');
    assert(await placementReport.getByText('35 placements',{exact:true}).isVisible());
    assert.equal(await placementReport.locator('.tablenav').count(),0);
    const visibleTable=report.locator('[data-engagement-panel="visits"] .hwads-engagement-tablewrap');
    assert(await visibleTable.evaluate(el=>el.clientHeight===el.scrollHeight));
    const breakdown=report.getByRole('region',{name:'Landing-page link breakdown'});
    const control=report.getByRole('link',{name:'View links',exact:true});
    const direct=await control.getAttribute('href');
    assert.equal(new URL(direct).searchParams.get('link_details'),String(f.placement));
    assert.equal(new URL(direct).searchParams.has('paged'),false);
    assert.equal(await control.getAttribute('aria-expanded'),'false');
    await control.click();
    await breakdown.waitFor();
    assert.equal(await control.getAttribute('aria-expanded'),'true');
    assert.equal(await breakdown.evaluate(element=>document.activeElement===element),true);
    assert.equal(await breakdown.getByRole('row').filter({hasText:'Read more'}).getByRole('cell').nth(2).innerText(),'2\nSources');
    assert.equal(await breakdown.getByRole('row').filter({hasText:'See prices'}).getByRole('cell').nth(2).innerText(),'1\nSources');
    assert(await breakdown.getByText(base+'/fixture-info/',{exact:true}).isVisible());
    assert(await breakdown.getByText(base+'/fixture-prices/',{exact:true}).isVisible());
    const sources=breakdown.getByRole('row').filter({hasText:'Read more'}).locator('.hwads-link-sources');
    await sources.locator('summary').click();
    const venueSource=sources.getByRole('row').filter({hasText:'Venue website'});
    assert.equal(await venueSource.getByRole('cell').innerText(),'2');
    if(reviewDir)await breakdown.screenshot({path:reviewDir+'/engagement-links-desktop.png'});
    await report.setViewportSize({width:390,height:844});
    assert(await report.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    assert(await visibleTable.evaluate(el=>el.clientHeight===el.scrollHeight));
    if(reviewDir)await breakdown.screenshot({path:reviewDir+'/engagement-links-mobile.png'});
    const mobile=await breakdown.locator('.hwads-engagement-tablewrap').evaluate(el=>({width:el.clientWidth,content:el.scrollWidth}));
    assert(mobile.content<=mobile.width+2,JSON.stringify(mobile));
    assert.deepEqual(reportErrors,[]);
    const noScript=await browser.newContext({javaScriptEnabled:false});
    await noScript.addCookies(await admin.cookies());
    const directReport=await noScript.newPage();
    await directReport.goto(direct,{waitUntil:'domcontentloaded'});
    assert(await directReport.getByRole('region',{name:'Landing-page link breakdown'}).isVisible());
    await noScript.close();
    console.log('PASS all 35 placements display in each Engagement tab without pagination or nested vertical scrolling, with recorded click details and direct links intact');

    const qr = await guest.request.get(f.qr, { maxRedirects: 0 });
    assert.equal(qr.status(), 302);
    const qrTarget = new URL(qr.headers().location);
    checkLandingUrl(qrTarget, f.currentVersion);
    assert.equal(qrTarget.searchParams.get('visit_origin'), 'qr');
    await show(qrTarget.href, 'Published Classic editor text');
    const legacy = new URL('/', base);
    for (const [oldKey, key] of Object.entries({ adpoc_ad: 'pla', adpoc_publication: 'pub', adpoc_landing: 'lan' })) {
        legacy.searchParams.set(oldKey, qrTarget.searchParams.get(key));
        qrTarget.searchParams.delete(key);
    }
    for (const [key, value] of qrTarget.searchParams) legacy.searchParams.set(key, value);
    await show(legacy.href, 'Published Classic editor text');
    clicked.searchParams.set('lan', 'tampered');
    assert.equal((await guest.request.get(clicked.href)).status(), 404);
    const wrongPath = new URL(f.historical);
    wrongPath.pathname = new URL(f.draft).pathname;
    assert.equal((await guest.request.get(wrongPath.href)).status(), 404);
    console.log('PASS signed QR, legacy root links, tampered grant and mismatched permalink handling');

    await page.setViewportSize({ width: 390, height: 844 });
    await show(f.historical, 'Published Divi editor text', { media: true, title: true, divi: true });
    assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await show(f.url, 'Published Classic editor text');
    assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    if (reviewDir) await page.screenshot({ path: reviewDir + '/native-landing-mobile.png', fullPage: true });
    console.log('PASS phone layout for both title/media settings');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
