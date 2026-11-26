import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
import assert from 'node:assert/strict';
const base=process.env.HWADS_TEST_URL||'http://127.0.0.1:9499';
const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
try {
 const page=await browser.newPage({viewport:{width:1440,height:1000}});await page.goto(base+'/wp-admin/');
 const f=await(await page.request.get(base+'/wp-content/hwads-native-fixture.json')).json();
 await page.goto(base+'/wp-admin/post.php?post='+f.playlist_pid+'&action=edit');
 const edit=page.locator('.hwads-workspace-footer a').filter({hasText:'Edit placement'});await edit.waitFor();
 assert.equal(await edit.evaluate(a=>a.previousElementSibling.textContent),'Remove');
 assert.equal(await page.locator('.hwads-tool-panel a').filter({hasText:'Edit placement'}).count(),0);
 const rows=page.locator('#hpads-playlist > .hpads-item'),count=await rows.count(),href=await edit.getAttribute('href');
 const remove=page.locator('.hwads-workspace-footer').getByRole('button',{name:'Remove',exact:true});
 let dialogs=0;page.once('dialog',async d=>{dialogs++;assert.equal(d.type(),'confirm');await d.dismiss();});await remove.click();
 assert.equal(dialogs,1);assert.equal(await rows.count(),count);assert.equal(await edit.getAttribute('href'),href);
 page.once('dialog',async d=>{dialogs++;await d.accept();});await remove.click();assert.equal(dialogs,2);assert.equal(await rows.count(),count-1);
 if(count===1)assert.equal(await edit.isVisible(),false);
 // Reload without saving: removal must not delete the record or mutate the saved playlist.
 page.once('dialog',d=>d.accept());await page.reload();await page.locator('.hwads-canvas .hwads-frame').waitFor();assert.equal(await rows.count(),count);
 console.log('PASS: edit beside Remove, removed from thumbnail panel, one native confirmation, cancel preserves selection and rows, confirm removes, empty selection hides edit, reload preserves saved playlist');
}finally{await browser.close();}
