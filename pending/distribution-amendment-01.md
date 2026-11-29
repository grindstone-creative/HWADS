# Distribution and engagement development plan

Amendment 01 is the current scope for Distribution, Campaigns, Fallback Advertising and Engagement Expansion. It supersedes conflicting email, hyperlink-subtype and QR-format requirements. The 0.0.36 release includes company pricing inheritance and the lightweight request-filtering prerequisite. The Distribution, Campaign and Fallback modules below remain next-version work. Packaging does not update the installed site.

## Launch requirements

- Build Distribution inside Hivertise, reusing placement ownership, existing client relationships, permissions, approvals, publications, media rendering, QR layout and engagement storage. Availability follows account entitlements and company/location scope. An inactive advertiser must not retain new-export privileges automatically; existing distributed-link availability is managed independently.
- Offer built-in social destinations (Facebook, Instagram, TikTok, YouTube, LinkedIn, X, Other social), basic Print and Other distribution. Keep the publishing company/advertiser distinct from the placement owner. Start with one publishing identity per account/platform; no user-created external account profiles, account connections or automatic publishing.
- Generate an opaque permanent QR identity and a separate ordinary Tracking Link identity for each applicable distribution publication/context. No external image/button/text link subtypes. Attribution records the issued publishing account/platform/source; it cannot prove where a copied link was actually used.
- Give users the QR asset, never a copyable QR-specific URL in link lists, user-facing manifests or reference sheets. The QR URL must still exist inside the QR and private playback payloads. Ordinary hyperlinks are labelled **Tracking Link**. Hivertise-controlled landing-page links retain individual destination tracking.
- Standalone QR assets: PNG and SVG only, with contrast, resolution and quiet zones verified. This does not remove ordinary JPEG advertising images or the Writer's JPEG output.
- Reuse 1920 × 1080 landscape and 1080 × 1920 portrait creative; report missing orientation instead of reframing. Writer remains image-only and uses video featured images. A source-compatible standalone video download is separate from Writer playback; no new server video compositor or full-playlist MP4 is a launch prerequisite.
- Export results show individual creative and its Tracking Link, with individual downloads, optional ZIP, publication/export history and seven-day generated-file retention. Redownload preserves the issued artwork and identifiers; revisions preserve publication attribution and retain creative-version history. New publications receive distinct identities. Deleting generated files must not delete tracking, historical versions, ownership or attribution.
- Campaigns are optional many-to-many placement groupings with historical membership. Aggregate existing placement-owned metrics once per event/selected placement union. Campaign dates never alter reservations or creative schedules, and archiving does not delete placements/history.
- Paid reservations purchase inventory/time. Advertisers explicitly choose fallback placements through an advertiser default or placement override; the system never selects unrelated creative. Each receiving venue's approval policy applies to fallbacks and their edits. Fallback fills the same paid reservation, consumes no extra simultaneous slot and ends with that reservation. Count the creative actually shown and retain the primary/reservation/assignment/fallback references.
- Effective-content changes must produce identifiable playlist publications and export/update state. Preload approved, locally known fallbacks for offline transitions where supported. A USB drive is not marked updated until it is actually rewritten and verified.
- Preserve distinct screen plays, video progression/duration, website ad displays, QR arrivals, tracked-link arrivals, landing loads, landing-page link clicks and direct external referrals. Stages are not unique people. A QR arrival is not verified physical presence or a conclusive physical scan. Post-expiration engagement and independent landing availability require explicit distribution-link lifecycle handling.

## Deferred and removed work

Email/Mailchimp exports, destinations, attribution options, APIs, templates, connected accounts and automatic publishing are deferred. Do not build email-specific UI, fields or integrations now. Advanced behavior/fraud classification, AI filtering, paid filtering services, fingerprinting, routine crawler-list administration, external hyperlink subtypes and standalone JPG QR exports are excluded from launch scope. Social scheduling, automatic reframing, QR detection and full-playlist video rendering remain deferred.

## Existing source and implementation gaps

The engagement ledger already provides signed publication/source context, event UUID deduplication, separate visit/web streams and 90-day event retention. Redirects and visit recording already skip HEAD/non-GET and declared prefetch; bounded request quotas use an IP-derived HMAC rather than raw IP in the engagement ledger. None of these identifies crawler or preview user agents. Existing private previews are separate from public tracked requests; there is no blanket logged-in-user exclusion or verified-human claim.

The 0.0.36 lightweight extension matches explicit crawler, social preview and automated HTTP-client tokens before normal event/quota writes. It preserves all redirect destinations and existing signed-token validation. Filtered REST impressions are acknowledged without writing an impression or triggering retries. SuperAdmins can review seven UTC days of aggregate excluded event attempts by reason and event in Settings. It reuses atomic counters in the existing quota table and retains no raw IP, raw user agent, signed URL, response body or visitor identifier. Existing historical engagement is not retroactively filtered because the necessary request headers were not stored. Unknown/disguised automation can still count.

