## December 19 — Archive, ad rotation and album scans (0.0.74)

Archive removes an ad from the working Ads list and frees the positions it occupies. An undated ad can be archived once it is clear of current and scheduled published playback. Paid bookings stay available for replacements. Earlier publications, signed landing pages, and reporting history remain attached to the ad. Restore returns the ad to Ads for a new schedule and explicit assignment. Existing archives are detached when an owner opens Ads.

Local WordPress and Chrome verified expired and undated ads, paid slot and Community cleanup, rollback after a failed slot write, signed history, explicit reassignment after restore, and desktop and mobile Ads views. The photo album, USB export, unpaid playlist, paid replacement, and native Trash regression checks passed.

The Ads editor offers **Photo album** and **Ad rotation** after two or more images are added. Both use the existing placement, with one schedule, approval and playlist weight. A photo album plays one photo per turn and every QR opens the full album. Ad rotation plays one image per turn, with separate device plays, website impressions, website clicks and QR arrivals in Engagement. Rotation uses the placement's shared landing copy and any external destination.

New USB exports use photo-specific QR codes. **Engagement → select the placement → QR & landing → Scans by photo** shows each photo and reconciles to total QR arrivals, including shared or older codes. The same placement report shows **Compare creatives** for Ad Rotation. A new export can generate separate QR codes from an already published album. Export settings show how many photos the weighted loop will include. **Include every photo** adds enough turns for all eligible photos. The venue confirmed USB album photos displayed on TV. Physical verification of full-photo inclusion and photo-level QR reporting on the updated version remains open.

Public autoplay embeds vary the opening ad by starting at a different point in the weighted sequence. The separate Distribution, permanent Tracking Links, campaign reporting, advertiser fallback and surveys work remains in [Distribution Amendment 01](../pending/distribution-amendment-01.md).

## November 29 — WooCommerce panel redirect correction (0.0.39)

Reproduced the My Account redirect with real WooCommerce 11.3.1 for both an advertiser admin and SuperAdmin advertiser-role preview. Authorized Hivertise admin routes now bypass WooCommerce's customer redirect through its supported filter; existing Hivertise scope, nonce and read-only checks remain. Ordinary customers and unrelated store/plugin admin stay restricted. No deployment.

## November 29 — Pricing simplification and account navigation (0.0.38)

Removed the obsolete duration-band model, selector, fields and calculation path. New quotes use per-second rates only, with 20-second image and 60-second video limits. Old pilot duration-band settings no longer affect quotes; global/company/location per-second inheritance applies. Pricing configuration stores only base and incremental rates, with duration costs computed directly. Historical reservation snapshots remain audit records, independent of pricing configuration and engagement metrics. Local pricing/permission, inheritance and browser checks cover this correction. Included in 0.0.38. The company Pricing tab now opens and focuses selected location controls. The dashboard URL renders existing role-specific dashboards, while Engagement remains separate. Authenticated frontend navigation links back to the panel and provides an owner-only exit from role preview.

## November 29 — Pricing and Today engagement (0.0.37)

The company Pricing tab and approved global per-second defaults are released in 0.0.37, with company/location overrides, SuperAdmin-only writes and preserved existing bookings. Today is now available on engagement reports and uses the site calendar date. Distribution identity foundations remain isolated, unreleased work; no unfinished Distribution module is packaged. No site or device deployment.

## November 29 — Next-version Distribution foundations

Company Placement Pricing now has a dedicated company dashboard tab, including company defaults and selected location overrides; approved global per-second defaults are now 95 credits per 30 days, +5/image second beyond 10 (maximum 20) and +3/video second beyond 30 (maximum 60), with company/location overrides. Existing explicit rates and confirmed reservations are preserved. Internal publishing identity and permission foundations are started in the isolated Distribution worktree after release 0.0.36. See [next-version implementation list](../pending/distribution-foundations.md). Entitlement administration, permanent publication identities, exports, campaigns and advertiser fallback remain unfinished; no new package or deployment.

## November 29 — Distribution Amendment 01 and automated request filtering

The current scope, source audit, staged implementation requirements and validation checklist are in [Distribution Amendment 01](../pending/distribution-amendment-01.md). Email/Mailchimp and external hyperlink subtypes are deferred/removed; standalone QR assets are PNG/SVG. Shared lightweight request filtering is released and tested in 0.0.36, reusing existing ledgers and quota counters; it does not deploy a new filtering platform or block destinations. Full Distribution, campaign and advertiser fallback modules remain approved work, not completed release features. Company pricing inheritance is also included in 0.0.36. No deployment.

Survey results remain private to their owning company/advertiser and explicitly authorized recipients; SuperAdmins can view everything. Public venue pages have an optional **Visit venue website** link. House/community placement usage is a contractual host stipulation. These decisions are recorded for the separate venue/survey development track.

## November 28 — Manual advertiser credit pilot (0.0.34)

Approved Ad pricing review notes are incorporated: SuperAdmin-only manual credits/adjustments, advertiser wallets and history, $1 nominal whole credits, configurable package references and per-location 30-day pricing, promotional restrictions, duration allowances and atomic price-protected reservations. Older one-credit-per-placement balances and bookings are preserved separately. The redundant website-button report metric is removed while individual destination tracking remains. See HIVERTISE-0.0.34.md for setup and validation. WooCommerce/payment automation, subscriptions, final general expiry/refund/cancellation policies, unpriced duration upgrades and settlements remain deferred. Pending Writer/content reporting remains in its separate worktree. No deployment or device software change.

