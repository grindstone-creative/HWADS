import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9482';
const browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const page=await browser.newPage({timezoneId:'Pacific/Auckland'});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(base+'/wp-admin/');await page.goto(base+'/wp-admin/admin.php?page=hwads-engagement');
 const form=page.locator('.hwads-engagement-filters'),preset=form.locator('[data-engagement-preset]'),from=form.locator('[name=from]'),to=form.locator('[name=to]');
 const today=await to.getAttribute('max');await preset.selectOption({label:'Today'});assert.equal(await from.inputValue(),today);assert.equal(await to.inputValue(),today);
 await form.locator('.hive-report-compare > summary').click();
 await form.locator('[name=compare]').check();const yesterday=new Date(today+'T12:00:00Z');yesterday.setUTCDate(yesterday.getUTCDate()-1);assert.equal(await form.locator('[name=compare_from]').inputValue(),yesterday.toISOString().slice(0,10));assert.equal(await form.locator('[name=compare_to]').inputValue(),yesterday.toISOString().slice(0,10));
 await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Apply filters'}).click()]);
 assert.equal(new URL(page.url()).searchParams.get('from'),today);assert.equal(new URL(page.url()).searchParams.get('to'),today);assert.equal(await page.locator('[data-engagement-preset]').inputValue(),'1');
 await page.reload();assert.equal(await page.locator('[data-engagement-preset]').inputValue(),'1');assert.deepEqual(errors,[]);
 console.log('PASS WordPress Today engagement: site-date boundaries independent of browser timezone, yesterday comparison, scoped filter submission and selected state after reload');
}finally{await browser.close();}
