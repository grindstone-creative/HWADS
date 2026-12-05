import { chromium } from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
import http from 'node:http';
import assert from 'node:assert/strict';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9490';
const request=(url)=>fetch(url,{headers:{Cookie:'playground_auto_login_already_happened=1'}});
const fixture=await (await request(base+'/frame-test.php')).json();
const url=base+'/?adpoc_embed=playlist&id='+fixture.playlist;
const response=await request(url);assert.equal(response.status,200);assert.equal(response.headers.get('x-frame-options'),'SAMEORIGIN');assert.equal(response.headers.get('content-security-policy'),'frame-ancestors *');
const server=http.createServer((q,r)=>{r.end('<iframe src="'+url+'"></iframe>');});
await new Promise(r=>server.listen(0,'127.0.0.1',r));
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {const page=await browser.newPage();await page.goto('http://127.0.0.1:'+server.address().port);await page.frameLocator('iframe').locator('#hwads-embed-data').waitFor({state:'attached'});assert.ok(await page.frameLocator('iframe').locator('#hwads-display img').count());
const denied=await request(base+'/?adpoc_embed=location&id='+fixture.location);assert.equal(denied.status,404);assert.notEqual(denied.headers.get('content-security-policy'),'frame-ancestors *');
console.log('PASS actual WordPress cross-origin iframe loads despite host SAMEORIGIN; anonymous private preview remains denied');
} finally {await browser.close();server.close();}
