import fs from 'node:fs';import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.setContent('<form id="post"><div id="postdivrich">Classic editor</div><div id="divi" hidden>Divi backend</div><aside><p><input name="hwads[link_url]" value="https://old.test"></p></aside><div id="hwads-ad-editor"><div id="hwads-workspace-mount" data-single="placement" data-card="{}"></div><section class="hwads-landing-content">Additional ad text</section></div></form>');
 await page.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/single-workspace.js',import.meta.url),'utf8')});
 await page.fill('[name="hwads[link_url]"]','https://new.test');await page.evaluate(()=>document.querySelector('[name="hwads[link_url]"]').dispatchEvent(new Event('change',{bubbles:true})));
 assert.equal(await page.locator('[name="hwads[link_url]"]').inputValue(),'https://new.test');assert(await page.locator('[name="hwads[link_url]"]').isVisible());
 const code=fs.readFileSync(new URL('../plugin/hivertise/assets/workspace.js',import.meta.url),'utf8').split('// Shared preview region:')[1].split('// End shared preview region.')[0];
 await page.addScriptTag({content:`const mount=document.getElementById('hwads-workspace-mount'),workspace=document.createElement('div'),form=document.getElementById('post'),single='placement',timer=null,video=null;workspace.textContent='Ad slide controls';mount.append(workspace);function el(t,c,s){const n=document.createElement(t);if(c)n.className=c;if(s)n.textContent=s;return n}function button(t,fn){const b=el('button',null,t);b.type='button';b.onclick=fn;return b} // Shared preview region:${code}`});
 assert.equal(await page.getByRole('tab',{name:'Landing',exact:true}).count(),0);assert(await page.locator('.hwads-landing-content').isVisible());
 await page.evaluate(()=>{document.getElementById('postdivrich').hidden=true;document.getElementById('divi').hidden=false;});
 assert(await page.getByRole('region',{name:'Ad editor',exact:true}).isVisible());assert(await page.locator('[name="hwads[link_url]"]').isVisible());
 await page.evaluate(()=>{document.getElementById('postdivrich').hidden=false;document.getElementById('divi').hidden=true;});assert(await page.getByRole('region',{name:'Ad editor',exact:true}).isVisible());assert.deepEqual(errors,[]);
 console.log('PASS independent panel survives simulated editor switching; no Landing tab; sidebar URL stays visible and retains edits');
}finally{await browser.close();}
