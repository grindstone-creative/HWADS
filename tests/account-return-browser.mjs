import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9483';const b=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const p=await b.newPage();await p.goto(base+'/wp-admin/');const f=await(await p.request.get(base+'/credit-pilot-test.php')).json();
 await p.goto(base+'/wp-admin/post.php?post='+f.company_post+'&action=edit&hwads_tab=pricing');
 await p.locator('#hwads-venue-dashboard li a').filter({hasText:'Quick editor room'}).click();
 await p.waitForFunction(id=>document.querySelector('#hwads-venue-dashboard')?.dataset.location===String(id),f.location);
 const card=p.locator('#hive-pricing-record-'+f.location);assert(await card.isVisible());assert.equal(await p.evaluate(()=>document.activeElement?.parentElement?.id),'hive-pricing-record-'+f.location);assert.equal(await card.locator('[name=record_id]').inputValue(),String(f.location));
 await p.goto(base+'/wp-admin/admin.php?page=hpads-dashboard');const preview=p.locator('#wp-admin-bar-hwads-view-hpads_advertiser_admin a');await p.goto(await preview.getAttribute('href'));
 const team=p.locator('form').filter({has:p.locator('input[name=action][value=hwads_view_as]')});await team.locator('[name=advertisers]').selectOption(String(f.advertiser));await Promise.all([p.waitForNavigation(),team.getByRole('button',{name:'Preview team'}).click()]);
 assert.equal(await p.locator('[data-dashboard-role]').getAttribute('data-dashboard-role'),'Advertiser Admin');
 await p.goto(base+'/');await p.locator('#hive-account-navigation').getByRole('link',{name:'Open Hivertise panel'}).click();await p.locator('[data-dashboard-role="Advertiser Admin"]').waitFor();
 await p.goto(base+'/');await p.locator('#hive-account-navigation').getByRole('link',{name:'Return to SuperAdmin'}).click();await p.locator('[data-dashboard-role="SuperAdmin"]').waitFor();
 const member=await b.newContext();await member.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base},...Object.entries(f.cookies).map(([name,value])=>({name,value,url:base}))]);const a=await member.newPage({viewport:{width:390,height:844}});await a.goto(base+'/');assert.equal(await a.locator('#hive-account-navigation').getByRole('link',{name:'Return to SuperAdmin'}).count(),0);await a.locator('#hive-account-navigation').getByRole('link',{name:'Open Hivertise panel'}).click();await a.locator('[data-dashboard-role="Advertiser Admin"]').waitFor();
 const anon=await b.newContext();await anon.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);const n=await anon.newPage();await n.goto(base+'/');assert.equal(await n.locator('#hive-account-navigation').count(),0);
 console.log('PASS location pricing click selects and focuses correct location; advertiser preview returns to panel and SuperAdmin without logout; real advertiser has scoped backend and no elevation link; anonymous navigation hidden');
}finally{await b.close();}
