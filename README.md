# Hivertise

Released the company Pricing tab, global per-second defaults and Today engagement filter in 0.0.37. Remaining approved work is tracked in [Distribution Amendment 01](pending/distribution-amendment-01.md).

Current packaged source: **Hivertise 0.0.78**, **USB Writer 1.0.19**, **Hivertise Box 0.6.18**, **Hivertise theme 1.0.5**, and **Site Identity 1.0.0**.

The current plugin source is `plugin/hivertise/`. It replaces the retired `plugin/hpads/` development snapshot; internal HPADS class/API/database names remain for compatibility. Old HWADS version numbers in historical documentation do not identify the current Hivertise release.

## Installable packages

- [Hivertise 0.0.78](dist/hivertise-0.0.78.zip). Redesigned Engagement with an overview and separate reports for playback, websites, and QR and landing-page activity. [Checksum](dist/hivertise-0.0.78.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.78.md).

- [Hivertise 0.0.75](dist/hivertise-0.0.75.zip). Adds bulk Archive and Restore to Ads. [Checksum](dist/hivertise-0.0.75.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.75.md).

- [Hivertise 0.0.74](dist/hivertise-0.0.74.zip). Scans by photo, Ad Rotation with per-creative engagement, weighted website starts, and automatic playlist cleanup when archiving. [Checksum](dist/hivertise-0.0.74.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.74.md).

- [Hivertise 0.0.73](dist/hivertise-0.0.73.zip). Archive and restore expired ads directly from the Ads list. [Checksum](dist/hivertise-0.0.73.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.73.md).

- [Hivertise 0.0.72](dist/hivertise-0.0.72.zip). Adds single-placement photo albums, image sizing and an option to include every album photo in a USB export. [Checksum](dist/hivertise-0.0.72.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.72.md).

- [Hivertise 0.0.71](dist/hivertise-0.0.71.zip). Applies older approved ad end dates to published playlists and shows playback status in the Ads list. [Checksum](dist/hivertise-0.0.71.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.71.md).
- [Hivertise 0.0.70](dist/hivertise-0.0.70.zip). Fixes consecutive ad saves when Divi saves the layout before WordPress submits the landing-page settings. [Checksum](dist/hivertise-0.0.70.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.70.md).
- [Hivertise 0.0.69](dist/hivertise-0.0.69.zip). Keeps a successful ad save from being reported as a conflict when WordPress updates the same post again during that save. [Checksum](dist/hivertise-0.0.69.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.69.md).
- [Hivertise 0.0.68](dist/hivertise-0.0.68.zip). Names per-TV exports with the TV label and short Export ID. [Checksum](dist/hivertise-0.0.68.zip.sha256) · [Release notes](docs/HIVERTISE-0.0.68.md).
- [Hivertise 0.0.67](dist/hivertise-0.0.67.zip). Fixes stale ad editor pages after a save and shows recovered landing-page settings as soon as the form loads. [Checksum](dist/hivertise-0.0.67.zip.sha256) · [Release notes and validation](docs/HIVERTISE-0.0.67.md).
- [Hivertise 0.0.66](dist/hivertise-0.0.66.zip). Saves QR changes without interference from retired Menu Block fields. Refreshes automatically generated featured images and shows published QR codes on landing-page ad artwork. [Checksum](dist/hivertise-0.0.66.zip.sha256) · [Release notes and validation](docs/HIVERTISE-0.0.66.md).
- [Hivertise 0.0.65](dist/hivertise-0.0.65.zip). Approved ad changes update live playlists automatically. USB exports show actual playlist names, matching Writer playlist IDs, and collapsible history. The Ads, Playlists, and Engagement lists are easier to scan. [Checksum](dist/hivertise-0.0.65.zip.sha256) · [Release notes and validation](docs/HIVERTISE-0.0.65.md).
- [Hivertise 0.0.64](dist/hivertise-0.0.64.zip). Apply a single replacement directly, add multiple ads from the fixed picker footer, and open landing-page link details from Engagement. [Checksum](dist/hivertise-0.0.64.zip.sha256) · [Release notes and validation](docs/HIVERTISE-0.0.64.md).
- [Hivertise 0.0.62](dist/hivertise-0.0.62.zip) — prevents approval/status-only updates from causing false ad-save conflicts while still detecting newer authored content. [Release notes and validation](docs/HIVERTISE-0.0.62.md). SHA-256: `ffb38a43aa0339e0226af842aef1593f540729b1a12212991af98cf0fbed03a2`.
- [Hivertise 0.0.59](dist/hivertise-0.0.59.zip) — Divi Theme Builder templates for company and location profile pages, with Hivertise profile shortcodes and privacy safeguards. [Release notes and validation](docs/HIVERTISE-0.0.59.md). SHA-256: `a6e377967c86f2b88f5c6d5d765d828913590be570afe541a78cb89651f5b0bc`.
- [Hivertise 0.0.60](dist/hivertise-0.0.60.zip) — restores saved Classic Editor copy on ad landing pages when a legacy publication has a blank text field, without leaking drafts. [Release notes and validation](docs/HIVERTISE-0.0.60.md).
- [Hivertise 0.0.61](dist/hivertise-0.0.61.zip) — keeps signed, version-pinned landing links on the ad’s native permalink and renders plain editor copy outside Divi’s builder-only filters. [Release notes and validation](docs/HIVERTISE-0.0.61.md). SHA-256: `02aa864444a81042fd64b1ce64c315517dcc5100b2499b8118a84ccc8444d9d7`.

