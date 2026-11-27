import fs from 'node:fs';
import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9447';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const page=await browser.newPage({viewport:{width:1500,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(base+'/wp-admin/');const state=await(await page.request.get(base+'/test-font.php')).json(),id=state.fixture.id;
 await page.goto(base+'/wp-admin/post.php?post='+state.pid+'&action=edit');
 await page.getByRole('tab',{name:'Elements',exact:true}).click();
 // Select the existing overlay using its preview target.
 await page.getByRole('button',{name:'Select overlay 1',exact:true}).click();
 const font=page.getByLabel('Font',{exact:true});await font.waitFor();assert.equal(await font.inputValue(),id);assert.match(await font.locator('option:checked').textContent(),/Fixture Library Font/);await font.selectOption('serif');await page.getByLabel('Font',{exact:true}).selectOption(id);
 await page.evaluate(async()=>{await HWADSOverlays.ready(document.querySelector('.hwads-frame'))});
 const result=await page.evaluate(async()=>{
  const host=document.querySelector('.hwads-frame'),text=host.querySelector('.hwads-text');
  const family=getComputedStyle(text).fontFamily;const loaded=document.fonts.check('20px '+family);
  const original=await HWADSFeaturedImage.capture();const asset=text.dataset.font;
  text.style.fontFamily='sans-serif';delete text.dataset.font;const fallback=await HWADSFeaturedImage.capture();text.dataset.font=asset;text.style.fontFamily=family;
  return {family,loaded,different:original!==fallback,original};
 });assert.match(result.family,/HivertiseFont/);assert(result.loaded);assert(result.different,'Featured image must use embedded font, not fallback');
 await Promise.all([page.waitForURL(/message=/,{timeout:45000}),page.getByRole('button',{name:'Save Changes',exact:true}).click()]);await page.waitForLoadState('load');
 const saved=await(await page.request.get(base+'/test-font.php')).json();assert.equal(saved.ad.data.overlays[0].font,id);
 await page.goto(base+'/wp-admin/post.php?post='+state.pid+'&action=edit');await page.getByRole('tab',{name:'Elements',exact:true}).click();await page.getByRole('button',{name:'Select overlay 1',exact:true}).click();assert.equal(await page.getByLabel('Font',{exact:true}).inputValue(),id);
 // Exercise the production USB compositor with a real immutable font payload.
 const usb=await browser.newPage();await usb.goto(base+'/wp-admin/');await usb.setContent('<form id="hpads-usb-form"><button type="submit">Preview</button></form><button id="hpads-usb-download"></button><button id="hpads-usb-send"></button><div id="hpads-usb-status"></div><ul id="hpads-usb-summary"></ul>');
 await usb.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/overlays.js',import.meta.url),'utf8')});
 await usb.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/usb-export.js',import.meta.url),'utf8').replace(/\}\)\(\);\s*$/,'window.__usbRender=render;})();')});
 await usb.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/featured-render.js',import.meta.url),'utf8')});
 const usbResult=await usb.evaluate(async({item,preview})=>{item={...item,orientation:'horizontal',url:preview};const quick=await HivertiseFeaturedRender.capture({...item,preview});const quickFallback=await HivertiseFeaturedRender.capture({...item,preview,overlays:item.overlays.map(o=>({...o,font:'sans-serif',font_asset:null}))});if(quick===quickFallback)throw Error('Quick featured output lost font');const first=await __usbRender(item);const fallback=await __usbRender({...item,overlays:item.overlays.map(o=>({...o,font:'sans-serif',font_asset:null}))});return {first,fallback}}, {item:state.fixture.snapshot,preview:state.ad.data.attachment_id?await page.locator('.hwads-frame>img').getAttribute('src'):''});
 assert.notDeepEqual(usbResult.first,usbResult.fallback,'USB raster must retain chosen font');
 assert.deepEqual(errors,[]);console.log('PASS WordPress Font Library dropdown, native save/reopen, font load, native/Quick featured-image font pixels and USB raster output');
} finally {await browser.close()}
