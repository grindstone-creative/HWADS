import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js');
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const divi = process.env.HIVERTISE_TEST_DIVI;
assert(divi, 'Set HIVERTISE_TEST_DIVI to an installed copy of Divi Builder.');
const plugin = process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise');
const port = Number(process.env.HIVERTISE_SAVE_PORT || 9583);
const base = 'http://127.0.0.1:' + port;
const server = await runCLI({
    command: 'server', php: '8.3', wp: '6.8', port, login: true, workers: 1, skipBrowser: true,
    mount: [
        { hostPath: plugin, vfsPath: '/wordpress/wp-content/plugins/hivertise' },
        { hostPath: divi, vfsPath: '/wordpress/wp-content/plugins/divi-builder' },
    ],
    blueprint: { steps: [
        { step: 'defineWpConfigConsts', consts: { WP_MEMORY_LIMIT: '256M', WP_MAX_MEMORY_LIMIT: '256M', WP_DEBUG_DISPLAY: false } },
        { step: 'activatePlugin', pluginPath: 'hivertise/hpads.php' },
        { step: 'activatePlugin', pluginPath: 'divi-builder/divi-builder.php' },
    ] },
});

let browser;
try {
    await server.playground.writeFile('/wordpress/ad-save-fixture.php', readFileSync(resolve('tests/qr-position-save-fixture.php'), 'utf8'));
    browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
    const context = await browser.newContext();
    context.setDefaultNavigationTimeout(120000);
    await context.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
    await context.request.get(base + '/wp-admin/profile.php');
    const fixture = base + '/ad-save-fixture.php';
    const read = async query => {
        const response = await context.request.get(fixture + query);
        const body = await response.text();
        assert.equal(response.status(), 200, body);
        return JSON.parse(body);
    };
    const f = await read('?mode=managed&native_published=1&divi_builder=1');
    const editor = base + '/wp-admin/post.php?post=' + f.pid + '&action=edit';
    const state = () => read('?ad=' + f.ad + '&playlist=' + f.playlist + '&prior=' + f.version);
    const page = await context.newPage();

    // Read a real native form, then mirror the backend builder's Save sequence:
    // Divi's authenticated AJAX request followed by WordPress's form without its textarea.
    const form = async target => {
        const fields = await target.locator('#post').evaluate(post =>
            Array.from(new FormData(post, post.querySelector('#publish')), ([name, value]) => [name, String(value)]));
        const params = new URLSearchParams(fields);
        params.delete('content');
        params.set('et_pb_use_builder', 'on');
        params.set('save', 'Update');
        return params;
    };
    const post = body => context.request.post(base + '/wp-admin/post.php', {
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        data: body.toString(),
        maxRedirects: 0,
    });
    const diviSave = async text => {
        const module = (type, content, attrs = {}) => ({ type, attrs, content });
        const layout = [module('et_pb_section', [
            module('et_pb_row', [
                module('et_pb_column', [module('et_pb_text', '<p>' + text + '</p>')], { type: '4_4' }),
            ]),
        ])];
        const response = await context.request.post(base + '/wp-admin/admin-ajax.php', { form: {
            action: 'et_fb_ajax_save',
            et_fb_save_nonce: f.divi_nonce,
            post_id: String(f.pid),
            'options[conditional_tags][is_bfb]': 'true',
            'options[post_type]': 'hpads_placement',
            'options[status]': 'publish',
            modules: JSON.stringify(layout),
        } });
        assert.equal(response.status(), 200, (await response.text()).slice(0, 1000));
        const result = await response.json();
        assert(result.success && result.data.save_verification, JSON.stringify(result));
    };

    await page.goto(editor, { waitUntil: 'domcontentloaded' });
    const initial = await form(page);
    initial.set('hwads[show_page_title]', '1');
    initial.delete('hwads[show_ad_on_page]');
    const first = await post(initial);
    assert.equal(first.status(), 302);
    const success = first.headers().location;
    assert.match(success, /message=1/);
    assert.doesNotMatch(success, /adpoc_editor_error/);
    await page.goto(success, { waitUntil: 'domcontentloaded' });
    const second = await form(page);
    second.delete('hwads[show_page_title]');
    second.set('hwads[show_ad_on_page]', '1');
    const before = await state();
    assert.equal(Number(second.get('hwads_content_revision')), before.revision);

    await diviSave('Layout saved by Divi');
    const afterLayout = await state();
    assert.equal(afterLayout.revision, before.revision + 1);
    assert.match(afterLayout.body, /Layout saved by Divi/);
    assert(afterLayout.show_title);
    assert(!afterLayout.show_media);
    const secondSave = await post(second);
    assert.equal(secondSave.status(), 302);
    assert.doesNotMatch(secondSave.headers().location, /adpoc_editor_error/,
        'The follow-up native save must accept the body-only revision from its Divi save');
    assert.match(secondSave.headers().location, /message=1/);
    await page.goto(secondSave.headers().location, { waitUntil: 'domcontentloaded' });
    const saved = await state();
    assert.equal(saved.revision, afterLayout.revision + 1);
    assert.equal(saved.body, afterLayout.body);
    assert(!saved.show_title);
    assert(saved.show_media);
    assert.notEqual(saved.version, before.version);
    const guest = await browser.newContext();
    await guest.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', url: base }]);
    const landing = await guest.newPage();
    await landing.goto(saved.landing, { waitUntil: 'domcontentloaded', timeout: 120000 });
    assert(await landing.getByText('Layout saved by Divi', { exact: true }).isVisible());
    assert(await landing.locator('.hivertise-landing-media').isVisible());
    assert.equal(await landing.getByRole('heading', { name: 'Ad with a movable QR', exact: true }).count(), 0);

    const older = await form(page);
    await diviSave('A later builder layout');
    const classicBody = new URLSearchParams(older);
    classicBody.set('content', '<p>Older text in another tab</p>');
    const blockedBody = await post(classicBody);
    assert.match(blockedBody.headers().location, /adpoc_editor_error/, 'A stale form containing a body must still be blocked');
    const another = await context.newPage();
    await another.goto(editor, { waitUntil: 'domcontentloaded' });
    const newer = await form(another);
    newer.delete('hwads[show_ad_on_page]');
    const newerSave = await post(newer);
    assert.match(newerSave.headers().location, /message=1/);
    const blocked = await post(older);
    assert.match(blocked.headers().location, /adpoc_editor_error/, 'A newer ad settings change must still be protected');
    const final = await state();
    assert.match(final.body, /A later builder layout/);
    assert(!final.show_media);
    console.log('PASS Divi AJAX followed by a native ad save updates the public landing page and protects newer edits');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
