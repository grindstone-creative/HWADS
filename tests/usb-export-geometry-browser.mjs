import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9453';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const page=await browser.newPage({timezoneId:'America/Chicago'});
 await page.goto(base+'/wp-admin/');
 assert((await page.title()).includes('Dashboard'));
 // Exercise the installed exporter with a controlled plan, using its real download path.
 await page.setContent(`<form id="hpads-usb-form"><select name="tv[1]"><option value="1">TV</option></select><select id="hpads-usb-fill"><option value="">Skip</option></select><input name="seconds" value="10"><button type="submit">Preview</button></form><button id="hpads-usb-download">Download</button><button id="hpads-usb-send">Send</button><div id="hpads-usb-status"></div><ul id="hpads-usb-summary"></ul>`);
 const asset=base+'/wp-content/plugins/hivertise/assets/';
 await page.addScriptTag({url:asset+'vendor/qrcodegen.js'});await page.addScriptTag({url:asset+'overlays.js'});await page.addStyleTag({url:asset+'overlays.css'});
 const cases=[{size:10,x:28.65,y:53.5},{size:18,x:79.5,y:42.5},{size:12.5,x:81,y:70},{size:25,x:70,y:93,vertical:true}];
 const slides=await page.evaluate(cases=>{const c=document.createElement('canvas');c.width=1920;c.height=1080;const ctx=c.getContext('2d');ctx.fillStyle='#245678';ctx.fillRect(0,0,c.width,c.height);return cases.map(q=>({url:c.toDataURL(),orientation:q.vertical?'vertical':'horizontal',qr_enabled:true,qr_url:'https://example.test/visit?context='+('abcdef0123456789'.repeat(30)),qr_layout:q}));},cases);
 await page.route('**/usb-test-plan',r=>r.fulfill({json:{success:true,data:{tvs:{'TV-01':{title:'Geometry',mix:[],slides}}}}}));
 await page.evaluate(base=>window.HPADSUSB={url:base+'/usb-test-plan',nonce:'local-test'},base);
 await page.addScriptTag({url:asset+'usb-export.js'});
 await page.locator('[type=submit]').click();await page.waitForFunction(()=>document.querySelector('#hpads-usb-status').textContent.includes('Review'));
 const waiting=page.waitForEvent('download');await page.locator('#hpads-usb-download').click();const download=await waiting;const zip=await readFile(await download.path());
 let offset=0,index=0;const before=new Date(new Date().toLocaleString('en-US',{timeZone:'America/Chicago'}));
 while(zip.readUInt32LE(offset)===0x04034b50){
  const time=zip.readUInt16LE(offset+10),date=zip.readUInt16LE(offset+12);assert.equal((date>>9)+1980,before.getFullYear());assert.equal((date>>5)&15,before.getMonth()+1);assert.equal(date&31,before.getDate());const stamped=new Date((date>>9)+1980,((date>>5)&15)-1,date&31,time>>11,(time>>5)&63,(time&31)*2);assert(Math.abs(before-stamped)<60000,'Export time must be current');
  const length=zip.readUInt32LE(offset+18),nameLength=zip.readUInt16LE(offset+26),extra=zip.readUInt16LE(offset+28);const start=offset+30+nameLength+extra;
  const bytes=zip.subarray(start,start+length);const item=slides[index++];
  const result=await page.evaluate(async({bytes,item})=>{
   const b=await createImageBitmap(new Blob([Uint8Array.from(bytes)],{type:'image/jpeg'}));const c=document.createElement('canvas');c.width=b.width;c.height=b.height;const ctx=c.getContext('2d');ctx.drawImage(b,0,0);const d=ctx.getImageData(0,0,c.width,c.height).data;
   let left=c.width,top=c.height,right=0,bottom=0;
   for(let y=0;y<c.height;y++)for(let x=0;x<c.width;x++){const i=(y*c.width+x)*4;if(d[i]>240&&d[i+1]>240&&d[i+2]>240){left=Math.min(left,x);right=Math.max(right,x);top=Math.min(top,y);bottom=Math.max(bottom,y);}}
   const qr=HPADSQRCode.QrCode.encodeText(item.qr_url,HPADSQRCode.QrCode.Ecc.QUARTILE),n=qr.size+8,size=c.width*item.qr_layout.size/100,x=c.width*item.qr_layout.x/100,y=Math.min(c.height-size,c.height*item.qr_layout.y/100);let incorrect=0;for(let j=0;j<qr.size;j++)for(let i=0;i<qr.size;i++){const px=Math.floor(x+(i+4.5)*size/n),py=Math.floor(y+(j+4.5)*size/n),v=d[(py*c.width+px)*4];if((v<128)!==qr.getModule(i,j))incorrect++;}if(incorrect)throw Error('QR module centers changed: '+incorrect);
   const host=document.createElement('div');host.style.cssText=`position:relative;width:${c.width}px;height:${c.height}px`;document.body.append(host);HWADSOverlays.render(host,item);await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));const h=host.getBoundingClientRect(),q=host.querySelector('.hwads-qr').getBoundingClientRect();host.remove();return {actual:[left,top,right+1-left,bottom+1-top],expected:[q.x-h.x,q.y-h.y,q.width,q.height]};
  },{bytes:[...bytes],item});
  result.actual.forEach((v,i)=>assert(Math.abs(v-result.expected[i])<=2,JSON.stringify(result)));
  offset=start+length;
  // Central headers must preserve exactly the local entry's timestamp.
  item.timestamp=[time,date];
 }
 assert.equal(index,cases.length);index=0;
 while(zip.readUInt32LE(offset)===0x02014b50){assert.deepEqual([zip.readUInt16LE(offset+12),zip.readUInt16LE(offset+14)],slides[index++].timestamp);offset+=46+zip.readUInt16LE(offset+28)+zip.readUInt16LE(offset+30)+zip.readUInt16LE(offset+32);}
 assert.equal(index,cases.length);console.log('PASS installed WordPress/Chrome exporter: dense QR bounds match editor within 2 pixels for landscape, portrait and bottom edge; local/central ZIP dates agree with export date.');
} finally {await browser.close();}
