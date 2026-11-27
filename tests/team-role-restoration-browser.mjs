import assert from 'node:assert/strict';import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9449',url=base+'/wp-admin/admin.php?page=hpads-users&edit=0';const b=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try {
 const p=await b.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));await p.goto(url);await p.locator('[name=hpads_role]').waitFor();
 assert.equal(await p.locator('[name=user_pass]').getAttribute('autocomplete'),'new-password');assert.equal(await p.locator('[name=user_login]').getAttribute('autocomplete'),'off');assert.equal(await p.locator('form.hpads-form').getAttribute('autocomplete'),'off');assert.equal(await p.locator('[name=user_pass]').inputValue(),'');assert.equal(await p.locator('[name=user_login]').inputValue(),'');
 for(const [role,scope,display] of [['hpads_venue_admin','companies','Restored Venue Admin'],['hpads_advertiser_admin','advertisers','Restored Advertiser Admin']]){
  await p.goto(url);await p.locator('[name=hpads_role]').waitFor();
  await p.evaluate(role=>{document.querySelector('[name=hpads_role]').value=role;dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}))},role);
  assert(await p.locator('[data-hwads-team-scope='+scope+']').isVisible());assert(!(await p.locator('[data-hwads-team-role-help]').textContent()).includes('global access'));
  await p.locator('[name=display_name]').fill(display);await p.locator('[name=user_login]').fill(role+'-restore');await p.locator('[name=user_email]').fill(role+'-restore@example.test');await p.locator('[name=user_pass]').fill('short7!');
  await p.getByRole('button',{name:'Save User',exact:true}).click();assert.equal(p.url(),url);assert.match(await p.locator('[data-hwads-team-role-help]').textContent(),/Select at least one/);assert.equal(await p.locator('[name=display_name]').inputValue(),display);
  await p.locator('[name="'+scope+'[]"]').first().check();
  await Promise.all([p.waitForURL(u=>u.searchParams.get('page')==='hpads-users'&&!u.searchParams.has('edit')),p.getByRole('button',{name:'Save User',exact:true}).click()]);
  await p.getByRole('link',{name:display,exact:true}).click();assert.equal(await p.locator('[name=hpads_role]').inputValue(),role);assert(await p.locator('[name="'+scope+'[]"]').first().isChecked());
 }
 // Also synchronize a restored value that emits neither input/change nor pageshow before Save.
 await p.goto(url);await p.locator('[name=hpads_role]').waitFor();await p.evaluate(()=>{const f=document.querySelector('form.hpads-form');f.querySelector('[name=hpads_role]').value='hpads_venue_admin';f.dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))});
 assert(await p.locator('[data-hwads-team-scope=companies]').isVisible());assert.match(await p.locator('[data-hwads-team-role-help]').textContent(),/Select at least one venue/);assert.deepEqual(errors,[]);
 console.log('PASS actual WordPress/Chrome: restored venue/advertiser roles, required membership inline checks, successful create/reopen, pre-submit synchronization, new-account autofill attributes and blank fields');
}finally{await b.close()}
