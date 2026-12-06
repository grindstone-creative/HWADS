# Hivertise 0.0.59

## Divi layouts for company and location pages

- Render published Hivertise company and location pages as normal WordPress singular pages while preserving the existing Hivertise URL format and public-only checks.
- Enable the Hivertise Venues and Locations post types for Divi Builder and Theme Builder template targeting.
- Add profile shortcodes for logo, title, public description, opt-in location address, company locations, and a combined profile block. The standard Post Content module still renders the full profile automatically.
- Keep unpublished profiles unavailable, addresses hidden unless explicitly enabled, and profile post types out of search results and sitemaps.
- Advertiser profile URLs continue using their existing Hivertise-rendered page.

## Validation

- Local WordPress Playground and Chrome verify company/location routes, Divi post-type registration, profile content and shortcode output, address privacy, and the editor instructions at desktop/mobile sizes.
- The local environment does not include the paid Divi theme, so visual verification of an actual Theme Builder template still requires testing on the user's Divi installation.
- ZIP integrity, package/source parity and SHA-256 are checked before handoff. No deployment is performed.
