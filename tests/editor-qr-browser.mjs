import fs from 'node:fs';
import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const root=new URL('../plugin/hivertise/assets/',import.meta.url),workspace=fs.readFileSync(new URL('workspace.js',root),'utf8');
const functions=['qr','visualItem'].map(name=>workspace.match(new RegExp('function '+name+'\\(\\)\\{[^\\n]+'))[0]).join('\n');
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{const page=await browser.newPage();await page.setContent('<div id="canvas" style="position:relative;width:640px;height:360px"></div><div id="row"><input class="qr-enabled" type="checkbox"></div>');
for(const name of ['vendor/qrcodegen.js','overlays.js'])await page.addScriptTag({content:fs.readFileSync(new URL(name,root),'utf8')});
await page.addScriptTag({content:`const row=document.getElementById('row');let card={qr_url:''};const current=()=>row,data=()=>card,overlays=()=>[];${functions}\nwindow.testQR=()=>{HWADSOverlays.render(document.getElementById('canvas'),visualItem(),{editable:true});return document.querySelector('.hwads-qr');};window.card=card;`});
assert.equal(await page.evaluate(()=>!!testQR()),false);
await page.locator('.qr-enabled').check();
assert.equal(await page.evaluate(()=>!!testQR()?.querySelector('svg')),true);
assert.equal(await page.evaluate(()=>testQR().style.width),'15%');
await page.evaluate(()=>{document.getElementById('row').dataset.qrLayout=JSON.stringify({x:6.61,y:12,size:20});testQR();});
assert.equal(await page.locator('.hwads-qr').evaluate(n=>n.style.left),'6.61%');
await page.evaluate(()=>{card.qr_url='https://example.test/?hwads_visit=qr&grant=signed';testQR();});
assert.equal(await page.locator('.hwads-qr svg').count(),1);
console.log('PASS disabled/enabled immediately, empty layout defaults, unsaved position/size and published QR');
}finally{await browser.close();}
