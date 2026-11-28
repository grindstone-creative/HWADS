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
