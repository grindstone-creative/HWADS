import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const { runCLI } = await import(process.env.HIVERTISE_PLAYGROUND || '/private/tmp/hive-native-wp/node_modules/@wp-playground/cli/index.js');
const { chromium } = await import('/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs');
const plugin = process.env.HIVERTISE_TEST_PLUGIN || resolve('plugin/hivertise');
const divi = process.env.HIVERTISE_TEST_DIVI;
const port = Number(process.env.HIVERTISE_SAVE_PORT || 9570);
const mount = [{ hostPath: plugin, vfsPath: '/wordpress/wp-content/plugins/hivertise' }];
const steps = [
    { step: 'defineWpConfigConsts', consts: { WP_MEMORY_LIMIT: '256M', WP_MAX_MEMORY_LIMIT: '256M' } },
    { step: 'activatePlugin', pluginPath: 'hivertise/hpads.php' },
];
if (divi) {
    mount.push({ hostPath: divi, vfsPath: '/wordpress/wp-content/plugins/divi-builder' });
    steps.push({ step: 'activatePlugin', pluginPath: 'divi-builder/divi-builder.php' });
}
const server = await runCLI({ command: 'server', php: '8.3', wp: '6.8', port, login: true, workers: 1, skipBrowser: true,
    mount, blueprint: { steps } });