Token examples were checked against primary operator documentation: [Google crawlers](https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers), [Meta web crawlers](https://developers.facebook.com/documentation/sharing/webmasters/web-crawlers), and [Slack robots](https://api.slack.com/robots). These are request-header heuristics, not reverse-DNS/operator verification, and do not block destinations.

Current fixed QR links are tied to playlist membership/publication availability; some existing click routes reject expired placements. The new permanent distribution registry needs an independent lifecycle and served-version/issued-version history. Do not remove playback eligibility checks or silently retarget immutable legacy publications to achieve post-expiration tracking.

Existing approved placements and scoped reports are reusable, but Distribution publications/exports, campaign records/membership history, broader assignment relationships, entitlement checks and advertiser-selected fallback state still need implementation. Some publication pipelines pin reservation snapshots; fallback activation must preserve that price/approval boundary. The current true return from the ledger can mean a new write, a retry or an excluded request: future export/integration code must distinguish those before emitting downstream events.

## Implementation sequence

1. Carry the tested company-pricing inheritance fix into the next authorized build. Keep existing location overrides and frozen bookings. Pricing edits remain SuperAdmin-only.
2. Completed in 0.0.36: shared filtering extension and regression checks. Reuse the current ledgers and quota table; no new filtering platform or schema migration.
3. Establish scoped multi-location assignments, publisher attribution and distribution entitlements; validate against existing ownership and location approvals. Reconcile dual venue/advertiser capabilities without replacing roles or clearing memberships.
4. Add permanent distribution publications/Tracking Links, independent availability controls and compatible historic routing. Extend metric definitions and source reporting without inventing external link subtypes or unique visitors.
5. Add lightweight campaigns and membership history, with union-based aggregation and no effect on placement/reservation dates.
6. Add advertiser-selected approved fallbacks, effective playlist version changes and offline/export handoff. Preserve reservation billing, actual creative attribution and physical-write truth.
7. Deliver social/basic print results pages through the shared renderer, individual media and QR downloads, optional ZIP, retained publication/export records and seven-day generated-file cleanup. Preserve the existing in-page ZIP reuse optimization.

## Venue and survey decisions retained

Host applications, assessments, audience profiles and native surveys remain the separate staged development track already discussed. Surveys belong to the creating company or advertiser; hosting/distributing a survey grants no response/result access. Access may be explicitly delegated to another organization, team or member. **SuperAdmins may view everything**, as confirmed November 29. Sharing UI can follow the core owner/scoped-results model. The survey engine belongs inside Hivertise with configurable organizational availability; commercial prices/allowances are not being finalized.

House and community list usage is a contractual host-venue stipulation. Ownership/approval controls are reusable, but Hivertise will not attempt automatic semantic policing of creative. Public venue pages remain Hivertise landing pages with an optional **Visit venue website** link, rather than automatic whole-page redirects. Use “link” for destination hyperlinks; this does not rename real save/submit action controls or internal compatibility identifiers.

## Validation checklist

- [ ] No email/Mailchimp destination, subtype selector or standalone JPG QR option appears in launch UI.
- [ ] Cross-company/advertiser/location/publisher access is rejected server-side, including forged IDs, role preview, revoked access and dual-role accounts.
- [ ] Permanent QR and ordinary Tracking Link identities remain separate; user-facing exports expose the QR asset and ordinary link only.
- [ ] Delivered and served creative versions, publishing identity and source survive redownload, revisions, expiration and artifact cleanup. Legacy signed links retain their defined behavior.
- [x] Human-like and missing-UA requests retain current behavior; known crawler/preview/client, HEAD and prefetch requests do not enter standard engagement. Redirects still resolve, bad grants remain rejected, and REST retries do not inflate counts.
- [x] Diagnostics are SuperAdmin-only, bounded aggregate counters with no retained request/visitor secrets; failures never stop destination navigation. Reports do not claim verified human activity or unique people.
- [ ] Campaign union totals do not duplicate events from shared placements or overlapping campaigns; membership edits preserve historical interpretation.
- [ ] Selected fallback respects receiving-venue approval, creative schedule, reservation end, actual-play attribution and primary restoration. Offline devices only act on locally known approved data.
- [ ] Writer exports remain image-only. Both orientations preserve QR geometry/cover areas; video-featured-image fallback remains intact.
- [ ] Individual files/links are available without downloading ZIP; repeated sends/downloads reuse unchanged generated artwork. Seven-day cleanup removes generated artifacts, not permanent links, publication history or analytics.
- [ ] The final authorized build runs local WordPress/browser and source/package checks and synchronizes source, tests, release notes, ZIP and checksum to GitHub. No deployment or version bump occurs merely from updating this plan.

## Current delivery status

Amendment scope is reconciled here. The shared automation filter and company pricing inheritance are released in 0.0.36 after standalone, SQL-backed, signed-route and actual WordPress/Chrome verification. Distribution, campaign and fallback modules listed above remain next-version work.
