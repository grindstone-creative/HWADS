# Hivertise 0.0.53

Published ad landing pages now display their saved Classic editor text when older publication data has an empty `main_text` field but populated editor content. Intentionally blank text in newer publications remains blank.

Divi-authored landing content is now recognized from its `[et_pb_*]` body and sent through the layout renderer even when builder metadata is missing from the published snapshot. This prevents the content from being treated as ordinary ad text or replaced by the shared layout.

## Validation

- `tests/landing-content-standalone.php`: covers the legacy Classic text fallback, explicit blank content, and Divi body detection.
- `tests/landing-layout.php`: covers the Divi shortcode body rendering route.
- A temporary local WordPress 7.1.5 / PHP 8.3 site and Chrome browser verified the public landing render path for legacy Classic text and Divi shortcode content.
- The Divi shortcode rendering path was exercised without the licensed Divi plugin; final live-site acceptance with the installed Divi modules remains a site-side check.
- No deployment was performed.
