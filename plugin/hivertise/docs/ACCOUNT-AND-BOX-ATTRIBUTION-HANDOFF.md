# Account-linked partners and individual Hivertise Box attribution

November 20, 2026. Source-only, no version bump/package/deployment. Current header remains 0.15.38; coordinate release allocation with packaging chat.

## Account-linked partners

Existing WordPress user IDs identify people regardless of changing HWADS roles. Venue and advertiser records can also be associated. The embed generator now offers an optional account selector beside the existing miscellaneous partner identifier. Scoped user visibility follows HPADS_Teams::visible; entity visibility follows HPADS_Core::can. It lists up to 200 users plus accessible venues/advertisers. No emails are exposed. Account associations never grant account/content access.

An account gets a stable random acct-* public partner code, with a bidirectional non-autoloaded option mapping to the internal type/ID. Repeated generation reuses the code. It does not expose the user ID publicly or reinterpret miscellaneous historical codes as accounts. Main Engagement partner labels resolve names only when the viewer can access that account; otherwise the opaque code remains. Roles are not attribution identities. Existing misc codes and signed source/grant paths are preserved.

Mappings live in WordPress options and therefore require a complete database migration to preserve, or a separately designed explicit account mapping. HWADS content-only export does not transfer these identities or analytics. Do not guess account matches by role, name or numeric ID on a different installation.

## Individual Box attribution

Authenticated playlist API payloads issue stable opaque Box QR references. Primary/house and weighted/fallback manifests all use that context. Existing player releases consume these URLs without a protocol change; sync the Box after installing the plugin. Published playlist IDs do not have to change just to refresh QR URLs. Website embeds are never assigned a physical Box identity.

QR signatures bind Box reference in addition to existing placement/publication/source. Source/Box substitutions or stripping a newly signed Box reference fail validation. Signed internal landing routes preserve Box context, including configured-button and published-content link contexts. Public refs are not device credentials; copied links retain issued attribution, not verified physical scan location.

Visit schema 5 adds device_id default 0 and device/day index. Existing events stay 0; no retrospective inference. Canonical event writes add the mapped Box ID without an additional event/counter. Playback already includes authenticated device_id. Engagement adds a permission-scoped Hivertise Box selector over playback and QR/landing events and a Box QR breakdown. Website embeds and unassigned historic events are excluded under a selected Box, explained in the UI. Overall counters remain the same event totals. Inaccessible Box identities remain grouped without names; filtering requires access. Event location still follows existing recorded playback/immutable-publication rules, not a claim of current physical location.

Costs: one additional visit-row numeric field/index, stable option lookups for reference resolution and larger URLs; no new request to hardware per scan and no per-event registry creation. Box registry created once per authenticated Box, partner registry once per selected account. Local tests do not substitute for live-host timing.

## Files and checks

New includes/partner-accounts.php and includes/box-attribution.php. Updated web-metrics.php, embeds.php, assets/embed-codes.js, api.php, playback-mix.php, visit-metrics.php, event-ledger.php and engagement.php. Tests updated under tests/ plus new partner-accounts-standalone.php. SQL fixtures now include historical device_id=0 defaults.

Passed locally: 75 dashboard/policy/SQL checks; 76 attribution checks; 6 account-association cases; 27 existing embed/QR route cases; 8 landing-content route cases; web/visit schema checks; 4 older/current Box wire scenarios; actual browser impression/client/third-party/account-generator checks; dashboard browser controls/comparison/mobile checks; 47 PHP syntax checks. No playback-decoding changes or new player files.

Installed validation: backup, plugin schema upgrade, generate account-linked and miscellaneous embed codes, verify named partner totals with scoped users, sync two Boxes, scan the same placement from each and reconcile individual/overall QR totals, follow an internal landing link and validate retained Box identity, test accessible Box filter and historical unassigned data. Recheck before scheduling release/deployment.

## Divi and template follow-up

Official standalone Divi Builder changelog currently lists 4.27.9 dated 2026-09-18 at https://www.elegantthemes.com/api/changelog/divi-builder.txt . Do not substitute the Divi 5 theme version for this plugin version. Previously supplied shortcode-reference JSON is not a Divi portability export and the context error is expected. Need a simple layout exported from the user's intended Divi import area to produce/validate the matching template envelope; no Divi importable artifact is claimed yet.
