## 0.0.79

- Customize widgets on Dashboard and Engagement Overview. Each user can show, hide, pin, and reorder their available widgets.
- Dashboard adds role-specific schedule, playlist publication, USB verification, ad engagement, and paid booking summaries.
- Engagement adds placement rankings and most-clicked links using the active report filters. In QR & landing, View links opens inline under the click total with each destination and its sources.

## 0.0.78

- Engagement opens with a summary and activity chart. Playback, Website embeds, and QR & landing have their own tabs. Placement reports show QR sources and landing-page links on demand, and use stacked rows on phones.

## 0.0.77

- The Hivertise Dashboard puts assigned approvals, requested changes and drafts within reach. Hivertise Box check-ins and updates appear for people who manage them.

## 0.0.76

- Ads now offers **Delete…** with a confirmation step. Unused placements can be permanently deleted. Placements with tracking, playlist history, or bookings are archived when they are clear of current and scheduled playback.

## 0.0.75

- Use **Archive ads** in Ads and **Restore ads** in Archived. Bulk results identify skipped ads and explain why they were skipped.

## 0.0.74
- See Scans by photo under QR & landing for a selected placement. Shared and older codes reconcile to the placement total.
- Ad Rotation shows one creative per turn and tracks plays, website activity and QR arrivals by creative. Photo albums still open the full gallery from each QR.
- USB export settings show photo coverage. Website embeds vary the first ad while preserving the weighted rotation.
- Archiving frees current playlist positions and preserves reservations and engagement history. Restore makes the ad available for explicit reassignment.

## 0.0.73

- Archive expired ads from the Ads list even when they are still in playlists. Restore an ad to reuse those memberships and set a new schedule.
- Protect ads with current or scheduled playback. Archiving an expired ad retains paid reservations.

## 0.0.72

- Add and reorder multiple photos in a placement. The first photo is the cover. Website playlists and Hivertise Box advance to the next photo each time the placement plays. QR scans open the full album.
- Fit, Fill and None let still photos of different sizes use the selected TV orientation.
- USB exports retain the playlist weights by default. Select **Include every album photo** in USB exports to guarantee every eligible photo appears in the ZIP.

## 0.0.71 — December 14, 2026

- Catch up published playlists that still carry an older schedule after an ad’s end date was saved and approved. Hivertise applies the existing approved revision without a manual playlist save.
- Show playback and schedule status in the Ads list, including ads that are still running while their saved end date has passed.

## 0.0.70 — December 11, 2026

- Fixed a false revision conflict when Divi saves a layout before the ad editor submits its settings. Consecutive saves can apply both the layout and landing-page settings. The editor still asks for review when a newer edit conflicts with the form.

## 0.0.69 — December 11, 2026

- Process the ad editor form once per save. WordPress can finish follow-up post updates and clear the browser backup after a successful save.

## 0.0.68 — December 11, 2026

- Name device export downloads with their TV label and the 12-character Export ID displayed in Hivertise.

## 0.0.67 — December 9, 2026

- Load the current ad editor after each save so consecutive saves use the latest revision.
- Show recovered landing-page choices as soon as the editor opens after a save conflict.

## 0.0.65 — December 7, 2026

- Publish approved ad revisions into their existing live playlists after approval. Live embeds use the new publication. Previously issued signed links still open their original publication.
- Keep the newest USB export visible and put previous ZIPs under **Older exports**. Show playlist titles and versions on separate lines and use the same short Playlist ID as USB Writer.
- Show when the current version went live under **Hivertise status** in Playlists. Filter Ads by owner, venue or location and show update and recorded approval dates.
- Show all placements in each Engagement tab on one page.

## 0.0.64 — December 7, 2026

- Apply a replacement from its **Use this ad** button. Check multiple ads to add them together from a footer that stays visible while the picker list scrolls.
- Open per-destination engagement reports from **View links**, including when JavaScript is unavailable.
- Keep saved drafts separate from submitted revisions. Authors can replace or withdraw a pending submission, and reviewers approve the copy they opened.
- Keep WordPress and Divi autosaves from resetting the ad’s review state. Use native ad permalinks with shorter signed landing parameters.

## 0.0.60 — December 6, 2026

