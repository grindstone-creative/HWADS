import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js');
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const port = Number(process.env.HIVERTISE_REVIEW_PORT || 9544);
const base = 'http://127.0.0.1:' + port;
const mode = process.env.HIVERTISE_REVIEW_MODE || 'legacy';
const screenshots = process.env.HIVERTISE_REVIEW_SCREENSHOTS || '/private/tmp/hivertise';
mkdirSync(screenshots, { recursive: true });
const server = await runCLI({
    command: 'server', php: '8.5', wp: '6.8', port, login: true, skipBrowser: true, workers: 1,
    mount: [{ hostPath: process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise'), vfsPath: '/wordpress/wp-content/plugins/hivertise' }],
    blueprint: { steps: [{ step: 'activatePlugin', pluginPath: 'hivertise/hpads.php' }] },
});
let browser;
try {
    await server.playground.writeFile('/wordpress/ad-review-drafts-fixture.php', readFileSync(resolve('tests/ad-review-drafts-fixture.php'), 'utf8'));
    browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
    const admin = await browser.newContext();
    await admin.request.get(base + '/wp-admin/profile.php', { timeout: 15000 });
    const fixture = base + '/ad-review-drafts-fixture.php';
    const json = async response => {
        const text = await response.text();
        assert.equal(response.status(), 200, text);
        assert(text.trim().startsWith('{'), text.split('{')[0].slice(0, 1000));
        return JSON.parse(text);
    };
    const { id, pid, owner, location, playlist, attachment, author, reviewer, outsider, iframe } = await json(await admin.request.get(fixture + '?mode=' + mode, { timeout: 20000 }));
    const state = async () => json(await admin.request.get(fixture + '?ad=' + id + '&playlist=' + playlist, { timeout: 15000 }));
    const live = record => record.version.items[0].landing.description;
    const initial = await state();
    assert.match(live(initial), /First public landing/);

    const userPage = async ({ cookies }, viewport) => {
        const context = await browser.newContext({ viewport });
        await context.addCookies([
            { name: 'playground_auto_login_already_happened', value: '1', url: base },
            ...Object.entries(cookies).map(([name, value]) => ({ name, value, url: base })),
        ]);
        return context.newPage();
    };
    const edit = await userPage(author, { width: 1440, height: 950 });
    const review = await userPage(reviewer, { width: 390, height: 844 });
    const foreign = await userPage(outsider, { width: 1000, height: 850 });
    const editor = base + '/wp-admin/post.php?post=' + pid + '&action=edit';
    const queue = base + '/wp-admin/admin.php?page=hpads-approvals';
    const reviewUrl = queue + '&review=' + id;
    const view = async (page, url) => page.goto(url, { waitUntil: 'domcontentloaded' });
    const save = async (content,page=edit) => {
        await view(page, editor);
        await page.locator('#post').waitFor();
        const form = await page.locator('#post').evaluate(node => Object.fromEntries(new FormData(node)));
        delete form._wp_http_referer;
        Object.assign(form, {
            action: 'editpost', post_ID: String(pid), post_title: 'Draft workflow ad', content: '<p>' + content + '</p>',
            save: 'Save Draft', 'hwads[owner]': 'advertiser:' + owner, 'hwads[locations][]': String(location),
            'hwads[attachment_id]': String(attachment), 'hwads[orientation]': 'horizontal', 'hwads[active]': '1',
        });
        const response = await page.request.post(base + '/wp-admin/post.php', { form, maxRedirects: 0 });
        assert.equal(response.status(), 302, (await response.text()).slice(0, 1800));
        assert.doesNotMatch(response.headers().location, /editor_error/);
        await view(page, editor);
    };
    const click = async (page, name) => {
        const form = await page.getByRole('button', { name, exact: true }).evaluate(button => ({
            url: button.form.getAttribute('action'), body: Object.fromEntries(new FormData(button.form, button)),
        }));
        assert.equal(new URL(form.url, base).pathname, '/wp-admin/admin-post.php', form.url);
        const response = await page.request.post(base + '/wp-admin/admin-post.php', { form: form.body, maxRedirects: 0, timeout: 20000 });
        assert.equal(response.status(), 302, (await response.text()).slice(0, 2100));
        await view(page, response.headers().location);
    };
    const reviewForm = async () => review.locator('form').filter({ has: review.getByRole('button', { name: 'Approve Revision', exact: true }) })
        .evaluate(node => ({ body: Object.fromEntries(new FormData(node)) }));

    await save('Offer submitted for review');
    assert.match((await state()).draft, /Offer submitted/);
    await click(edit, 'Submit for Review');
    await view(review, queue);
    await review.getByRole('link', { name: 'Review Ad', exact: true }).click();
    await review.getByRole('button', { name: 'Approve Revision', exact: true }).waitFor();
    const originalReview = await reviewForm();
    const preview = await review.getByRole('link', { name: 'Preview Submitted Landing Page' }).getAttribute('href');
    const rendered = await review.request.get(preview);
    assert.equal(rendered.status(), 200);
    assert.match(await rendered.text(), /Offer submitted for review/);
    assert.equal((await foreign.request.get(preview)).status(), 403);

    await save('Private newer offer');
    const pending = await state();
    assert.match(pending.submitted, /Offer submitted for review/);
    assert.match(pending.draft, /Private newer offer/);
    assert.equal(pending.version.version_id, initial.version.version_id);
    assert.equal(pending.paid?.version_id,initial.paid?.version_id);
    assert.match(live(await state()), /First public landing/);
    assert(await edit.getByRole('button', { name: 'Replace Submission' }).isVisible());
    assert(await edit.getByRole('button', { name: 'Withdraw Submission' }).isVisible());
    await edit.screenshot({ path: resolve(screenshots, mode + '-draft-desktop.png'), fullPage: true });
    assert(await review.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
    await review.screenshot({ path: resolve(screenshots, mode + '-review-mobile.png'), fullPage: true });

    await click(review, 'Approve Revision');
    assert.match(await review.locator('body').innerText(), /Approved/);
    const published = await state();
    assert.match(live(published), /Offer submitted for review/);
    assert.notEqual(published.version.version_id,initial.version.version_id);
    assert.notEqual(published.website.version_id,initial.website.version_id);
    assert.equal(published.website.items[0].source_version_id,published.version.version_id);
    if (mode==='managed') {
        const oldPaid=initial.paid.items[0], paid=published.paid.items[0];
        assert.match(paid.landing.description,/Offer submitted for review/);
        for (const field of ['start_utc','end_utc','slot_reservation_id','slot_assignment_id']) {
            assert.equal(paid[field],oldPaid[field],field);
        }
    }
    assert.match(published.draft, /Private newer offer/);
    assert(published.version.items[0].placement_revision < published.revision);
    const visitor = await userPage({cookies:{}},{width:1280,height:800});
    assert.match(await (await visitor.request.get(initial.landing)).text(),/First public landing/);
    await visitor.route(base+'/venue-test.html',route=>route.fulfill({contentType:'text/html',body:iframe}));
    await view(visitor,base+'/venue-test.html');
    const [landing]=await Promise.all([
        visitor.waitForEvent('popup'),visitor.frameLocator('iframe').locator('a[href*="adpoc_embed_click"]').first().click(),
    ]);
    await landing.getByText('Offer submitted for review',{exact:true}).waitFor();
    assert.equal(new URL(landing.url()).searchParams.get('pub'),String(published.version.version_id));

    await view(edit, editor);
    await click(edit, 'Submit for Review');
    await view(review, reviewUrl);
    const withdrawn = await reviewForm();
    await click(edit, 'Withdraw Submission');
    assert.equal((await state()).submitted, null);
    assert.match((await state()).draft, /Private newer offer/);
    await view(review, queue);
    assert(await review.getByText('No matching approvals.', { exact: true }).isVisible());
    await click(edit, 'Submit for Review');
    await view(review, reviewUrl);
    const resubmitted = await reviewForm();
    assert.equal(resubmitted.body.review_revision, withdrawn.body.review_revision);
    assert.notEqual(resubmitted.body.review_token, withdrawn.body.review_token);
    for (const old of [originalReview, withdrawn]) {
        const rejected = await review.request.post(base + '/wp-admin/admin-post.php', { form: { ...old.body, decision: 'approved' }, maxRedirects: 0 });
        assert.match(await rejected.text(), /submission changed/i);
    }
    await save('Replacement offer');
    await click(edit, 'Replace Submission');
    await view(review, reviewUrl);
    const replacement = await reviewForm();
    assert.notEqual(replacement.body.review_revision, resubmitted.body.review_revision);
    assert.match((await state()).submitted, /Replacement offer/);
    assert.match(live(await state()), /Offer submitted for review/);
    const superadmin=await admin.newPage();
    await save('Automatically approved landing',superadmin);
    assert.match(live(await state()),/Automatically approved landing/);

    const list=await admin.newPage({viewport:{width:1280,height:800}});
    await view(list,base+'/wp-admin/edit.php?post_type=hpads_playlist');
    const current=(await state()).version;
    const row=list.locator('.wp-list-table tbody tr').filter({has:list.locator('.row-title').filter({hasText:/^Draft workflow playlist$/})});
    const status=row.locator('.column-hpads_state');
    assert.match(await status.textContent(),new RegExp('Published version #'+current.version_id));
    assert.equal(await status.locator('time').getAttribute('datetime'),current.published_at);
    await list.screenshot({path:resolve(screenshots,mode+'-published-playlists-desktop.png')});
    await list.setViewportSize({width:390,height:844});
    await row.getByRole('button',{name:/Show more details/}).click();
    assert(await status.locator('time').isVisible());
    await list.screenshot({path:resolve(screenshots,mode+'-published-playlists-mobile.png')});
    console.log('PASS ' + mode + ' WordPress draft, review, publish, withdraw, resubmit, replacement, stale-review protection, and desktop/mobile controls');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
