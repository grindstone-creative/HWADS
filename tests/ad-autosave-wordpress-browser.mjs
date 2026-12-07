import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const playground = process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js';
const { runCLI } = await import(playground);
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const plugin = process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise');
const divi = process.env.HIVERTISE_TEST_DIVI;
const port = Number(process.env.HIVERTISE_AUTOSAVE_PORT || 9536);
const mount = [{ hostPath: plugin, vfsPath: '/wordpress/wp-content/plugins/hivertise' }];
const steps = [
    { step: 'defineWpConfigConsts', consts: { WP_MEMORY_LIMIT: '256M', WP_DEBUG: false, WP_DEBUG_DISPLAY: false } },
    { step: 'activatePlugin', pluginPath: 'hivertise/hpads.php' },
];
if (divi) {
    mount.push({ hostPath: divi, vfsPath: '/wordpress/wp-content/plugins/divi-builder' });
    steps.unshift({ step: 'activatePlugin', pluginPath: 'divi-builder/divi-builder.php' });
}
const server = await runCLI({ command: 'server', php: '8.5', wp: '6.8', port, login: true, workers: 1, skipBrowser: true,
    mount, blueprint: { steps } });
let browser;
try {
    if (!divi) {
        // Exercise the integration hook without a licensed Divi package.
        await server.playground.mkdir('/wordpress/wp-content/mu-plugins');
        await server.playground.writeFile('/wordpress/wp-content/mu-plugins/divi-availability-fixture.php', "<?php define('ET_BUILDER_VERSION','test');");
    }
    await server.playground.writeFile('/wordpress/ad-autosave-fixture.php', readFileSync(resolve('tests/ad-autosave-wordpress-fixture.php'), 'utf8'));
    browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
    const base = 'http://127.0.0.1:' + port;
    const context = await browser.newContext();
    await context.request.get(base + '/wp-admin/profile.php');
    const fixture = base + '/ad-autosave-fixture.php';
    const response = await context.request.get(fixture);
    assert.equal(response.status(), 200, await response.text());
    const { pid, owner, location, attachments } = await response.json();
    const editor = base + '/wp-admin/post.php?post=' + pid + '&action=edit';
    const read = async (extra = '') => {
        const result = await context.request.get(fixture + '?id=' + pid + extra);
        const text = await result.text();
        assert.equal(result.status(), 200, text);
        assert(text.trim().startsWith('{'), text.slice(0, 1500));
        return JSON.parse(text);
    };
    const page = await context.newPage();
    await page.goto(editor, { waitUntil: 'domcontentloaded' });
    const field = name => page.locator('#post input[name="' + name + '"]:not([form])').inputValue();
    const save = async (content, attachment) => {
        const form = {
            action: 'editpost', post_ID: String(pid), post_title: 'Test ad', content, save: 'Save Changes',
            post_status: 'draft', original_post_status: 'draft',
            hwads_native_nonce: await field('hwads_native_nonce'),
            hwads_revision: await field('hwads_revision'),
            hwads_content_revision: await field('hwads_content_revision'),
            _wpnonce: await field('_wpnonce'),
            'hwads[owner]': 'company:' + owner, 'hwads[locations][]': String(location),
            'hwads[attachment_id]': String(attachment), 'hwads[orientation]': 'auto', 'hwads[active]': '1',
        };
        return context.request.post(base + '/wp-admin/post.php', { form, maxRedirects: 0 });
    };
    const before = await read();
    assert.equal(Number(await field('hwads_content_revision')), before.content_revision);
    const afterAutosave = await read('&autosave=1');
    assert.equal(Number(afterAutosave.autosave_result), pid, 'WordPress must exercise the in-place draft autosave');
    assert.equal(afterAutosave.native_content, '<p>Text from this editor tab</p>');
    const saved = await save(afterAutosave.native_content, attachments[1]);
    assert.equal(saved.status(), 302);
    if (afterAutosave.content_revision !== before.content_revision) {
        assert.match(saved.headers().location, /adpoc_editor_error/, 'The old editor revision should reproduce the warning');
    }
    assert.equal(afterAutosave.content_revision, before.content_revision, 'In-place WordPress autosave advanced the Hivertise revision in the same tab');
    assert.equal(afterAutosave.submission_revision, before.submission_revision, 'Autosave changed the submitted review');
    assert.equal(afterAutosave.body, before.body, 'Autosave overwrote the saved Hivertise landing body');

    assert(!saved.headers().location.includes('adpoc_editor_error'), 'The matching editor tab could not save after its own autosave');
    const persisted = await read();
    assert.equal(persisted.attachment, attachments[1]);
    assert.equal(persisted.body, afterAutosave.native_content);
    assert.equal(persisted.content_revision, before.content_revision + 1);
    console.log('PASS in-place WordPress autosave preserves Hivertise content and approvals; explicit Save applies image and landing text');

    await page.goto(editor, { waitUntil: 'domcontentloaded' });
    const explicit = await read('&another_edit=1');
    assert.equal(explicit.body, '<p>Text from an explicit Divi-side edit</p>');
    assert.equal(explicit.content_revision, persisted.content_revision + 1, 'An explicit WordPress save outside the Hivertise form should still synchronize');
    const rejected = await save('<p>Older tab’s unsaved text</p>', attachments[0]);
    assert.equal(rejected.status(), 302);
    assert.match(rejected.headers().location, /adpoc_editor_error/);
    const guarded = await read();
    assert.equal(guarded.body, explicit.body);
    assert.equal(guarded.attachment, attachments[1]);
    await page.goto(rejected.headers().location, { waitUntil: 'domcontentloaded' });
    assert.equal(Number(await field('hwads_content_revision')), explicit.content_revision);
    console.log('PASS an explicit edit still advances the revision and protects newer work from an older tab');
} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