- Keep saved Classic Editor landing copy visible when an older frozen ad publication has an empty legacy main-text field. Public rendering falls back only to the body stored in that same publication; it never reads draft text.
- Preserve the existing title, ad media and visibility settings, including pages using a shared WordPress/Divi layout.

## 0.0.59 — December 5, 2026

- Render company and location profile pages through WordPress's normal singular-page flow so Divi Theme Builder templates can style them.
- Enable Hivertise company/location post types in Divi and add profile shortcodes for logos, descriptions, opt-in location addresses and company locations.
- Keep the existing Hivertise profile URL parameters, publication checks, address privacy, and a built-in profile-content fallback.

## 0.0.58 — December 5, 2026

- Show an optional company or advertiser logo at the top of each published ad landing page, with a per-ad visibility option.
- Let company/location managers add a public landing-page description, choose whether logo clicks open the company or location page, and set an optional third-party logo destination. Location addresses stay private unless explicitly marked public.
- Add public company, location and advertiser pages, and advertiser logo settings. Existing ad-level External URL behavior is unchanged.

## 0.0.57

- Keep the shared ad title and media above each saved landing body. Hide each unchecked row without leaving a gap.

## 0.0.51 — December 4, 2026

- Show the same 12-character playlist ID in the Devices list, device export details, and USB Writer selectors. Keep numeric playlist and publication records internal so the person loading a drive can match the ID across both screens.

## 0.0.50 — December 4, 2026

- Treat every published playlist as an immutable version. Website playlists render their published snapshot until republished, and USB exports use the published playlist versions recorded in the export manifest.
- Keep export history available, report published, generated and installed version status for each device, and include a verifiable `adpoc-export.json` manifest in each download.
- Include source playlist/version provenance and included placement IDs in USB export plans; expose the selected published version in device heartbeat responses.
- Complete playlist composition safeguards and retain the four standard playlists at each location.

## 0.0.49 — December 3, 2026

- Save composed native-editor featured images as compressed JPEGs to prevent oversized form payloads from being rejected. Existing PNG payloads remain supported, and output dimensions stay within the server limits.

## 0.0.48 — December 3, 2026

- Select several approved ads in a playlist and add them together to the next open positions. The batch is checked and saved as one playlist change; existing ads stay in place. New playlists still need publishing before they go live.
- Show the newest selected playlist publication date and time beneath each device's latest playlist ID.
- Serve still-image ads in website playlists as cached, bounded-size JPEGs, while keeping videos and live QR overlays intact. Cache optimized images when playlists are saved or their source playlists are published.

## 0.0.47 — December 3, 2026

- Add a WooCommerce Ad Credits product with automatic fulfillment to the authorized advertiser wallet after payment.
- Show the latest published USB playlist ID in Devices, matching USB Writer 1.0.12.

## 0.0.46 — December 3, 2026

- Use the main editor column for Ad Details, give the destination selector a full-width row, and stack fields when the panel is narrow.

## 0.0.43 — November 30, 2026

- Add reusable Website Playlists with per-width ad counts, mobile timing, and live source playlist references.
- Add Community sections with contributor-only flyer submissions, capacity limits, review, and scheduled publication.

## 0.0.42 — November 30, 2026

- Show USB Writer check-in status and reported software separately from playback.
- Pair with station package 0.6.14 for an authenticated Writer heartbeat, a desktop shortcut, and one-time key entry.

## 0.0.40 — November 29, 2026

- Download a location’s latest saved USB batch from Export for USB or an authorized Writer record.
- Download only the assigned TV folder from that TV’s Devices record.

## 0.0.39 — November 29, 2026

- Prevent WooCommerce's customer admin redirect from intercepting authorized Hivertise dashboard and scoped admin routes.
- Keep ordinary customers and unrelated WordPress/WooCommerce administration restricted; grant no new role capabilities.

## 0.0.38 — November 29, 2026

- Remove obsolete duration-band pricing controls and calculation paths. Configure base and per-second rates only; new quotes use image/video duration limits of 20/60 seconds.
- Open and focus the selected location's pricing controls from the company Pricing tab.
- Restore role-specific dashboards at the dashboard URL; keep Engagement separately available.
- Add authenticated frontend/preview links to the Hivertise panel and an owner-only exit from role preview.

## 0.0.37 — November 29, 2026

