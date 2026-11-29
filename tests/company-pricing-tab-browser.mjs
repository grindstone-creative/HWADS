import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9480';
const b=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const p=await b.newPage({viewport:{width:1440,height:1100}});await p.goto(base+'/wp-admin/');const f=await(await p.request.get(base+'/credit-pilot-test.php')).json();
 await p.goto(base+'/wp-admin/post.php?post='+f.company_post+'&action=edit');assert.equal(await p.locator('#hive-placement-pricing').count(),0);
 await p.locator('#hwads-venue-dashboard .nav-tab').filter({hasText:/^Pricing$/}).click();await p.getByRole('heading',{name:'Placement Pricing',exact:true}).waitFor();
 assert.equal(await p.locator('[name="hive_pricing[model]"],.hive-pricing-bands').count(),0);assert.equal(await p.getByText('Existing duration bands',{exact:true}).count(),0);
 const form=p.locator('form').filter({has:p.locator('input[name=record_id][value="'+f.company+'"]')});
 await form.locator('[name="hive_pricing[mode]"]').selectOption('custom');assert(await form.locator('[name="hive_pricing[base]"]').isEnabled());await form.locator('[name="hive_pricing[mode]"]').selectOption('none');assert(await form.locator('[name="hive_pricing[base]"]').isDisabled());
 for(const width of [1440,390]){await p.setViewportSize({width,height:1100});const failures=await p.locator('.hive-pricing-editor .hive-credit-field').evaluateAll(fields=>fields.flatMap(field=>{const l=field.querySelector('label'),c=field.querySelector('input,select');if(!l||!c)return [];return l.getBoundingClientRect().bottom>c.getBoundingClientRect().top+1?[c.name]:[];}));assert.deepEqual(failures,[]);assert(await p.locator('.hive-pricing-editor').evaluateAll(boxes=>boxes.every(box=>box.scrollWidth<=box.clientWidth+1)));}
 await p.setViewportSize({width:1440,height:1100});await p.screenshot({path:'/private/tmp/company-pricing-tab.png',fullPage:true});
 const body=await form.evaluate(form=>Object.fromEntries(new FormData(form)));const before=await(await p.request.get(base+'/credit-pilot-test.php')).json();
 assert.equal((await p.request.post(base+'/wp-admin/admin-post.php',{form:{...body,revision:'0'}})).status(),400);
 assert.equal((await p.request.post(base+'/wp-admin/admin-post.php',{form:{...body,company_id:String(f.company+99999)}})).status(),400);
 const after=await(await p.request.get(base+'/credit-pilot-test.php')).json();assert.deepEqual(after.company_pricing,before.company_pricing);
 console.log('PASS company Pricing tab: no editor metabox, AJAX navigation initializes fields, stacked desktop/mobile controls, stale and mismatched-company saves rejected');
}finally{await b.close();}