## November 28 — USB archive reuse (0.0.31)

Download/send/retry reuse the same generated archive in the current page; identical payloads across TV folders render once. Changed settings/plans invalidate it, and changed settings during rendering prevent obsolete delivery. Local WordPress/Chrome and package checks pass. Vendor separation is a proposed feature, not implemented: reordering/empty slots do not enforce it in weighted playback. Physical Writer/TV acceptance remains. No deployment or runtime update.

## November 28 — Hive device pages and local setup (0.0.30 / device 0.6.13)

HIVE labels, compatible QR/shortcode aliases, owner-authorized per-device update actions and credential-free local initial setup kits are implemented. Local WordPress/browser, simulated installer and runtime checks pass. Physical launcher/install/sync/playback and live hosting/Divi acceptance remain. USB Writers keep their station installer. Includes all released 0.0.29 features. Analytics and deferred commerce/video work remain separate. No deployment.

## November 28 — USB export corrections (0.0.28)

QR exports preserve the editor box dimensions and position; ZIP file dates use export time. Local WordPress/Chrome JPEG and archive checks cover landscape, portrait and bottom-edge layouts. Real-ad re-export and physical USB/TV acceptance remain. No Box update or deployment. Analytics, commerce and unrelated acceptance items below remain separate.

## November 27 — ad destinations and playlist QR (0.0.25)

New ads infer one eligible/contextual location; ambiguous uploads require an explicit destination. Playlist previews gain presentation-only draft/live QR URLs. Legacy reference migration now preserves managed/reservation snapshots. Existing assignments and historical publications are not rewritten. The released USB writer update is preserved. GA4/Meta remains pending.

## November 27 — manual Vendor Ads and editor fixes (0.0.23)

Company defaults apply to new Vendor Ads playlists; existing playlists switch explicitly. Manual management uses normal approval/publication without credits. Active/held reservations block conversion; history and saved manual assignments remain intact. Includes checkbox sizing and Quick Editor QR/overlay preview fixes. The generic critical error still needs its fatal-error log if reproduced. Analytics connector remains pending.

## November 27 — device duplication and analytics hierarchy

0.0.22 adds playback-device duplication for USB setup; fresh identity, no copied connection credentials or history; rotate key before connecting. Company-level GA4/Meta defaults with optional location overrides recommended. Connector and linked setup guides remain pending; IDs are not configured by this release.

## November 27 — local analytics compatibility probe

PixelYourSite Free 11.4.7 was evaluated locally with Hivertise 0.0.20. Browser tag/custom-event integration is viable; there is no production connector yet. Native direct redirects and retry/source rules remain intact. GA4 redirect-only exports require a separate supported server strategy (provider built-in Measurement Protocol is Pro), valid browser context, and deduplicated export ownership; Meta requires explicit Hivertise parameter mapping. Standalone embeds need explicit provider integration. Local browser keepalive acknowledgement remains an unresolved harness/installed-validation item; replay to the real REST endpoint was accepted. See GA4-META-INTEGRATION-HANDOFF.md and tests/pys-compat/README.md for evidence and limits. No live tracking, release/version/ZIP or deployment. Await user direction before production implementation.
## November 27 — Menu Manager integration

Released Hivertise 0.0.21 and standalone Menu Manager 0.9.0: same-site published landscape/portrait PNG ingestion, approval-safe automatic refresh, approved matching-output pickers and offline cached playback through the existing Box runtime. Local WordPress/browser and production sync checks passed. No deployment or physical-device acceptance claimed. Cross-site connections remain outside this version. Existing font-browser cancellation, analytics research and device-font cleanup policy entries below are unchanged.

## November 27 — analytics research and font browsing cancelled

Google Fonts browsing/preview-before-install is CANCELLED by the user, superseding historical “tabled” entries below. Install needed fonts through WordPress. Both Hivertise and Menu Manager editors should use the same installed WordPress fonts; carry this requirement into the separate Menu Manager integration without building another font catalog. Hivertise's installed-font support remains included.

GA4/Meta: investigate existing providers first; report findings and await the user's direction before implementing or installing. PixelYourSite is the first all-in-one candidate; official Site Kit+Meta connectors and GTM4WP are alternatives. No off-the-shelf Hivertise event integration is established. See GA4-META-INTEGRATION-HANDOFF.md in root docs for research, specific iframe/redirect gaps and acceptance gates. No new release or deployment for this research.

Device-font policy review: current Box 0.6.10 downloads only used faces, caches by content checksum, reuses existing verified files, and re-downloads a missing font before activating a future publication. Cleanup protects current/previous publications and playing assets, skips files newer than 24 hours, and currently runs only on the requested purge command. Recommended future policy is cached reuse plus conservative periodic/low-space cleanup, not immediate deletion every time an ad leaves rotation. No cleanup scheduling change implemented in this research.

## November 27 — restored role and new-account autofill fixes

Hivertise 0.0.20 fixes stale role/assignment presentation after browser restoration, checks required memberships before submission, and marks credentials as new-account fields. Local WordPress/browser checks passed; installed saved-credential password-manager confirmation remains. No deployment. Existing pending items and tabled Google Fonts browsing are unchanged.

## November 27 — role-specific assignment controls

Hivertise 0.0.19 shows only assignment options relevant to the selected team role and disables hidden inputs. Designer location access and server permission checks are retained. Local WordPress/browser checks passed. No deployment. Google Fonts browsing remains tabled.