- Move Placement Pricing into its own company dashboard tab, including location overrides and protected, revision-checked saves.
- Provide inherited global pricing defaults: 95 credits per 30-day placement; +5 credits per image second after 10 (maximum 20), +3 credits per video second after 30 (maximum 60). Preserve explicit pricing overrides and frozen reservation terms.
- Add Today to engagement report date ranges, using the site timezone and retaining report scope and comparison controls.

## 0.0.36 — November 29, 2026

- Move placement pricing to company defaults and optional location overrides, editable only by SuperAdmins. Existing location rates and confirmed reservation prices are preserved.
- Exclude recognized automated engagement requests while preserving redirects, with private aggregate diagnostics for SuperAdmins.

## 0.0.35 — Billing & Credits design

- Redesign billing with stacked accessible labels, aligned responsive form grids, grouped cards, short field guidance, clear balance summaries and contained transaction tables. Credit, reservation, approval and permission rules remain unchanged.

## 0.0.33 — November 28, 2026

- Add an opt-in Fixed code checkbox to QR settings. A fixed QR follows the same ad in the current approved playlist publication.
- Keep TV and website attribution on fixed QR scans while preserving existing publication-specific QR links.

## 0.0.31 — November 28, 2026

- Reuse one prepared USB ZIP across download, sending and transport retries.
- Render identical slide payloads once across TV folders; invalidate on changed settings or export content.
- Reject an obsolete in-progress render if export settings change before delivery.

## 0.0.30 — November 28, 2026

- Use HIVE/Hive device labels with legacy record, QR and shortcode compatibility.
- Add permission-checked device-page software actions through the existing signed updater.
- Generate credential-free initial setup kits with a local setup window for prepared devices.

## 0.0.29 — November 28, 2026

- Add Remote shell and Screen share links to USB Writer device records.
- Apply newer approved QR settings when manually managed playlists are explicitly published or updated.

## 0.0.28 — November 28, 2026

- Preserve the editor QR box dimensions and position in USB JPEG exports, including dense tracking codes.
- Stamp ZIP entries with the actual export date/time rather than January 1, 1980.

## 0.0.27 — November 28, 2026

- Show USB Writers in the existing Hivertise Player Updates device table with their native device links and installation status.

## 0.0.25 — November 27, 2026

- Infer new-ad destinations from authorized context or one eligible location; require an explicit destination for ambiguous uploads.
- Restore draft/live QR overlays in playlist canvases without modifying frozen data or counting preview engagement.
- Protect managed/reservation snapshots from legacy reference migration.

## 0.0.24 — November 27, 2026

- Allow scoped USB Writers to download selected published playlists for offline screensavers without generating playback or venue engagement metrics.
- Fill USB export TV slots from the selected location and retain Skip in every slot.

## 0.0.23 — November 27, 2026

- Company defaults for new Vendor Ads playlists and explicit manual/reservation switches on existing playlists; protect reservations, saved assignments and publication history.
- Permit manual Vendor Ads settings and approved ad selection/publication without credits.
- Restore normal landing checkbox sizing and live Quick Ad Editor QR/overlay previews within bounded responsive canvases.

## 0.0.22 — November 27, 2026

- Duplicate playback devices at the same location, copying saved playback settings with a new identity and no shared credentials/history. Rotate the new key before connecting a Hivertise Box. USB writer records themselves are not duplicated.
- Preserves Menu Manager integration and all earlier changes.

## 0.0.21

Add optional same-site Menu Manager integration: + Menu Block in the placement Ad Editor copies a published landscape or portrait PNG into normal local media and stores its output/revision binding. Menu publication refreshes linked placements without changing schedules, destinations or playlist position; normal approvals retain the last approved slide while a replacement is pending. Approved, orientation-matching playlist choices and eligible-location controls replace draft selection. Legacy refresh changes only the linked published item, preserving other ad drafts. No Box runtime update is required.

## 0.0.20

Fix restored role selections leaving required venue/advertiser memberships hidden; add inline membership checks and clearer server errors. Mark team-account credential fields for new-account password handling to discourage signed-in credential autofill.

## 0.0.19

Team-user assignment controls now follow the selected role, hiding and disabling irrelevant fields and explaining Designer location access. Server-side permissions and scope validation are retained.

