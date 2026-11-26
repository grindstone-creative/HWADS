import fs from 'node:fs';
import assert from 'node:assert/strict';
const {chromium}=await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const page=await browser.newPage();
 await page.route('https://hwads.test/**',r=>r.fulfill({contentType:'text/html',body:'<a id="embed" href="/?hwads_embed_click=1&click_grant=signed">Ad</a><a id="button" href="/?hwads_visit=landing_link&grant=signed">Website</a><a id="content" href="/?hwads_landing_click=content_abc&link_grant=signed-content">Tickets</a><a id="ordinary" href="/plain">Plain</a><a id="external" href="https://external.test/?hwads_embed_click=1">External</a>'}));
 await page.goto('https://hwads.test/');
 await page.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/action-links.js',import.meta.url),'utf8')});
 await page.evaluate(()=>document.addEventListener('click',e=>e.preventDefault()));
 const first=await page.evaluate(()=>{document.querySelector('#embed').click();return document.querySelector('#embed').href;});
 const id=new URL(first).searchParams.get('hwads_event_id');assert.match(id,/^[a-f0-9-]{36}$/);assert.equal(new URL(first).searchParams.get('click_grant'),'signed');
 await page.click('#embed');assert.notEqual(new URL(await page.locator('#embed').getAttribute('href')).searchParams.get('hwads_event_id'),id);
 await page.click('#button');assert(new URL(await page.locator('#button').getAttribute('href')).searchParams.has('hwads_event_id'));
 await page.click('#content');const contentURL=new URL(await page.locator('#content').getAttribute('href'));assert(contentURL.searchParams.has('hwads_event_id'));assert.equal(contentURL.searchParams.get('link_grant'),'signed-content');
 const beforeMenu=contentURL.searchParams.get('hwads_event_id');await page.locator('#content').dispatchEvent('contextmenu');assert.notEqual(new URL(await page.locator('#content').getAttribute('href')).searchParams.get('hwads_event_id'),beforeMenu);
 await page.click('#ordinary');assert.equal(await page.locator('#ordinary').getAttribute('href'),'/plain');
 await page.click('#external');assert.equal(await page.locator('#external').getAttribute('href'),'https://external.test/?hwads_embed_click=1');
 console.log('PASS fresh action IDs, signature preservation, configured button, ordinary/external links untouched');
} finally {await browser.close();}
