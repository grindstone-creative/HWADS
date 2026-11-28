import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const url=process.env.HIVE_SETUP_TEST_URL;assert(url);
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {const page=await browser.newPage();await page.goto(url);await page.getByRole('heading',{name:'Set up your Hive device'}).waitFor();
 const bad=await page.request.post(url,{headers:{Origin:'https://untrusted.test'},form:{key:'h'.repeat(43)}});assert.equal(bad.status(),403);
 const unknown=await page.request.get(new URL('/wrong',url).href);assert.equal(unknown.status(),404);
 await page.getByLabel('Device key').fill('h'.repeat(43));await page.getByRole('button',{name:'Install on this Hive device'}).click();await page.getByRole('status').filter({hasText:'setup is complete'}).waitFor();assert.equal(await page.getByLabel('Device key').inputValue(),'');assert(await page.getByRole('button').isDisabled());console.log('PASS local setup Chrome: credential form, refused foreign origin, secret route, completion and cleared key. Installer is simulated; no physical software was installed.');
}finally{await browser.close()}