## 0.0.18

Removed the custom 12-character minimum for initial team-account passwords. Keeps standard WordPress password storage, required initial password, role/team permission checks and existing accounts unchanged.

## 0.0.17

Installed WordPress Font Library choices, selected local font loading, immutable published font snapshots, composed featured-image and USB export support. Companion Hivertise Box 0.6.10 adds verified offline font assets and preserves released USB writer controls. See FONT-LIBRARY.md.

## 0.0.16

Automatic composed featured images for native and Quick Ad Editor saves/uploads; selected/uploaded video thumbnail support; user featured-image overrides and explicit automatic reset; bounded nonblocking failure handling. See FEATURED-IMAGES.md.

## 0.0.15

Added a separate Quick Ad Editor with fresh per-selection reads, individual whitelisted saves, full-width thumbnails, basic settings and validated drag-and-drop draft uploads. Native individual and landing editors remain unchanged. See QUICK-AD-EDITOR.md.

## 0.15.41

Top-level Ad / Landing tabs on the existing workspace; selected-ad landing text, switches and layout editing with retained draft state and existing revision/approval/publication safeguards. See docs/UPDATE-0.15.41.md for validation and visual Divi editor limits. No confirmed freeze fix.

## 0.15.40

Grouped scoped Placement filter and responsive engagement controls; native square comparison checkbox; editor recovery revision exclusion including old records; canonical published/private editor landing link. Preserves pending landing-content and attribution fixes. Local checks pass; installed acceptance pending. See docs/UPDATE-0.15.40.md.

## 0.15.23 — 2026-11-18
- Use the WordPress Classic Editor for HWADS ads. Remove automatic Divi starters, builder edit links/notices and the Divi-specific duplicate save hook. Disable builder UI for HWADS records without changing stored layout metadata or other site pages.
- Preserve previously authored layouts, publication data and legacy front-end rendering.
- Single-ad videos start paused with metadata-only preload. Remove duplicate hidden video downloads and release preview sources during saves. Remove the Divi promotion DOM scanner.

## 0.15.20 — 2026-11-18
- Prevent null array offsets in admin menu routing on non-HWADS screens and normalize missing screen post types.
- Remove the explanatory paragraph below the location player preview.
- This update does not modify Divi or Divi Background Plus, or suppress their deprecation warnings.

## 0.15.19 — 2026-11-17
- Replace the text compilation with a combined location player preview below the location selector. Reuse the device QR player renderer and published assignment selection, with landscape/portrait defaults and specific Hivertise Box overrides. Keep the location preview authenticated and excluded from impression tracking.

## 0.15.18 — 2026-11-17
- Show the selected location’s configured playlist compilation below the location selector, including weighted shares/fallback or Primary/House assignments.
- Use saved per-ad video frames in Ads list thumbnails and the template picker, with lazy loading and existing poster/icon fallbacks. Playlist strips retain their existing selected-frame previews.

## 0.15.17
- Add shared venue/location Box branding with native PNG selection, inherited fallback, verified API metadata and selective media migration.
- Retain signed QR URLs through the actual Box API projection; fix the 0.15.16 attribution connection.
- Add capability-gated pre-download scheduling and acknowledged cancellation for refreshed Box bootstraps. Preserve legacy scheduling for older devices.
- Pair with Box 0.6.0 and a separate one-time startup/display/first-boot setup bundle.

## 0.15.16 — 2026-11-16
- Separate signed QR arrivals, landing-page loads and configured website-link clicks; retain immutable publication attribution and label older unversioned Box QR arrivals separately.
- Supply signed QR URLs to Box manifests; pair with Box 0.5.5 to preserve attribution through cached playback.
- Replace main-dashboard record lists with scoped role-specific work summaries and authorized actions. Use Approvals first for SuperAdmin and Action focused for Venue Admin.
- Add a matching unpublished-work filter to the Ads library. Preserve reviewer assignments and existing publication permissions.

## 0.15.15 — 2026-11-16
- Move Edit placement beside Remove in playlist controls. Confirm placement removal with the native browser confirmation; Cancel preserves the selected slide.

