# Hivertise theme 1.0.1

- WordPress pages use the full viewport width. Standard page content retains a small responsive inset. Full-width blocks and supported Divi content wrappers can reach both edges.
- The primary menu still loads from the assigned WordPress menu. The header runs across the viewport without a bottom divider.
- Posts and archives retain their reading width.

## Validation

A temporary WordPress 6.9.1 instance with Chrome exercised the homepage at 1440 and 390 pixels. The check covers the assigned primary menu, header border, native content inset, full-width block, representative Divi markup, horizontal overflow and post width. A licensed Divi runtime was unavailable.

Browser check: `tests/hivertise-theme-full-width-browser.mjs`.
