import fs from 'node:fs';import assert from 'node:assert/strict';
const {chromium}=await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const page=await browser.newPage();await page.setContent('<form id="post"><input type="hidden" name="hwads_revision" value="5"><input type="hidden" name="hwads_content_revision" value="8"><input type="hidden" name="revision" value="5"><textarea name="hwads[landing_text]" id="hwads_landing_text">old textarea value</textarea></form>');
 await page.evaluate(()=>{window.HWADSGuard={recovery:{fields:{hwads_revision:'4',hwads_content_revision:'7',revision:'4'}}};window.tinymce={on:()=>{},get:()=>({isHidden:()=>false,save:()=>{document.getElementById('hwads_landing_text').value='<p>New visible text and link</p>';}})};});
 await page.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/editor-guard.js',import.meta.url),'utf8')});
 const data=await page.evaluate(()=>new FormData(document.getElementById('post')).get('hwads[landing_text]'));
 assert.equal(data,'<p>New visible text and link</p>');
 assert.equal(await page.locator('[name="hwads_revision"]').inputValue(),'5');
 assert.equal(await page.locator('[name="hwads_content_revision"]').inputValue(),'8');
 assert.equal(await page.locator('[name="revision"]').inputValue(),'5');
 await page.evaluate(()=>{window.tinymce.get=()=>({isHidden:()=>true,save:()=>{throw new Error('Visual editor must not replace source mode');}});document.querySelector('textarea').value='Source mode edit';});
 assert.equal(await page.evaluate(()=>new FormData(document.querySelector('form')).get('hwads[landing_text]')),'Source mode edit');
 console.log('PASS visible auxiliary editor saved into submission; source mode retained');
}finally{await browser.close();}
