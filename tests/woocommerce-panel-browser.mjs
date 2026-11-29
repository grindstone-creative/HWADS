import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9484',reproduce=process.env.HIVE_REPRODUCE==='1';const b=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const p=await b.newPage();await p.goto(base+'/wp-admin/');const f=await(await p.request.get(base+'/credit-pilot-test.php')).json();const customer=reproduce?null:await(await p.request.get(base+'/woo-panel-test.php')).json();
 const user=await b.newContext();await user.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base},...Object.entries(f.cookies).map(([name,value])=>({name,value,url:base}))]);const a=await user.newPage();
 const raw=await a.request.get(base+'/wp-admin/admin.php?page=hpads-dashboard',{maxRedirects:0});
 if(reproduce){assert.equal(raw.status(),302);assert(raw.headers().location.includes('my-account'));console.log('REPRODUCED WooCommerce redirect of real advertiser dashboard to My Account');}
 else{
 assert.equal(customer.woocommerce,'11.3.1');assert.equal(raw.status(),200);const ordinary=await b.newContext();await ordinary.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base},...Object.entries(customer.cookies).map(([name,value])=>({name,value,url:base}))]);const customerPage=await ordinary.newPage();assert.notEqual((await customerPage.request.get(base+'/wp-admin/admin.php?page=hpads-dashboard',{maxRedirects:0})).status(),200);const denied=await customerPage.request.get(base+'/wp-admin/index.php',{maxRedirects:0});assert.equal(denied.status(),302);assert(denied.headers().location.includes('my-account'));await a.goto(base+'/my-account/');await a.getByRole('link',{name:'Open Hivertise panel'}).click();await a.locator('[data-dashboard-role="Advertiser Admin"]').waitFor();
 assert.notEqual((await a.request.get(base+'/wp-admin/plugins.php',{maxRedirects:0})).status(),200);
 assert.notEqual((await a.request.get(base+'/wp-admin/admin.php?page=wc-admin',{maxRedirects:0})).status(),200);
 await a.goto(base+'/wp-admin/admin.php?page=hwads-engagement');await a.locator('.hwads-engagement-filters').waitFor();
 }
 await p.goto(base+'/wp-admin/admin.php?page=hpads-dashboard');await p.goto(await p.locator('#wp-admin-bar-hwads-view-hpads_advertiser_admin a').getAttribute('href'));
 if(reproduce){assert(p.url().includes('my-account'));console.log('REPRODUCED WooCommerce redirect while previewing advertiser admin');}
 else{await p.locator('[data-dashboard-role="Advertiser Admin"]').waitFor();await p.goto(base+'/my-account/');await p.getByRole('link',{name:'Open Hivertise panel'}).click();await p.locator('[data-dashboard-role="Advertiser Admin"]').waitFor();await p.goto(base+'/my-account/');await p.getByRole('link',{name:'Return to SuperAdmin',exact:true}).click();await p.locator('[data-dashboard-role="SuperAdmin"]').waitFor();console.log('PASS real WooCommerce: advertiser and role preview reach dashboard from My Account, engagement stays accessible, preview exits without logout, plugin/store admin remain blocked');}
}finally{await b.close();}
