# HWADS 0.15.40 — placement filters and editor recovery test release

Built from current updater/plugin/hpads source. Plugin only, not deployed. No Hivertise Box runtime update required. Preserves all existing engagement, signed attribution, partner, Box attribution, interface and landing-content changes from 0.15.39. Commerce remains isolated and excluded.

## Included changes

- Engagement Placement dropdown immediately below Playlist, grouped by playlist with placement names and IDs. Uses accessible current and retained historical relationships, including inactive/expired placements. Parent changes reset incompatible selections; server validates scope and relationships. Placement selection applies to existing summary, chart, comparison, playback, embeds, QR, landing and link reporting. Event-ledger aggregation avoids multiplying counts for multi-playlist membership. Relationship read failures are unavailable, not zero.
- Responsive filter grid: mobile Venue/Location paired; Playlist, Placement and date preset full width; From/Through paired; comparison checkbox; full-width Apply. Comparison dates are paired. Existing Hivertise Box selector is retained beneath the main filters. Native square checkbox sizing resists WordPress/flex overrides.
- Existing recovery fix included: both revision fields are excluded on retention, old recovery reads and client restoration. Submitted content remains reviewable; real revision checks and storage concurrency protection remain intact. This fixes the repeated recovery loop, not the unexplained initial conflict.
- Editor permalink uses canonical published landing page or a labeled private preview, with permissions intact.
- Landing content fix retained: frozen legacy text resolution, explicit empty values, Classic text normalization, auxiliary editor synchronization, and saved/published notice. Published snapshots, approvals, tracking, independent title/media visibility and Divi Builder 4.20.4 compatibility paths are preserved. No Builder upgrade required.

## Local validation

Passed 88 engagement/policy/actual-SQL adapter checks; 28 editor/startup checks; four permalink cases; 14 landing-content/save/visibility checks; 79 attribution checks; six partner-account checks; nine inline checks; 18 Classic/optional-Builder contract checks. Web, visit and playback-duration schema regressions and seven event-index cases pass. All 47 PHP files pass syntax checks. JavaScript syntax passes.

Passed 27 existing embed/QR route cases, eight landing-content link routes and four existing-player QR wire cases. Chrome fixtures pass auxiliary editor submit/source mode with both stale revision fields excluded; dashboard tabs/charts/date/comparison/drilldowns; grouped historical filter options and parent resets; exact mobile filter tracks, paired comparison dates, 20px square checkbox and desktop/mobile containment. Native appearance tested with a deliberately conflicting narrow-checkbox rule. No report-generated telemetry introduced.

These checks use local adapters and browser fixtures, not installed WordPress/MySQL, licensed Divi 4.20.4 or physical iOS Safari. Existing event data and immutable publication code were not rewritten. Package verification compares every archived file with source and retains earlier releases.

## Installed acceptance — after installation

1. Back up the test install, upload this ZIP and use WordPress's normal replacement flow. This package has not been deployed.
2. Revisit an EXISTING error/recovery URL. Confirm restored content is reviewable, current server revision retained, then save explicitly and reopen from Ads list.
3. Genuine two-tab test: save tab A, stale tab B must reject. Review B's recovered fields against current changes, explicitly save again; a further intervening save must still reject. Initial conflict cause remains a separate investigation.
4. Uncheck Show ad/Show title, save and reopen to verify both saved values. Check independent visibility and main text in private preview. Normal approval and playlist Update are required to publish changes.
5. Publish new landing text and an HTTP/HTTPS editor link; use a NEW View Published Landing Page URL and synced Box QR. Check shortcodes and Divi Builder 4.20.4; reconcile one click to the intended link/source totals. Older signed URLs retain their original snapshot.
6. Check Placement filters across venue/location/playlist permissions, inactive and historical records, date comparisons and all report sections. Compare identically scoped totals. On physical iOS verify square checkbox, label activation, paired fields and horizontal table scrolling.
7. Keep two-Box attribution as the onboarding gate for the second Box. Retain conditional performance/freeze diagnostics and deferred playback qualification/green-start investigations. Remove temporary diagnostics only after necessary installed validation.

Source follows the issued link. Counts represent recorded actions, not unique visitors or confirmed purchases.
