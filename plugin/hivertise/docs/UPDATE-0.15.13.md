# HWADS 0.15.13 — selective import and export

Import / Export can select individual venues, locations, advertisers, playlists, templates or placements. Export previews identify selected records, related content and required owners/locations before download. A whole-content option remains available.

Selecting a venue or location includes its content. Selecting a playlist includes its placements (including inactive or removed saved placements), source templates and media. Required parent locations do not pull unrelated playlist assignments or sibling content into the export. Selecting a template includes its owner and required media, rather than the owner's entire library. Supported HWADS placement/playlist shortcodes bring their referenced content with them.

Uploaded bundles offer record selection before import, followed by a final action preview. Imports can reuse existing venues, locations and advertisers; choosing a location automatically uses its venue. Existing destination records, settings and live publications are not overwritten. Playlists and placements are imported as independent unpublished content. No append-to-existing-playlist operation is included.

Repeat imports can skip prior records for the same destination or create another copy. Related media is copied only for newly created content. Destination/content changes invalidate stale previews. Conflicting destination venues are rejected. Existing limits, administrator-only access, nonce checks, checksums, rollback and credential/publication exclusions remain in place.

Validation: 14 focused selection/destination checks; the existing full bundle roundtrip, media, rollback and public playback regression suite; a real-browser selected-playlist download and upload → select → map destination → review → import flow; and PHP syntax for all 37 plugin files. Package integrity and source parity verified.

Plugin-only update; no Hivertise Box update required. No live installation performed.