## November 27 — password handling and tabled font browsing

Hivertise 0.0.18 removes the custom password-length minimum; see HIVERTISE-0.0.18.md. Google Fonts browsing/preview before installation is tabled by the user, not implemented. Installed Font Library support from 0.0.17 remains included. No deployment.

## Current checkpoint — November 27, 2026

Hivertise 0.0.17 / Box 0.6.10 add Font Library support and preserve the latest released source. See HIVERTISE-0.0.17.md for included work, validation and the reconciled pending list. GA4/Meta is unimplemented; installed editor/featured-image/permissions/mobile/Divi checks, physical Box/USB/two-Box checks and final WooCommerce payment testing remain. Freeze tracing is conditional on recurrence; video/green-start work remains deferred. Historical entries below are evidence, not a current unimplemented-features list. No deployment.

## Current release — Hivertise 0.0.16, November 26

Automatic ad-output featured images with video frame/uploaded thumbnail selection and custom featured-image protection. Local WordPress/browser validation passed; installed media/CORS and video choice checks remain. See HIVERTISE-0.0.16.md. No deployment or Box update. Future GA4/Meta integration is recorded below and remains unimplemented.

# Current repository status — November 25, 2026

Current Hivertise plugin is 0.0.15 (Quick Ad Editor); canonical source is plugin/hivertise, not the historical HWADS line below. See HIVERTISE-0.0.15.md and REPOSITORY-SNAPSHOT-2026-11-25.md. Local WordPress/Chrome checks pass; live-host, role-specific and physical-device acceptance remains applicable. Runtime source differences after the 0.6.7 ZIP are retained in pending/box-after-0.6.7, not silently packaged.

Every authorized version update includes commit/push/remote verification under RELEASE-WORKFLOW.md. No deployment is performed by repository synchronization. Deferred commerce notes are preserved in DEFERRED-COMMERCE.md; its old isolated foundation must not replace current Hivertise source.

The following queue entries are historical context and require reconciliation before being treated as current pending work.

## Future GA4 and Meta integration — November 26, 2026

Requested for a future version; not implemented. Add ID-based GA4/Meta configuration and map existing accepted Hivertise events where supported. Use GA4 Measurement ID rather than only property ID, retain server secrets privately, avoid duplicate exports and preserve direct redirects. Hivertise reporting remains independent; never report USB estimates or device playback as measured human visits. See GA4-META-INTEGRATION-HANDOFF.md. No version or ZIP allocated.

# HWADS remaining work

Current queue updated 2026-11-21. Historical checkpoint notes below retain their original status/date; they are not an authoritative unfinished-work list.

## Deferred commerce — saved for resumption, not part of 0.15.40

The chat is pinned. Resume instructions: [IMPLEMENTATION-RESUME.md](../../development/commerce-2026-11-21/IMPLEMENTATION-RESUME.md). Preserve this item when consolidating the pending list. No automatic continuation or reminder was requested.

Confirmed: WooCommerce is the financial source of truth; PayPal is configured there; this is a fresh launch with no unpaid invoices/balance migration. An isolated foundation exists at development/commerce-2026-11-21/updater, based on 0.15.38, with 49 local domain checks. It is NOT bootstrapped, merged, operational, or included in the release. Separate financial/cart/booking/creative integration remains incomplete. Reconcile against newer main source before resuming; never replace main with the old copied tree. Do not re-ask settled backend/balance questions. Manual Active-limit relationship, store currency/tax confirmation and actual prices remain unresolved; online purchasing stays disabled. Commerce packaging/version/deployment requires separate explicit authorization.

## Current test release — 0.15.41

0.15.41 adds Ad / Landing tabs to the existing workspace, selected-ad landing drafts and serialized visibility/text/layout fields. See UPDATE-0.15.41.md for exact scope and live acceptance. Retains existing batch saving, full Divi editor and publication safeguards; no storage redesign or proven freeze fix. Not deployed.

Installed user acceptance: two-tab stale-save rejection and reviewed recovery save PASSED on 0.15.40. Repeated normal saving/navigation passed after fully restarting Chrome. Intermittent connection loss/freezing remains unresolved; logs show completed PHP traces, not an identified cause. Preserve this result separately from older pending notes below.

Packages the full current updater/plugin/hpads source, preserving 0.15.39 engagement, attribution, account/Box and landing fixes. Adds grouped Placement filter, responsive filter rows/native checkbox, stale-revision recovery fix and canonical editor landing link. See UPDATE-0.15.40.md, EDITOR-RECOVERY-FIX-HANDOFF.md and LANDING-CONTENT-FIX-HANDOFF.md. No deployment; no new Box runtime required.

Local regressions pass; installed acceptance remains: existing recovery URL, genuine two-tab conflict, saved unchecked visibility fields, newly published landing content/link under Divi Builder 4.20.4, scoped filters/comparison and physical iOS checkbox. The initial conflict cause remains separate from the fixed recovery loop. User previously confirmed a controlled published landing/counting test; do not erase that result or infer all cases passed.

Two-Box attribution remains an explicit second-Box onboarding gate. Keep conditional diagnostic on/off profiling, temporary diagnostic cleanup after validation, deferred qualifying-video/duration checks, green-start investigation and commerce visible. Commerce is not merged or included.

## Implemented before 0.15.9