## 0.15.14 — 2026-11-16
- Permit native plugin ZIP upload, replacement and activation in View As HWADS Admin using effective role capabilities and WordPress nonce checks.
- Identify these operations as real site changes in the preview banner. Keep other preview mutations and unsupported roles blocked.

## 0.15.13 — 2026-11-16
- Select venues, locations, advertisers, playlists, templates or placements for export; review required relationships before download.
- Choose records from uploaded bundles and reuse existing venue/location/advertiser destinations without overwriting their settings or live playback.
- Keep partial selections independent of sibling content; include required media and supported shortcode dependencies. Add destination-specific repeat-import tracking and stale-preview checks.

## 0.15.12 — 2026-11-16
- Register native venue, location, device, advertiser and Ads lists under the HWADS parent menu so HWADS Admin and effective View As roles pass WordPress's native menu access check without WordPress Posts permissions.
- Register authorized creation routes without adding duplicate visible menu items. Keep sidebar highlighting aligned with native lists; preserve existing scope and record authorization.
- Retain the pending Device uptime column in place of Player software, using the existing heartbeat uptime reading.

## 0.15.11 — 2026-11-16
- Show the Add New Plugin sidebar shortcut whenever the effective account/role has plugin-install capability, including the original administrator and supported View As roles.
- Allow the native uploader screen to be viewed in role preview; retain existing server-side upload/activation restrictions. Roles without install capability receive no link.

## 0.15.10 — 2026-11-16
- Grant native plugin upload/update/activation access to the current HWADS Admin role (hpads_team_admin), in addition to the previously supported legacy role.
- Label the focused HWADS submenu Add New Plugin. Preserve the read-only role-preview restriction and existing permissions for other HWADS roles.

## 0.15.9 — 2026-11-16
- Remove the redundant standalone Playlists menu for venue-access roles; playlists are reached through the venue dashboard.
- Consolidate venue and location navigation onto the venue dashboard/editor with the selected tab and location. Remove the old workspace handler and duplicate standalone venue header; no bookmark redirects or compatibility layer.
- Keep native search, status, sort and copy links on the consolidated flow. Render the same dashboard for authorized read-only venue users without granting venue-edit permissions.

- Move Venue Details below Save in the native right sidebar; keep the venue's tabbed lists in the main column.
- Switch venue tabs, location filters, search, sorting and pagination in place while retaining unsaved venue edits. Browser Back restores the previous section.
- Reinitialize template upload controls after loading the Templates section; keep list GET forms separate from the native venue save form.
- Add the shared public Hivertise Box page, site-logo login branding, and optional WordPress/Divi page override; expected playback follows each Box's effective published configuration without exposing credentials.
- Add preview-first, create-only content import/export with media/overlay/relationship remapping, repeat-import handling, failure rollback and a demo seed.
- Add acknowledged pending queue purge for exact snapshot checkpoints, paired with Hivertise Box 0.5.4; reported history and playback remain intact.
- Add local/remote/unknown website embed impression reporting with immutable publication/revision attribution, deduplication, bounded ingestion and retention. Configured-playback previews do not count as impressions or Box plays.

## 0.15.8 — 2026-11-16
- Remove the redundant Locations metabox from the venue editor; location navigation and creation remain in the dashboard's Locations tab.
- Replace the overlapping native title hint with a browser placeholder while retaining its accessible label on HWADS editors.
- Move Devices Dashboard Venue/Location filters below the status cards, directly above the native list.
- Add Plugin Upload for the legacy hpads_admin role through WordPress's native uploader, including replacement/update and activation permissions. Other HWADS roles keep their existing plugin permissions.

## 0.15.4 — 2026-11-16
- Implement Main HWADS, Venue and Devices dashboards. Show device status summaries above the native device list.
- Replace simplified workspace tables with the existing native WordPress playlist, template/Ads and device lists. Preserve Date, search, sorting, status filters, pagination and copy actions.
- Add All locations within a venue and venue/location device filters; apply scope to rows and counts without expanding permissions.
- Add a native Locations metabox to venue editors and visible venue dashboard links. Preserve existing associations and published snapshots.
- Show reported player software and authorized remote-access links on the device list. No Pi update is needed for dashboard changes.

## 0.15.5 — 2026-11-16
- Render authenticated landing previews through the front-end WordPress lifecycle instead of an admin request. Existing admin preview links forward after authorization. Preserve private/no-store/noindex responses and deny anonymous access.

