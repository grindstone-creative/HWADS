import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { chromium } from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js');
const port = Number(process.env.HIVERTISE_PICKER_PORT || 9550);
const base = 'http://127.0.0.1:' + port;
const screenshots = process.env.HIVERTISE_PICKER_SCREENSHOTS || '/private/tmp/hivertise';
mkdirSync(screenshots, { recursive: true });
const server = await runCLI({
    command:'server', php:'8.5', wp:'6.8', port, login:true, skipBrowser:true, workers:1,
    mount:[{hostPath:process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise'), vfsPath:'/wordpress/wp-content/plugins/hivertise'}],
    blueprint:{steps:[{ step:'activatePlugin', pluginPath:'hivertise/hpads.php' }]},
});
let browser;
try {
    for (const file of ['ad-review-drafts-fixture.php','playlist-picker-wordpress-fixture.php']) {
        await server.playground.writeFile('/wordpress/'+file, readFileSync(resolve('tests',file),'utf8'));
    }
    browser=await chromium.launch({executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',headless:true});
    const context=await browser.newContext({viewport:{width:1280,height:800}});
    await context.request.get(base+'/wp-admin/profile.php');
    const fixture=await context.request.get(base+'/playlist-picker-wordpress-fixture.php');
    assert.equal(fixture.status(),200,await fixture.text());
    const {pid}=await fixture.json();
    const page=await context.newPage();
    const errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    const editor=base+'/wp-admin/post.php?action=edit&post='+pid;
    await page.goto(editor,{waitUntil:'domcontentloaded'});
    const picker=page.getByRole('dialog');
    const list=picker.getByRole('region',{name:'Available ads'});
    const bulk=picker.getByRole('button',{name:'Add selected ads',exact:true});
    const replace=page.getByRole('button',{name:'Choose replacement',exact:true});
    const open=async()=>{
        await replace.click();
        await picker.waitFor();
    };
    const saveResponse=action=>page.waitForResponse(response=>response.url().includes('admin-ajax.php')&&
        new URLSearchParams(response.request().postData()).get('operation')===action);
    const hasFixedFooter=async()=>{
        const footer=await bulk.boundingBox();
        assert(footer&&footer.y>=0&&footer.y+footer.height<=page.viewportSize().height);
        assert(await list.evaluate(el=>el.scrollHeight>el.clientHeight));
        const scroll=await picker.evaluate(el=>el.scrollHeight-el.clientHeight);
        assert(scroll<=2,'Only the list should scroll. Dialog overflow: '+scroll);
        return footer.y;
    };

    await open();
    const desktopY=await hasFixedFooter();
    await list.evaluate(el=>{el.scrollTop=el.scrollHeight;});
    assert.equal(await hasFixedFooter(),desktopY);
    await picker.screenshot({path:resolve(screenshots,'playlist-picker-0.0.64-desktop.png')});

    const [single]=await Promise.all([saveResponse('choose'),
        picker.getByRole('button',{name:'Use this ad: Picker ad 32',exact:true}).click()]);
    assert((await single.json()).success, await single.text());
    await picker.waitFor({state:'hidden'});
    assert.match(await page.locator('[data-selection]').innerText(),/Picker ad 32/);

    await page.setViewportSize({width:390,height:660});
    await open();
    const mobileY=await hasFixedFooter();
    await picker.getByRole('checkbox',{name:'Add Picker ad 01 to the playlist',exact:true}).check();
    await picker.getByRole('checkbox',{name:'Add Picker ad 31 to the playlist',exact:true}).check();
    assert.equal(await hasFixedFooter(),mobileY);
    assert.equal(await picker.locator('[data-bulk-count]').innerText(),'2 selected');
    await picker.screenshot({path:resolve(screenshots,'playlist-picker-0.0.64-mobile.png')});
    const [multiple]=await Promise.all([saveResponse('bulk_add'),bulk.click()]);
    const added=await multiple.json();
    assert(added.success,await multiple.text());
    assert.deepEqual(added.data.slots.filter(slot=>slot.item).map(slot=>slot.item.title),
        ['Picker ad 32','Picker ad 01','Picker ad 31']);
    await picker.waitFor({state:'hidden'});
    await page.reload({waitUntil:'domcontentloaded'});
    await page.getByRole('button',{name:'Ad Slot 3: Picker ad 31',exact:true}).waitFor();
    assert.deepEqual(errors,[]);
    console.log('PASS local WordPress: one-click replacement, bulk addition, persistence, and a fixed footer with a scrolling list on desktop and mobile.');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
