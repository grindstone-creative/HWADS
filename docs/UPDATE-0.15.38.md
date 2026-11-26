# HWADS 0.15.38 — native meta-box field sizing

Fixed the Playback reporting numeric input overflowing the native sidebar. The shared regular-text helper uses WordPress's fixed 25em width; previous containment covered legacy/custom forms rather than every native HWADS meta box. Added scoped containment across all HWADS native boxes for regular/wide inputs, selects, textareas, fieldsets and long button labels. This covers venue details, playlist settings, playback rules and embed fields when moved to the sidebar. Checkbox/radio sizing and unrelated WordPress/plugin boxes remain unchanged. Existing table scrollers remain available.

Isolated Chrome checks confirm numeric/email fields, long selects, textareas and buttons fit 220px/280px sidebar and 760px main-column fixtures. Live theme-specific styling still needs confirmation. No settings/data changes or Box update.

User validation: QR editor appears correct (retest planned); scheduling dismissal works; new placement time displays 12:00 (midnight should display AM in a 12-hour locale); invalid editor nonce has not recurred. The nonce report concerned saving a placement on the Community playlist, without a specific placement name recorded.
