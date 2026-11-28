import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9462';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const page=await browser.newPage();await page.goto(base+'/wp-admin/');assert((await page.title()).includes('Dashboard'));
 await page.setContent(`<form id="hpads-usb-form"><select name="tv[1]"><option value="1">TV</option></select><select id="hpads-usb-fill"><option value="">Skip</option></select><input name="seconds" value="10"><button type="submit">Preview</button></form><button id="hpads-usb-download">Download</button><button id="hpads-usb-send">Send</button><div id="hpads-usb-status"></div><ul id="hpads-usb-summary"></ul>`);
 const assets=base+'/wp-content/plugins/hivertise/assets/';await page.addScriptTag({url:assets+'vendor/qrcodegen.js'});await page.addScriptTag({url:assets+'overlays.js'});
 await page.evaluate(base=>{
  const c=document.createElement('canvas');c.width=1920;c.height=1080;c.getContext('2d').fillRect(0,0,1920,1080);
  window.fixtureSlide={url:c.toDataURL(),orientation:'horizontal',qr_enabled:true,qr_url:'https://example.test/qr?grant=fixture',qr_layout:{size:15,x:70,y:50}};
  window.fixture={renders:0,send:[],failSend:false,version:0,ticket:0,delay:false};
  const encode=HTMLCanvasElement.prototype.toBlob;HTMLCanvasElement.prototype.toBlob=function(...args){fixture.renders++;return encode.apply(this,args);};
  const originalBitmap=window.createImageBitmap.bind(window);window.createImageBitmap=async(...args)=>{if(fixture.delay)await new Promise(resolve=>fixture.resume=resolve);return originalBitmap(...args);};
  const originalFetch=window.fetch.bind(window);window.fetch=async (url,options)=>{
   if(url!==base+'/usb-reuse-fixture')return originalFetch(url,options);
   if(options.body.get('action')==='hpads_usb_plan'){
    const slide={...fixtureSlide,qr_layout:{...fixtureSlide.qr_layout,x:70+fixture.version}};
    const entry={title:'Fixture',mix:[],slides:[slide,slide]};return Response.json({success:true,data:{ticket:'ticket-'+(++fixture.ticket),tvs:{'TV-01':entry,'TV-02':entry}}});
   }
   const bytes=await options.body.get('batch').arrayBuffer();fixture.send.push(Array.from(new Uint8Array(bytes)));
   return Response.json(fixture.failSend?{success:false,data:{message:'Retry test'}}:{success:true});
  };window.HPADSUSB={url:base+'/usb-reuse-fixture',nonce:'local-test'};
 },base);
 await page.addScriptTag({url:assets+'usb-export.js'});
 const preview=async()=>{await page.locator('[type=submit]').click();await page.waitForFunction(()=>document.querySelector('#hpads-usb-status').textContent.includes('Review'));};
 const send=async()=>{await page.locator('#hpads-usb-send').click();await page.waitForFunction(()=>!document.querySelector('[type=submit]').disabled);};
 const download=async()=>{const done=page.waitForEvent('download');await page.locator('#hpads-usb-download').click();return readFile(await(await done).path());};
 await preview();await send();assert.equal(await page.evaluate(()=>fixture.renders),1,'Identical visual items across TV folders render once');const first=await download();assert.deepEqual([...first],await page.evaluate(()=>fixture.send[0]));assert.equal(await page.evaluate(()=>fixture.renders),1);
 const again=await download();assert.deepEqual(first,again);await send();assert.equal(await page.evaluate(()=>fixture.renders),1);
 await page.evaluate(()=>fixture.failSend=true);await send();assert.match(await page.locator('#hpads-usb-status').innerText(),/Retry test/);await page.evaluate(()=>fixture.failSend=false);await send();assert.equal(await page.evaluate(()=>fixture.renders),1,'Transport retry reuses bytes');
 await preview();await send();assert.equal(await page.evaluate(()=>fixture.renders),1,'New authorization ticket alone does not re-render');
 await page.evaluate(()=>fixture.version++);await preview();const changed=await download();assert.equal(await page.evaluate(()=>fixture.renders),2);assert.notDeepEqual(changed,first,'Changed QR plan invalidates archive');
 await page.locator('[name=seconds]').fill('11');assert(await page.locator('#hpads-usb-download').isDisabled());await preview();await send();assert.equal(await page.evaluate(()=>fixture.renders),3,'Settings change releases cached batch');
 await page.locator('[name=seconds]').fill('12');await preview();const sentBefore=await page.evaluate(()=>fixture.send.length);await page.evaluate(()=>fixture.delay=true);await page.locator('#hpads-usb-send').click();await page.waitForFunction(()=>typeof fixture.resume==='function');await page.locator('[name=seconds]').fill('13');await page.evaluate(()=>{fixture.delay=false;fixture.resume();});await page.waitForFunction(()=>!document.querySelector('[type=submit]').disabled);assert.equal(await page.evaluate(()=>fixture.send.length),sentBefore,'Changed settings during rendering must not send an obsolete batch');assert(await page.locator('#hpads-usb-download').isDisabled());
 await page.evaluate(()=>fixtureSlide.qr_url='HIVE editor preview only');await preview();await send();assert.match(await page.locator('#hpads-usb-status').innerText(),/missing a valid destination URL/);assert.equal(await page.evaluate(()=>fixture.send.length),sentBefore,'Invalid QR text must never be sent');
 console.log('PASS WordPress/Chrome: one render across identical TVs; send/download/repeat/retry share byte-identical ZIP; fresh ticket reuses archive; changed plan/settings invalidate cache.');
}finally{await browser.close()}
