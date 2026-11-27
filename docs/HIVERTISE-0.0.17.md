# Hivertise 0.0.17 / Hivertise Box 0.6.10 — WordPress Font Library

November 27, 2026. Installable candidates; not deployed.

## Included

The Ad Editor font dropdown reads installed, published WordPress Font Library faces, including locally installed Google fonts. Each choice names its family, available weight/range and style. Sans serif, Serif and Monospace remain available. Refresh the editor after installing a font. Variable faces use normal 400 when supported, otherwise their nearest bound; this release does not add a variable-font axis editor.

Selected fonts render in native previews, composed featured images, the Quick Ad Editor featured-image compositor, public ad surfaces using the shared renderer, and USB JPEG export. Only selected files load. Exports wait for actual font decoding and fail rather than silently substitute a font. Featured-image failures retain the saved ad and prior image under the existing warning behavior.

Saving accepts only a known installed face identity; client-supplied URLs/CSS are not trusted. Font files must be readable local WOFF2, WOFF, TTF or OTF under WordPress uploads/the configured font directory, no larger than 5 MB, with a matching format signature. Remote-only registrations and unavailable files are excluded. Existing ads selecting a removed face show an unavailable-font option and require a replacement before a new save/publication; immutable issued publications retain their frozen copy.

Publication freezes the selected file into the existing checksum-addressed snapshot store. Draft edits, changing/deleting an installed font, and new publications do not rewrite historical files or event records. Font installation does not publish ads or modify landing-page text, permissions, approval or tracking.

Box 0.6.10 downloads and verifies selected font assets without device credentials on asset requests, serves only locally issued assets, waits for font readiness, and protects active/previous fonts during cleanup. Existing default-font publications remain compatible. Update the Box before publishing custom-font ads to it; older runtimes fall back to generic fonts. This targets the existing standard Box renderer; it does not add overlays to the legacy alternative playback engine.

The canonical Box baseline was reconciled with the existing released updater/dist/hivertise-box-0.6.9.zip (0.6.8/0.6.9 were already allocated outside repository/dist). Its USB writer controls were retained exactly; fonts are the new runtime behavior. Historical pending/box-after-0.6.7 files remain as evidence, not newer source. No drive was formatted or physical Box updated.

## Validation

Temporary actual WordPress 7.1.5/PHP 8.3/SQLite and local Chrome: installed Font Library discovery, selected-face normalization, unknown font/remote/path rejection, immutable snapshot after changing the original, native dropdown selection/save/reopen, actual font decoding, composed featured-image pixels differing from fallback, and USB JPEG output differing from fallback. Existing featured-image browser tests and PNG validation, landing-content and Classic/optional-Divi contract checks run alongside source checks. All 147 runtime unit/integration tests pass, covering checksum caching, no authorization leakage, failed-download last-good preservation, font cleanup protection, local font URLs/MIME and unissued-file denial.

See tests/fonts-wordpress-blueprint.json and tests/fonts-browser.mjs. The fixture obtains a font already shipped with the disposable WordPress theme; no font files, customer media or credentials ship in the plugin ZIP. Local tests do not establish hosting/MySQL, licensed Divi 4.20.4, physical Box font playback or TV/USB formatting behavior. Those remain installation acceptance checks. The actual local Box HTTP server/player also rendered a cached font in Chrome with all external requests blocked (tests/fonts-offline-browser.mjs). All 64 plugin PHP files and changed JavaScript passed syntax checks.

## Install and check

Upload hivertise-0.0.17.zip through Plugins → Add New → Upload Plugin. The separate hivertise-box-0.6.10.zip belongs in Hivertise Player Updates, not WordPress Plugins. Neither package is deployed by building or GitHub synchronization.

1. Open an ad → Elements → select text → Font. Confirm installed family/variant choices appear. Select one, save/reopen and inspect the generated featured image.
2. Publish/update the approved playlist to freeze new font output. Confirm the updated Box renders it after syncing, then repeat offline/reboot.
3. Export the still ad to USB and inspect the generated JPEG on a TV. USB playback remains unmeasured; tracked QR/link actions are separate.
4. Confirm a default-font ad and old published links retain their existing behavior.

## Other pending work (reconciled)

- GA4 and Meta Pixel/event export remains planning only; see GA4-META-INTEGRATION-HANDOFF.md.
- Installed-host acceptance for recent Quick Ad Editor and automatic featured images, permissions, mobile, real media/CORS and licensed Divi remains necessary.
- Physical two-Box attribution, offline/reboot/replacement/display checks and USB writer/TV acceptance remain rollout gates.
- Intermittent freeze/connection-loss diagnosis is conditional on recurrence; no proven root cause or fix is claimed. Green-start/video-lag investigation remains deferred.
- Live WooCommerce checkout/payment lifecycle remains a final acceptance step. The historical isolated commerce foundation is not a current code baseline or proof that current commerce is absent; reconcile its broader pricing/booking requirements separately before further work.
