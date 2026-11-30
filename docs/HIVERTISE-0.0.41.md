# Hivertise 0.0.41 — public website embeds

Public playlist, placement and public device displays now explicitly send `Content-Security-Policy: frame-ancestors *`. This permits their intended cross-site iframe use even when hosting adds `X-Frame-Options: SAMEORIGIN` after PHP has removed that header. Private location previews keep a same-origin policy; invalid or unauthorized displays remain unavailable. No global framing protections are removed.

Validation: temporary local WordPress plus Chrome on a second origin, with a simulated host-injected SAMEORIGIN header; published iframe content loads, anonymous location preview denied. Sixteen attribution/redirect route checks pass; PHP syntax and installable ZIP integrity checked.

Production observation: Hivertise responds with a hosting-added SAMEORIGIN header. Upload this plugin ZIP to Hivertise, then reload the venue page. No plugin installation is required on the venue website. Hosting policies that add a separate restrictive CSP would still need a scoped hosting exception. No live deployment was performed.

Writer heartbeat, campaigns and advertiser fallbacks remain separate pending work and are not part of this focused release. Polls and surveys remain on hold.
