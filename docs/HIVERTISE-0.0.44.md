# Hivertise 0.0.44 — adpoc URLs, Website Playlist editor and USB Writer device selection

## Delivered

Generated public embed, QR/visit, signed landing, click, private-preview and plugin-owned admin URLs use `adpoc` in place of the old `hwads`/`hpads` URL prefixes. Existing post types, capabilities, metadata, signatures/grant formats, publication identities and historical data remain unchanged. Native WordPress post-type and admin-page URLs have explicit aliases resolving to existing registrations. Already branded `hive`/`hivertise` routes retain their names. Third-party destination addresses are not rewritten.

Public legacy-link aliases are intentionally not provided. Replace old embed snippets and other copied public links. Re-export USB media containing old query-style QR links; existing physical JPEGs cannot update themselves. Existing saved USB batches also need regenerating for these new QR URLs. Managed Boxes receive refreshed manifest URLs normally.

REST endpoints now use `adpoc/v1`. Authenticated playback and Writer endpoints additionally accept the previous namespace, preserving existing connected clients during transition; the old public embed-reporting route is not retained. Install the plugin before the coordinated Hivertise Box 0.6.15 and USB Writer 1.0.2 clients. No changes to device identities, keys or permissions are required.

Website Playlist source selection immediately fills a main preview and thumbnail strip before save. Thumbnails display the source and resulting website playback order. Preview and public playback share eligibility/interleaving/deduplication logic; sources continue to read current publications and schedules. Desktop, tablet and mobile preview sizes and unsaved display settings are available. Preview is permission/nonce scoped and does not record engagement or expose tracked click navigation.

Arrows and Dots are separate settings, applied immediately to preview and after save to public embeds. Dots identify the active position and support mouse, touch and keyboard selection. Existing playlists default to dots disabled to retain their prior appearance. The public pause/play control has been removed; interaction/hover can pause playback, and reduced-motion preferences remain respected.

The authenticated Writer device-list endpoint returns enabled playback devices at an authorized location, their names and their prepared-export TV labels. It excludes Writers, disabled devices, other locations and private device fields. This supports USB Writer's new-drive formatting/device picker.

## Companion desktop application

USB Writer 1.0.2 is a separate installable desktop package with a dark interface, normal close controls, guided saved connection, location selection, export refresh/explicit selection, offline cache, ZIP/folder/JPEG import, and recent activity. Manual, Detect and confirm, and explicitly authorized Automatic modes share insertion identity checks, format/copy/readback verification and safe unmounting. Automatic mode starts paused and does not authorize erasure by label alone.

**Format new drive** asks for erase confirmation first, then a playback device at the selected location. It formats/labels without copying ads; blank uninitialized removable disks receive one FAT32 data partition. Prepared-export label mappings are honored and conflicts refused. No ad-loaded verification is fabricated for a format-only operation.

Existing heartbeat support is reused. Completed-write history is local in this desktop release; additional per-TV server write receipts and a new screensaver configuration screen are not included. Existing screensaver configuration remains supported, with insertion wake and shared write inhibition.

## Validation

- Temporary local WordPress and Chrome: generated adpoc URLs, native admin aliases, replacement public embed, authenticated old/new Writer location/device/heartbeat routes, wrong-location/key denial, anonymous private-preview denial, and absence of legacy public embed aliases.
- Website Playlist: unsaved source selection, real published ads, source labels, overlap deduplication/order, menu omission, desktop/tablet/mobile previews, independent arrows/dots, active dots, keyboard selection, saved public embed, no pause button and zero preview impressions; public impressions checked separately through the new reporting namespace.
- Tracking regression: versioned QR source attribution/tamper/HEAD handling; embed click, internal and external landing, landing-link click and retry/store-failure handling. Fixed-QR browser checks pass for native/Quick editors, stable TV/source-specific links, publication-gated updates, landing fallback, attribution, tamper rejection and HEAD handling.
- Runtime: 153 tests pass. Writer: 22 tests pass, including corrupt content, drive replacement/removal, explicit erase confirmation, automatic enrollment, no repeated automatic attempt on the same insertion, format-only identity/device checks, blank-drive helper restrictions, close handling and local HTTP request protections. Chrome exercises the dark Writer workflow and narrow layout.
- Engagement aggregation/report rendering: 88 checks pass. PHP/Python syntax, shell installer syntax, package inventory/checksums and source/package parity checked.

No live deployment or physical USB erasure was performed. Actual station installation, formatting permission behavior, drive serial support, hardware copy/removal, screen fit and screensaver wake remain acceptance tests. Original low-memory hardware compatibility is not established by desktop browser tests.
