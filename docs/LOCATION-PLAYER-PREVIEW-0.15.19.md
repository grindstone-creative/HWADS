# Location player preview — 0.15.19

Replaces the prior text-only compilation under the selected location with the same embedded player engine used on the device QR page. The selector offers landscape or portrait location defaults and each accessible enabled HWADS Box at that location. Selecting a box uses its orientation, mix inheritance or Primary/House overrides. Location defaults use a virtual inheriting device and create no records.

Only immutable published slides are shown. Existing orientation, date/time eligibility, primary/house rotation, duration-weighted group selection and fallback behavior are reused. Transitions, QR settings, overlays and full-length video use the existing embed renderer. This is an independent preview of expected content, not a remote live feed; offline caches, local placeholder files and exact current order are not mirrored. Empty eligibility is labeled.

The location embed and JSON refresh require a logged-in user with access to the location. Device selection also checks access and parent location. The response is private/no-store and varies on Cookie; five-minute refresh retains same-origin credentials. Preview payloads contain no device keys, analytics grants or draft content and generate no render-impression events. Existing public device and playlist embeds remain on their original access paths.

Changed includes/embeds.php and includes/playback-mix.php, assets/embed.js, new assets/location-preview.js, admin enqueue and release metadata. Added tests/location-preview.php and tests/location-preview-browser.mjs; updated the superseded compilation tests and thumbnail surface assertion.

Validation: all 39 plugin PHP files parsed on PHP 8.3; changed JS syntax passed. WordPress fixture suites passed (native, embed, dashboard, health, update-policy, thumbnails, location preview and venue workspace: 122 checks). Shared selection tests passed. Chrome verified actual media painting below the location selector, portrait aspect ratio, selection of a specific box, private JSON and anonymous denial. Not installed on production. No HWADS Box software update needed.
