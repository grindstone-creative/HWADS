import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9498';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const context=await browser.newContext();const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(base+'/wp-admin/');const f=await(await page.request.get(base+'/device-delivery-fixture.php')).json();
 await page.goto(f.url);await page.waitForFunction(()=>document.querySelector('#hive-delivery-status')?.textContent.includes('Saved exports'));
 if(await page.locator('#hive-generate').isEnabled()){await page.locator('#hive-generate').click();await page.waitForFunction(()=>document.querySelector('#hive-delivery-status').textContent.includes('Saved exports'),{},{timeout:120000});}
 console.log(await page.locator('#hive-export-history').innerText());
 assert.equal(await page.locator('#hive-generate').isDisabled(),true);
 const link=page.getByRole('link',{name:'Download latest recommended export'});await link.waitFor();
 const [download]=await Promise.all([page.waitForEvent('download'),link.click()]);assert.match(download.suggestedFilename(),/^TV-\d{2}-[a-f0-9]+\.zip$/);
 const url=await link.getAttribute('href');const before=await page.request.get(url);assert.equal(before.status(),200);assert.equal((await before.body()).subarray(0,2).toString(),'PK');
 await page.reload();await page.waitForFunction(()=>document.querySelector('#hive-generate')?.disabled&&document.querySelector('#hive-export-history a'));
 const anon=await browser.newContext();await anon.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);
 assert.ok([400,403].includes((await anon.request.get(url)).status()));
 const endpoint=base+'/?rest_route=/adpoc/v1/usb-writers/'+f.writer+'/locations/'+f.location+'/delivery';
 const headers={Authorization:'Bearer '+'A'.repeat(43)};
 let r=await anon.request.post(endpoint,{headers,data:{operation:'catalog',device:f.device}});assert.equal(r.status(),200);const catalog=await r.json();assert.equal(catalog.needs_generation,false);assert.ok(catalog.history.length>=1);assert.ok(!catalog.history[0].file);assert.ok(catalog.history[0].published_playlists.length>0);assert.ok(catalog.history[0].placement_ids.length>0);
 r=await anon.request.post(endpoint,{headers,data:{operation:'download',device:f.device,export:catalog.history[0].id}});assert.equal(r.status(),200);assert.deepEqual(await r.body(),await before.body());
 r=await anon.request.post(endpoint,{headers,data:{operation:'plan',device:999999}});assert.equal(r.status(),400);
 r=await anon.request.post(endpoint,{headers,data:{operation:'chunk',device:f.device,ticket:'forged',offset:0,data:'eA=='}});assert.equal(r.status(),400);
 const devices=await page.context().newPage();
 await devices.goto(base+'/wp-admin/edit.php?post_type=hpads_device',{waitUntil:'domcontentloaded'});
 await devices.getByRole('columnheader',{name:'Latest playlist ID'}).first().waitFor();
 assert.match(catalog.content_version,/^[a-f0-9]{12,}$/);
 const deviceRow=devices.getByRole('row').filter({has:devices.locator('[data-colname="Latest playlist ID"]').getByText(catalog.content_version.slice(0,12),{exact:true})}).first();
 await deviceRow.waitFor();
 const shownPlaylistId=await deviceRow.locator('[data-colname="Latest playlist ID"]').innerText();
 assert.equal(shownPlaylistId.split('\n')[0],catalog.content_version.slice(0,12),'Devices list does not show the Writer playlist ID as its primary value.');
 await devices.close();
 await page.screenshot({path:'/private/tmp/device-delivery-desktop.png',fullPage:true});await page.setViewportSize({width:390,height:844});assert.ok(await page.locator('#hive-generate').isVisible());
 assert.deepEqual(errors,[]);await anon.close();console.log('PASS device tab, generate-save-download, unchanged reuse, Writer retrieval byte parity, matching Devices list ID, scoped authorization, forged ticket rejection, mobile controls');
}finally{await browser.close();}
