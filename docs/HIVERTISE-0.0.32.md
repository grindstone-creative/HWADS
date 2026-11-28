# Hivertise 0.0.32 — live QR hotfix

November 28, 2026. Based on released 0.0.31. No device software update or live-site deployment. Pending Writer heartbeat/content reporting is excluded.

## Fixes

- Explicitly updating/publishing a manually managed playlist now refreshes an eligible ad's newer approved external URL, as well as QR visibility and position. Previously, URL-only changes could leave the frozen destination unchanged. Normal location approval, access, orientation and revision checks remain. Existing signed historical publication links retain their original approved destinations; reserved paid placements remain pinned to their booked snapshots.
- The individual visual editor no longer generates a QR encoding “editor preview only” instructions. Unpublished ads show a non-scannable positioning marker. The bulk editor also uses this marker until a published tracked link exists. Export rejects enabled QR payloads without an HTTP(S) destination.
- Bulk editor QR codes can be dragged, resized and moved with arrow keys. Positions save through the existing scoped, revision-checked approval workflow. Existing landing content stays intact.
- Bulk editor guidance explains possible approval, continued live publication during review, and the need to publish the playlist after approval. Removed the timezone/video notices from that guidance.
- Ads list distinguishes Placement type (Advertising, House Content, etc.) from Record type (Template/Placement). It reads the current saved placement type.
- Playlists list adds Current version published, using the actual current publication timestamp and version number. The native WordPress Date column remains separate.
- Download/send rechecks the current published export plan before delivery. A changed publication requires a fresh preview, including when an archive was already prepared. Unchanged plans reuse the same generated ZIP; this adds a lightweight plan check, not another render. Content changing during rendering also prevents delivery of that obsolete batch.

## Updating existing USB content

Install this plugin ZIP. Save the corrected ad, complete approval if required, and Update/Publish each containing playlist. On Export for USB, create a fresh preview and download or send the new export. Replace the existing USB artwork. An already-downloaded image or USB drive cannot be repaired by installing the plugin alone. Scan the new exported image/TV QR and confirm the destination before distributing drives.

## Validation

Temporary WordPress/PHP 8.3/SQLite with local Chrome: native Placement Type save and list; unpublished positioning marker without QR SVG; bulk QR drag/save; approved URL edit through the bulk editor and actual native playlist publication; publication-date/version list; actual JPEG ZIP download, independent QR decode and HTTP redirect to the changed URL; stale prepared export blocked. Fixture checks retain historical destinations and prevent pending destination changes from bypassing approval. Existing USB archive reuse/byte equality and QR geometry/ZIP timestamp regressions pass. PHP/JavaScript syntax, package integrity, exact source parity and checksum are checked.

The tests use synthetic local records and destinations. No customer site or physical Writer/TV was changed. The supplied debug log contains mainly theme/PHP deprecations and no fatal error explaining the QR failure; those unrelated notices are not fixed by this release.
