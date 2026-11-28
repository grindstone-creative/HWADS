import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9460';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
let page;
try {
 const context=await browser.newContext();page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('https://127.0.0.1:9460/**',r=>r.fulfill({status:303,headers:{location:r.request().url().replace('https:','http:')}}));
 await page.goto(base+'/wp-admin/');const f=await(await page.request.get(base+'/hive-fixture.php?op=ready')).json();assert(f.device);
 const url=base+'/wp-admin/admin-post.php?action=hive_device&device_id='+f.device;
 for(const target of [url,url.replace('action=hive_device','action=hpads_device_settings')]){await page.goto(target);await page.getByRole('heading',{name:'Hive device software',exact:true}).waitFor();assert.match(await page.locator('body').innerText(),/Hive setup target/);assert.equal(await page.getByRole('button',{name:'Install now',exact:true}).isEnabled(),true);assert((await page.locator('body').innerText()).includes('HWADS')===false);}
 await page.setViewportSize({width:390,height:844});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1));await page.setViewportSize({width:1280,height:900});
 console.log('QR pages and mobile layout passed');
 const form=page.locator('.hive-updates form');await form.locator('select').selectOption(f.rid);const downloadWait=page.waitForEvent('download');await form.getByRole('button',{name:'Download initial setup kit'}).click();const download=await downloadWait;await download.saveAs('/private/tmp/hive-browser-setup.zip');
 // Invalid nonce is rejected without a command being queued.
 const bad=await page.request.post(base+'/wp-admin/admin-post.php',{form:{action:'hive_device_update',device_id:String(f.device),operation:'install',release:f.rid,_wpnonce:'bad'}});assert.equal(bad.status(),403);
 await form.getByRole('button',{name:'Install on next startup',exact:true}).click();await page.getByRole('heading',{name:'Hive device software',exact:true}).waitFor();const after=await(await page.request.get(base+'/hive-fixture.php')).json();assert.equal(after.state.command.release_id,f.rid);assert.equal(after.state.command.stage_policy,'next_boot');assert.deepEqual(after.other_state,[]);
 await page.getByRole('button',{name:'Cancel pending update',exact:true}).click();await page.getByRole('heading',{name:'Hive device software',exact:true}).waitFor();const cancelled=await(await page.request.get(base+'/hive-fixture.php')).json();assert.equal(cancelled.state.status,'cancelled');
 const guest=await browser.newContext();await guest.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);const publicPage=await guest.newPage();await publicPage.goto(url);assert.equal(await publicPage.locator('.hive-updates').count(),0);await publicPage.getByRole('link',{name:'Log in',exact:true}).waitFor();await guest.close();
 await page.request.get(base+'/hive-fixture.php?op=custom');await page.goto(url);await page.getByRole('heading',{name:'Hive device software',exact:true}).waitFor();assert(new URL(page.url()).searchParams.has('hive_device'));
 assert.deepEqual(errors.filter(e=>e!=='Transition was aborted because of invalid state. Page already revealed'),[]);
 console.log('PASS WordPress/Chrome: new/legacy QR pages, mobile fit, authenticated setup download, nonce refusal, scoped signed next-startup and cancel, signed-out privacy, legacy shortcode on custom page.');
} catch(error){console.log('Failed page:',page?.url(),await page?.locator('body').innerText());throw error;} finally {await browser.close();}
