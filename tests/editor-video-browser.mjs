import fs from 'node:fs';import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const root=new URL('../',import.meta.url).pathname;
const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
try{
 const page=await browser.newPage({viewport:{width:1300,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('https://fixture.test/**',route=>{
  if(new URL(route.request().url()).pathname==='/video.webm')return route.fulfill({contentType:'video/webm',body:fs.readFileSync(root+'tests/fixtures/thumbnail.webm')});
  return route.fulfill({contentType:'text/html',body:'<html><body><form id="post"><div id="titlediv"></div><div id="hwads-workspace-mount" data-single="placement"></div><div id="poststuff"><div id="hpads-playlist"></div></div><input name="hwads[attachment_id]" value="66"><button id="publish" type="submit">Save Changes</button></form></body></html>'});
 });
 await page.goto('https://fixture.test/');
 await page.evaluate(()=>{
  window.HPADSAdmin={timezone:'America/Chicago'};window.jQuery=()=>({sortable(){}});
  const editor=document.getElementById('hpads-playlist'),d={id:1,title:'Large video reference',preview:'https://fixture.test/video.webm',video:true,width:1920,height:1080,original_active:true};editor.dataset.bound=JSON.stringify({1:d});
  const row=document.createElement('div');row.className='hpads-item';row.dataset.visuals='[]';row.dataset.qrLayout='{}';row.innerHTML='<select class="creative"><option value="1">Video</option></select><input class="placement-title" value="Video"><input class="duration" value="10"><input type="checkbox" class="active" checked><input class="link-url"><input class="start"><input class="end"><select class="transition-in"><option value="none">None</option></select><select class="transition-out"><option value="none">None</option></select><input type="checkbox" class="qr-enabled"><div class="hpads-card-preview"></div>';editor.append(row);
 });
 for(const name of ['workspace.css','overlays.css'])await page.addStyleTag({path:root+'plugin/hivertise/assets/'+name});
 for(const name of ['vendor/qrcodegen.js','overlays.js','workspace.js'])await page.addScriptTag({path:root+'plugin/hivertise/assets/'+name});
 await page.waitForFunction(()=>{const v=document.querySelector('.hwads-frame video');return v?.readyState>=2&&getComputedStyle(v.parentElement).visibility==='visible';});
 const video=page.locator('.hwads-frame video');assert(await video.evaluate(v=>v.paused));assert.equal(await video.getAttribute('preload'),'metadata');console.log('PASS single video preview paused by default with metadata preload');
 await video.evaluate(v=>v.play());assert(!(await video.evaluate(v=>v.paused)));
 await page.evaluate(()=>document.getElementById('post').addEventListener('submit',e=>e.preventDefault()));await page.locator('#publish').click();
 assert(await video.evaluate(v=>v.paused&&!v.hasAttribute('src')));assert.equal(await page.locator('[name="hwads[attachment_id]"]').inputValue(),'66');
 await page.evaluate(()=>document.dispatchEvent(new Event('hwads:workspace-refresh')));await page.waitForTimeout(200);assert.equal(await page.locator('video[src]').count(),0);
 assert.deepEqual(errors,[]);console.log('PASS save releases video sources, preserves Media Library reference and prevents preview restart');
}finally{await browser.close();}
