import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '@wp-playground/cli');
const { chromium } = await import(process.env.HIVERTISE_PLAYWRIGHT ||
    '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const port = Number(process.env.HIVERTISE_ALBUM_PORT || 9592);
const base = 'http://127.0.0.1:' + port;
const server = await runCLI({
    command: 'server', php: '8.3', wp: '6.8', port, workers: 3, login: true, skipBrowser: true,
    mount: [{hostPath: process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise'), vfsPath: '/wordpress/wp-content/plugins/hivertise'}],
    blueprint: {steps: [
        {step: 'defineWpConfigConsts', consts: {HIVERTISE_USB_BATCH_DIR: '/tmp/album-usb', WP_DEBUG_DISPLAY: false}},
        {step: 'activatePlugin', pluginPath: 'hivertise/hpads.php'},
    ]},
});
let browser, page;
try {
    await server.playground.mkdir('/tmp/album-usb');
    await server.playground.writeFile('/wordpress/ad-save-fixture.php', readFileSync(resolve('tests/qr-position-save-fixture.php'), 'utf8'));
    await server.playground.writeFile('/wordpress/album-fixture.php', readFileSync(resolve('tests/placement-photo-album-fixture.php'), 'utf8'));
    if (!await server.playground.fileExists('/wordpress/wp-content/mu-plugins')) {
        await server.playground.mkdir('/wordpress/wp-content/mu-plugins');
    }
    await server.playground.writeFile('/wordpress/wp-content/mu-plugins/000-album-fixture.php', `<?php
        if (isset($_GET['hive_website_playlist']) || str_contains($_SERVER['REQUEST_URI']??'', 'embed-events')) {
            $_COOKIE['playground_auto_login_already_happened']='1';
        }
    `);
    browser = await chromium.launch({
        executablePath: process.env.HIVERTISE_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        headless: true,
    });
    const admin = await browser.newContext({acceptDownloads: true});
    const guest = await browser.newContext({viewport: {width: 390, height: 820}});
    await guest.addCookies([{name: 'playground_auto_login_already_happened', value: '1', url: base}]);
    for (const context of [admin, guest]) {
        await context.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
    }
    page = await admin.newPage();
    page.setDefaultTimeout(30000);
    await page.goto(base + '/wp-admin/profile.php', {waitUntil: 'domcontentloaded'});
    const read = async args => {
        const response = await admin.request.get(base + '/album-fixture.php' + args);
        const body = await response.text();
        assert.equal(response.status(), 200, body.slice(0, 900));
        try { return JSON.parse(body); } catch (error) { throw new Error(body.slice(0, 2000), {cause: error}); }
    };
    const f = await read('');
    console.log('Created WordPress album fixture.');
    const edit = base + '/wp-admin/post.php?post=' + f.pid + '&action=edit';
    const details = '?ad=' + f.ad + '&playlist=' + f.playlist + '&device=' + f.device;
    const save = async () => {
        await Promise.all([
            page.waitForNavigation({waitUntil: 'domcontentloaded'}),
            page.locator('#publish').click(),
        ]);
        const failure = await page.locator('.notice-error').allTextContents();
        assert(!failure.some(message => message.includes('Changes were not fully saved')), failure.join('\n'));
    };

    await page.goto(edit, {waitUntil: 'domcontentloaded'});
    await page.getByRole('button', {name: 'Add photos', exact: true}).click();
    await page.locator('.media-modal').getByRole('tab', {name:'Media Library'}).click();
    for (const id of f.photos) {
        await page.locator('.media-modal [data-id="' + id + '"]').click();
    }
    await page.locator('.media-modal').getByRole('button', {name: 'Add photos', exact: true}).click();
    await page.getByRole('button', {name: 'Earlier photo 2', exact: true}).click();
    await page.getByLabel('Image sizing', {exact: true}).selectOption('fit');
    await page.locator('[name="hwads[link_url]"]').fill('https://example.com/venue');
    await save();
    console.log('Saved the three-photo placement through the native editor.');
    await page.locator('.hwads-photo-list li').first().getByText('Cover · First photo', {exact: true}).waitFor();
    const fit = await read(details);
    assert.deepEqual(fit.ids, [f.photos[0], f.attachment, f.photos[1]]);
    assert.equal(fit.sizing, 'fit');
    assert.equal(fit.width, 1920);
    assert.equal(fit.height, 1080);
    assert.deepEqual(fit.pixels, {left:[0,0,0], inset:[0,0,0], top:[229,20,25], middle:[229,20,25]});
    assert(fit.publication > f.version, 'Automatically approved ad must refresh its existing publication');
    assert.equal(fit.weighted.length, 1);
    assert.deepEqual(fit.all, fit.urls);
    assert.deepEqual(fit.weightedCoverage, {included:1,total:3});
    assert.deepEqual(fit.allCoverage, {included:3,total:3});
    assert.equal(fit.albumFormat, true);
    assert.equal(fit.effectiveVersion, fit.publication);
    assert(fit.qr.startsWith(base + '/'));

    for (const [sizing, pixels] of [
        ['fill', {left:[229,20,25], inset:[229,20,25], top:[229,20,25], middle:[229,20,25]}],
        ['none', {left:[0,0,0], inset:[229,20,25], top:[229,20,25], middle:[229,20,25]}],
    ]) {
        await page.getByLabel('Image sizing', {exact: true}).selectOption(sizing);
        await save();
        const state = await read(details);
        assert.equal(state.sizing, sizing);
        assert.deepEqual(state.pixels, pixels);
        assert.notEqual(state.urls[0], fit.urls[0]);
        assert.equal(state.ids.length, 3);
    }

    const landing = await guest.newPage();
    await landing.goto(fit.qr, {waitUntil: 'domcontentloaded'});
    assert(landing.url().startsWith(base + '/'), 'The QR must lead to the album even when an external URL is set');
    const album = landing.getByRole('region', {name:'Photo album'});
    assert.equal(await album.getByRole('img').count(), 3);
    const engagement = base + '/wp-admin/admin.php?page=hwads-engagement';
    await page.goto(engagement, {waitUntil:'domcontentloaded'});
    const reportTabs = page.locator('[data-engagement-tab]');
    const scansByPhoto = page.getByRole('region', {name:'Scans by photo'});
    assert.equal(await reportTabs.count(),4);
    assert(await page.getByRole('tab',{name:'Overview',selected:true}).isVisible());
    assert(await page.getByRole('heading',{name:'Activity over time',exact:true}).isVisible());
    assert.equal(await scansByPhoto.count(),0,'All placements should only show placement totals');
    await reportTabs.filter({hasText:'QR & landing'}).click();
    await page.locator('[data-engagement-panel="visits"]').getByRole('link', {name:'Ad with a movable QR',exact:true}).click();
    await scansByPhoto.waitFor();
    assert.equal(await scansByPhoto.locator('.hwads-engagement-value').innerText(),'1');
    assert.equal(await scansByPhoto.locator('img').count(),3,'The published photos appear before the first photo-specific scan');
    assert.equal(await scansByPhoto.getByRole('row',{name:'Shared or older codes 1'}).count(),1);
    assert.equal(await scansByPhoto.getByRole('row',{name:'Third photo 0'}).count(),1);
    await reportTabs.filter({hasText:'Website embeds'}).click();
    assert.equal(await scansByPhoto.isVisible(),false);
    await reportTabs.filter({hasText:'QR & landing'}).click();
    assert.equal(await scansByPhoto.isVisible(),true);

    assert.deepEqual(fit.usbCodes.map(url=>Number(new URL(url).searchParams.get('creative'))), fit.ids);
    for (const code of fit.usbCodes) {
        await landing.goto(code, {waitUntil:'domcontentloaded'});
        assert.equal(await album.getByRole('img').count(), 3);
    }
    const scans = (await read(details)).albumScans;
    for (const id of fit.ids) { assert.equal(scans[id].qr, 1); }
    const legacy = await read(details + '&legacy_export=1');
    assert.deepEqual(legacy.codes.map(url=>Number(new URL(url).searchParams.get('creative'))), [1,2,3]);
    await landing.goto(legacy.codes[1], {waitUntil:'domcontentloaded'});
    assert.equal(await album.getByRole('img').count(), 3);
    assert.equal((await read(details)).albumScans[legacy.version+':2'].qr, 1);
    const visitWebsite = await landing.getByRole('link',{name:'Visit website',exact:true}).getAttribute('href');
    assert.equal((await guest.request.get(visitWebsite,{maxRedirects:0})).status(),302);
    await page.reload({waitUntil:'domcontentloaded'});
    assert.equal(await scansByPhoto.locator('.hwads-engagement-value').innerText(),'5');
    assert.equal(await scansByPhoto.getByRole('row',{name:'Third photo 1'}).count(),1);
    assert.equal(await scansByPhoto.getByRole('row',{name:/Photo 2 \(version #\d+\) 1/}).count(),1);
    assert.equal(await page.locator('.hwads-album-landing-totals section').first().locator('.hwads-engagement-value').innerText(),'5');
    const linkTotal = page.locator('.hwads-album-landing-totals section').last();
    assert.equal(await linkTotal.locator('.hwads-engagement-value').innerText(),'1');
    await linkTotal.getByText('View links',{exact:true}).click();
    assert.equal(await linkTotal.getByRole('list',{name:'Landing-page links'}).isVisible(),true);
    await reportTabs.filter({hasText:'Playback'}).click();
    await reportTabs.filter({hasText:'QR & landing'}).click();
    for (const viewport of [{width:390,height:820},{width:1440,height:1000}]) {
        await page.setViewportSize(viewport);
        await reportTabs.first().scrollIntoViewIfNeeded();
        await reportTabs.first().evaluate(tab=>{
            tab.scrollIntoView({block:'start'});
            window.scrollBy({top:-45});
        });
        const right = await scansByPhoto.locator('table').evaluate(table=>table.getBoundingClientRect().right);
        assert(right<=viewport.width, 'Photo scan columns must fit the viewport');
        await page.screenshot({path:'/private/tmp/hivertise-072-wp/album-scan-report-'+viewport.width+'.png'});
    }
    await album.getByRole('link').first().click();
    assert.match(landing.url(), /hpads-snapshots/);
    await landing.goBack({waitUntil: 'domcontentloaded'});
    await landing.screenshot({path:'/private/tmp/hivertise-072-wp/album-mobile.png', fullPage:true});

    const embed = f.frame.match(/src="([^"]+)"/)[1].replaceAll('&#038;', '&').replaceAll('&amp;', '&');
    const display = await guest.newPage();
    await display.clock.install();
    await display.goto(embed, {waitUntil: 'domcontentloaded'});
    await display.bringToFront();
    const card = display.locator('#hive-cards img');
    const color = () => card.evaluate(async img => {
        await img.decode();
        const canvas=document.createElement('canvas');
        canvas.width=canvas.height=1;
        const context=canvas.getContext('2d');
        context.drawImage(img,img.naturalWidth/2,img.naturalHeight/2,1,1,0,0,1,1);
        return Array.from(context.getImageData(0,0,1,1).data).slice(0,3).map(v=>Math.round(v/10)*10).join(',');
    });
    const images = new Set();
    for (let i=0;i<3;i++) {
        await display.waitForFunction(() => {
            const img=document.querySelector('#hive-cards img');
            return img?.complete && img.naturalWidth>0;
        });
        images.add(await color());
        await display.clock.runFor(8500);
    }
    assert.equal(images.size, 3, 'Website must rotate the photos of one placement: '+[...images].join(' / '));
    await display.close();
    console.log('Verified all three album photos rotate on the website.');

    await page.bringToFront();
    await page.setViewportSize({width: 1440, height: 1000});
    await page.goto(edit,{waitUntil:'domcontentloaded'});
    await page.locator('#hwads-photos').scrollIntoViewIfNeeded();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await page.locator('#hwads-photos').screenshot({path:'/private/tmp/hivertise-072-wp/album-editor.png'});
    await page.setViewportSize({width: 390, height: 820});
    await page.locator('#hwads-photos').screenshot({path:'/private/tmp/hivertise-072-wp/album-editor-mobile.png'});
    const panelFits = await page.locator('#hwads-photos').evaluate(node => node.scrollWidth <= node.clientWidth);
    assert(panelFits, 'Album controls must fit a mobile editor');

    await page.goto(base + '/wp-admin/admin.php?page=hpads-device-exports&device=' + f.device, {waitUntil:'domcontentloaded'});
    await page.getByLabel('Include every photo').check();
    const generated = page.getByRole('button', {name:'Generate updated export'});
    await generated.click();
    await page.getByRole('link', {name:'Download latest recommended export'}).waitFor();
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', {name:'Download latest recommended export'}).click()]);
    assert.match(file.suggestedFilename(), /^TV-\d+.*\.zip$/i);
    if (process.env.HIVERTISE_TEST_USB_ZIP) await file.saveAs(process.env.HIVERTISE_TEST_USB_ZIP);
    const archive = JSON.parse(execFileSync('python3',['-c',
        'import json, sys, zipfile; z = zipfile.ZipFile(sys.argv[1]); print(json.dumps({"entries": z.namelist(), "manifest": json.loads(z.read("adpoc-export.json"))} ))',
        await file.path()],{encoding:'utf8'}));
    assert.equal(archive.entries.filter(name=>/^TV-\d+\/\d+\.jpg$/.test(name)).length, 3);
    assert.equal(archive.manifest.filters.include_all_photos,true);
    console.log('Verified native album saves, photo sizing, immutable signed QR gallery, website rotation and full-photo USB ZIP.');

    await page.setViewportSize({width: 1440, height: 1000});
    await page.goto(edit, {waitUntil:'domcontentloaded'});
    await page.getByLabel('Playback type', {exact:true}).selectOption('rotation');
    await page.locator('[name="hwads[link_url]"]').fill('');
    await save();
    assert.equal(await page.getByLabel('Playback type', {exact:true}).inputValue(), 'rotation');
    await page.locator('#hwads-photos').screenshot({path:'/private/tmp/hivertise-072-wp/rotation-editor.png'});
    await page.setViewportSize({width: 390, height: 820});
    await page.locator('#hwads-photos').screenshot({path:'/private/tmp/hivertise-072-wp/rotation-editor-mobile.png'});

    const rotation = await read(details + '&observe=1');
    assert.deepEqual(rotation.variants, fit.ids);
    assert.deepEqual(rotation.usbCodes.map(url=>Number(new URL(url).searchParams.get('creative'))), fit.ids);
    const rotationDisplay = await guest.newPage();
    await rotationDisplay.emulateMedia({reducedMotion:'reduce'});
    const impressions = new Set();
    const impressionErrors = [];
    rotationDisplay.on('pageerror', error => impressionErrors.push(error.message));
    rotationDisplay.on('response', async response=>{
        if (response.url().includes('embed-events') && response.request().method()==='POST') {
            if (response.ok()) impressions.add(response.request().postDataJSON().variant_id);
            else impressionErrors.push(response.status() + ' ' + (await response.text()).slice(0,400));
        }
    });
    await rotationDisplay.goto(embed, {waitUntil:'domcontentloaded'});
    await rotationDisplay.bringToFront();
    const creativeLink = rotationDisplay.locator('#hive-cards a');
    const feed = await (await guest.request.get(embed + '&format=json')).json();
    const creatives = feed.groups[0].items[0].photos;
    for (const [index, creative] of creatives.entries()) {
        await creativeLink.waitFor();
        assert.equal(Number(new URL(await creativeLink.getAttribute('href')).searchParams.get('creative')), creative.variant_id);
        const deadline = Date.now() + 5500;
        while (!impressions.has(creative.variant_id) && Date.now() < deadline) {
            await new Promise(resolve=>setTimeout(resolve,100));
        }
        assert(impressions.has(creative.variant_id),'Missing browser impression for creative '+creative.variant_id+' '+impressionErrors.join(', '));
        await landing.goto(creative.href, {waitUntil:'domcontentloaded'});
        assert.equal(new URL(landing.url()).searchParams.get('creative'), String(creative.variant_id));
        assert.equal(await landing.getByRole('region', {name:'Photo album'}).count(), 0);
        assert.equal(await landing.getByText('QR placement landing page', {exact:true}).count(), 1);
        await landing.goto(creative.qr_url, {waitUntil:'domcontentloaded'});
        assert.equal(new URL(landing.url()).searchParams.get('creative'), String(creative.variant_id));
        if (index + 1 < creatives.length) {
            await rotationDisplay.bringToFront();
            await rotationDisplay.locator('#hive-next').evaluate(button=>button.click());
        }
    }
    const reporting = await read(details);
    for (const variant of rotation.variants) {
        const {title,...counts} = reporting.report[variant];
        assert(title);
        assert.deepEqual(counts, {plays:1,impressions:1,clicks:1,qr:1});
    }
    await page.goto(engagement+'&record=placement:'+f.ad, {waitUntil:'domcontentloaded'});
    const breakdown = page.getByRole('region', {name:'Compare creatives'});
    await breakdown.waitFor();
    assert.equal(await breakdown.getByRole('table').count(),1);
    assert.equal(await scansByPhoto.isVisible(),false);
    await reportTabs.filter({hasText:'QR & landing'}).click();
    assert.equal(await breakdown.isVisible(),true);
    assert.equal(await scansByPhoto.locator('.hwads-engagement-value').innerText(),'8');
    assert.equal(await scansByPhoto.getByRole('row',{name:'Ad rotation codes 3'}).count(),1);
    await reportTabs.filter({hasText:'Playback'}).click();
    for (const viewport of [{width:390,height:820},{width:1440,height:1000}]) {
        await page.setViewportSize(viewport);
        await breakdown.scrollIntoViewIfNeeded();
        const right = await breakdown.locator('table').evaluate(table=>table.getBoundingClientRect().right);
        assert(right<=viewport.width, 'Creative columns must fit the viewport');
        await page.screenshot({path:'/private/tmp/hivertise-072-wp/rotation-report-'+viewport.width+'.png'});
    }
    console.log('Verified separate website, QR and playback reporting for creatives in one placement.');

    const engagementScreens=process.env.HIVERTISE_ENGAGEMENT_SCREENSHOTS;
    if (engagementScreens) {
        mkdirSync(engagementScreens,{recursive:true});
        await page.setViewportSize({width:1440,height:940});
        await page.goto(engagement,{waitUntil:'networkidle'});
        await page.locator('[data-engagement-chart="daily"] svg').waitFor();
        const rankings=page.locator('[data-hive-widget="rankings"]');
        assert(await rankings.getByRole('link',{name:'Ad with a movable QR',exact:true}).isVisible());
        const links=page.locator('[data-hive-widget="top_links"]');
        const destination=links.getByRole('link',{name:'Visit website',exact:true});
        assert(await destination.isVisible());
        assert((await destination.getAttribute('href')).includes('link_details='+f.ad));
        await page.screenshot({path:resolve(engagementScreens,'overview-desktop.png'),fullPage:true});
        const editor=page.locator('.hive-layout-editor');
        await editor.locator('summary').click();
        await editor.getByRole('checkbox',{name:'Show Performance by placement',exact:true}).uncheck();
        await editor.getByRole('checkbox',{name:'Pin Most-clicked links',exact:true}).check();
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),editor.getByRole('button',{name:'Save layout',exact:true}).click()]);
        assert.equal(await rankings.count(),0);
        assert.equal(await page.locator('[data-hive-widget]').first().getAttribute('data-hive-widget'),'top_links');
        await destination.click();
        assert(await page.locator('#hwads-links-'+f.ad).evaluate(el=>el.open));
        await page.goto(engagement,{waitUntil:'domcontentloaded'});
        await editor.locator('summary').click();
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),editor.getByRole('button',{name:'Restore defaults',exact:true}).click()]);
        const rank=rankings.locator('[name="rank"]');
        await rank.selectOption('qr');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),rankings.getByRole('button',{name:'Rank',exact:true}).click()]);
        assert.equal(new URL(page.url()).searchParams.get('rank'),'qr');
        assert.equal(await rankings.locator('li strong').first().textContent(),'8');
        await page.getByRole('tab',{name:'QR & landing'}).click();
        await page.getByRole('tabpanel',{name:'QR & landing'}).getByText('Sources',{exact:true}).first().click();
        await page.screenshot({path:resolve(engagementScreens,'qr-landing-desktop.png')});
        await page.setViewportSize({width:390,height:850});
        await page.goto(engagement+'&record=placement:'+f.ad+'&tab=visits',{waitUntil:'networkidle'});
        assert(await scansByPhoto.isVisible());
        assert.equal(await reportTabs.evaluateAll(tabs=>new Set(tabs.map(tab=>Math.round(tab.getBoundingClientRect().top))).size),1);
        assert(!await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2));
        await page.screenshot({path:resolve(engagementScreens,'photo-scans-mobile.png'),fullPage:true});
    }

    const shuffle = base + '/album-fixture.php' + details + '&shuffle=1';
    for (const [random, first, preview] of [[0,'Group A',false],[0.02,'Group B',false],[0.02,'Group A',true]]) {
        const context = await browser.newContext();
        await context.addCookies(await admin.cookies());
        await context.addInitScript(seed=>{ Math.random=()=>seed; }, random);
        const shufflePage = await context.newPage();
        await shufflePage.goto(shuffle + (preview ? '&preview=1' : ''), {waitUntil:'domcontentloaded'});
        const link = shufflePage.locator('#hive-cards a');
        await link.getByRole('img', {name:first}).waitFor();
        const counts = {};
        for (let i=0;i<60;i++) {
            const name = await link.locator('img').getAttribute('alt');
            counts[name] = (counts[name]||0)+1;
            await shufflePage.locator('#hive-next').evaluate(button=>button.click());
        }
        assert.deepEqual(counts, {'Group A':40,'Group B':20});
        await context.close();
    }
    console.log('Verified different starting ads and the same 40–20 split across a full weighted loop.');
} catch (error) {
    console.error(error);
    await page?.screenshot({path:'/private/tmp/hivertise-072-wp/failure.png',fullPage:false}).catch(()=>{});
    process.exitCode=1;
} finally {
    await browser?.close();
    process.exit(process.exitCode??0);
}
