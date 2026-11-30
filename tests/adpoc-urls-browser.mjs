import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9495';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{const page=await browser.newPage();await page.goto(base+'/wp-admin/');const response=await page.request.get(base+'/url-release-test.php');const f=await response.json();
for(const [name,url]of Object.entries(f.urls)){assert.ok(!/[?&#](?:hwads|hpads)[_-]|(?:page|post_type|type)=(?:hwads|hpads)/.test(url),name+': '+url);}
for(const name of ['dashboard','list']){const target=f.urls[name].replace('https://127.0.0.1','http://127.0.0.1');const r=await page.goto(target);assert.equal(r.status(),200);assert.ok(!(await page.locator('body').textContent()).includes('Sorry, you are not allowed'));}
const anon=await browser.newContext();await anon.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);
for(const namespace of ['adpoc','hpads']){const endpoint=base+'/?rest_route=/'+namespace+'/v1/usb-writers/'+f.writer;let r=await anon.request.get(endpoint+'/locations/'+f.location+'/devices',{headers:{Authorization:'Bearer '+'A'.repeat(43)}});assert.equal(r.status(),200);const rows=(await r.json()).devices;assert.ok(rows.some(x=>x.id===f.tv));assert.ok(!rows.some(x=>x.id===f.writer));r=await anon.request.post(endpoint+'/heartbeat',{headers:{Authorization:'Bearer '+'A'.repeat(43)},data:{version:'0.6.15'}});assert.equal(r.status(),200);r=await anon.request.get(endpoint+'/locations/999999/devices',{headers:{Authorization:'Bearer '+'A'.repeat(43)}});assert.equal(r.status(),403);}
const pub=await anon.newPage();await pub.goto(f.urls.embed);await pub.locator('#hwads-embed-data').waitFor({state:'attached'});const payload=JSON.parse(await pub.locator('#hwads-embed-data').textContent());assert.ok(payload.metrics.endpoint.includes('/adpoc/v1/'));assert.ok(payload.items.every(x=>!/[?&](?:hwads|hpads)_/.test(x.href+x.qr_url)));
const missingPreview=await anon.request.get(base+'/?hive_website_editor_preview='+f.location+'&_wpnonce=bad');assert.equal(missingPreview.status(),404);
const old=await anon.request.get(base+'/?hwads_embed=playlist&id='+f.playlist);assert.ok(!(await old.text()).includes('id="hwads-embed-data"'));
await anon.close();console.log('PASS generated adpoc URLs, native admin aliases, replacement public embed, no legacy public alias, private-preview denial and old/new authenticated Writer APIs');
}finally{await browser.close();}
