# Hivertise 0.0.45 — Device playlist delivery and location playlists

Coordinated packages: Hivertise 0.0.45, USB Writer 1.0.7, Hivertise Box 0.6.16. Install the plugin first, then update clients. No deployment is performed by this release.

## Device export workflow

USB exports belong to each playback device, reached from its device editor, with a Device / USB exports tab. The history uses a WordPress-style list table showing generated date, content version, drive label, size and download. Five completed exports are retained per device; the newest is recommended. Downloads reuse the saved bytes and do not render artwork again. Missing saved files or changes to published content, assignment, rotation, orientation or currently eligible slides enable generation again. Unpublished edits do not become export content. A metadata-only device-name edit does not require regeneration.

The old standalone Export for USB menu is removed. Location-wide batch endpoints remain available for installed older clients during the coordinated update, but new device exports are not silently represented as a replacement legacy location batch. Old Writer clients must be updated to use the new device histories. Existing generated location batches and old packages are preserved.

The website and native Writer follow the same canvas dimensions, overlay layout, QR geometry and numbered JPEG ZIP contract. The website browser or native desktop renderer prepares the device's published rotation; the server verifies and stores the completed artifact. This is not a server-side image-rendering service. Writer exports remain image-only, including existing featured-image behavior for video placements.

Transfers use individually acknowledged 256 KB chunks, bounded request times, visible progress, checksum/ZIP validation and a final published-content comparison. Interrupted or incomplete transfers never become available exports. Chunk and completion retries are idempotent. An unchanged prepared archive is reused for a transport retry. Abandoned partial files are cleaned after two hours when WordPress scheduled maintenance runs. Retention removes evicted artifact files, not source playlists, publications or tracking.

USB Writer can generate changed exports for one selected device or every enabled device at the chosen authorized location. It reuses current server exports, downloads selected retained versions, verifies each ZIP, and stages the selected content locally before drive writing. Multiple devices receive stable, unique TV-01 through TV-99 labels. The generation and retained-version selectors are integrated into the native property/content area, preserving one overall scroll. Chromium is not required.

Downloaded, physically installed and failed USB write reports are distinct. Only a successful format/copy/read-back/unmount operation queues an installed report. Offline reports remain private on the station and retry later. A failed attempt does not erase the last successful write report. These are Writer observations; they do not prove that a USB drive was subsequently inserted into a TV.

The maintenance command `hwads-control.py usb --check` now checks device exports rather than the retired location-batch workflow. `--device ID` narrows it to one playback device. Generation happens in the Writer interface; the check command downloads and validates prepared files temporarily and never writes a drive.

## Connected playback

The same device content identity is included in the authenticated playback manifest and heartbeat response. Check-ins return the desired version. Boxes report downloaded and actually playing versions separately; a successful connection alone never marks an update installed. The sync client fetches a newly announced version, verifies all media, and atomically activates the complete playlist. Browser and mpv playback report the identity carried by the item they actually loaded. Existing playback rereads between ads, so playlist activation does not require an app close or power cycle. Failed downloads preserve the last complete playlist. Existing managed software-update/rollback behavior remains in place; this release does not require a new software-update mechanism.

## Location playlists

Website playlists appear alongside screen playlists in the location/venue Playlists list, with a Type column. Their separate global menu entry is removed. Existing Website records, editor settings, URLs and embeds are preserved. Search, sorting, pagination and editor links remain in the location context.

Each newly created location receives Vendor Ads, Menus & Promo, Community and Website. The Website record selects the three standard screen playlists as its sources. Empty screen playlists remain drafts and are not automatically published. Vendor management follows the company's existing manual/reservation default. Setup is idempotent and retries after a reported partial failure; existing locations are not automatically backfilled or renamed. Community retains its existing named sections, scheduled flyer submissions and directly assigned ads; no new nested-playlist protocol is introduced.

## Validation

Local WordPress and Chrome checks cover generation, saved-file reuse, exact Writer download parity, scoped access, forged tokens, five-version retention, evicted-file cleanup, idempotent transfer retries, separate USB delivery reports, automatic location defaults, and combined location playlist navigation. Existing Website preview, responsive controls, independent arrows/dots, save/embed and authenticated old/new namespace checks are retained. The 35 native Writer tests and real GTK smoke checks cover corrupt-download preservation, verified/failed physical-write observations, private credentials, unauthorized generation and labels above TV-09. The 155 Box tests cover atomic publication activation, failed-download retention, actual-play version reporting and heartbeat-discovered updates.

Physical formatting, launcher behavior and write reporting must still be accepted on pi007. Connected Box behavior is tested locally because target hardware is unavailable. Live hosting/WAF behavior, external asset origins, and the live database remain acceptance checks. Native rendering parity checks cover image fit, text backgrounds, portrait/landscape output and independently decoded QR destinations. Font rasterization and JPEG bytes may differ between the native and website rendering engines; a saved export is immutable and downloaded byte-for-byte by both clients. Writer-side generation intentionally accepts artwork only from the configured HTTPS site's origin and rejects redirects; externally hosted artwork must be made available on the Hivertise site or generated using the website workflow. No live credentials, customer content or production logs are included.

Older automatic-write authorizations must be reconfirmed when first used with device-mapped exports. A drive authorization is bound to the device as well as its stable serial and TV label. Existing TV labels from saved location batches are preserved when assigning device histories.
