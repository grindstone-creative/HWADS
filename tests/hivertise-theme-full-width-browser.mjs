import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const url = process.env.HIVERTISE_TEST_URL || 'http://127.0.0.1:9463/';
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH });

try {
    const page = await browser.newPage();
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 900 });
        assert.equal((await page.goto(url)).status(), 200);
        const menu = page.getByRole('navigation', { name: 'Primary menu' });
        assert(await menu.getByRole('link', { name: 'Start' }).isVisible());
        assert(await menu.getByRole('link', { name: 'News' }).isVisible());
        const layout = await page.evaluate(() => {
            const rect = (selector) => document.querySelector(selector).getBoundingClientRect().toJSON();
            return {
                viewport: document.documentElement.clientWidth,
                scrollWidth: document.documentElement.scrollWidth,
                border: getComputedStyle(document.querySelector('.site-header')).borderBottomWidth,
                main: rect('#main-content'),
                native: rect('#native-copy'),
                full: rect('#full-block'),
                builder: rect('#builder-section'),
            };
        });
        assert.equal(layout.border, '0px');
        assert.equal(layout.scrollWidth, layout.viewport);
        for (const element of [layout.main, layout.full, layout.builder]) {
            assert.equal(element.left, 0);
            assert.equal(element.right, layout.viewport);
        }
        assert(layout.native.left >= 16 && layout.native.left <= 36);
    }
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.getByRole('navigation', { name: 'Primary menu' }).getByRole('link', { name: 'News' }).click();
    await page.getByRole('heading', { name: 'News post' }).waitFor();
    assert.equal(Math.round((await page.locator('#main-content').boundingBox()).width), 1120);
    console.log('PASS full-width pages, full-bleed blocks, responsive menu without divider, and capped post width');
} finally {
    await browser.close();
}
