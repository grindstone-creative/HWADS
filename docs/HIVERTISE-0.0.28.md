# Hivertise 0.0.28 — USB export corrections

November 28, 2026. Not deployed. No Hivertise Box update required. Includes the released 0.0.27 Writer device-list update and all 0.0.25 features.

## QR placement

The JPEG exporter rounded the size of each QR module down, shrinking the complete QR box by up to almost one pixel per module. Dense tracking URLs made this particularly noticeable. It now preserves the selected percentage dimensions and position, with adjacent module edges rounded consistently to avoid seams. The four-module quiet zone remains included; tracking URLs, publication snapshots and source attribution are unchanged. Bottom-edge positioning uses the full selected square.

## File dates

ZIP local and central directory records now contain the actual export time in local DOS format (two-second precision), replacing the fixed January 1, 1980 date. Existing archives are unchanged; generate a fresh export after installing.

## Validation

Temporary WordPress/PHP 8.3/SQLite and local Chrome exercise the installed exporter with a controlled plan through its real Download action. The downloaded JPEGs are decoded and their QR bounds compared with the shared editor renderer for three landscape placements and a portrait bottom-edge placement. All QR module centers are checked against the encoded data. ZIP local and central timestamps must agree and match the export date. This is actual JPEG/archive validation, extending 0.0.25's export-plan checks. JavaScript syntax and package integrity/source parity/checksum are checked.

The controlled plan isolates rendering; it does not retest production playlist selection or write physical USB media. Live hosting/MySQL, licensed Divi, physical USB/TV playback and station reachability remain acceptance checks. The unrelated intermittent critical error needs its fatal-error log if reproduced.

## Release readiness and later work

These two corrections have no remaining implementation dependency. Install this test version and regenerate the USB export to confirm the real ad layouts and extracted dates, then test one physical USB/TV. Station deployment remains separate and previously could not be completed because the station was unreachable; no device has been changed.

GA4/Meta connector implementation, provider event/consent mapping and destination acceptance remain separate future work. Commerce/payment work and video/green-start investigation remain deferred. Google Fonts browsing is cancelled; installed WordPress font support is retained. None of these expands or blocks this focused export release.