- Native WordPress editors/lists, templates and placements in one Ads library, scoped Designer access and ownership-preserving sharing.
- Placement-owned Active/duration/schedules, playlist limits, editable inactive artwork, immutable publications and weighted location/device playback.
- Venue editor with details in the right sidebar and in-page dashboard sections, filters and search.
- HWADS Box syncing, offline last-good playback, overlays, QR custom positioning/size/colors/edge margin, hardware telemetry and version-attributed Box playback reporting.

## Included in 0.15.9 / HWADS Box 0.5.4

- Shared default public HWADS Box page and editable WordPress/Divi override, branded login and expected published playback based on each Box's effective settings.
- Content import/export, relationships and media, import preview and a demo seed; imported content remains unpublished and existing records are not overwritten.
- Pending analytics queue recovery/purge with acknowledgement from the HWADS Box.
- Website embed impressions separated into local, remote and unknown source, with immutable publication/revision attribution.

These items are included in the 0.15.9 plugin release. Pending-queue purge also requires HWADS Box 0.5.4. No live installation is performed by building these packages.

## Included in 0.15.16 / HWADS Box 0.5.5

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
- Production smoke checks and HWADS Box update rollout are separate from building local release ZIPs.

## Rules retained for future reporting and changes

Events must retain the placement identity, immutable published version/revision, channel and actual event time. Draft edits must not relabel historical reports. Box events must describe what was displayed, including offline cached versions. Public web payloads must not expose device credentials or authenticated Box telemetry grants.

Role dashboards, imports and native UI must keep existing scope, review and publication checks; displaying a control is not authority to publish or manage another team.

## 0.15.22 / Box 0.6.2 — native desktop migration candidate

Built staff-only startup inheritance/default/custom controls and company/location/Box overrides, retained content-sync checksum caching and boot-theme service, restored native Wayland desktop setup/autostart with normal wallpaper commands, and added transaction/rollback support. The separate SSH migration is required; no live Box was changed by packaging. No downgrade to the old runtime.

Validation: 139 Python tests, 25 isolated PHP branding/API checks, all 39 plugin PHP syntax checks. Native controls tested separately in an isolated browser. Full WordPress deployment integration and the physical Box boot/playback/wallpaper/Connect trial remain pending. See WAYLAND-MIGRATION-0.6.2.md. Custom two-display operator mode is not the active setup in this release.

## Next release — queued November 18, 2026 (not packaged)

- Optional HWADS Settings → Landing-page editor choice. Classic remains the default; Divi requires an explicit choice and an installed builder. Scope is ad landing-page editing only. Legacy layouts and original metadata remain intact, and switching editors does not publish anything. Opt-in draft editing restores the existing revision/approval invalidation and scope checks; unchanged content stays unchanged. No automatic builder starter rewriting.
- Existing site theme/add-on PHP compatibility updates are still separate. The toggle does not stop the active Divi theme bootstrapping on WordPress requests.

## Current priorities after the 0.15.23 editor update

1. Confirm the large existing-media placement save on the actual host after reopening the Classic Editor. Local tests cover paused previews and cancelled media downloads, but not the licensed theme or the production bottleneck.
2. Update/validate Divi and Divi Background Plus against the site's PHP version. Do not treat disabling debug logging as a source compatibility fix.
3. Improve timestamped Box diagnostics for intermittent sync/heartbeat/update connection errors; identify and resolve rejected analytics observations rather than assuming successful polling proves all uploads succeeded.
4. Complete the native Wayland migration and on-device boot/wallpaper/autostart/Connect test. Keep Plymouth branding and the OS's normal login manager. Confirm cursor hiding survives startup in the selected session; the manually run unclutter command was only demonstrated for the X11 session.
5. Performance: bound import/export memory, index analytics cleanup dates, and replace repeated full-record permission scans where measurements warrant it. These were identified risks, not established causes of a production outage.
6. Billing is not implemented: sell location/playlist slot-month inventory, including discounted multi-slot purchases with explicit monthly allocation and availability checks. Review/resubmission charges are separate from space; inclusion/waiver rules, unused-credit expiry and location-transfer policy still need decisions. Avoid guaranteed views; report delivery and engagement separately.

## 0.15.23 / Box 0.6.3

Implemented native required-field checks and user/post-scoped rejected-form recovery, removed time-window/scheduling controls, and added signed startup-only downloads with a verified user-owned bootstrap refresh. Existing timed requests retain their prior authorization. 142 Box tests, 27 editor/update checks and 25 branding checks pass; physical next-startup installation and full WordPress deployment integration remain pending. See UPDATE-0.15.23.md.

On-device feedback: the user confirmed remote screen sharing and the venue logo background work after the 0.6.2 Wayland migration. Auto-hide and wastebasket preferences were supplied as manual SSH configuration.

## 0.15.28 — explicit embed channels

Implemented signed client/third-party iframe and shortcode contexts, optional partner-code generator, separate impression/ad-click storage and reporting, and distinct landing-page website-button clicks. Legacy data is preserved. Source/redirect/schema/UI checks pass; live WordPress/MySQL migration and cross-site iframe testing remain pending. See UPDATE-0.15.28.md. No Box update is required.

## 0.15.29 — QR source attribution

Implemented signed Box/TV, client-site, third-party and Unknown QR attribution, optional partner breakdown, historical Unknown defaults, and backward-compatible URLs. Existing Box 0.6.2/0.6.3 syncs accept the new links without a player update or republication. Local contract, route, schema and browser checks pass; live WordPress/MySQL upgrade and physical scan verification remain pending. See UPDATE-0.15.29.md.

