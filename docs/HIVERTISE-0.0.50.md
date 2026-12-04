# Hivertise 0.0.50

Published playlist versions now remain the source for the public Website playlist and every generated USB export. Website playlists keep the exact ad order and source attribution captured at publication; changes to a source playlist appear publicly after the Website playlist is republished. USB export manifests identify the selected published playlist versions, included placement IDs, device, export ID, fingerprint and creation time. Device pages show current published versions, latest generated exports and installed export receipts, with a clear update status. Historical exports remain downloadable. Heartbeats report the latest published version IDs while preserving the existing device API.

Locations continue to start with Vendor Ads, Menus & Promo, Community and Website playlists. Published playlists can include other published playlists at the same location. Missing, unpublished, cross-location and circular references are rejected.

## Checks

- Local WordPress and browser checks passed for Website preview and publication, playlist listing, Community publication to the Website and device export, device export history/download, export metadata, receipts, and Writer API compatibility.
- USB Writer model and simulated-drive suite passed. Hivertise Box sync tests passed; the existing client API remains backward compatible.
- JavaScript and Python syntax checks and `git diff --check` passed.
- Native image-generation tests are skipped on this Mac because their platform libraries are installed by the Writer installer. Physical USB write/readback and live Hivertise Box playback were not available for this check.
- No site or device was deployed or changed.
