# HWADS 0.15.32 / Box 0.6.4 — TEST release

Packaged from current updater/plugin/hpads and updater/player source using ENGAGEMENT-NEXT-RELEASE-HANDOFF.md. Includes the pending engagement work; this is not a repack of an older ZIP. No live deployment was performed.

## Included

Native scoped engagement widgets, tabs, thumbnails/drilldowns, last-30-day/date filters, daily/hourly charts and comparisons. QR requests, embedded-ad clicks, impressions, landing loads, website-button clicks, qualifying plays and actual screen time remain separate. Source/partner continuity and action retry protection preserve publication and original location context. Historical Unknown, partial playback coverage, unavailable storage and detected write failures are disclosed without claiming complete collection or unique visitors.

The global 75% video qualification rule supports venue/location/playlist/placement inheritance and immutable publication snapshots. Box 0.6.4 packages the pending duration telemetry; older installed runtimes must not be assumed to supply duration. Existing telemetry remains useful but can have partial qualification coverage.

Web schema 4 and visit schema 3 retain records and require new metadata/UUID columns and unique event-ID indexes before marking upgrades complete. Published external destinations use signed HWADS tracking redirects without rendering a landing page. Internal landing media stays unlinked. Also includes request-scoped batched ID mappings, the Classic-default optional Divi editor setting, the approvals null-warning fix and the earlier partner-field overflow fix.

## Install and verify

Back up HWADSTEST, replace the plugin with hwads-0.15.32.zip and verify schema upgrades, settings and existing records. Upload hwads-pi-0.6.4.zip through the HWADS player-update workflow when duration telemetry is required; this runtime ZIP is not a WordPress plugin or a new system image. No new system provisioning is required.

Publish/Update a test playlist to freeze the qualification rule. Follow generated client/third-party/partner QR and click links to external and internal destinations, comparing new event rows against reports with identical dates/scope/timezone. Verify repeated activations/retries, permissions, zero vs unavailable data, actual image/video observations and screen time. Page/report loads must not create engagement events.

Compare the same Ads-list request with the temporary diagnostics on/off before attributing the observed 772 queries to HWADS. After collecting evidence remove only the temporary hwads-request-trace.php and archive/delete its log. cPanel has no Terminal or MultiPHP INI Editor.

## Validation and limits

Packaging checks passed: 143 Box regression tests; 44 PHP files lint; 68 dashboard/policy/real-SQL adapter checks; 59 attribution checks; 27 signed route cases; web/visit/duration schema checks; six ID lookup checks; nine inline report checks; 18 Classic/Builder contracts; four older/current Box QR-wire compatibility cases. Isolated Chrome checks pass for dashboard controls/charts/comparisons/mobile layout and tracking action IDs/signature preservation.

See ENGAGEMENT-NEXT-RELEASE-HANDOFF.md for full scope and installed-test steps. Local adapters/browser tests are not full WordPress/MySQL, licensed standalone Divi Builder or physical-TV validation. The freeze root cause is unproven. Billing, shorter tracking links/opaque partner registry and video decoding changes are not included.
