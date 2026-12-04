import assert from 'node:assert/strict';
import {chromium} from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = process.env.HIVERTISE_TEST_URL || 'http://127.0.0.1:9466';
const browser = await chromium.launch({
    executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless:true, args:['--disable-features=LocalNetworkAccessChecks'],
});
const admin = await browser.newPage({viewport:{width:1280,height:840}});
const state = async () => await (await admin.request.get(base+'/website-community-state.php')).json();
const submitUrl = id => base+'/?hive_community='+id;
const drivePreview = (page, name) => page.getByRole('heading',{name,exact:true});
async function contributor(login) {
    const context=await browser.newContext();
    await context.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:base}]);
    const page=await context.newPage();
    const response=await context.request.post(base+'/website-community-login.php',{
        form:{login,password:'local-fixture-only-15'},
    });
    assert.equal(await response.text(),'Signed in');
    return page;
}
async function change(button) {
    await Promise.all([admin.waitForNavigation({waitUntil:'domcontentloaded'}),button.click()]);
}
try {
    await admin.goto(base+'/wp-admin/');
    const fixture=await state();
    const manager=base+'/wp-admin/admin.php?page=hive-community&playlist='+fixture.community;
    await admin.goto(manager);
    await admin.getByText('Add a section',{exact:true}).click();
    const add=admin.getByText('Add a section',{exact:true}).locator('..');
    await add.getByLabel('Section name').fill('Tournaments');
    await add.getByLabel('Concurrent spots').fill('1');
    await add.getByLabel('Contributor usernames').fill('flyer-author');
    await change(add.getByRole('button',{name:'Add section'}));
    await admin.getByText(/Tournaments · 0 \/ 1 active/).waitFor();

    const guest=await contributor('flyer-stranger');
    const noAccess=await guest.goto(submitUrl(fixture.community));
    assert.equal(noAccess.status(),403);
    const author=await contributor('flyer-author');
    await author.goto(submitUrl(fixture.community));
    await drivePreview(author,'Submit a flyer').waitFor();
    assert.equal(await author.getByRole('combobox').count(),0);
    const file=await (await admin.request.get(fixture.media)).body();
    const start=new Date(Date.now()-86400000).toISOString().slice(0,10)+'T00:00';
    const end=new Date(Date.now()+172800000).toISOString().slice(0,10)+'T23:59';
    async function submit(title) {
        await author.getByLabel('Flyer title').fill(title);
        await author.getByLabel('Start',{exact:true}).fill(start);
        await author.getByLabel('End',{exact:true}).fill(end);
        await author.getByLabel('Flyer image').setInputFiles({name:'flyer.png',mimeType:'image/png',buffer:file});
        await author.getByRole('button',{name:'Submit for review'}).click();
        await author.getByRole('status').waitFor();
    }
    await submit('Sunday tournament');
    await submit('Overlapping tournament');
    const pending=await state();
    assert.equal(pending.records.length,2);
    assert.deepEqual(pending.current.items,[]);
    assert.equal((await guest.request.get(base+'/?hive_flyer_image='+pending.records[0].id)).status(),404);
    assert.equal((await author.request.get(base+'/?hive_flyer_image='+pending.records[0].id)).status(),200);

    await admin.goto(manager);
    const review = title => admin.getByText(new RegExp(title+' · Pending review')).locator('..');
    const first=review('Sunday tournament');
    await first.locator('summary').click();
    await change(first.getByRole('button',{name:'Approve flyer'}));
    await admin.getByText(/Sunday tournament · Approved/).waitFor();
    const second=review('Overlapping tournament');
    await second.locator('summary').click();
    await change(second.getByRole('button',{name:'Approve flyer'}));
    await admin.getByText('No spot is available for these dates.',{exact:false}).waitFor();
    await admin.goto(manager);
    const request=review('Overlapping tournament');
    await request.locator('summary').click();
    await request.getByLabel('Notes to contributor').fill('Please pick a later date.');
    await change(request.getByRole('button',{name:'Request changes'}));
    await author.reload();
    await author.getByText('Please pick a later date.').waitFor();
    await author.getByRole('link',{name:'Revise flyer'}).click();
    assert.equal(await author.getByLabel('Flyer title').inputValue(),'Overlapping tournament');
    await author.getByLabel('Start',{exact:true}).fill(new Date(Date.now()+259200000).toISOString().slice(0,10)+'T00:00');
    await author.getByLabel('End',{exact:true}).fill(new Date(Date.now()+345600000).toISOString().slice(0,10)+'T00:00');
    await author.getByRole('button',{name:'Submit for review'}).click();
    await author.getByRole('status').waitFor();
    const prior=await state();
    assert.deepEqual(prior.current.items,[]);
    await change(admin.getByRole('button',{name:'Publish approved flyers'}));
    const live=await state();
    assert.deepEqual(live.current.items.map(item=>item.title),['Sunday tournament']);

    await admin.goto(base+'/wp-admin/post.php?post='+fixture.website_post+'&action=edit');
    await admin.locator('#title').fill('High Pockets Website Ads');
    await admin.locator('input[name="hive_playlist_sources['+fixture.vendor+']"]').check();
    await admin.locator('input[name="hive_playlist_sources['+fixture.community+']"]').check();
    assert.equal(await admin.locator('input[name="hive_playlist_sources['+fixture.outside+']"]').count(),0);
    await admin.locator('[name="hive_website_display[autoplay]"]').uncheck();
    await change(admin.locator('#publish'));
    const code=await admin.locator('.hwads-embed-iframe').first().inputValue();
    assert.match(code,/hive_website_playlist=/);
    const page=await browser.newPage({viewport:{width:1180,height:900}});
    await page.route('http://localhost:9466/carousel-test',route=>route.fulfill({
        contentType:'text/html',body:'<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">'+code,
    }));
    await page.goto('http://localhost:9466/carousel-test');
    const publishedSrc=await page.locator('iframe').getAttribute('src');
    const publishedUrl=new URL(publishedSrc);publishedUrl.searchParams.set('format','json');
    const publishedWebsite=await(await admin.request.get(publishedUrl.toString())).json();
    const communityGroup=publishedWebsite.groups.find(group=>Number(group.id)===fixture.community);
    assert(communityGroup.items.some(item=>item.title==='Sunday tournament'),'Newly published Community placement is missing from the Website publication.');
    const usbPlan=await(await admin.request.get(base+'/community-device-plan.php')).json();
    const usbCommunity=usbPlan.published_playlists.find(source=>Number(source.playlist_id)===fixture.community);
    assert(usbCommunity,'Newly published Community playlist is missing from the USB export.');
    assert.equal(Number(communityGroup.metrics.version),Number(usbCommunity.published_version_id),'Website and USB export use different published Community versions.');
    const sunday=live.current.items.find(item=>item.title==='Sunday tournament');
    assert(sunday&&usbPlan.placement_ids.includes(sunday.placement_id),'The newly published placement is missing from the USB export manifest.');
    const carousel=page.frameLocator('iframe');
    const cards=carousel.locator('.hive-card');
    for (const [width,count] of [[1180,3],[900,2],[390,1],[1180,3]]) {
        await page.setViewportSize({width,height:900});
        await cards.nth(count-1).waitFor();
        await carousel.locator('.hive-card').nth(count).waitFor({state:'detached'});
        assert.equal(await cards.count(),count);
        await page.waitForFunction(() => document.querySelector('iframe').style.aspectRatio==='auto');
        const frame=(await page.locator('iframe').boundingBox());
        assert(frame.height < frame.width*(count===1 ? .7 : .4),JSON.stringify(frame));
    }
    assert(!(await cards.evaluateAll(nodes=>nodes.map(node=>node.getAttribute('aria-label')))).includes('Menu item'));
    // Keep both source playlists visible for the existing one-second impression threshold.
    let impressions=[];
    for (let attempt=0;attempt<20;attempt++) {
        impressions=(await state()).impressions;
        if ([fixture.vendor,fixture.community].every(id=>impressions.some(event=>Number(event.playlist_id)===id && event.source==='client'))) break;
        await page.waitForTimeout(500);
    }
    assert(impressions.some(event=>Number(event.playlist_id)===fixture.vendor && event.source==='client'));
    assert(impressions.some(event=>Number(event.playlist_id)===fixture.community && event.source==='client'));
    const firstTitle=await cards.first().getAttribute('aria-label');
    await carousel.getByRole('button',{name:'Next ad'}).click();
    assert.notEqual(await cards.first().getAttribute('aria-label'),firstTitle);
    const src=await page.locator('iframe').getAttribute('src');
    const endpoint=new URL(src);endpoint.searchParams.set('format','json');
    const data=await(await page.request.get(endpoint.toString())).json();
    assert.deepEqual(data.groups.map(group=>group.metrics.id).sort((a,b)=>a-b),[fixture.vendor,fixture.community].sort((a,b)=>a-b));
    await admin.goto(manager);
    const remove=admin.getByText(/Sunday tournament · Approved/).locator('..');
    await remove.locator('summary').click();
    await change(remove.getByRole('button',{name:'Remove from next publication'}));
    await change(admin.getByRole('button',{name:'Publish approved flyers'}));
    await admin.goto(base+'/wp-admin/post.php?post='+fixture.website_post+'&action=edit');
    await change(admin.locator('#publish'));
    const updated=await(await page.request.get(endpoint.toString())).json();
    assert(!updated.groups.some(group=>group.items.some(item=>item.title==='Sunday tournament')));
    console.log('PASS Community role scoping, private flyer upload, review, overlapping capacity, revision and publication. PASS playlist composition, cross-origin 3/2/1 sizing, source impressions and unchanged embed URL after publishing.');
} catch(error) {
    console.error(admin.url(),(await admin.locator('body').innerText()).slice(-1400));
    throw error;
} finally {
    await browser.close();
}
