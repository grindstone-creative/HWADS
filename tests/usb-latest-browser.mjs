import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const browser = await chromium.launch({
    executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true,
});
try {
    const page = await (await browser.newContext()).newPage();
    const admin = 'http://127.0.0.1:9449/wp-admin/';
    await page.goto(admin + 'admin.php?page=hpads-usb-export');
    const exportLink = page.getByRole('link', {name:'Download latest saved batch', exact:true});
    await exportLink.waitFor();
    const href = await exportLink.getAttribute('href');
    const [download] = await Promise.all([page.waitForEvent('download'), exportLink.click()]);
    assert.equal(download.suggestedFilename(), 'hivertise-usb.zip');
    assert.deepEqual(await readFile(await download.path()), await readFile(process.argv[2]));
    const unauthenticated = await browser.newContext();
    const denied = await unauthenticated.request.get(href);
    assert.ok([400, 403].includes(denied.status()));
    await unauthenticated.close();
    const wrongNonce = new URL(href);
    wrongNonce.searchParams.set('_wpnonce', 'invalid');
    assert.equal((await page.request.get(wrongNonce.href)).status(), 403);
    await page.goto(admin + 'edit.php?post_type=hpads_device');
    for (const name of ['Writer test station','Writer test TV A']) {
        const row = page.getByRole('link', {name, exact:true});
        await row.waitFor();
        const edit = await row.getAttribute('href');
        const device = await page.context().newPage();
        await device.goto(edit);
        if (name === 'Writer test station') {
            assert.equal(await device.getByRole('link', {name:'Download latest saved batch', exact:true}).getAttribute('href'), href);
        } else {
            const tvLink = device.getByRole('link', {name:'Download this TV’s saved ZIP', exact:true});
            assert.equal(await device.getByRole('link', {name:'Download latest saved batch', exact:true}).count(), 0);
            const [tvDownload] = await Promise.all([device.waitForEvent('download'), tvLink.click()]);
            assert.equal(tvDownload.suggestedFilename(), 'TV-01.zip');
            await tvDownload.saveAs(process.argv[3]);
            const altered = new URL(await tvLink.getAttribute('href'));
            altered.searchParams.set('device', '0');
            assert.equal((await page.request.get(altered.href)).status(), 403);
        }
        await device.close();
    }
    console.log('PASS saved ZIP bytes, Writer and export full batch, TV-only link, invalid nonce, logged-out denial');
} finally {
    await browser.close();
}
