# Hivertise 0.0.23 — manual vendor playlists and editor fixes

November 27, 2026. Not deployed. No Hivertise Box or Menu Manager update required. Preserves 0.0.22 device duplication and 0.0.21 Menu Manager integration.

## Start testing High Pockets

1. Upload hivertise-0.0.23.zip through WordPress Plugins and replace the existing Hivertise installation.
2. Edit the High Pockets venue/company. Set **New Vendor Ads playlists** to **Manually managed (no credits or reservations)** and save. New companies default to manual management; this choice applies to newly created Vendor Ads playlists at the company's locations.
3. Open the existing High Pockets Vendor Ads playlist. In Playlist Settings, choose **Switch to manual management**. Save any unsaved edits first. The playlist reloads into the ordinary ad-selection manager.
4. Select an empty position, choose an eligible ad, and publish/update the playlist. Ads still require normal location approval and obey their schedules. Then prepare the USB output as usual.

The company default does not silently change existing playlists. Each existing Vendor Ads playlist has an explicit management switch. No location-level or global billing override is needed.

## Switching later

**Switch to reservations** restores the reservation editor for that playlist. Manual assignments remain saved but do not become paid reservations or spend credits. Existing published delivery is retained until the playlist is published/updated; publishing reservation mode uses its eligible reservations. Return to manual management to use the saved manual assignments again. This is a reversible configuration switch, not a credit migration.

Switching to manual management is blocked while any active or held reservations exist for the playlist. Resolve those through the reservation workflow first. Historical reservations, credit balances/transactions, ad records, immutable publications and metrics are not deleted or rewritten. The switch checks access, nonce, current revision and reservations under the existing inventory and playlist locks.

## Editor fixes

- Landing visibility checkboxes no longer inherit the External URL field's full-width rule.
- Quick Ad Editor now renders the saved QR and other overlays on its preview and updates the QR switch immediately before save. The preview canvas fits its image/video orientation within the preview bounds without covering controls, including mobile. This is a preview only and does not issue engagement events.

## Validation

Disposable WordPress/PHP 8.3/SQLite fixtures exercise normal approved-ad selection and publication in a manual Vendor Ads playlist, inclusion in the USB export plan, both company defaults through native playlist creation, persistence of manual Vendor Ads settings, switches both ways, unchanged saved assignments/publication references, stale and unauthorized rejection, held-reservation blocking and historical-reservation preservation. Existing Quick Editor save/permission and featured-image regression fixtures also run.

Local Chrome exercises management links, company default save, sidebar checkbox geometry, and QR preview toggling at desktop and mobile widths. PHP and JavaScript syntax checks, source/package parity, ZIP integrity and checksum are required for the packaged build.

Installed hosting/MySQL locking, physical USB writing/TV playback and licensed Divi were not exercised here. The previously reported generic WordPress critical error has no supplied fatal-error trace and is not claimed fixed; capture debug.log if it recurs.

Reproduce: python3 tests/manual-vendor-prepare.py /private/tmp/manual-vendor-blueprint.json, then run the temporary Playground server with that blueprint and plugin/hivertise mounted at /wordpress/wp-content/plugins/hivertise. Run tests/manual-vendor-browser.mjs against port 9452 (or HIVERTISE_TEST_URL).
