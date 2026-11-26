import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';
const base=process.env.HWADS_TEST_URL||'http://127.0.0.1:9502',browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
try{
 const page=await browser.newPage();await page.goto(base+'/wp-admin/');const f=await(await page.request.get(base+'/wp-content/location-preview.json')).json();const url=new URL(f.dashboard);await page.goto(base+url.pathname+url.search);
 const box=page.locator('.hwads-playlist-compilation'),frame=box.locator('iframe');await frame.waitFor();assert(await box.evaluate(e=>e.previousElementSibling.classList.contains('hwads-dashboard-filters')&&e.nextElementSibling.tagName==='NAV'));
 await page.frameLocator('.hwads-playlist-compilation iframe').locator('#hwads-display img').waitFor();console.log('PASS combined location player paints published media below selector');
 const select=box.locator('select');const options=await select.locator('option').evaluateAll(os=>os.map(o=>o.value));const portrait=options.find(x=>x.includes('orientation=vertical'));await select.selectOption(portrait);assert.equal(await frame.evaluate(e=>e.style.aspectRatio),'9 / 16');
 const device=options.find(x=>x.includes('device_id='+f.device));assert(device);await select.selectOption(device);await page.frameLocator('.hwads-playlist-compilation iframe').locator('#hwads-display img').waitFor();console.log('PASS portrait selector and actual box assignments');
 const json=await page.request.get(base+'/?hwads_embed=location&id='+f.location+'&format=json');assert.equal(json.status(),200);const payload=await json.json();assert(payload.private_preview&&payload.mixed);assert((json.headers()['cache-control']||'').includes('private'));
 const guest=await browser.newContext();await guest.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);const denied=await guest.request.get(base+'/?hwads_embed=location&id='+f.location+'&format=json');assert.equal(denied.status(),404);await guest.close();console.log('PASS private JSON refresh and anonymous denial');
}finally{await browser.close();}
