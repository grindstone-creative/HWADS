import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const base = process.env.HIVERTISE_TEST_URL || 'http://127.0.0.1:9468';
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH });
try {
    const page = await browser.newPage();
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 900 });
        for (const [title, media] of [[1, 1], [1, 0], [0, 1], [0, 0]]) {
            const response = await page.goto(`${base}/shared-ad-tests/landing-layout.php?case=${title}${media}`, { waitUntil: 'domcontentloaded' });
            assert.equal(response.status(), 200);
            assert.equal(await page.locator('.shared-title').count(), title);
            assert.equal(await page.locator('.shared-media').count(), media);
            assert.equal(await page.locator('.shared-shell').count(), Number(Boolean(title || media)));
            assert.equal(await page.locator('.old-content-row, .old-title, .old-media').count(), 0);
            assert.equal(await page.getByRole('heading', { name: 'Frozen Divi body', exact: true }).count(), 1);
            if (media) {
                const image = page.getByAltText('Ad creative');
                assert(await image.isVisible());
                const measured = await image.evaluate(async el => {
                    await el.decode();
                    return { width: el.getBoundingClientRect().width, natural: el.naturalWidth,
                        row: el.closest('.shared-media').getBoundingClientRect().width };
                });
                assert(measured.width <= measured.row && measured.width <= 760 && measured.width <= measured.natural);
            }
        }
    }
    console.log('PASS: four checkbox combinations in desktop and mobile WordPress previews');
} finally {
    await browser.close();
}