## 0.15.2 — 2026-11-16
- Combine template and placement navigation into Ads, with All, Templates and Placements tabs in the native WordPress list. Add a Type column and separate creation actions. Keep existing records, editors, permissions, approvals and playlist publications.

## 0.15.1 — 2026-11-16
- Make location workspaces visible directly in the Venues list and dashboard venue/location tables. Show linked locations and Add location without opening a venue editor or hovering over a row.

## 0.15.0 — 2026-11-16
- Add venue/location workspaces with Playlists, Templates, Devices and Settings tabs while retaining native editors.
- Copy saved playlists across authorized locations with independent placements, shared media, retained settings and destination approval checks. Source publications and engagement remain untouched.
- Add venue, location and personal template scopes, searchable thumbnail picker, and template copying across authorized venues/locations.
- Label device playback as Playlist revision and link authorized viewers to the stored read-only publication snapshot, including publication date, publisher, placement order, duration and schedule.
- Display dates and times using WordPress General settings across device status, health, placement schedules, history, approvals and engagement; timezone labels follow the configured zone and daylight saving.

- Add on-demand pending-playback snapshots from the Pi, with permission-checked diagnostic views and a read-only `--analytics-pending` CLI. No queue records or playback are changed.

- Add optional per-device Remote shell URL and Screen share URL fields, with saved-link buttons. Preserve older forms and existing device-management permissions; no Pi code change is required.

- Wire the native Devices list’s HWADS status column to the latest heartbeat: device enabled/disabled, online/stale, last contact in the WordPress timezone, reported playback state, active version and reported error. Show Never seen before the first heartbeat.

## 0.14.4 — 2026-11-15

- Fix Engagement registration order so the native menu/direct report link opens for authorized users. Preserve scoped report access.
- Add bounded hardware telemetry to the existing heartbeat and device-health panel: RAM, CPU usage/load/cores, CPU temperature and uptime. Missing readings remain unknown. Pi 0.5.3 collects Linux readings without new dependencies or extra polling.

## 0.14.3 — 2026-11-15

- Put Player Updates above the native Devices list beside its standard views, including empty lists; retain an obvious header action on legacy device lists. Keep SuperAdmin-only access and role-preview restrictions.

## 0.14.2 — 2026-11-15

- Finalize and verify weighted Playback mix, per-location addresses, effective-role menus and offline/fallback recovery.
- Package the current combined source as a distinct upgrade, retaining earlier test archives.

## 0.14.1 — 2026-11-15

- Add location Playback mix with whole-number time shares, inherited devices and preserved legacy overrides.
- Add player time-deficit balancing, shuffled bags, fallback/decoding recovery and persisted offline state while preserving original metrics attribution.
- Add multiline location address and effective-role navigation/dashboard filtering, backed by direct section authorization.
- Include the current shared configuration-connection fixes.

## 0.14.1

- Placement owns Active, image duration and schedule; playlists store ordered references. Upgrade removes duplicate draft fields without changing publications.
- Editor keeps all slides visible, with greyscale/slash labels for inactive, scheduled and expired placements; inherited duration display follows the location.
- Trim Pi manifests and response hints; retain old-version health reports as assignment diagnostics. Clarify device API-access checkbox and expose the Divi layout link.
- Pair with Pi 0.5.1 for legacy fallback/order and playing-file protection.

## 0.13.1 — 2026-11-15

- Keep one native placement/template name, with consistent preview, playlist, published manifest and landing heading values.
- Rename Slide settings to Placement settings; move Active into the heading as an accessible on/off switch. Templates use Template settings and have no playback toggle.
- Add explicit scheduled player deployment, WordPress timezone due times, offline catch-up at the next ready check-in, and cancellation before delivery. TV-off status is not required; no Pi reboot is sent.
- Serialize per-device update queue/check-in/cancel changes to prevent lost commands.

## 0.13.0 — 2026-11-15

- Use one native placement/template name field; remove duplicate single-slide naming controls and keep previews, playlists and published landing titles tied to the canonical name.

- Integrate screen playback starts, completions and cumulative active play time with offline queue, duplicate protection, historical device/location attribution and native engagement reports.
- Add image/poster previews to native Templates and Ad Placements lists, with safe media fallbacks.
- Preserve updater protocol 1 and existing runtime allowlist; Pi 0.4.2 carries analytics in the existing sync runtime.

