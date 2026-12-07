import fs from 'node:fs';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const page=await browser.newPage({viewport:{width:1150,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 const html=execFileSync('/private/tmp/hwads-php-test/php-8.4.27/sapi/cli/php',[new URL('slot-editor-markup.php',import.meta.url).pathname],{encoding:'utf8'});
 await page.setContent(html);await page.addStyleTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/slot-editor.css',import.meta.url),'utf8')});
 const media={title:'Approved ad',mime:'image/png',url:'data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="640" height="360"><rect width="640" height="360" fill="#234"/></svg>'),width:640,height:360};
 const empty=(number)=>({number,reservation:number,manage:true,item:null,ad_id:0,token:'r'+number,pending:''});
 const payload={slots:[{...empty(1),item:media,ad_id:50},empty(2),empty(3),empty(4)],revision:7,reorder:true};const requests=[];
 await page.route('https://hivertise.test/**',async route=>{
  const args=new URLSearchParams(route.request().postData());requests.push(args);let data=payload;
  if(args.get('operation')==='choices')data=[{id:52,title:'Approved alpha',revision:4,record_revision:8,status:'approved'},{id:53,title:'Approved beta',revision:2,record_revision:5,status:'approved'}];
  if(args.get('operation')==='bulk_add'){
   assert.equal(args.get('token'),'7');const ads=JSON.parse(args.get('ads'));assert.deepEqual(ads.map(a=>a.id),[52,53]);
   for(const ad of ads){const target=payload.slots.find(s=>!s.item);target.item={...media,title:ad.id===52?'Approved alpha':'Approved beta'};target.ad_id=ad.id;}
   payload.revision++;data=payload;
  }
  await route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data})});
 });
 await page.evaluate(()=>{window.HivertiseSlots={ajax:'https://hivertise.test/admin-ajax.php',nonce:'test',playlist:40,managed:true,action:'hivertise_playlist_manager'};});
 await page.addScriptTag({content:fs.readFileSync(new URL('../plugin/hivertise/assets/slot-editor.js',import.meta.url),'utf8')});
 await page.waitForFunction(()=>document.querySelectorAll('.hivertise-slot-thumb').length===4);
 await page.locator('[data-choose]').click();await page.locator('[data-bulk]').waitFor({state:'visible'});
 await page.getByRole('checkbox',{name:'Add Approved alpha to the playlist'}).check();await page.getByRole('checkbox',{name:'Add Approved beta to the playlist'}).check();
 assert.equal(requests.filter(r=>r.get('operation')==='choose').length,0);
 await page.getByRole('button',{name:'Add selected ads',exact:true}).click();
 await page.getByRole('dialog').waitFor({state:'hidden'});
 assert.deepEqual(payload.slots.slice(1,3).map(s=>s.item.title),['Approved alpha','Approved beta']);
 assert.equal(requests.filter(r=>r.get('operation')==='bulk_add').length,1);
 assert.match(await page.locator('[data-status]').textContent(),/Added 2 ads/);
 await page.setViewportSize({width:390,height:850});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
 console.log('PASS bulk playlist picker: select and add multiple approved ads in one save, fills open positions, mobile layout');
} finally {await browser.close();}
