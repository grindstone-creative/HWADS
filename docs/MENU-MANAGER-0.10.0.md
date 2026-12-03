# Menu Manager 0.10.0 — added pages and master section splits

December 3, 2026. Standalone release based on the repository's 0.9.0 source. Hivertise/Box code is unchanged. No site or physical device was deployed or modified.

## New workflow

Add Page opens size selection in an existing menu. Letter portrait/landscape export individual one-page PDFs; TV portrait/landscape and Custom export individual PNGs. Custom allows positive whole pixel dimensions down to 1 × 1. Each page has an independent background and layout.

Pages link master sections by ID and contiguous split boundaries, not copied menu rows. A group's start is derived from its previous boundary and its final block follows through the end. Master item changes, order and prices apply to every linked page. Each group covers its master section once per page. Blocks can be dragged or positioned/sized using pixel fields; split points and font sizes are editable. No automatic shrinking or pagination is introduced.

Layout errors are draft state, not data loss. Before publication the original outputs and every added page are rendered and checked. Errors identify the page and friendly block number and navigate directly to it. Server checks repeat coverage, page boundaries and overlaps, bind measurements to the exact current master row text/order/prices and validate each output's actual type/dimensions. Text glyph measurements come from the local canvas renderer. No server-side fonts or image-rendering service are required.

All output files are written under a new unique revision key before the optimistic state commit. A validation/storage/conflict failure retains the prior published revision; incomplete new files are cleaned up. Historical files are not rewritten or deleted. Added-page current and historical URLs are separate from the original print/TV URLs. Revisions can compare added pages, including an explicit fallback for older revisions that predate a page.

## Compatibility

The existing print/landscape/portrait template data, output filenames, stable URLs, published history and Hivertise TV-asset helper are retained. Existing Hivertise bindings are not repointed to an added page. The normal post-commit menu publication hook still runs after successful validation, so linked original TV outputs continue through existing approvals and content-checksummed cached playback. New page files are not automatically offered or assigned in Hivertise by this standalone release. The read-only page asset helper marks only exact TV PNG dimensions as compatible; compatibility is not approval.

Export/import includes added page layouts and background media and imports as a new draft menu. Older packages without pages still work. Old clients omitting the additive page field preserve an existing page draft; they cannot publish a menu with added pages without rendering those pages. Original 0.9.0 menu/revision viewing remains available.

Limits are explicit resource bounds, not a minimum canvas size: 24 added pages/menu, 100 blocks/page, 16 million pixels/page, 32,767 pixels per axis and 96 million combined page pixels. Background import/export retains the shared 16 MB image limit. Only the standalone Menu Manager version/package changes.

## Verified locally

Temporary WordPress/PHP 8.3/SQLite and local Chrome, starting with the actual installable 0.9.0 ZIP and bundled High Pockets categories/items/prices/logo:

- Published all original outputs on 0.9.0, then upgraded. All three published file byte hashes, stable URLs, history and the existing Hivertise placement record were unchanged by the upgrade.
- Created all five offered sizes through Add Page, including a Custom 1 × 1 canvas. Verified PDF MediaBox orientation and PNG dimensions, including an actual exported 1 × 1 PNG.
- Created two independent Starters pages with 1–5, 6–12 and through-end blocks plus Sauces / Dressings. One added master item flagged overflow on both pages. Draft saves succeeded with errors; each navigation link selected its exact page/block. Resolving one page left the other error intact, and the valid publication advanced every page together.
- Used actual Add section/Split controls to adjust boundaries. Verified every master item appeared exactly once per linked page, current prices matched, and master reordering flowed into the linked blocks.
- Saved an overlap draft. Both the UI and server rejected publication; fabricated zero-size measurements did not bypass server overlap checks. A stale rendered report with a changed master price was rejected. The live revision remained unchanged after failed attempts.
- Compared/downloaded added-page revisions; pre-page history displayed a clear fallback. Original editing remained functional after viewing a page revision.
- Verified independent backgrounds and background image import/export, current/historical page URLs, original Hivertise placement identity/output/destination/schedule preservation, and desktop/mobile fit. Fixed a mobile minimum-width issue found by the background-image test.
- Deactivated Hivertise and successfully published all page types, proving standalone operation. Hivertise was reactivated only in the disposable test instance.
- All four plugin PHP files and edited JavaScript passed syntax checks. The release builder refuses to overwrite a ZIP and verifies file inventory, ZIP integrity, exact source parity and SHA-256.

Fixtures: tests/menu-pages-server.mjs and menu-pages-fixture.php; browser suites menu-pages-browser.mjs, menu-pages-validation-browser.mjs, menu-pages-background-browser.mjs, menu-pages-revisions-browser.mjs and menu-pages-standalone-browser.mjs. The test-only authenticated endpoint is created only in the disposable WordPress instance and is not in the plugin ZIP. Temporary uploads, credentials and logs are excluded.

Live hosting/MySQL, physical printing and physical Hivertise Box acceptance were not tested. The existing Hivertise orientation/approval/offline implementation was not changed; this release does not claim to fix unrelated device or site issues.
