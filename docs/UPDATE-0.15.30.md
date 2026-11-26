# HWADS 0.15.30 — consistent QR and click redirects

Fixed editor card and review/playlist preview QR generators that still encoded a plain landing-page URL. Published placements now use a signed HWADS QR redirect with publication identity and Unknown source for editor/review use. HWADS records the request before looking up the saved published external destination or internal landing page. Editor QR codes do not pretend to originate from a TV or distributed embed.

Shared published previews also use the embedded-ad click redirect for both internal and external destinations. Source-specific client/third-party embeds and authenticated Box TV QR links retain the 0.15.29 behavior. Direct “View Published Landing Page” buttons remain ordinary landing-page links.

Unpublished placements and placements whose published QR setting is disabled do not generate a working editor QR. Publish the placement in its playlist to make a public tracked QR available. A JavaScript fallback no longer constructs an untracked URL from the browser origin (which also lost WordPress subdirectory paths).

## Dashboard integration

The existing dashboard shared preview inherits this fix without changing its page. Custom dashboard output must consume the supplied qr_url and href fields rather than construct hpads_ad URLs or link directly to an external destination. QR images copied before this fix retain their old URLs and must be regenerated. Old plain URLs cannot retrospectively distinguish a scan from an ordinary visit.

## Install and verification

Replace the HWADS plugin with this ZIP. No Box update or playlist republication is needed for existing published placements. Reload editor/dashboard previews after installation. The current shared tracking routes preserve signed destination lookup and never accept arbitrary redirect URLs.

Passed 40 PHP syntax checks, 49 attribution contract checks, two end-to-end editor-generated QR redirect cases (external/internal), 11 source QR route checks, 15 existing embed redirect/generator cases, and four Box 0.6.2/0.6.3 sync compatibility checks. Tests use isolated WordPress/database adapters. Live WordPress/theme/cache behavior and the reported homepage/freeze still require verification; this release does not establish their cause. No live site or Box was changed.