## 0.15.30 — editor QR route consistency

Fixed remaining plain editor/review QR generators and shared published-preview click routing. Removed the browser-origin QR fallback. Dashboard shared previews inherit the fix; custom dashboard generators must consume qr_url/href. Local checks pass. Verify live scans and investigate the reported homepage/freeze independently. See UPDATE-0.15.30.md.

## Engagement dashboard — November 19, 2026 (source only, not packaged/deployed)

Implemented the approved native WordPress dashboard with a last-30-days default, site-timezone custom dates within the existing 90-day event window, venue/location/playlist filters, playback/web/QR tabs, per-placement metric links and a thumbnail column between the placement name and plays. Video thumbnails reuse the saved-frame renderer with bounded lazy extraction. All totals, filter choices and drilldowns require accessible placements and locations; web location follows the immutable publication, not the visitor or a playlist's subsequently changed parent. Unknown, legacy and partner activity remains separate. No combined audience/views total is created.

Playback now displays qualifying **plays** and actual **screen-minutes**. One visible image qualifies once; a video qualifies once its recorded playback reaches the frozen percentage. The global default is **75%**. Native Playback reporting controls inherit global → venue → location → playlist → placement when blank. Settings use the existing authorized/nonce-protected saves, and content export retains record overrides. Publish/Update freezes the effective rule and available media duration into a new publication. Changing a current setting never reclassifies existing publications.

Analytics schema 3 adds optional duration metadata and reporting indexes, retaining the existing cumulative-checkpoint ledger and daily rollups. Updated browser/mpv telemetry can supply duration when WordPress's published metadata lacks it; old players remain accepted. Existing completed-video records without a published rule are not silently assigned today's rule. Unclassifiable historical records are labeled and their actual screen time remains included. The inline placement summary uses the same play definition; starts/completions remain explicitly labeled upload diagnostics with location/device permission checks.

Connection audit: authenticated Box observations → raw/daily storage; signed embed impression grants → client/third-party/unknown/legacy classifications; signed embedded-ad clicks → click storage; signed QR routes → Box/client/third-party/unknown sources; published landing loads and configured website-button clicks → separate visit channels. Arbitrary custom-content links and unique audience/conversions are not tracked. Old QR records without publication context are included only in a single-placement report without location/venue/playlist filters, never guessed into a location.

Changed implementation groups: `includes/engagement.php`, `assets/engagement.css`, `assets/engagement.js`; `includes/play-rules.php`; integration in `hpads.php`, `includes/analytics.php`, `core.php`, `admin.php`, `native-editor.php`, `placements.php`, `playlist-limits.php`, `migration.php`; optional duration telemetry in `player/hwads_sync.py`, `hwads_player.py`, `browser/player.js`, and refreshed development source checksums.

Validation: actual aggregation SQL exercised against a disposable SQLite host adapter; default dates, invalid/forged filters, threshold inheritance/validation, exact percentage boundaries, interrupted plays, missing historical rules/durations, distinct sources, partner totals, scoped drilldowns, schema-upgrade retry and thumbnail ordering. Browser checks cover date presets, keyboard/click tabs, preserved drilldown filters and narrow layouts. Existing embed/QR route and browser instrumentation checks run separately. The PHP adapters and local browser fixture do not establish a deployed WordPress/MySQL integration or live TV success.

Rollout remains: package a new plugin/player release when requested, install on the test WordPress/Box, verify native setting persistence and database upgrade there, Publish/Update test playlists to establish frozen policies, then confirm real observations and live embed/QR/button events in the dashboard. Install the matching player update when duration must come from the Box. No ZIP, version bump or live changes were made for this work; video decoding/transitions were not changed.

Final local results for the engagement change: 43 dashboard/policy/SQL/intake checks; 143 player Python tests; 7 browser-playback observation scenarios; 9 inline-report checks; 49 embed/QR attribution checks; 26 signed route scenarios; 3 actual embed-browser checks; 4 existing-Box QR-wire checks; duration/embed/QR schema checks; 42 plugin PHP syntax checks; dashboard browser date/tab/drilldown/thumbnail/mobile checks. Source checksum validation passes. Existing test-log warnings include intentionally simulated offline/rejection paths and logger ResourceWarnings; the suites pass. No production timing/performance measurement or full installed WordPress/MySQL/TV verification was performed.

## Engagement widgets, event hours and comparisons — November 20, 2026 (unreleased)

Restyled the Engagement page into compact WordPress postbox widgets inspired by the supplied dashboard reference. Uses HWADS categories and database aggregates only; no reference-image datapoints. Added source-share rings for QR arrivals, embed impressions and embedded-ad clicks, daily metric trends, an hourly event histogram, exact-value tables and compact channel summaries. Existing tabs, placement metric links, saved-frame thumbnails, permission scope and the 75%-default frozen play rules remain.

Time-of-day metrics use stored event timestamps for QR arrivals, landing loads, website-button clicks, embed impressions and embedded-ad clicks. Hour buckets follow the WordPress timezone, including DST and fractional offsets, without requiring MySQL timezone tables. Playback trends remain by recorded start date. No visitor/unique-person tracking was added.