- [USB Writer 1.0.19](dist/usb-writer-1.0.19.zip). Check for updates downloads the latest playlists for the property. Download selected playlist handles individual TVs. [Checksum](dist/usb-writer-1.0.19.zip.sha256) · [Release notes](docs/USB-WRITER-1.0.19.md).
- [USB Writer 1.0.18](dist/usb-writer-1.0.18.zip) — keeps the alphanumeric playlist ID visible at the start of every version choice. [Setup and acceptance notes](writer/README.md).
- [USB Writer 1.0.18 release notes](docs/USB-WRITER-1.0.18.md).
- [Hivertise 0.0.51 changes](docs/HIVERTISE-0.0.51.md) — show the shared playlist ID in Hivertise and USB Writer.
- [Hivertise 0.0.52 changes](docs/HIVERTISE-0.0.52.md) — website embeds now follow each location’s regular weighted Playback mix.
- [Hivertise 0.0.53 changes and validation](docs/HIVERTISE-0.0.53.md) — restore published Classic editor text and route Divi-authored landing bodies through layout rendering.
- [Hivertise 0.0.54 changes and validation](docs/HIVERTISE-0.0.54.md) — bake tracked QR codes into website slide images so the displayed image and saved copy match.
- [Hivertise 0.0.50 changes and validation](docs/HIVERTISE-0.0.50.md) — published playlist consistency, composition safeguards and device export status.
- [0.0.49 changes and validation](docs/HIVERTISE-0.0.49.md) — fix oversized generated ad preview payloads by saving compressed JPEG featured images.
- [0.0.48 changes and validation](docs/HIVERTISE-0.0.48.md) — batch-add approved ads, show the latest playlist publication time on Devices, and serve cached optimized JPEGs in website playlists. Includes source updates from 0.0.47.
- [0.0.45 changes and validation](docs/HIVERTISE-0.0.45.md) — device-owned export histories, shared Writer/Box delivery versions, location playlists and automatic new-location defaults. Update Hivertise before the new client packages. Replace older public embed/link snippets and regenerate USB media with old query-style QR links.


