import assert from 'node:assert/strict';
import { chromium } from '/Users/grindstone/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = process.env.HIVERTISE_TEST_URL || 'http://127.0.0.1:9512';
const browser = await chromium.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
});
try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 960 } });
    await page.goto(base + '/wp-admin/');
    const { pid } = await (await page.request.get(base + '/test-featured.php')).json();
    await page.goto(base + '/wp-admin/post.php?post=' + pid + '&action=edit');
    await page.locator('body.hwads-single-workspace').waitFor();
    const card = page.locator('#normal-sortables #hwads-details .hpads-native-card');
    const fields = card.locator('.hpads-native-fields');
    const owner = fields.getByRole('combobox', { name: 'Owner' });
    const orientation = fields.getByRole('combobox', { name: 'Orientation' });
    const destinations = fields.locator('.hpads-native-destinations');
    await card.waitFor();

    const width = (locator) => locator.evaluate(el => el.getBoundingClientRect().width);
    const innerWidth = card.evaluate(el => {
        const css = getComputedStyle(el);
        return el.clientWidth - parseFloat(css.paddingLeft) - parseFloat(css.paddingRight);
    });
    assert.ok(Math.abs(await width(fields) - await innerWidth) <= 1, 'Ad Details should occupy the full card');
    assert.ok(await width(owner) > 245, 'Owner select should use the available column width');
    assert.equal((await owner.boundingBox()).y, (await orientation.boundingBox()).y);
    assert.ok(Math.abs(await width(destinations) - await width(fields)) <= 1);
    assert.ok(await card.locator('#hwads-choose-media').isHidden());
    const summary = destinations.locator('summary');
    assert.match(await summary.innerText(), /Destination locations/);
    if (!(await destinations.locator('details').evaluate(el => el.open))) await summary.click();
    assert.ok(await destinations.getByText('The destination is selected automatically', { exact: false }).isVisible());
    assert.ok(await destinations.getByRole('group', { name: 'Eligible locations' }).isVisible());

    await page.setViewportSize({ width: 390, height: 760 });
    await page.waitForFunction(() => getComputedStyle(document.querySelector('.hpads-native-fields')).gridTemplateColumns.split(' ').length === 1);
    assert.ok((await orientation.boundingBox()).y > (await owner.boundingBox()).y, 'Narrow panels stack the fields');
    assert.ok(await width(owner) <= await width(fields) + 1);
    assert.ok(await width(destinations) <= await width(fields) + 1);
    assert.equal(await fields.evaluate(el => el.scrollWidth), await fields.evaluate(el => el.clientWidth));

    await page.setViewportSize({ width: 1440, height: 960 });
    const caption = fields.locator('[name="hwads[caption]"]');
    const value = 'Ad Details layout save check ' + Date.now();
    await caption.fill(value);
    const automaticImage = page.locator('#hwads-featured-auto');
    if (await automaticImage.isVisible() && await automaticImage.isChecked()) await automaticImage.uncheck();
    const saved = page.waitForURL(url => ['1', '6'].includes(url.searchParams.get('message')), { waitUntil: 'domcontentloaded', timeout: 40000 });
    await page.locator('#publish').click();
    await saved;
    assert.equal(await caption.inputValue(), value);

    console.log('PASS real WordPress Ad Details: main column, full-width fields, destination disclosure, narrow layout, and saved caption');
} finally {
    await browser.close();
}
