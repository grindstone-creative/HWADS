# HWADS 0.15.28 — explicit client / third-party embed attribution

HWADS continues hosting every ad. The embed code now identifies the distribution channel rather than treating the HWADS hosting domain as the client website.

## Use

1. Install hwads-0.15.28.zip through WordPress plugin upload.
2. Open the placement or playlist and its **Shortcode & Embed Code** section.
3. Copy the **Client website** iframe for the client's site, or the **Third-party website** iframe for other sites. Both load HWADS-hosted content. Shortcodes are also supplied, but execute only on this HWADS WordPress installation.
4. Optionally enter a third-party partner identifier, such as `comedy-blog`, and click **Generate partner code**. Use that iframe for that partner. The same identifier regenerates the same code; code generation does not change the placement or require saving it. An edited identifier disables stale code until regenerated.
5. Replace older generic iframe codes to obtain explicit attribution. Existing generic codes continue playing; they are not retroactively reclassified.
6. Review **Screen Engagement** directly on a placement, or HWADS → Engagement for a custom date range. Embedded ad activity has separate source rows and separate impressions/ad-click columns. Named third parties also have a partner breakdown.

No Box update, SSH change or republishing is required for the web attribution features. Ads still need a published playlist before they appear in an embed.

## Metrics

- QR code scans: requests through the QR URL, still separate from embed clicks.
- Client website embed impressions and ad clicks.
- Third-party embed impressions and ad clicks, with optional partner identifiers.
- Unknown/unclassified embedded ad clicks when a legacy code has no explicit source.
- HWADS landing-page loads, when an internal landing page is actually requested.
- Landing-page website-button clicks, using a separate landing_link channel.
- Legacy referrer-based impressions and legacy outbound clicks retain their original labels; historical records cannot be reliably reclassified.

External embedded-ad clicks redirect directly to the configured frozen destination, preserving its query string. They do not create synthetic landing-page loads or website-button clicks. Internal destinations record the embed click and then a separate landing load. QR and landing-button routes keep their own channels. Previews do not report impressions. No destination conversions or unique people are inferred.

The source/partner context is signed and bound to the embed type/ID. Impression grants bind the same source/partner and publication. Ad-click links are independently signed and resolve only published snapshot content. Parameter tampering is rejected, while legacy grants remain compatible. A copied valid code retains its classification: this identifies the issued embed, not a verified installation domain.

## Storage and permissions

The web-events schema upgrades from 2 to 3 with `event_kind` (default impression for existing rows) and `partner` (empty for existing rows). Existing events/source labels are preserved. The schema marker advances only after both columns exist; incomplete upgrades retry and show a storage-not-ready message rather than misleading zero totals. Existing 90-day cleanup and traffic quotas apply to both web event kinds. A full/failed quota never prevents the visitor's valid ad-click redirect.

Partner code generation requires the editor nonce and scoped report access, and accepts only bounded lowercase partner identifiers. It is a read-only operation, including in role preview. It creates no users, messages, Box commands or record edits. Partner identifiers travel in public embed URLs; do not use private information as an identifier.

## Validation

26 isolated source/grant/payload/report checks pass using actual PHP classes with host adapters. 11 redirect/counting scenarios pass, plus four partner-generator authorization/nonce cases. Schema-default/marker/retry checks pass. Actual browser scripts pass explicit client/third-party impression reporting without referrers, partner code generation and normal/weighted preview navigation. All 40 plugin PHP files pass syntax checks. Archive integrity/source parity is verified. Full live WordPress/MySQL schema migration, real cross-site iframe rendering and destination analytics should be verified on the testing installation after upload; these checks are not a claim of on-site deployment.
