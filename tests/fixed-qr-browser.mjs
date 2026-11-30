import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = process.env.HIVERTISE_TEST_URL || 'http://127.0.0.1:9461';
const admin = base + '/wp-admin/';
const browser = await chromium.launch({
    executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true,
});
const page = await browser.newPage();
const destinationA = 'https://example.test/same-ad-original';
const destinationB = 'https://example.test/same-ad-updated';

async function fixture() {
    return await (await page.request.get(base+'/fixed-qr-fixture.php')).json();
}

async function head(url, options={}) {
    return await page.request.head(url,{maxRedirects:0,...options});
}

async function target(qr, destination, method='head') {
    const response = await page.request[method](qr,{maxRedirects:0});
    assert.equal(response.status(),302);
    assert.equal(response.headers().location,destination);
    assert.match(response.headers()['cache-control'],/no-cache|no-store/);
}

async function checkLegacy(qr, destination) {
    const response=await head(qr);
    assert.equal(response.status(),302);
    const actual=new URL(response.headers().location);
    const expected=new URL(destination);
    for(const key of ['adpoc_ad','adpoc_publication','visit_source','visit_origin']) {
        assert.equal(actual.searchParams.get(key),expected.searchParams.get(key));
    }
}

async function updatePlaylist(postId) {
    const form = admin+'post.php?post='+postId+'&action=edit';
    await page.goto(form);
    await Promise.all([
        page.waitForNavigation({waitUntil:'domcontentloaded'}),
        page.locator('#publish').click(),
    ]);
}

async function quickSave(url, fixed) {
    await page.goto(admin+'admin.php?page=hivertise-quick-ads');
    await page.getByRole('button',{name:'Edit Existing QR',exact:true}).click();
    const box=page.getByRole('checkbox',{name:'Fixed code',exact:true});
    await box.waitFor();
    assert.match(await box.locator('..').getAttribute('title'),/stays the same/);
    if(fixed!==undefined) await box.setChecked(fixed);
    await page.getByLabel('External URL').fill(url);
    await page.getByRole('button',{name:'Save ad',exact:true}).click();
    await page.getByText(/Ad saved\./).waitFor();
    const selected=await box.isChecked();
    await page.getByRole('button',{name:'Reload selected ad',exact:true}).click();
    await page.getByLabel('External URL').waitFor();
    assert.equal(await box.isChecked(),selected);
}

try {
    await page.goto(admin);
    const old = await fixture();
    assert(old.storedLegacy.includes('adpoc_visit=qr&'));
    assert.equal(old.fixed,false);
    const legacyResponse=await head(old.storedLegacy);
    assert.equal(legacyResponse.status(),302);
    const oldLanding=legacyResponse.headers().location;

    await page.goto(admin+'post.php?post='+old.adPost+'&action=edit');
    await page.getByRole('tab',{name:'QR',exact:true}).click();
    const fixed=page.getByRole('checkbox',{name:'Fixed code',exact:true}).filter({visible:true});
    assert.equal(await fixed.isChecked(),false);
    assert.match(await fixed.locator('..').getAttribute('title'),/stays the same/);
    await fixed.check();
    await Promise.all([
        page.waitForNavigation({waitUntil:'domcontentloaded'}),
        page.locator('#publish').click(),
    ]);
    assert.equal((await fixture()).fixed,true);
    await quickSave(destinationA);
    assert.equal((await fixture()).current,old.current);
    await updatePlaylist(old.playlistPost);
    const first = await fixture();
    assert.notEqual(first.current,old.current);
    assert(first.tvQr.includes('adpoc_visit=fixed_qr&'));
    assert.equal(new URL(first.tvQr).searchParams.has('publication'),false);
    assert.notEqual(first.tvQr,first.secondTvQr);
    await target(first.tvQr,destinationA);
    await target(first.tvQr,destinationA,'get');

    await quickSave(destinationB);
    await target(first.tvQr,destinationA);
    await updatePlaylist(old.playlistPost);
    const next = await fixture();
    for (const key of ['tvQr','secondTvQr','clientQr','third_partyQr']) {
        assert.equal(next[key],first[key]);
        await target(next[key],destinationB,key==='clientQr'?'head':'get');
    }
    await checkLegacy(old.storedLegacy,oldLanding);
    assert.equal(next.storedLegacy,old.storedLegacy);
    const tampered=new URL(first.tvQr);
    tampered.searchParams.set('qr_box',new URL(first.secondTvQr).searchParams.get('qr_box'));
    assert.equal((await head(tampered.toString())).status(),404);
    const outside=new URL(first.tvQr);
    outside.searchParams.set('playlist',String(old.playlist+1));
    assert.equal((await head(outside.toString())).status(),404);
    await target(first.tvQr,destinationB);
    const events=(await fixture()).events;
    assert.deepEqual(events.map(row=>[Number(row.version_id),Number(row.device_id),row.source,row.partner]),[
        [first.current,first.tv,'box',''],
        [next.current,first.tv,'box',''],
        [next.current,first.secondTv,'box',''],
        [next.current,0,'third_party','fixture-partner'],
    ]);

    await quickSave('');
    await updatePlaylist(old.playlistPost);
    const fallback=await fixture();
    const redirect=await head(first.tvQr);
    assert.equal(redirect.status(),302);
    const landing=new URL(redirect.headers().location);
    assert.equal(Number(landing.searchParams.get('adpoc_publication')),fallback.current);
    assert.equal(Number(landing.searchParams.get('adpoc_ad')),old.ads[0]);
    assert.equal((await page.request.get(landing.toString(),{maxRedirects:0})).status(),200);
    await quickSave('',false);
    await updatePlaylist(old.playlistPost);
    assert.equal((await head(first.tvQr)).status(),404);
    await checkLegacy(old.storedLegacy,oldLanding);
    console.log('PASS native and Quick Ad Editor, stable TV and embed URLs, publication-gated redirect, landing fallback, attribution, tamper rejection, HEAD and legacy compatibility');
} catch(error) {
    console.error(page.url(),(await page.locator('body').innerText()).slice(-1600));
    throw error;
} finally { await browser.close(); }