Optional comparisons support the previous equal-length calendar period or custom dates, including a single day or unequal-length ranges within retention. Labels identify both dates/day counts; changes compare totals rather than daily averages. Percentage change is omitted for a zero baseline. Missing qualification data and differing frozen video rules are labeled in either period. Placements with observations only in the comparison period remain visible. Comparison runs a second scoped dataset only when enabled. The daily/hourly aggregates reuse the reporting queries, not one query per chart, hour or placement. Charts use local SVG/CSS, with no libraries, external assets, polling or browser analytics calls.

Implementation files: `plugin/hpads/includes/engagement.php`, new `includes/engagement-widgets.php`, `assets/engagement.css`, `assets/engagement.js`. Updated isolated SQL, server-render and browser tests under `tests/engagement-*`.

Validation: 64 isolated dashboard/SQL/policy checks, including actual aggregate SQL via the SQLite adapter, local-hour boundaries, DST repeated hour, half-hour offset, daily reconciliation, previous/custom/single-day comparisons, unequal lengths, zero baselines, comparison-only placements, historical-policy coverage, scoped access and a bounded query budget. Browser checks pass for date presets, mouse/keyboard tabs, placement links/thumbnail order, chart metric selectors, hourly/daily rendering, comparison controls/series and mobile overflow. All 43 plugin PHP files pass syntax checks; 9 inline engagement and 49 attribution regression checks pass. Full WordPress/MySQL deployment and real collected-event verification remain pending. No version bump, plugin ZIP, theme change, player change or deployment was performed for this work.

## Engagement release readiness — November 20, 2026

Local source is ready for a test package, not deployed. See ENGAGEMENT-NEXT-RELEASE-HANDOFF.md for exact source groups, attribution continuity/deduplication, measurement coverage and known-write-failure disclosure, schema safeguards, request-local lookup batching, test results and installed test checklist. Current continuation: 68 dashboard checks, 59 attribution checks, 27 route cases, 6 lookup checks, 9 inline checks, 18 editor checks, schema/Box-wire checks, dashboard/action-link browser checks and 44 PHP lint checks pass. No plugin version/ZIP was generated.

The 772-query request is a whole-request observation that may include temporary diagnostic overhead. A same-page, same-user/filter/cache-condition diagnostic on/off comparison is still required; neither 485 ms nor local query reductions establish the cause of the multi-minute freeze. Keep needed temporary diagnostics through investigation, then remove only that tooling and archive/delete its log after validation. Do not remove unrelated MU-plugins.

## 0.15.32 / Box 0.6.4 — engagement TEST package

Packaged current source per ENGAGEMENT-NEXT-RELEASE-HANDOFF.md, preserving pending engagement changes. Plugin 0.15.32 and matching duration-telemetry runtime 0.6.4 allocated; 143 Box tests, 44 PHP lint checks and handoff engagement checks pass. Installed WP/MySQL/TV checks and diagnostic on/off profiling remain pending. No deployment. See UPDATE-0.15.32.md.

## Follow-up diagnostics and unnecessary theme coupling — November 20

Removed the public-device/login logo fallback to Divi theme options; native WordPress custom logo/site-icon behavior remains. Remaining Divi code supports optional landing-page editing/rendering, saved layouts and copying/exporting their metadata. No BeSuperfly endpoint exists in HWADS source. The installed third-party Divi Background Plus add-on still requires site-admin deactivation if unused; no remote plugins were changed here.

Temporary request trace revision 4 adds validated AJAX action names, bounded wp-content caller filenames for outgoing HTTP requests and acknowledged/rejected playback-upload counts. It logs no request body, credential, URL query string or observation identity. Added queue-definition mouseover/help in playback upload diagnostics. Local privacy harness, nine inline checks and syntax checks pass. These edits are source-only; do not overwrite concurrently allocated release versions (source already showed 0.15.36 while user reported installed 0.15.35).

Installed follow-up: replace only the temporary hwads-request-trace.php in HWADSTEST/wp-content/mu-plugins; preserve unrelated MU-plugins. Reopen Player Updates under installed 0.15.35 (or newer actually installed version), inspect queue snapshots twice across check-ins and send a fresh log. Investigate AJAX 403 by action, caller and response rather than bypassing authorization. The earlier four null-title warnings were on 0.15.32; absence afterward did not establish a fix without revisiting the same page.

## Installed 0.15.36 log follow-up — November 20 (UTC November 21)

Fresh diagnostic revision-4 log: all 31 traced requests shut down within 172 ms; 29 HTTP 200 and two 302, no fatal, no 403. Four playback upload responses acknowledged 4, 6, 0 and 3 observations, rejecting zero. Aggregate acknowledgements do not identify whether the user's old Beer&SoftDrinks #2094 / version 24 / five-second in-progress checkpoint was cleared. A second fresh snapshot plus received timestamp is required; the snapshot is not a live playback status.

Five strip_tags(null) warnings recur; Player Updates page remains implicated by same request timing. Changed HPADS_Admin::menu to register hidden Player Updates under the real HWADS parent, retaining hidden menu styling and owner capability, so native title lookup can resolve it. PHP lint passes; installed WordPress verification is pending. Source-only, no release/version bump. Do not edit WordPress admin-header.php or suppress the warning.

## 0.15.37 — landing-page link reporting

Built signed immutable editor-link tracking, visit schema 4/link_id, total plus inline link/destination/source/partner breakdown, and fresh action/retry behavior. Existing website-button counts are a subset, not an extra total. Local attribution/SQL/browser checks pass; installed migration, Builder rendering and controlled live click/report reconciliation remain pending. No Box update required. See UPDATE-0.15.37.md.

