import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js');
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const plugin=process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise');
const port=Number(process.env.HIVERTISE_QR_SAVE_PORT || 9564);
const mode=process.env.HIVERTISE_REVIEW_MODE || 'managed';
const server=await runCLI({command:'server',php:'8.3',wp:'6.8',port,login:true,skipBrowser:true,workers:1,
    mount:[{hostPath:plugin,vfsPath:'/wordpress/wp-content/plugins/hivertise'}],
    blueprint:{steps:[{step:'activatePlugin',pluginPath:'hivertise/hpads.php'}]},
});
let browser;
try {
    await server.playground.writeFile('/wordpress/qr-position-save-fixture.php',readFileSync(resolve('tests/qr-position-save-fixture.php'),'utf8'));
    browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
    const page=await browser.newPage({viewport:{width:1366,height:1000}});
    const base='http://127.0.0.1:'+port;
    await page.goto(base+'/wp-admin/profile.php',{waitUntil:'domcontentloaded'});
    const fixture=base+'/qr-position-save-fixture.php';
    const read=async url=>{
        const res=await page.request.get(url);
        const body=await res.text();
        assert.equal(res.status(),200,body);
        return JSON.parse(body);
    };
    const f=await read(fixture+'?mode='+mode);
    const stateURL=fixture+'?ad='+f.ad+'&playlist='+f.playlist+'&prior='+f.version;
    const state=()=>read(stateURL);
    const waitFeatured=()=>page.waitForFunction(async url=>{
        const s=await (await fetch(url)).json();
        return s.thumbnail && s.featured_stamp===s.revision+':'+s.thumbnail;
    },stateURL,{timeout:30000,polling:500});
    const editor=base+'/wp-admin/post.php?post='+f.pid+'&action=edit';
    const embed=new URL(f.frame.match(/<iframe[^>]*\bsrc="([^"]+)"/)[1].replaceAll('&amp;','&'));
    embed.searchParams.set('format','json');
    await page.goto(editor,{waitUntil:'domcontentloaded'});
    const qr=page.locator('.hwads-frame [data-overlay="qr"]');
    const submit=page.getByRole('button',{name:'Save Draft',exact:true});
    const layout=async()=>JSON.parse(await page.locator('[name="hwads[qr_layout]"]').inputValue());
    const save=async()=>{
        const navigation=page.waitForNavigation({waitUntil:'domcontentloaded'});
        await submit.click();
        await navigation;
        const error=page.locator('.notice-error').first();
        assert.doesNotMatch(page.url(),/adpoc_editor_error/,await error.count()?await error.textContent():page.url());
    };

    // Simulate submitting a browser tab opened before Menu Block was removed.
    await page.evaluate(()=>{
        const form=document.getElementById('post');
        if(form.elements['hwads[menu_id]'])return;
        for(const [name,value] of [['menu_id','old-menu'],['menu_output','landscape']]){
            const field=document.createElement('input');field.type='hidden';field.name='hwads['+name+']';field.value=value;form.append(field);
        }
    });
    if(mode!=='managed'){
        await page.getByRole('tab',{name:'QR',exact:true}).click();
        await page.getByRole('checkbox',{name:'Show QR code',exact:true}).check();
    }
    await qr.scrollIntoViewIfNeeded();
    const box=await qr.boundingBox(),slide=await page.locator('.hwads-frame').boundingBox();
    assert(box&&slide);
    await page.mouse.move(box.x+box.width/2,box.y+box.height/2);
    await page.mouse.down();
    await page.mouse.move(slide.x+slide.width*.32,slide.y+slide.height*.37,{steps:10});
    await page.mouse.up();
    const dragged=await layout();
    assert(dragged.x<f.layout.x-25 && dragged.y<f.layout.y-10);
    await save();
    assert.equal(await page.getByRole('button',{name:'+ Menu Block',exact:true}).count(),0);
    assert.equal(await page.locator('[name="hwads[menu_id]"]').count(),0);
    await waitFeatured();
    const next=await state();
    assert.equal(next.menu,null);
    assert.deepEqual(next.layout,dragged);
    assert.notEqual(next.version,f.version);
    assert.deepEqual(next.live,dragged);
    assert.deepEqual(next.prior,f.layout);
    assert.deepEqual((await read(embed.href)).groups[0].items[0].qr_layout,dragged);

    const guest=await browser.newContext({viewport:{width:1366,height:1000}});
    await guest.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);
    const landing=await guest.newPage(),landingQR=landing.locator('[data-hivertise-landing-qr] [data-overlay="qr"]');
    const verifyLanding=async (url,position)=>{
        const response=await landing.goto(url);
        assert.equal(response.status(),200);
        await landing.getByText('QR placement landing page',{exact:true}).waitFor();
        if(!position){assert.equal(await landingQR.count(),0);return;}
        await landingQR.locator('svg').waitFor({state:'visible'});
        const info=await landingQR.evaluate(qr=>({
            left:parseFloat(qr.style.left),top:parseFloat(qr.style.top),
            width:qr.getBoundingClientRect().width,
            ...JSON.parse(qr.closest('[data-hivertise-landing-qr]').dataset.hivertiseLandingQr),
        }));
        assert.deepEqual(info.qr_layout,position);
        assert(Math.abs(info.left-position.x)<.01);
        assert(Math.abs(info.top-position.y)<.01);
        assert(info.width>30);
        assert.match(info.qr_url,/adpoc_visit=qr/);
        const qrResponse=await landing.request.get(info.qr_url,{maxRedirects:0});
        assert.equal(qrResponse.status(),302);
    };
    await verifyLanding(next.landing,dragged);
    await verifyLanding(next.prior_landing,mode==='managed'?f.layout:null);
    const pixelAt=async (url,position)=>page.evaluate(async({url,position})=>{
        const img=new Image();img.src=url;await img.decode();
        const canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');
        canvas.width=img.naturalWidth;canvas.height=img.naturalHeight;ctx.drawImage(img,0,0);
        return Array.from(ctx.getImageData(Math.round((position.x+1)*canvas.width/100),Math.round((position.y+1)*canvas.height/100),1,1).data);
    },{url,position});
    assert((await pixelAt(next.thumbnail_url,dragged)).slice(0,3).every(channel=>channel>230),'QR quiet zone is baked into the featured image');

    await page.setViewportSize({width:390,height:844});
    await page.getByRole('tab',{name:'QR',exact:true}).click();
    await page.getByRole('spinbutton',{name:'Left (%)',exact:true}).fill('38.5');
    await save();
    await waitFeatured();
    const latest=await state();
    assert.notEqual(latest.thumbnail,next.thumbnail);
    assert((await pixelAt(latest.thumbnail_url,dragged))[0]<60,'The previous QR position is cleared');
    assert((await pixelAt(latest.thumbnail_url,latest.layout)).slice(0,3).every(channel=>channel>230),'The moved QR is in the updated featured image');
    await landing.setViewportSize({width:390,height:844});
    await verifyLanding(latest.landing,latest.layout);
    if(process.env.HIVERTISE_QR_SCREENSHOTS){
        await landing.screenshot({path:resolve(process.env.HIVERTISE_QR_SCREENSHOTS,mode+'-landing-mobile.png'),fullPage:true});
        await landing.setViewportSize({width:1366,height:1000});
        await landing.screenshot({path:resolve(process.env.HIVERTISE_QR_SCREENSHOTS,mode+'-landing-desktop.png'),fullPage:true});
    }
    assert.notEqual(latest.version,next.version);
    assert.equal(latest.layout.x,38.5);
    assert.deepEqual(latest.live,latest.layout);
    assert.deepEqual((await read(embed.href)).groups[0].items[0].qr_layout,latest.layout);
    console.log('PASS '+mode+' QR drag, native save with retired Menu Block fields, automatic embed publication, featured-image pixels, signed landing QR, historical preservation and phone position controls');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
