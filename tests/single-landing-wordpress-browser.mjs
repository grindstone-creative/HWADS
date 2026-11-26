import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9430';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const context=await browser.newContext(),p=await context.newPage();await p.goto(base+'/wp-admin/');
 const fixture=async()=>await(await p.request.get(base+'/hivertise-local-fixture.php')).json();
 const before=(await fixture()).ads.find(a=>a.public_title.includes('House Promotion'));assert(before);
 const guest=await browser.newContext();await guest.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);
 const publicBefore=await(await guest.request.get(before.url)).text();
 await p.goto(base+`/wp-admin/post.php?post=${before.pid}&action=edit`);
 const body=await p.locator('#content').inputValue();assert(body.includes(before.text));assert(!body.includes('[hwads_ad_content]'));
 assert.equal(await p.locator('#hwads_landing_text,.hwads-landing-content').count(),0);
 assert.equal(await p.locator('.wp-editor-area').count(),1);
 assert(await p.locator('#hwads-ad-editor').isVisible());
 assert(await p.locator('#hwads-ad-editor').evaluate(el=>!el.closest('#postdivrich')));
 assert.equal(await p.locator('#submitdiv input[name="hwads[show_page_title]"]').count(),1);
 const afterOpen=(await fixture()).ads.find(a=>a.id===before.id);assert.equal(afterOpen.revision,before.revision);assert.equal(afterOpen.content_revision,before.content_revision);
 console.log('PASS one native landing editor, legacy text preserved, separate Ad Editor and sidebar display switches; opening does not change approval revision');
 const marker='Single landing editor '+Date.now();
 await p.evaluate(text=>{const e=window.tinymce?.get('content');if(e){e.setContent('<p>'+text+'</p>');e.setDirty(true);}else document.getElementById('content').value='<p>'+text+'</p>';},marker);
 const toggle=p.locator('#submitdiv input[name="hwads[show_page_title]"]');await toggle.uncheck();
 await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.locator('#publish').click()]);assert(!p.url().includes('hwads_editor_error'));
 const saved=(await fixture()).ads.find(a=>a.id===before.id);assert(saved.body.includes(marker));assert.equal(saved.text,'');assert.equal(saved.revision,before.revision+1);assert(!await toggle.isChecked());
 await p.reload();assert((await p.locator('#content').inputValue()).includes(marker));assert(!(await p.locator('#content').inputValue()).includes(before.text));
 assert.equal(await guest.request.get(before.url).then(r=>r.status()),200);const publicAfter=await(await guest.request.get(before.url)).text();assert(publicAfter.includes(before.text));assert(!publicAfter.includes(marker));
 console.log('PASS native save persists one content source and display options, without restoring retired text or publishing the draft');
 // Divi hides the Classic editor when its backend is active. Our Ad Editor must stay visible.
 await p.addStyleTag({content:'#postdivrich{display:none!important}'});assert(await p.locator('#hwads-ad-editor').isVisible());
 console.log('PASS Ad Editor remains visible when Classic content area is hidden (Divi backend layout contract)');
 await p.screenshot({path:'/private/tmp/hivertise-wp-runtime/single-landing-editor.png',fullPage:true});
}finally{await browser.close();}
