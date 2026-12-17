import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '@wp-playground/cli');
const { chromium } = await import(process.env.HIVERTISE_PLAYWRIGHT ||
    '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const port = Number(process.env.HIVERTISE_ALBUM_PORT || 9592);
const base = 'http://127.0.0.1:' + port;
const server = await runCLI({
    command: 'server', php: '8.3', wp: '6.8', port, workers: 3, login: true, skipBrowser: true,
    mount: [{hostPath: resolve('plugin/hivertise'), vfsPath: '/wordpress/wp-content/plugins/hivertise'}],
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
    console.log('Verified all three album photos rotate on the website.');

    await page.bringToFront();
    await page.setViewportSize({width: 1440, height: 1000});
    await page.locator('#hwads-photos').scrollIntoViewIfNeeded();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await page.locator('#hwads-photos').screenshot({path:'/private/tmp/hivertise-072-wp/album-editor.png'});
    await page.setViewportSize({width: 390, height: 820});
    await page.locator('#hwads-photos').screenshot({path:'/private/tmp/hivertise-072-wp/album-editor-mobile.png'});
    const panelFits = await page.locator('#hwads-photos').evaluate(node => node.scrollWidth <= node.clientWidth);
    assert(panelFits, 'Album controls must fit a mobile editor');

    await page.goto(base + '/wp-admin/admin.php?page=hpads-device-exports&device=' + f.device, {waitUntil:'domcontentloaded'});
    await page.getByLabel('Include every album photo').check();
    const generated = page.getByRole('button', {name:'Generate updated export'});
    await generated.click();
    await page.getByRole('link', {name:'Download latest recommended export'}).waitFor();
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', {name:'Download latest recommended export'}).click()]);
    assert.match(file.suggestedFilename(), /^TV-\d+.*\.zip$/i);
    const archive = JSON.parse(execFileSync('python3',['-c',
        'import json, sys, zipfile; z = zipfile.ZipFile(sys.argv[1]); print(json.dumps({"entries": z.namelist(), "manifest": json.loads(z.read("adpoc-export.json"))} ))',
        await file.path()],{encoding:'utf8'}));
    assert.equal(archive.entries.filter(name=>/^TV-\d+\/\d+\.jpg$/.test(name)).length, 3);
    assert.equal(archive.manifest.filters.include_all_photos,true);
    console.log('Verified native album saves, photo sizing, immutable signed QR gallery, website rotation and full-photo USB ZIP.');
} catch (error) {
    console.error(error);
    await page?.screenshot({path:'/private/tmp/hivertise-072-wp/failure.png',fullPage:false}).catch(()=>{});
    process.exitCode=1;
} finally {
    await browser?.close();
    process.exit(process.exitCode??0);
}
