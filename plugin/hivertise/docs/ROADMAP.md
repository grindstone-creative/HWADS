# Current test build: Hivertise 0.0.10

One native landing-page editor now replaces the independent ad-text field. Legacy text is preserved in the draft editor. Divi post-type support no longer depends on the obsolete Classic setting or early theme availability. Local WordPress browser and focused Divi adapter tests passed; installed licensed Divi interaction remains to test. See NEXT-RELEASE.md. Live WooCommerce checkout remains LAST.

# Current test build: Hivertise 0.0.9

Native WordPress ad permalinks and Preview are implemented. Real temporary WordPress root and /demo browser checks passed. See NEXT-RELEASE.md for evidence and remaining tests. Installed licensed Divi, physical Box playback, two-device attribution and translation caller investigation remain. Live WooCommerce checkout is LAST. Menu Manager button/note changes await that separate source.

# Current release: Hivertise 0.0.8

See NEXT-RELEASE.md for completed changes and remaining installed-environment checks.
The category and status sidebar shortcuts described below were removed in 0.0.8;
filters remain on the list pages. Playlists is directly below Locations. Live
WooCommerce checkout is the LAST test, after editor, Box, attribution and log checks.

---

# Hivertise current follow-up status

Updated 2026-11-23. This section supersedes historical HWADS billing deferrals below.

Implemented for Hivertise 0.0.7:
- Native menu destinations in the requested order, including Companies, Locations,
  Playlists and Community/Vendor Ads/House filters, followed by Ads status views.
  Supporting Devices, Advertisers, Shared with me, Users, Billing, Settings,
  Approvals, Engagement and Import / Export remain available by permission.
- Separate location decisions for Denied versus Request Changes (Awaiting Action /
  Response). Modified revisions require resubmission. Multi-location views can overlap.
- Archive/restore for eligible inactive ads; remove current/pending memberships first.
- Community/House membership management uses approved frozen snapshots and the ad
  picker, rather than editing creative content inside the playlist. Pending replacements
  retain current content; blank positions wait for approval. No credits are spent there.
- Reusable ad public pages, embeds and editor QR links resolve current immutable
  playlist publications. Drafts, future/expired assignments and mismatched locations
  do not become current public content. Issued signed historical links stay versioned.
- Current published memberships feed Engagement before the first event arrives.
- Optional Secondary assignment at location/device level. Location chooses fallback
  or interleave when weighted mixing is disabled. Weighted mixing stays authoritative.
  Hivertise Box runtime 0.6.5 adds sync/offline support; web previews support both modes.
- Credit delivery failures are noted per order, and successful idempotent retries clear
  recovered delivery problems. Shared advertiser balances and non-refundable credits remain.
- Fresh demo adds a Community playlist and an approved House promotion, in addition
  to credit products, paid reservations and advertiser ads.

Still requiring the installed environment:
- Fresh WordPress + WooCommerce demo setup and licensed Divi smoke testing.
- Real WooCommerce checkout for both Classic and Block checkout, gateway callbacks,
  taxes, receipts, delayed payment, retries and failed/refunded status handling.
- Physical Hivertise Box Secondary selection and offline/power-loss/display checks.
- Two-device attribution check when the second Hivertise Box is available.
- Translation notices from the previous debug log: verify the responsible third-party
  plugin/theme on the new installation before treating them as Hivertise errors.

No live site, real order, database reset or hardware installation was performed by
building these files. Existing demo setups are not reset or overwritten automatically.

---

# HWADS remaining work

Updated 2026-11-16 from current source. Historical checkpoint notes are not an authoritative unfinished-work list.

## Implemented before 0.15.9

- Native WordPress editors/lists, templates and placements in one Ads library, scoped Designer access and ownership-preserving sharing.
- Placement-owned Active/duration/schedules, playlist limits, editable inactive artwork, immutable publications and weighted location/device playback.
- Venue editor with details in the right sidebar and in-page dashboard sections, filters and search.
- Hivertise Box syncing, offline last-good playback, overlays, QR custom positioning/size/colors/edge margin, hardware telemetry and version-attributed Box playback reporting.

## Included in 0.15.9 / Hivertise Box 0.5.4

- Shared default public Hivertise Box page and editable WordPress/Divi override, branded login and expected published playback based on each Box's effective settings.
- Content import/export, relationships and media, import preview and a demo seed; imported content remains unpublished and existing records are not overwritten.
- Pending analytics queue recovery/purge with acknowledgement from the Hivertise Box.
- Website embed impressions separated into local, remote and unknown source, with immutable publication/revision attribution.

These items are included in the 0.15.9 plugin release. Pending-queue purge also requires Hivertise Box 0.5.4. No live installation is performed by building these packages.

## Included in 0.15.16 / Hivertise Box 0.5.5

- Separate QR arrivals, landing loads and website-link clicks, preserving immutable publication attribution. Older Box QR arrivals are labeled as publication unknown.
- Role-specific dashboards using SuperAdmin **Approvals first** and Venue Admin **Action focused** selections, with scoped work summaries and matching authorized actions.

## Box setup — implemented for the 0.15.17 / Box 0.6.0 trial

- Startup branding with location → venue → built-in PNG fallback.
- Dedicated customer/operator session on dual-output hardware; independent controls and no ordinary desktop panels/icons. Single-output mode for Zero 2 W.
- Offline logo background and playback fallback.
- One-time setup bundle and clean-image/per-card first-boot provisioning tools. A compatible raw OS image still needs to be supplied/prepared; no flashable image was produced here.
- Signed pre-download scheduling, cached next-startup installation, current-desktop readiness and acknowledged cancellation. Older stable bootstraps retain their original delivery behavior until refreshed.

Remaining rollout: physical Pi 4 boot/display/hotplug/power-cut checks, followed by a Zero 2 W single-display trial. Local code/integration tests do not replace those checks. No live hardware has been changed.

## Explicitly deferred by the user

- Video-lag investigation, storage/card-speed diagnosis and comparison with alternative video playback. Do not change the playback engine for this work.

## Still deferred or requiring a decision

- Invoicing, payment/fee collection and billing workflows.
- Boosted/paid ad features and their scheduling/business rules.
- Advanced recurring schedules beyond the current Active switch and start/end date range.
- Broader bulk editing/operations with defined permissions and validation.
- Optional named nine-position QR anchor shortcuts. Custom coordinates/size/edge spacing already exist; do not list all QR positioning as unimplemented.

## Validation requiring the installed environment

- Exercise the actual licensed Divi theme/version and custom modules on the hosting site. Disposable tests can simulate theme presence but cannot prove commercial-theme compatibility.
- Production smoke checks and Hivertise Box update rollout are separate from building local release ZIPs.

## Rules retained for future reporting and changes

Events must retain the placement identity, immutable published version/revision, channel and actual event time. Draft edits must not relabel historical reports. Box events must describe what was displayed, including offline cached versions. Public web payloads must not expose device credentials or authenticated Box telemetry grants.

Role dashboards, imports and native UI must keep existing scope, review and publication checks; displaying a control is not authority to publish or manage another team.
