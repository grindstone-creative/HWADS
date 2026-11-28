import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:9458';
const admin = base + '/wp-admin/';
const browser = await chromium.launch({
    executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true,
});
const page = await browser.newPage();
const status = async () => await (await page.request.get(base+'/usb-writer-qr-fixture.php')).json();
const shell = 'https://connect.example.test/shell/device';
const screen = 'https://connect.example.test/screen/device';

function jpgEntries(zip) {
    const files = [];
    for (let i=0;zip.readUInt32LE(i)===0x04034b50;) {
        assert.equal(zip.readUInt16LE(i+8),0);
        const length=zip.readUInt32LE(i+18);
        const nameLength=zip.readUInt16LE(i+26);
        const extraLength=zip.readUInt16LE(i+28);
        const start=i+30+nameLength+extraLength;
        files.push(zip.subarray(start,start+length).toString('base64'));
        i=start+length;
    }
    return files;
}

async function plan(fixture, exportJpegs=false) {
    await page.goto(admin+'admin.php?page=hpads-usb-export');
    await page.locator('[name="mode"]').selectOption('once');
    await page.locator('[name^="tv["]').evaluateAll(selects => selects.forEach(select => select.value=''));
    await page.locator('[name="tv[1]"]').selectOption(String(fixture.tv));
    const response = page.waitForResponse(req => req.url().endsWith('admin-ajax.php') &&
        new URLSearchParams(req.request().postData() || '').get('action')==='hpads_usb_plan');
    await page.getByRole('button',{name:'Preview export'}).click();
    const payload=await (await response).json();
    assert.equal(payload.success,true,JSON.stringify(payload));
    const slides=payload.data.tvs['TV-01'].slides;
    if (!exportJpegs) return slides;
    const download=page.waitForEvent('download');
    await page.getByRole('button',{name:'Download ZIP'}).click();
    const jpegs=jpgEntries(await fs.readFile(await (await download).path()));
    assert.equal(jpegs.length,slides.length);
    const matches=await page.evaluate(async ({slides,jpegs}) => {
        return await Promise.all(slides.map(async (item,index) => {
            const bitmap=await createImageBitmap(await (await fetch('data:image/jpeg;base64,'+jpegs[index])).blob());
            const canvas=document.createElement('canvas');
            canvas.width=bitmap.width;canvas.height=bitmap.height;
            const ctx=canvas.getContext('2d');
            ctx.drawImage(bitmap,0,0);bitmap.close();
            // The fixture ads use the same base image and QR layout. Count module-center matches in every JPEG.
            const qr=HPADSQRCode.QrCode.encodeText(item.qr_url,HPADSQRCode.QrCode.Ecc.QUARTILE);
            const modules=qr.size+8, layout=item.qr_layout;
            const size=canvas.width*layout.size/100;
            const pitch=size/modules;
            const x=Math.max(0,Math.min(canvas.width-size,canvas.width*layout.x/100));
            const y=Math.max(0,Math.min(canvas.height-size,canvas.height*layout.y/100));
            const region=ctx.getImageData(0,0,canvas.width,canvas.height).data;
            let matches=0;
            for(let row=0;row<qr.size;row++) for(let col=0;col<qr.size;col++) {
                const pixel = (Math.floor(y+(row+4.5)*pitch)*canvas.width+Math.floor(x+(col+4.5)*pitch))*4;
                const dark = (region[pixel]+region[pixel+1]+region[pixel+2])/3<128;
                if(dark===qr.getModule(col,row)) matches++;
            }
            return matches/(qr.size*qr.size);
        }));
    },{slides,jpegs});
    assert(matches[0]>.98 && matches[1]>.98 && matches[2]<.75,JSON.stringify(matches));
    return slides;
}

try {
    await page.goto(admin);
    const fixture=await status();
    assert.deepEqual(fixture.historicalFlags,[true,false,false]);
    await page.goto(admin+'post.php?post='+fixture.writerPost+'&action=edit');
    await page.getByLabel('Remote shell URL').fill(shell);
    await page.getByLabel('Screen share URL').fill(screen);
    await page.locator('#publish').click();
    await page.getByRole('link',{name:'Open remote shell',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Open remote shell',exact:true}).getAttribute('href'),shell);
    assert.equal(await page.getByRole('link',{name:'Open screen share',exact:true}).getAttribute('href'),screen);
    assert.deepEqual((await status()).writerData,{...fixture.writerData,remote_shell_url:shell,screen_share_url:screen});
    await page.getByLabel('Screen share URL').fill('');
    await page.locator('#publish').click();
    await page.waitForLoadState('domcontentloaded');
    assert.equal((await status()).writerData.screen_share_url,'');
    console.log('PASS native USB Writer save, reopen, clear and preserve key/location grants');

    await page.goto(admin+'admin.php?page=hivertise-quick-ads');
    await page.getByRole('button',{name:/Edit Add QR after assignment/}).click();
    await page.locator('[name="qr_enabled"]').check();
    const saved=page.waitForResponse(req=>req.url().endsWith('admin-ajax.php')&&
        req.request().postData()?.includes('\r\nhivertise_quick_ads\r\n')&&
        req.request().postData()?.includes('\r\nsave\r\n'));
    await page.getByRole('button',{name:'Save ad',exact:true}).click();
    const result=await (await saved).json();
    assert.equal(result.success,true,JSON.stringify(result));
    const draft=await status();
    assert.equal(draft.draftHasQR,true);
    assert.equal(draft.current,fixture.before);
    assert.deepEqual((await plan(fixture)).map(item=>!!item.qr_enabled),[true,false,false]);

    await page.goto(admin+'post.php?post='+fixture.playlistPost+'&action=edit');
    await page.locator('#publish').click();
    await page.waitForLoadState('domcontentloaded');
    const live=await status();
    assert.notEqual(live.current,fixture.before);
    assert.deepEqual(live.historicalFlags,[true,false,false]);
    const slides=await plan(fixture,true);
    assert.deepEqual(slides.map(item=>!!item.qr_enabled),[true,true,false]);
    for (const [index,slide] of slides.entries()) {
        const url=new URL(slide.qr_url);
        assert.equal(Number(url.searchParams.get('publication')),live.current);
        assert.equal(Number(url.searchParams.get('placement')),fixture.ads[index]);
        assert(url.searchParams.get('grant'));
    }
    console.log('PASS approved QR change publishes in place; published snapshot stays immutable; real USB JPEGs contain the two enabled codes');
} catch (error) {
    console.error(page.url(),(await page.locator('body').innerText()).slice(-1400));
    throw error;
} finally { await browser.close(); }
