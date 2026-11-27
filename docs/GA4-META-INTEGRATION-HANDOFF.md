# Plugin investigation — November 27, 2026

Research only, requested before implementation. No tracking plugin installed, no analytics code enabled, no credentials requested, no version/ZIP allocated. The earlier specification below remains requirements context.

## Recommendation

Evaluate PixelYourSite Free as the first all-in-one provider before building a proprietary tag/API manager. Its current listing includes GA4, Meta Pixel/Conversions API, GTM and WooCommerce events. Advanced custom/visual event tooling includes paid features; do not promise the complete Hivertise adapter works with Free or purchase Pro before testing the needed extension points. This is a documentation/source-based shortlist, not a verified compatibility result.

Alternatives: Site Kit by Google plus Meta's official WordPress plugin provide separate official-service connectors; Site Kit's event documentation explicitly requires GA4/GTM configuration for custom events. GTM4WP can place the GTM container/data layer for a flexible configuration but requires more tag/trigger setup; web GTM alone does not provide a server export solution.

## Hivertise-specific gap

The current includes/embeds.php route emits a standalone HTML document without wp_head()/wp_footer(); ordinary theme tag injection does not automatically reach it. Visit/web click routes record then issue direct HTTP redirects; there is no intervening document on which to run a pixel. None of the reviewed plugin descriptions claim to understand Hivertise's accepted-event IDs, signed source/partner/Box context or immutable publication identity. A small Hivertise adapter is still needed whichever provider is chosen.

A candidate proof-of-concept should cover one normal internal landing load, one external QR redirect, one standalone embed impression/click, one landing editor-link click, source/partner continuity, existing accepted-event/retry identities, provider consent behavior and one owned WooCommerce test purchase. Verify browser/server ownership and Meta deduplication; do not enable overlapping automatic click tracking as a second copy of the same custom event. Preview/edit/report views must remain excluded from engagement. Never add an extra landing stop to make a pixel fire.

First check stable provider extension APIs and Free/Pro boundaries, correct tag loading in standalone documents, asynchronous server delivery, available legitimate browser identifiers/consent and GA4/Meta destination requirements. GA4 Measurement Protocol supplements browser collection and needs appropriate client context; do not invent visitor identities or map Box playback/USB estimates into human page views. If provider extension points are insufficient, reassess whether a narrowly scoped adapter using official APIs is simpler than forcing an unsupported integration. No decision to build that alternative yet.

## Primary references reviewed

- PixelYourSite listing/free versus advanced capabilities: https://wordpress.org/plugins/pixelyoursite/
- PixelYourSite custom events: https://www.pixelyoursite.com/docs/creating-custom-events
- Paid visual event setup: https://www.pixelyoursite.com/docs/event-setup-tool-guide
- Site Kit event tracking: https://sitekit.withgoogle.com/documentation/advanced/event-tracking/
- Official Meta plugin: https://wordpress.org/plugins/official-facebook-pixel/
- GTM4WP: https://wordpress.org/plugins/duracelltomi-google-tag-manager/
- Google custom data layer events: https://developers.google.com/tag-platform/tag-manager/datalayer
- GA4 Measurement Protocol: https://developers.google.com/analytics/devguides/collection/protocol/ga4
- Meta browser/server deduplication: https://developers.facebook.com/documentation/ads-commerce/conversions-api/deduplicate-pixel-and-server-events

---

# Future GA4 and Meta integration — November 26, 2026

User request: add configurable GA4 and Meta tracking in a future version, ideally by entering IDs rather than pasting code, and mirror Hivertise events where valid. Planning note only; no implementation, version allocation or deployment requested here.

## Configuration

- GA4 web-stream Measurement ID (G-...), not just the numeric property ID. Generate the supported Google tag internally; no arbitrary executable code field required. If server-side event delivery is implemented, keep the Measurement Protocol API secret server-side.
- Meta Pixel/Dataset ID for browser events; optional Conversions API integration requires server-side credentials and appropriate event/user-context requirements.
- Disabled by default, permission-restricted configuration, consent-aware emission and clear test/production behavior. Detect existing integrations such as Site Kit/GTM/pixel plugins to avoid duplicate page views and events.

## Event mapping and boundaries

Start with source/partner-attributed QR arrivals, landing loads, embed impressions, embedded-ad clicks, landing editor-link and website-button clicks. Retain published ad/placement/playlist/location/Box/link context where available without exposing device credentials, sensitive URLs or personal data. Button counts remain a subset of total landing-link clicks, not an additional action.

Use existing accepted-event identities/retry protection as the origin of export. Choose an explicit browser/server ownership model, deduplicate across delivery channels, and use a queued nonblocking sender with bounded retries and delivery diagnostics. A platform success response does not prove an event appears in reports; validate in GA4 DebugView and Meta Test Events with identically scoped local evidence. Failed exports must not block ad playback, WordPress saves, redirects or local event recording. No automatic historical backfill.

Direct external redirects must remain direct: do not introduce an intermediate landing stop just to load a pixel. Consider server export for those actions, subject to destination API requirements and valid identity/consent context.

Box playback can be represented only as explicitly labeled device-playback custom events if the destination supports a legitimate implementation. It is not a website page view, person, unique visitor, audience impression or purchase. Do not invent visitor IDs to force parity. Screen time is an event parameter/aggregate, not a second click. Ordinary USB TV playback has no measured delivery telemetry; do not export estimated loops as observed playback.

Hivertise remains the first-party reporting source. Browser blockers, consent, API validation/collection limits, offline delays and differing attribution rules can prevent exact total agreement. Unsupported or rejected third-party exports do not invalidate Hivertise's own accepted events. Website conversions/purchases on unrelated external sites require that site's integration; an outbound click does not prove a purchase.

## Before building

Inventory actual events in the latest Hivertise source and build an explicit mapping table, including fields, destination, consent, identity, channel owner, dedupe key and unsupported cases. Preserve all existing permission/publication/tracking behavior. Run temporary local WordPress/browser tests, then destination test-tool validation using user-configured credentials at implementation time. No credentials are needed for this future-work note.

Primary references:
- https://developers.google.com/analytics/devguides/collection/protocol/ga4
- https://developers.google.com/analytics/devguides/collection/protocol/ga4/sending-events
- https://developers.facebook.com/docs/meta-pixel/
- https://developers.facebook.com/docs/marketing-api/conversions-api/deduplicate-pixel-and-server-events/
