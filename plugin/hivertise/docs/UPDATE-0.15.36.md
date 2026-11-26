# HWADS 0.15.36 — venue terminology and per-placement QR sources

Renamed visible Client website reporting/embed labels to Venue website. Internal source key client remains unchanged so existing issued links and historical records retain their attribution. Added Hivertise Box, venue website, third-party and Unknown QR arrival columns to the QR & landing placement tab, retaining its total, landing loads and configured website-button clicks. Uses existing source counters and comparison/filter behavior; no new tracking events.

59 attribution checks and 68 dashboard/SQL adapter checks pass. Arbitrary links authored inside landing-page content remain untracked; only the configured website button is tracked. Direct/bookmarked/shared landing URLs can create landing loads without an embed click or QR. No Box update required. Live installation remains to be checked.
