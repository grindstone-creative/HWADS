import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
const base=process.env.HIVERTISE_TEST_URL||'http://127.0.0.1:9449';const b=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
try{
 const p=await b.newPage(),errors=[];p.on('pageerror',e=>errors.push(e.message));await p.goto(base+'/wp-admin/admin.php?page=hpads-users&edit=0');
 const role=p.locator('[name=hpads_role]');await role.waitFor();const all=['companies','advertisers','locations'];
 const options=await role.locator('option').evaluateAll(items=>items.map(i=>i.value));
 for(const key of options){await role.selectOption(key);const expected=key==='hpads_designer'?all:key.startsWith('hpads_venue')?['companies']:key.startsWith('hpads_advertiser')?['advertisers']:['hpads_account_manager','hpads_admin'].includes(key)?['companies','advertisers']:[];
  for(const field of all){const section=p.locator('[data-hwads-team-scope='+field+']');assert.equal(await section.isVisible(),expected.includes(field),key+': '+field);assert.equal(await section.locator('input').first().isDisabled(),!expected.includes(field));}
 }
 await role.selectOption('hpads_designer');await p.locator('[name="locations[]"]').first().check();await role.selectOption('hpads_producer');await role.selectOption('hpads_designer');assert(await p.locator('[name="locations[]"]').first().isChecked());await role.selectOption('hpads_producer');
 await p.locator('[name=display_name]').fill('Browser Scope Check');await p.locator('[name=user_login]').fill('browser-scope-check');await p.locator('[name=user_email]').fill('browser-scope@example.test');await p.locator('[name=user_pass]').fill('short7!');
 await Promise.all([p.waitForURL(u=>u.searchParams.get('page')==='hpads-users'&&!u.searchParams.has('edit')),p.getByRole('button',{name:'Save User',exact:true}).click()]);
 const state=await(await p.request.get(base+'/test-role-scopes.php')).json();assert(state.created.roles.includes('hpads_producer'));assert.deepEqual(state.created.locations,[]);
 await p.goto(base+'/wp-admin/admin.php?page=hpads-users&edit='+state.fixture.designer);await p.locator('[name=hpads_role]').waitFor();assert.equal(await p.locator('[name=hpads_role]').inputValue(),'hpads_designer');assert(await p.locator('[name="locations[]"]').first().isChecked());assert(await p.locator('[data-hwads-team-scope=locations]').isVisible());
 assert.deepEqual(errors,[]);console.log('PASS local WordPress browser: every role visibility/disabled state, reversible selections, non-Designer save excludes hidden location, existing Designer assignments retained');
}finally{await b.close()}
