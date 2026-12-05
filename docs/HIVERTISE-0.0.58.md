# Hivertise 0.0.58

## Clickable brand logos on ad landing pages

- Published ad landing pages can show the owning venue/location or advertiser logo above the landing content. The existing ad-level external URL and QR destination behavior is unchanged.
- Each ad can hide or show the logo alongside its title and ad-media controls. The choice is saved with the ad and frozen in the playlist publication.
- Company, location and advertiser editors can set public profile descriptions and an optional HTTP/HTTPS destination for the logo.
- Location managers can choose whether a logo opens that location's Hivertise page or its parent company's page. A location-specific external destination takes priority; otherwise a company-level external destination applies.
- Public company pages list their locations. Location addresses are hidden unless explicitly enabled. Contact emails and internal configuration are not shown.

## Validation

- Temporary WordPress Playground (PHP 8.3 / WordPress 6.8) and Chrome verified logo rendering and external-link behavior, company/location public pages, saved location settings, address privacy, the shared ad landing layout, and no horizontal overflow at a 390 px mobile viewport.
- Landing visibility and native editor regression checks are included. Existing standalone native test setup currently stops at an unrelated baseline placement-save assertion before reaching its remaining checks.
- PHP syntax is validated by booting the plugin in WordPress Playground. ZIP integrity, package/source parity and SHA-256 are checked at build time.
- No deployment was performed.