## 0.15.38 — field containment / testing feedback

Fixed native HWADS meta-box field overflow using shared scoped sizing. Local narrow/wide browser fixtures pass. User confirms scheduling dismissal, 12:00 on new placement, QR editor appears correct, and no repeat nonce error. Await live overflow verification, link-click reconciliation, qualifying-video/duration results and diagnostics on/off profiling.

## Approved interface follow-up and remaining validation — November 20

Source-only changes after user approval: placement ID shown under placement title in Engagement; website-button subset renamed “included” with explicit no-double-add guidance; embed generator clarifies external iframe versus this-site-only shortcode. Pending playback records now uses “Check pending records” and “Records checked at,” keeps playback state diagnostic-only, and refreshes the dedicated GET results page every ten seconds for at most two minutes while a request is pending. No auto-submission, no background refresh when the page is hidden or a purge confirmation is checked. Local refresh unit checks, dashboard aggregation and attribution suites, and all plugin PHP lint pass. No version bump, ZIP or deployment.

Base landing layout is a normal WordPress Page selected by hpads_settings.landing_page_id; it is distinct from per-placement frozen text/layouts. HWADS content bundles carry placement/template content but not this shared WordPress Page or global setting. To migrate the shared base, review the original Page export/content and required assets, import/recreate the Page, then explicitly select it under HWADS Settings → Default landing-page layout. Do not blindly import all Pages or guess matching placement IDs. Original source export still required. Existing published test events and relationships must remain intact.

Keep landing-content/partner live validation, performance/403 reproduction, optional Divi add-on cleanup, installed Player Updates warning verification, release reconciliation and final temporary diagnostic removal pending. Individual HWADS Box engagement attribution is a plan only: authenticated playback already has device identity; future Box-issued signed QR context can attach an opaque Box reference, retain publication/location at event time, scope reporting by permissions and preserve old unknown-device events. No device credential in public QR URLs, no claim of TV audience/unique people, no per-Box classification of website embeds. Do not implement it until separately scheduled.

## User validation update — November 20 evening

Placement 2100 is confirmed by user as the ad that intermittently starts green; do not assume every occurrence or other placements are affected. Playback decoding investigation remains deferred, no playback changes made. User activated standalone Divi Builder 4.20.4; installed compatibility still requires landing-content test.

Fresh uploaded log (UTC November 21 04:25 onward) identifies HWADS 0.15.37, diagnostic revision 4: 13 traced requests, no non-trace PHP errors/warnings; three Player Updates loads finish 118,118,130 ms without the prior null-title warning. One upload acknowledges five observations, rejects zero. No 403 or >1s request identified in this short sample. This supports the warning fix on this tested page/version, not universal compatibility.

Added examples/hwads-shortcodes-and-page-content.json: valid reference/starter JSON covering all six registered shortcodes and shared landing/public Box page bodies. Explicitly NOT a Divi or HWADS import bundle. A genuine importable original Divi layout still needs a compatible export, or the starter bodies can be pasted into native Pages and selected in Settings.

Partner-to-entity linking requested for future design: keep opaque public partner IDs and optionally map internally to a venue, advertiser or WordPress user (staff/designer etc). Roles are not identities and may change. Preserve existing free-text partner codes and historical attribution; mapping grants no permissions, and public links must not expose user email or credentials. No implementation yet. Individual Box QR attribution remains a design plan with minimal additional event metadata, not per-scan hardware calls or a unique-audience promise.

## Account and Box attribution implemented locally — November 20

See ACCOUNT-AND-BOX-ATTRIBUTION-HANDOFF.md. Added scoped account-linked partner generator using internal user/entity IDs and stable public codes; retained misc identifiers. Added authenticated Box-specific signed QR references, visit schema 5 device_id, continued internal-landing context, Box report selector/breakdown, and backward compatibility. All documented local checks pass. No package/version/deployment or player decoding changes. Need live two-Box/partner/permissions validation after packaging. The Divi portability template remains waiting on a simple export from the user's intended import area; reference JSON is not importable there.

## Advertiser embed defaults and renewed Divi freeze report

User clarified advertiser-only views should show third-party embed code only and default to their own account. Implemented in embeds.php/partner-accounts.php: advertiser members who are neither staff nor venue members see only third-party section; initial signed iframe and shortcode use their stable account partner code. Account selector defaults to current user, retains scoped alternatives and miscellaneous-code option. Staff/venue views retain appropriate existing choices. Three render checks added; attribution suite now 79 checks passes. No release/deployment.

User reports placement 2103 also intermittently starts green; prior explicitly identified placement was 2100, so at least two are involved. No decoding changes.

New attached log: 198 traced starts and matching shutdowns, no fatal. Two post.php saves return 302 in 391/411 ms; therefore recorded saves are not multi-minute server stalls, but browser completion or actual content persistence cannot be proved from this alone. 26,571 PHP warning/notice lines (401 distinct texts) appear, overwhelmingly old divi-builder compatibility warnings; hwads-base early translation notice also appears and needs caller tracing before changing lifecycle hooks. Outbound caller is now established: wp-content/plugins/divi-background-plus/wc-am-client.php spent 4,119 ms waiting for besuperfly.com on a Plugins request. Installed version reports 0.15.37; newer source work is not established installed. Next live action: deactivate unused Divi Background Plus, update standalone Builder from installed 4.20.4 to current official 4.27.9 with backup, start fresh log and retry the same save while capturing any browser document/AJAX request that remains pending. Do not infer all freezes share this cause or suppress warnings as the fix.

