import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9449';
const b=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const p=await b.newPage();await p.goto(base+'/wp-admin/admin.php?page=hpads-users&edit=0');
 const password=p.locator('[name=user_pass]');await password.waitFor();assert.equal(await password.getAttribute('minlength'),null);assert(!(await p.locator('body').innerText()).includes('minimum 12 characters'));
 await p.locator('[name=display_name]').fill('Browser Password Check');await p.locator('[name=user_login]').fill('browser-password-check');await p.locator('[name=user_email]').fill('browser-password@example.test');await password.fill('short7!');await p.locator('[name=hpads_role]').selectOption('hpads_producer');
 await Promise.all([p.waitForURL(url=>url.searchParams.get('page')==='hpads-users'&&!url.searchParams.has('edit')),p.getByRole('button',{name:'Save User',exact:true}).click()]);
 assert((await p.locator('body').innerText()).includes('Browser Password Check'));
 console.log('PASS local WordPress browser: no custom minimum in form; seven-character password creates account through authenticated Save User');
} finally {await b.close()}