# Changelog

## 0.12.0 — 2026-11-15

- Add venue-specific outside-ad approval policy with any/all selected reviewers, per-user votes, review notes, immutable revision checks and an audit history.
- Add Approvals queue, personal counts, venue/status/search filters, native placement status filter and private review-only preview.
- Restrict automatic approval to stamped SuperAdmin-authored revisions; preserve approvals on unchanged saves and keep published snapshots live until explicit publication.
- Add SuperAdmin-only player ZIP upload/deployment, authenticated signed device polling, one-time Pi updater bootstrap, staged activation and rollback.
- Hide the classic Divi upgrade promotion only on HWADS editors, initialize empty/default Divi layouts and remove the redundant landing-content edit link.

## 0.11.0 — 2026-11-15

- Add separate Landing page main text rich-text field and landing-only show-ad/show-title checkboxes; keep Divi/native layout editing below.
- Add default shared WordPress/Divi layout page selection and content/title/media shortcodes; support individual layout overrides and frozen published text/flags.

- Reuse the Slide/QR/Elements workspace on native template and placement editors, including media selection and independent template defaults.
- Keep the native landing-page editor and Divi option below the workspace.

## 0.10.1 — 2026-11-15

- Stage incoming preview media and overlays together until all assets load; animate the complete slide, including on arrow navigation.
- Allow decimal overlay/QR coordinates and sizes, including values produced by dragging.
- Accept arbitrary video thumbnail timestamps rather than fixed frame-time increments.
- Keep empty numeric fields empty rather than converting them to zero.

## 0.10.0 — 2026-11-15

- Add responsive full-width slide workspace with thumbnails and Slide/QR/Elements tabs.
- Add QR size/position/drag/resize, colors, spacing and presets; text and Media Library logo overlays.
- Share the small renderer across editing, public embeds and offline Pi playback; freeze and verify overlay assets.
- Add video thumbnail timestamp selection, matching Fade crossfades, and separate entrance/exit controls.
- Add read-only, session-scoped SuperAdmin role preview with team selection.
- Make ad post types discoverable to Divi, protect native editing URLs, synchronize builder post-body saves and copy builder activation metadata.
- Require Full HD dimensions for new media selections/uploads; preserve existing media.
- Includes the unreleased playlist-add and player keyboard/keyring changes below.

## 0.9.2 — 2026-11-15

- Add Placement opens template/media choices instead of silently reusing an existing placement.
- Template choices contain templates only; copies remain independent of their source.
- Placement cards keep their identity; Duplicate is explicit and removed saved placements can be restored without copying.
- Default uploads to the playlist venue when available, preserve scoped permissions and approvals.
- Remove redundant calendar buttons and clarify native playlist Save/Publish/Update wording.

## 0.9.1 — 2026-11-14

- Added one shared location software-update window, editable from either location or device with a separate nonce-protected save. Uses WordPress timezone and defaults disabled.
- Assigned venue admins/account managers and global admins can change it; no device-wide management rights are granted to venue staff.
- API exposes the policy for future updater use, with confirmed TV-off requirement. Automatic installation and TV-power detection remain unimplemented; this release does not schedule any restarts.

## 0.9.0 — 2026-11-14

- Added directional/diagonal wipes and circular/split reveals to transition choices and browser playback surfaces.
- Added device-health telemetry display and authenticated, nonce-protected queued cache cleanup with device acknowledgements.
- Separate Pi 0.2.0 browser package supports offline image/video playback, placement QR overlays, transitions, bounded crash recovery, persistent disable and mpv fallback. Pi hardware validation remains required.

## 0.8.3 — 2026-11-14

- Recognize the native WordPress Update submit action and publish a new immutable playlist version in one save. Published playlists retain Update.
- Preserve native publication status on templates and placements instead of resetting every save to draft.

## 0.8.2 — 2026-11-14

- Moved playlist card Remove directly next to Duplicate. Removal behavior is unchanged; Update publishes the revised playlist.

## 0.8.1 — 2026-11-14

