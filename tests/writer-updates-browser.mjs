import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const browser = await chromium.launch({
    executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true,
});
try {
    const page = await browser.newPage();
    const admin = 'http://127.0.0.1:9447/wp-admin/';
    await page.goto(admin + 'edit.php?post_type=hpads_device');
    const native = page.getByRole('link', {name:'Writer test station', exact:true});
    await native.waitFor();
    const edit = await native.getAttribute('href');
    await page.goto(admin + 'admin.php?page=hpads-updates');
    const row = page.getByRole('row').filter({has:page.getByRole('link', {name:'Writer test station', exact:true})});
    await row.waitFor();
    assert.match(await row.innerText(), /USB Writer/);
    assert.equal(await row.getByRole('link').getAttribute('href'), edit);
    assert.equal(await row.getByRole('checkbox').count(), 0);
    assert.equal(await row.getByText('Install updates on the Writer station').count(), 1);
    assert.equal(await page.getByRole('checkbox', {name:'Select Writer test TV A'}).count(), 1);
    console.log('PASS Writer appears in both Hivertise device lists with the same native edit link');
} finally {
    await browser.close();
}
