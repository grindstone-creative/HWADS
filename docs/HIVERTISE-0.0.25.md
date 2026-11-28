# Hivertise 0.0.25 — ad destinations and playlist QR previews

November 27, 2026. Not deployed. No Box update required. Includes 0.0.23 manual Vendor Ads, 0.0.22 device duplication and the released Menu Manager integration. Preserves the released 0.0.24 USB writer update.

## Ad destinations

Quick Ad Editor now has an explicit **Upload destination** control. It selects the only eligible location automatically, uses a compatible selected Location as context, and otherwise requires a destination before uploading. Owner changes rebuild the permitted choices. The All accessible locations filter remains a list filter and no longer silently creates unassigned new uploads.

New individual ads also infer their single eligible location, or the destination of an accessible supplied playlist/location context. Multiple eligible destinations require a choice. Existing location assignments are not expanded or rewritten. The individual editor shows selected destinations in a collapsed Destination locations section; open it for advanced multi-location choices. Existing unassigned ads still need a destination selected there.

The server validates owner/location relationships and user access; the browser selector is not authorization. Approval and playlist assignment/publication remain separate and unchanged. Uploading or saving an ad does not place it in a playlist automatically.

## Playlist canvas QR

The playlist assignment editor already called the shared overlay renderer, but approved snapshots stored no runtime QR URL. The new presentation helper supplies the current matching published item's signed URL. For an unpublished or changed assignment it supplies an authenticated landing preview URL, with **QR preview only** shown beneath the canvas. It does not issue a public tracking grant for an unpublished snapshot or use a different playlist's publication.

Both manual and reservation playlist payloads use this presentation helper. Saved approval snapshots and historical manifests remain unchanged. Existing signed links and player/USB QR generation are unchanged. Canvas rendering does not request a tracking endpoint or create engagement events.

The local browser regression also exposed a legacy reference migration stripping snapshots from managed playlists on the first admin visit. That migration now skips explicitly managed and reservation playlists. It does not repair or invent snapshots already removed by an older run; reselect the approved ad if an unpublished assignment affected by that earlier migration is blank.

## Validation

Temporary actual WordPress/PHP 8.3/SQLite fixtures cover single-location inference, persisted new-ad assignments, explicit playlist context, ambiguous and cross-owner rejection, current-publication signed QR IDs/grants, unpublished preview QR, snapshot and historical-manifest immutability, legacy migration protection, and a QR-enabled ad's USB export plan. Existing manual Vendor Ads, reservation protection, Quick Editor save/permission and featured-image regressions run as fixture prerequisites.

Local Chrome tests cover draft/live playlist QR canvases, destination controls, two actual media uploads appearing in the approved location picker, and unchanged first-party visit/impression counts during preview. PHP/JavaScript syntax, ZIP integrity/source parity and checksum checks accompany packaging. One Chrome run emitted a native page-reveal transition cancellation during rapid navigation after all functional assertions passed; the regression excludes only that exact navigation-cancellation message.

Installed hosting/MySQL, physical USB writing/TV playback and licensed Divi are not validated here. The unrelated generic critical error still requires its fatal-error log if it recurs.

Reproduce with tests/destination-qr-prepare.py, a temporary Playground instance on port 9453 mounting plugin/hivertise, then tests/destination-qr-browser.mjs. Fixtures and diagnostic endpoints are not shipped in the plugin ZIP.

## Test after installation

1. Open the Vendor Ads playlist containing Empire ads 504/508. The saved QR overlay should now appear on the selected canvas. Publish/update after any actual ad or assignment changes.
2. In Quick Ad Editor, select High Pockets as owner. Check Upload destination, upload a new image, then confirm it appears in the location's approved picker after any required approval.
3. Prepare the USB output and confirm the overlay on the resulting file. A physical TV check remains necessary.