- Dashboard defaults to My Ad Placements; each user can save their own list preference. Devices are optional. Preferences use a WordPress nonce and retain scoped access.
- Added a separate Pi sync/player 0.1.0 package: device-key API access, ETag polling, checksum-verified complete activation, offline fallback, schedules, orientation, heartbeat and persistent playback/disable controls. Requires on-device verification.

## 0.8.0 — 2026-11-14

- Added playlist/placement shortcodes and standalone public iframe embeds, with copy-ready codes and IDs in their editors. Templates and unpublished drafts are excluded.
- Embeds read immutable published snapshots, honor schedules, play videos in full and refresh publication metadata every five minutes. No tracking is added in this release.

- Moved playlist Location and Purpose into a native Playlist Settings sidebar box. Preview and placement cards remain in the main editor, with the same save validation and field names.

## 0.7.2 — 2026-11-14

- Unified template/placement preview-first editing; moved placement navigation under Playlists with an All Ad Placements history link. Added editable placement names to playlist cards and clearer inline creation actions.

- All seven entity types now use actual native WordPress editors, including devices, venues, locations and advertisers. Users/settings use the same details/save-sidebar presentation.
- Venue save is immediately usable, with Save Venue and an active/inactive flag; no approval or separate publication step is required. Added native device key generation, display/rotation and status/QR support.
- Placement landing-page editor is always visible; removed the hidden-editor toggle that caused toolbar sizing issues.
- Playlists use standard Save Draft/Publish, then Update. Removed duplicate sidebar preview/custom publication buttons while keeping the embedded player.
- Authorized HWADS managers can change template/placement ownership, including duplicates, subject to owner and playlist access checks.
- Restricted ordinary advertiser/venue admin menus and direct page access to HWADS and own profile; global staff/WordPress admins retain normal navigation.
- Recorded WordPress-native UI as the project standard in AGENTS.md.

## 0.7.1 — 2026-11-14

- Embedded the private saved-draft playlist player above the placement bucket, with Refresh Preview.
- Added Preview Ad Template to the native save sidebar. It opens the last saved template privately, without needing a placement or playlist.

## 0.7.0 — 2026-11-14 — native editor testing checkpoint

- Ad Templates, Ad Placements and Playlists now open in their actual native WordPress post editors, including Add New. Native content and details save back to the canonical records without duplicate posts.
- Fresh activation uses post storage immediately, without an empty-site migration step.
- Ad templates have native Visual/Code content and a media/details card below it. Placements show a large preview first, details underneath and an optional native web-content editor. Playlists have their title and Slidestone-style bucket, without a web-content editor.
- Added native sidebar save, playlist preview/publication and Save as New Template actions. Ordinary Save Draft remains separate from player publication.
- Preserved secure owner/playlist validation, nonces, scoped native-post capabilities, stable record IDs and immutable published landing/media content.
- Displayed branding is HWADS; compatibility identifiers remain hpads.
- Per-location membership, general UI overhaul, Divi integration and physical-player updates are intentionally outside this focused checkpoint.

## 0.14.5

- Match Upload new ad templates to the playlist Add Placement panel, with shared panel/drop-area styles, clear owner/orientation labels and responsive fields. Move the template uploader above the native list controls instead of embedding it in the filter toolbar.

## 0.14.6

- Cap each playlist at 100 placements and add its own editable Maximum active placements setting. Defaults: Ads 15, Menus 5, Community Events 5, House Ads/Fallback 15. Count Active switches regardless of dates; location mixes impose no additional cap.
- Enforce limits in playlist saves, individual placement saves, upload/copy capacity checks and publication, with per-playlist save locking and live counts. New entries can start inactive when slots are full.
- Keep inactive artwork full color and editable in the large canvas, with a red border and Inactive tab. Only thumbnails retain greyscale/slash marks; scheduled slides use an amber frame.
## 0.0.50 — December 4, 2026

- Treat every published playlist as an immutable version. Website playlists render their published snapshot until republished, and USB exports use the published playlist versions recorded in the export manifest.
- Keep export history available, report published, generated and installed version status for each device, and include a verifiable `adpoc-export.json` manifest in each download.
- Include source playlist/version provenance and included placement IDs in USB export plans; expose the selected published version in device heartbeat responses.
- Complete playlist composition safeguards and retain the four standard playlists at each location.