## Placement 2098 landing-text test — November 20 23:05

User screenshots 23:04:54 → 23:05:11 show placement 2098 QR total 10→12, Box 10→11, Unknown 0→1 and landing loads 13→16; all other placement values and website-embed counters unchanged. This is two QR arrivals (one Box, one Unknown) and three landing loads, not exactly one scan/one load. Cannot assign extra requests to an action without event evidence. Link counters remain zero; phone screenshot shows no added text. Both supplied QR landing URLs still name immutable publication 55, same as earlier. Need confirm text was entered in Placement → Landing page main text, saved/reapproved if applicable, and playlist Updated to a new publication, then Box synced. Native placement permalink is a different route from signed published landing context; use View Published Landing Page to validate publication first. Do not rewrite publication 55 in place or relax signatures to show draft text.

Renamed combined QR KPI/table/trend label to Total QR arrivals in source. Source category names remain separate. PHP lint passes; no version/ZIP/deployment.

## Landing-content correction — Hivertise 0.0.61

The prior 0.0.60 fix did not address the signed landing URL using the site root or ordinary editor HTML passing through Divi’s builder renderer. In 0.0.61, signed landing URLs stay on the ad permalink with their exact publication grant; ordinary editor HTML bypasses Divi builder-only filters. Standalone content tests and the local WordPress/browser landing suite pass. The signed permalink browser regression is added but its broader fixture did not initialize in Playground, so it remains unverified locally. Installed site acceptance is still required; live publication 146 fields were not available for direct inspection. No deployment. Keep Builder 4.20.4 per user; no upgrade prerequisite.

## Installed 0.15.39 review and remaining test plan — November 21

User explicitly requests investigation of the 40 hwads-base early translation-loading notices. Trace the actual caller/lifecycle before changing hooks; do not suppress warnings as a fix. Latest log has 39 complete HTTP-200 traced requests and no fatal/database errors; it does not establish playback upload acceptance or landing-content fix success.

BeSuperfly request originates in Divi Background Plus wc-am-client.php. Licensing/update validation is plausible but exact operation is not captured. User elects to leave it alone for now. Revisit only if repeated waits, connection failures or editing/update blockage make it materially disruptive; observed ~2-second wait alone is no urgent action requirement.

Next controlled installed tests: (1) placement 2098 main text/normal link save→reopen→private preview→approved playlist Update→new published landing, then synced Box QR; (2) one source-specific QR arrival/landing load and one editor-link click reconciled separately, page reload only landing; (3) standalone Builder 4.20.4 text/image/button link rendering and ad/title visibility settings without draft leakage; (4) miscellaneous and account-linked partner generation/default advertiser-only third-party UI and role-scoped reports; (5) two-Box attribution and old unassigned events, if included in installed 0.15.39 package; (6) date/Box/location filters, comparison, thumbnails/IDs, subset/total labels; (7) pending upload check automatic results and current acknowledgements/rejections; (8) Player Updates warning recurrence and exact same-save/network capture only if freeze recurs. Before testing source-only UI/account/Box additions confirm package manifest/source inclusion; do not mark a feature failed merely because not installed. Preserve already-passed QR source/embed impressions/direct-click tests as targeted regressions, not a full rebuild. Playback qualification/threshold delivery tests remain separately deferred unless user brings them back into scope; green-start decoding investigation remains deferred, with 2100 and 2103 noted.

## November 21 midday user acceptance update

User reports published landing loads correctly via fresh link/QR and metrics increments appear accurate; mark this controlled counting test passed. Other instances remain stale. Supplied example explicitly pins publication 56; subsequent unchecking Show ad/Show title does not change that same URL after saving placement/playlist/venue. Do not assume a current-publication rendering bug from a historical URL: signed landing resolver intentionally reads the URL's immutable version. Requested a NEW View Published Landing Page URL after playlist Update to distinguish failure to publish/save from an old-tab/stale-issued-link case. Current screenshot of editor shows both checkboxes checked; this does not verify that unchecked values persisted after save. Need scoped saved flags and fresh publication identity if latest page also fails. Do not silently serve draft/latest mutable fields through an old publication grant.

Partner testing remains in progress. Date/filter testing is pending. Two-Box attribution is an explicit onboarding/rollout gate when the SECOND HWADS Box is added; keep it visible in subsequent rollout checklists. Do not create a timed automation to watch this milestone. Physical venue-replacement Box build is the user's next real-world acceptance phase: queue health, offline/reboot/sync, branding, playback and current published content checks then; do not claim those passed from local tests. Performance/freeze capture remains conditional on recurrence. User's successful metrics test does not establish all configurations/permissions.

## Repeated editor conflict loop — November 21

User confirms unchanged and changed saves both repeatedly reject after refreshing the recovery page. Found and fixed stale hwads_revision replay by server recovery and client field restoration, including old recovery transients. Concurrency checks remain intact. Also replaced editor-only native placement permalink with actual current published landing/private preview URL. See EDITOR-RECOVERY-FIX-HANDOFF.md. 28 editor/startup checks, four permalink cases and isolated browser fresh-revision/content regression pass. Source only; not installed. Initial reason record revision changed remains distinct from the now-reproduced recovery loop.
