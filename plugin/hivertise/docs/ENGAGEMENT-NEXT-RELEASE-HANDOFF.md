# Engagement release handoff — November 20, 2026

Status: local source is ready for a TEST release. No version bump, ZIP generation or deployment was performed by this work. Use updater/plugin/hpads as the current plugin source, not repository/ or an older dist ZIP. Coordinate concurrent edits before packaging. Current source header remains 0.15.31; the packaging chat must allocate the next version.

## Included source work

- Native engagement widgets, tabs, placement thumbnails/drilldowns, last-30-day default, date filters, daily/hourly charts and date comparisons.
- Scoped reporting over existing ledgers. Published placement/playlist/version and original location context remain intact. Source and partner breakdown now covers landing loads and configured website-button clicks as well as QR and embed events.
- Global 75% qualifying-video rule with venue/location/playlist/placement inheritance and immutable publication snapshots; actual screen time remains separate. Existing pending duration telemetry in player source is part of the earlier engagement work; package the matching player when needed, rather than assuming an installed older runtime supplies duration.
- Shared canonical write service over existing web/visit tables, not a replacement playback ledger or a parallel counter. Schema web 4 / visits 3 adds journey/origin metadata and visit event UUIDs. Legacy rows retain Unknown and nullable event IDs. Upgrade markers require the unique event-ID index as well as required columns.
- Signed source/partner/journey continuity through internal landing and configured website-button links. External URLs are read from immutable publications: track request, redirect directly externally, no forced landing render and no arbitrary redirect parameter. Internal landing media remains unlinked.
- Fresh activation IDs on same-origin embed/button clicks; transport retries with the same action ID are idempotent, separate activations count again. HEAD/prefetch routes do not record these visit actions. Bare QR requests and fresh landing requests cannot reliably distinguish every retry from a new action; no unique-person claim.
- Measurement coverage details explicitly distinguish unavailable storage, recorded zero and unverified completeness. Historical unqualified playback is labeled partial. External destination rendering/conversions are not inferred. Missing partner attribution remains Unknown. A best-effort recent write-failure marker warns for 24 hours, explicitly site-wide and with affected report scope unknown. Database outages can prevent even that marker; not all failures are detectable.
- A failed early aggregation query cannot be masked by a later successful query or rendered as zero. Comparison deltas require available storage in both periods.
- CPT logical-ID mappings are batched and reused within a request; metadata is primed in a batch. Mutable records and permissions are not cached by this change. Post-cache/metadata mutations clear mappings; misses are not cached. This reduces demonstrable repeated mapping work, not a proven fix for freezes.
- Existing optional Divi landing-editor setting remains Classic by default. Approvals pagination null warning is fixed. The previously requested location-preview explanatory copy is absent from current plugin source; no additional preview engine or order change was introduced.

## Files

New: includes/event-ledger.php, assets/action-links.js (under plugin/hpads).
Updated attribution/routing: includes/web-metrics.php, visit-metrics.php, placements.php, embeds.php.
Dashboard: includes/engagement.php, engagement-widgets.php and assets/engagement.css/js.
Lookup batching: includes/storage.php, hpads.php cache-invalidation hooks.
Earlier pending integration includes play-rules.php, analytics.php, settings/native editor/publication/export integration and player duration telemetry; see PENDING-WORK.md for the earlier implementation groups.
Tests added/updated: engagement-dashboard.py and engagement-dashboard-standalone.php; embed-attribution-standalone.php and embed-attribution-routes.py; embed-schema-standalone.php and qr-schema-standalone.php; storage-lookup-standalone.php; action-links-browser.mjs.

## Local validation

- 68 dashboard/policy/SQL checks, actual aggregation SQL through disposable SQLite adapter, including scope, timezones/DST, partner/source reconciliation, missing data, write-failure warnings and query-error handling.
- 59 attribution checks; 27 signed route scenarios including direct external redirect, internal redirect-to-landing continuity and navigation despite event-storage failure.
- 6 lookup-cache checks; 9 inline-report checks; 18 Classic/optional-Builder contract checks.
- Web/visit/duration upgrade checks, including retry when unique indexes are missing; 4 older/current Hivertise Box QR-wire checks.
- Local Chrome checks: dashboard controls, tabs, charts, comparison and mobile layout; action ID freshness/signature preservation and unaffected ordinary/external links.
- All 44 plugin PHP files lint clean. Existing earlier player suite results are recorded separately; no player edits were made in this continuation.

These are isolated adapters/browser fixtures, not full WordPress/MySQL/real-TV validation. Licensed standalone Divi Builder compatibility remains unverified.

## Required installed test after packaging

1. Back up HWADSTEST, install the new test package and confirm schema upgrade markers/indexes, settings persistence and absence of new errors. Retain existing event records.
2. Generate test client and third-party embed/QR links, including one explicit partner. Follow each route and compare individual new rows against the identically scoped dashboard, not lifetime totals. Test direct external destinations and internal landing separately. Check button action via a published landing with a configured external destination; do not introduce an unnecessary landing step into normal external routing.
3. Confirm page/report loads create no engagement events; check repeated actions/retries, historical Unknown and user permissions.
4. Publish/Update a test playlist to freeze the threshold, then verify actual image/video observations and screen time. Install matching Box update if duration must be reported by the device.
5. Compare the SAME Ads-list page with temporary diagnostics enabled and disabled under the same user/filter/pagination/cache conditions. The 772 queries and 485 ms described the whole request, not proven HWADS-only SQL. Diagnostic log/timing reads do not issue SQL themselves; theme/plugin option reads can issue SQL if uncached. Capture before/after query counts and elapsed time, identify remaining repeated callers, and investigate any actual stall separately. Local caching tests do not prove the live count or freeze resolution.
6. Keep the temporary trace while collecting needed evidence. After validation remove/disable only hwads-request-trace.php, then archive/delete its diagnostic log as appropriate. Do not remove unrelated MU-plugins. cPanel has no Terminal or MultiPHP INI Editor; use File Manager, phpMyAdmin, available controls or hosting support.

Not included: billing, shorter tracking/opaque partner registry, guaranteed views, unique visitors, arbitrary custom-content link tracking, video-decoding changes, or a proven freeze root cause.
