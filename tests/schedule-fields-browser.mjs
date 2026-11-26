import fs from 'node:fs';import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const source=fs.readFileSync(new URL('../plugin/hivertise/assets/workspace.js',import.meta.url),'utf8');
const helper=source.slice(source.indexOf('function scheduleFields('),source.indexOf('function renderPanel('));
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{const page=await browser.newPage();await page.setContent('<div id="row"><input class="start" type="datetime-local"></div>');
await page.addScriptTag({content:`function field(label,type,value,change){const i=document.createElement('input');i.type=type;i.value=value;i.setAttribute('aria-label',label);i.addEventListener('input',change);document.body.append(i);return i;}${helper}scheduleFields(document.getElementById('row'),'.start','Start');`});
assert.equal(await page.getByLabel('Start time',{exact:true}).inputValue(),'00:00');
assert.equal(await page.locator('.start').inputValue(),'');
await page.getByLabel('Start date',{exact:true}).fill('2026-11-25');assert.equal(await page.locator('.start').inputValue(),'2026-11-25T00:00');
await page.getByLabel('Start time',{exact:true}).fill('14:35');assert.equal(await page.locator('.start').inputValue(),'2026-11-25T14:35');
await page.getByLabel('Start date',{exact:true}).fill('2026-11-26');assert.equal(await page.locator('.start').inputValue(),'2026-11-26T14:35');
await page.getByLabel('Start date',{exact:true}).fill('');assert.equal(await page.locator('.start').inputValue(),'');
await page.evaluate(()=>{document.querySelector('.start').value='2026-12-01T18:20';scheduleFields(document.getElementById('row'),'.start','End',true);});
assert.equal(await page.getByLabel('End time',{exact:true}).inputValue(),'18:20');assert.equal(await page.getByLabel('End date',{exact:true}).isDisabled(),true);assert.equal(await page.getByLabel('End time',{exact:true}).isDisabled(),true);
console.log('PASS midnight defaults, no implicit schedule, custom time/date preservation, clear date, existing time, permission restrictions');
}finally{await browser.close();}
