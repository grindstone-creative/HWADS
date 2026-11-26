import fs from 'node:fs';
import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const page=await browser.newPage();
 await page.setContent('<form id="post"><input name="post_title" value="Demo"><div id="postdivrich"><textarea name="content">Landing layout</textarea></div><div id="hwads-workspace-mount" data-single="placement"></div><a id="builder" data-hwads-builder-launch href="?et_fb=1">Divi Builder</a><input id="publish" type="submit" value="Save Changes"></form>');
 await page.evaluate(()=>{window.HWADSGuard={postType:'hpads_placement'};window.launches=0;window.saves=0;document.querySelector('#builder').addEventListener('click',e=>{e.preventDefault();window.launches++;});document.querySelector('#post').addEventListener('submit',e=>{e.preventDefault();window.saves++;});});
 await page.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/editor-guard.js',import.meta.url),'utf8')});
 await page.click('#builder');assert.equal(await page.evaluate(()=>window.launches),1);
 await page.fill('[name=post_title]','Changed');await page.click('#builder');assert.equal(await page.evaluate(()=>window.launches),1);assert(await page.locator('dialog').isVisible());
 await page.getByRole('button',{name:'Return to editor'}).click();assert.equal(await page.locator('[name=post_title]').inputValue(),'Changed');assert(await page.locator('#postdivrich').isVisible());
 await page.click('#builder');await page.getByRole('button',{name:'Save changes',exact:true}).click();assert.equal(await page.evaluate(()=>window.saves),1);
 assert(await page.locator('#postdivrich').isVisible());console.log('PASS clean builder navigation, dirty prompt, cancel preserves edits, native save submission, editor stays visible');
}finally{await browser.close();}
