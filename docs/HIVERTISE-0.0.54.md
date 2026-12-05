# Hivertise 0.0.54

Website slides with a published QR now produce one compact JPEG containing both the source image and the tracked QR. The QR is no longer only a separate visual layer over the image, so saving or copying the displayed image retains the code. The slide waits for the combined image before showing it, avoiding the QR appearing by itself while the source image loads.

Images without a QR keep using the existing compact cached JPEG. Playlist content, QR destination tracking, slide layout, and embed URLs are unchanged; installing this plugin update does not require republishing playlists or replacing the iframe embed.

## Validation

- `tests/website-qr-composite-wordpress-browser.mjs`: temporary WordPress 7.1.5 / PHP 8.3 site and Chrome verified the published embed document returns a single JPEG with the QR background and modules in the image, with no separate QR layer.
- `node --check` passed for the website playlist renderer and browser regression.
- ZIP integrity, package/source parity, and SHA-256 were verified.
- No deployment was performed.
