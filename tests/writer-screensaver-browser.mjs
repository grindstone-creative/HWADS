import assert from 'node:assert/strict';
import {fileURLToPath} from 'node:url';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const browser = await chromium.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true,
});
try {
    const page = await browser.newPage();
    await page.goto('http://127.0.0.1:9444/wp-admin/admin.php?page=hpads-usb-export');
    await page.getByRole('heading', {name:'Export for USB'}).waitFor({timeout:10000});
    await page.waitForFunction(() => document.querySelector('select[name="tv[1]"]').value !== '');
    const picked = slot => page.locator('select[name="tv[' + slot + ']"] option:checked');
    assert.match(await picked(1).textContent(), /Writer test TV A/);
    assert.match(await picked(2).textContent(), /Writer test TV B/);
    assert.equal(await picked(3).textContent(), 'Skip');
    await page.locator('select[name="tv[1]"]').selectOption('');
    assert.equal(await picked(1).textContent(), 'Skip');
    assert.match(await picked(2).textContent(), /Writer test TV B/);
    assert.equal(await page.getByRole('button', {name:'Send to USB writers'}).isDisabled(), true);
    await page.getByLabel('Fill TV slots').selectOption('');
    assert.equal(await picked(2).textContent(), 'Skip');
    await page.getByLabel('Fill TV slots').selectOption({label:'Writer test property / Writer test location'});
    assert.match(await picked(1).textContent(), /Writer test TV A/);
    assert.match(await picked(2).textContent(), /Writer test TV B/);
    console.log('PASS WordPress USB export prefills both TVs, supports Skip and resets preview on changes');

    const playback = await browser.newPage();
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/u6kAAAAASUVORK5CYII=', 'base64');
    let events = 0;
    await playback.route('http://127.0.0.1:9444/screensaver/**', async route => {
        const path = new URL(route.request().url()).pathname.slice('/screensaver/'.length);
        if (path === 'events') {
            events++;
        }
        if (path === 'status' || path === 'events' || path === 'wake') {
            return route.fulfill({json: {}});
        }
        if (path === 'playlist') {
            return route.fulfill({json: [
                {file:'first.png', url:'first.png', type:'image', duration:1, placement_id:1,
                 version_id:1, analytics_grant:'ignored', qr_enabled:true, qr_url:'https://example.test',
                 qr_layout:{size:15,x:80,y:60}, overlays:[]},
                {file:'second.png', url:'second.png', type:'image', duration:8, overlays:[]},
            ]});
        }
        if (path.endsWith('.png')) {
            return route.fulfill({contentType:'image/png', body:png});
        }
        return route.fulfill({path:fileURLToPath(new URL('../player/browser/' + (path || 'index.html'), import.meta.url))});
    });
    await playback.goto('http://127.0.0.1:9444/screensaver/?screensaver=1&blank=3');
    await playback.locator('[data-file="first.png"] .qr, [data-file="first.png"] svg').first().waitFor();
    await playback.locator('[data-file="second.png"]').waitFor();
    await playback.waitForFunction(() => document.body.lastElementChild.style.position === 'fixed');
    assert.equal(events, 0);
    const woke = playback.waitForRequest(request => request.url().endsWith('/wake'));
    await playback.keyboard.press('Escape');
    await woke;
    console.log('PASS shared player uses the saved order, renders QR, blanks and wakes without emitting analytics');
} finally {
    await browser.close();
}
