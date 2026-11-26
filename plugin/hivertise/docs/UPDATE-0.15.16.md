# HWADS 0.15.16 — QR activity and role dashboards

## QR and ordinary visits

Engagement reports now separate QR arrivals, landing-page loads and configured website-link clicks from website embed impressions and Box proof of play. QR and ordinary links have separate signed routes. Their grants bind the placement and immutable published version; the website target comes from the published snapshot, never a supplied redirect destination. Scanning a cached version opens its frozen landing content even after draft edits or a newer publication.

Website embeds use the versioned QR/link routes automatically. Hivertise Box 0.5.5 preserves the supplied signed QR URL during sync, including offline playback. Update the plugin first, then update Boxes to 0.5.5 for publication-attributed QR arrivals. Older Box URLs still identify QR arrivals, but cannot establish the displayed publication: they are kept in a separately labeled placement-only column with zero publication/revision/playlist identity. Ordinary landing URLs remain ordinary landing loads.

These are anonymous arrival/request counts, not unique people or proof of a physical scan. A QR arrival can also load a landing page; totals must not be added together. Repeated requests and automated traffic can count. HEAD requests do not count. Existing event quotas bound collection, redirects continue if tracking storage/quota is unavailable, and raw events expire after 90 days. No visitor cookies, raw client addresses or device credentials are stored in the event table. Configured website buttons and embed links are tracked; arbitrary links inside custom content are outside this first pass.

## Role dashboards

The main dashboard now contains work summaries and permission-checked actions, without venue or placement record lists. SuperAdmin uses the selected Approvals first structure; Venue Admin uses Action focused. Admins/managers see approval progress and requested changes; authors/producers see unpublished changes and submitted work; Designers see templates and accessible design work; Sales sees incomplete advertiser/venue relationships. Legacy roles use the corresponding current-role profile.

Personal review counts require actual reviewer assignment and remove decisions already completed. Published-revision comparisons distinguish saved unpublished changes from current live content. Work buttons open a matching library filter, or the authorized approval queue when content-list access is unavailable. Device health and update summaries appear only to permitted roles. The dashboard grants no new editing, review or publication powers; View As retains its existing read-only content behavior.

## Remaining Box queue

Startup branding, customer/operator display separation, location-logo desktop fallback, first-boot installer/provisioning, playback-lag investigation and pre-downloaded scheduled updates are queued in PENDING-WORK.md. This release does not implement those items or change playback engines. Existing update scheduling already catches a missed time at the next ready connection; downloading before the scheduled time is the additional queued work.

Validation: WordPress 6.8/PHP 8.3 integration suites cover signed channels, frozen destinations/revisions, legacy attribution, role permissions, library filter agreement, existing full import/media/rollback flows, reporting, embeds and approval decisions. Approval suite: 49 checks. Browser checks cover QR/landing/outbound redirects, invalid grants, real-role dashboard navigation and mobile layouts, plus View As scope. All 90 Box tests pass, including signed QR preservation. PHP syntax passes for all 38 plugin files.

No live installation or physical Box update performed during packaging.