- [Hivertise 0.0.48](dist/hivertise-0.0.48.zip) — batch playlist editing, published playlist time on Devices, and lighter website image ads.
- [Hivertise 0.0.52](dist/hivertise-0.0.52.zip) — website embed output comes from the location’s published Playback mix and uses its playlist weights.
- [Hivertise 0.0.52 release notes](docs/HIVERTISE-0.0.52.md).
- [Hivertise 0.0.53](dist/hivertise-0.0.53.zip) — fixes landing-page rendering for published Classic editor text and Divi layouts.
- [Hivertise 0.0.53 release notes](docs/HIVERTISE-0.0.53.md).
- [Hivertise 0.0.54](dist/hivertise-0.0.54.zip) — includes the tracked QR in the actual website slide JPEG.
- [Hivertise 0.0.54 release notes](docs/HIVERTISE-0.0.54.md).
- [Hivertise 0.0.51](dist/hivertise-0.0.51.zip) — shows the matching playlist ID in the Devices list and device export details.
- [Hivertise 0.0.51 release notes](docs/HIVERTISE-0.0.51.md).
- [Hivertise 0.0.49](dist/hivertise-0.0.49.zip) — compressed, server-accepted generated featured images.
- [Hivertise 0.0.45](dist/hivertise-0.0.45.zip) — upload through Plugins. Adds device-owned export histories, shared delivery versions and standard location playlists.
- [Menu Manager 0.10.6](dist/high-pockets-menu-manager-0.10.6.zip) — puts Landscape, Portrait and added pages in one shared editor with linked menu content and prices; existing Hivertise links are preserved. [Verification](docs/MENU-MANAGER-0.10.6.md).
- [Hivertise Box 0.6.18](dist/hivertise-box-0.6.18.zip) — runtime update for photo-specific QR codes and per-creative playback. [Checksum](dist/hivertise-box-0.6.18.zip.sha256).
- [Hivertise theme 1.0.5](dist/hivertise-theme-1.0.5.zip) — upload through Appearance → Themes.
- [Site Identity 1.0.0](dist/site-identity-1.0.0.zip) — optional admin-footer/login-logo plugin.

Do not install GitHub's whole-repository ZIP as a WordPress plugin. Back up the test installation before replacement. Repository synchronization does not deploy a website or physical device.

## Source and validation

- `plugin/hivertise/`: current source, including device-owned playlist export histories and location defaults.
- `player/`: packaged 0.6.18 runtime plus engineering tests.
- `pending/box-after-0.6.7/`: historical reconciliation evidence; released 0.6.9 USB controls are preserved in 0.6.10.
- `themes/` and `standalone-plugins/`: companion sources.
- `tests/quick-ads/`: temporary local WordPress/Chrome regression fixtures.
- [Writer screensaver setup and validation](docs/HIVERTISE-WRITER-SCREENSAVER.md).
- [0.0.43 setup and validation](docs/HIVERTISE-0.0.43.md).
- [0.0.39 setup and validation](docs/HIVERTISE-0.0.39.md).
- [0.0.38 setup and validation](docs/HIVERTISE-0.0.38.md).
- [0.0.37 setup and validation](docs/HIVERTISE-0.0.37.md).
- [0.0.36 setup and validation](docs/HIVERTISE-0.0.36.md).
- [0.0.35 setup and validation](docs/HIVERTISE-0.0.35.md).
- [0.0.25 setup and validation](docs/HIVERTISE-0.0.25.md).
- [Repository snapshot and known limits](docs/REPOSITORY-SNAPSHOT-2026-11-25.md).
- [Release and GitHub synchronization procedure](docs/RELEASE-WORKFLOW.md).

Quick Ad Editor saves, fresh reads, stale-write refusal, field isolation, upload, scrolling and mobile fit were checked in temporary WordPress Playground and Chrome. Playground uses SQLite; this does not establish live MySQL, hosting, Divi or physical Box acceptance. Earlier Chrome/session freezes and hardware playback failures are not declared fixed.

Build packages with `python3 tools/build_plugin.py`, `python3 tools/build_player.py`, or `python3 tools/build_companion.py theme|identity`. Builders refuse to overwrite an existing release ZIP. Canonical source must be reconciled and updated before version allocation; do not package an older development copy over a newer release.

Historical notes and legacy tests are retained for engineering reference; not every old test targets the current ad-slot/library workflow. Isolated speculative development is not automatically merged into this release. No credentials, live databases, uploaded customer media or diagnostic logs are included.


## Menu Manager integration

Install both 0.0.23 and Menu Manager 0.9.0 on the same WordPress site. In a placement's Ad Editor use **+ Menu Block**, select a published menu/output, save, select eligible locations and complete normal ad approval. Playlist pickers now show approved ads matching the chosen landscape/portrait output. Menu Publish refreshes linked images through normal approval rules without changing assignment, order or schedule. Menu Save Draft leaves delivery unchanged. The Box uses normal downloaded media and keeps its last complete slide offline. No Box runtime update is needed for this integration.

See [0.0.23 verification and limits](docs/HIVERTISE-0.0.23.md). This release does not add Google Fonts browsing, GA4/Meta integration, cross-site menu connections or device deployment.