let browser;
try {
    await server.playground.writeFile('/wordpress/ad-save-fixture.php', readFileSync(resolve('tests/qr-position-save-fixture.php'), 'utf8'));
    if (!process.env.HIVERTISE_SAVE_NO_CACHE_SIMULATION) {
        // Simulate a hosting cache reusing a successful editor page by its URL.
        await server.playground.mkdir('/wordpress/wp-content/mu-plugins');
        await server.playground.writeFile('/wordpress/wp-content/mu-plugins/save-cache-fixture.php', `<?php
            add_action('load-post.php', function () {
                if ($_SERVER['REQUEST_METHOD']!=='GET'||($_GET['message']??'')!=='1'||
                    !current_user_can('manage_options')||get_post_type(absint($_GET['post']??0))!=='hpads_placement') return;
                $path='/tmp/hivertise-editor-'.hash('sha256',$_SERVER['REQUEST_URI']).'.html';
                if (is_file($path)) { readfile($path); exit; }
                ob_start(function ($html) use ($path) { file_put_contents($path,$html);return $html; });
            }, 0);
        `);
    }
    browser = await chromium.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();
    const base = 'http://127.0.0.1:' + port;
    await page.goto(base + '/wp-admin/profile.php');
    const fixture = base + '/ad-save-fixture.php';
    const read = async (query) => {
        const response = await context.request.get(fixture + query);
        const raw = await response.text();
        assert.equal(response.status(), 200, raw);
        return JSON.parse(raw);
    };
    const f = await read('?mode=managed&native_published=1');
    const editor = base + '/wp-admin/post.php?post=' + f.pid + '&action=edit';
    const state = () => read('?ad=' + f.ad + '&playlist=' + f.playlist + '&prior=' + f.version);
    const revision = async (target = page) => Number(await target.locator('#post [name="hwads_content_revision"]').inputValue());
    const save = async (target = page) => {
        const navigation = target.waitForNavigation({ waitUntil: 'domcontentloaded' });
        await target.locator('#publish').click();
        const result = await navigation;
        return result;
    };


    const redirected = [];
    page.on('response', response => {
        const url = new URL(response.url());
        if (response.request().method() === 'GET' && response.request().redirectedFrom()?.method() === 'POST' &&
            url.pathname === '/wp-admin/post.php' && url.searchParams.has('message')) {
            redirected.push(response.url());
        }
    });

    await page.goto(editor);
    await page.getByRole('checkbox', { name: 'Show company or advertiser logo', exact: true }).uncheck();
    await save();
    assert(await page.getByText('Post updated.', { exact: false }).first().isVisible());

    // A new editing visit, then two saves using the same tab without any reloads.
    await page.goto(editor);
    const original = await state();
    await page.getByRole('checkbox', { name: 'Show page title', exact: true }).uncheck();
    await save();
    assert.doesNotMatch(page.url(), /adpoc_editor_error/);
    const first = await state();
    assert.equal(first.revision, original.revision + 1);
    assert(await page.getByText('Post updated.', { exact: false }).first().isVisible());
    const guest = await browser.newContext();
    await guest.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', url: base }]);
    const landing = await guest.newPage();
    await landing.goto(first.landing);
    assert.equal(await landing.getByRole('heading', { name: 'Ad with a movable QR', exact: true }).count(), 0);
    assert(await landing.locator('.hivertise-landing-media').isVisible());

    await page.getByRole('checkbox', { name: 'Show ad placement on page', exact: true }).uncheck();
    await save();
    const red = page.getByText('Changes were not fully saved.', { exact: true });
    assert.equal(await red.count(), 0, await red.count() ? await red.locator('..').textContent() : '');
    assert(await page.getByText('Post updated.', { exact: false }).first().isVisible());
    const second = await state();
    assert.equal(second.revision, first.revision + 1);
    assert.equal(await revision(), second.revision);
    await landing.goto(second.landing);
    assert.equal(await landing.getByRole('heading', { name: 'Ad with a movable QR', exact: true }).count(), 0);
    assert.equal(await landing.locator('.hivertise-landing-media').count(), 0);
    if (!process.env.HIVERTISE_SAVE_NO_CACHE_SIMULATION) {
        assert.equal(new Set(redirected).size, 3, 'Each successful save should load a different editor URL');
    }

    // A genuine newer edit must still be protected, and recovery survives a reload.
    const other = await context.newPage();
    await other.goto(editor);
    await other.getByRole('checkbox', { name: 'Show page title', exact: true }).check();
    await save(other);
    const newer = await state();
    assert.equal(newer.revision, second.revision + 1);
    await page.getByRole('checkbox', { name: 'Show ad placement on page', exact: true }).check();
    await save();
    await red.waitFor();
    assert.equal((await state()).revision, newer.revision);
    await page.reload();
    await red.waitFor();
    assert.equal(await revision(), newer.revision);
    const recoveredMedia = page.getByRole('checkbox', { name: 'Show ad placement on page', exact: true });
    const recoveredTitle = page.getByRole('checkbox', { name: 'Show page title', exact: true });
    assert(await recoveredMedia.isChecked());
    assert.equal(await recoveredMedia.getAttribute('checked'), 'checked', 'The recovered checkbox must be rendered before JavaScript');
    assert.equal(await recoveredTitle.getAttribute('checked'), null, 'The saved title setting must not flash before recovery');
    const screens = process.env.HIVERTISE_SAVE_SCREENSHOTS;
    if (screens) {
        const panel = page.locator('#submitdiv');
        await panel.screenshot({ path: resolve(screens, 'recovered-save-desktop.png') });
        await page.setViewportSize({ width: 390, height: 844 });
        await panel.screenshot({ path: resolve(screens, 'recovered-save-mobile.png') });
    }
    // Explicitly keep the newer title preference when saving recovered media visibility.
    await page.getByRole('checkbox', { name: 'Show page title', exact: true }).check();
    await save();
    assert.equal(await red.count(), 0);
    const reviewed = await state();
    assert.equal(reviewed.revision, newer.revision + 1);
    await landing.goto(reviewed.landing);
    assert(await landing.getByRole('heading', { name: 'Ad with a movable QR', exact: true }).isVisible());
    assert(await landing.locator('.hivertise-landing-media').isVisible());
    console.log('PASS consecutive same-tab saves, immediate landing updates, and conflict recovery after a genuine newer edit' +
        (divi ? ' with Divi' : ''));

} finally {
    await browser?.close();
    await server[Symbol.asyncDispose]?.();
}
