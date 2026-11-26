# Quick Ad Editor local WordPress checks

Use a disposable WordPress Playground instance. Never run this fixture against a live database.

1. Install @wp-playground/cli and Playwright in a temporary environment. Install its Chromium browser, or set CHROME_BIN to a local Chrome executable. PLAYWRIGHT_MODULE may point to an existing Playwright module.
2. Run `python3 tests/quick-ads/prepare.py` to generate the disposable upload image from the blueprint.
3. Start Playground on port 9443 mounting plugin/hivertise at /wordpress/wp-content/plugins/hivertise, with tests/quick-ads/wordpress-blueprint.json. The blueprint activates Hivertise, creates local sample ads/users and checks field isolation, stale-save rejection and permissions. It contains test-only sample content, not a shipped demo feature.
4. Run quick-ads-browser.mjs, then quick-drop-browser.mjs against that fresh instance. The second script depends on the first script's edits. Screenshots and generated upload.png are ignored by Git.

Checks exercise real WordPress record writes and browser uploads, including actual drag/drop and independent-client updates. WordPress Playground uses SQLite; this does not replace hosting/MySQL or physical Box acceptance.
