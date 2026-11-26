# HWADS 0.15.39 — landing content, attribution and reporting TEST release

Packaged from the entire current updater/plugin/hpads source, preserving concurrent pending changes. No deployment performed. Plugin only; no new Hivertise Box runtime required. Existing 0.6.4 consumes refreshed signed QR links after sync.

## Included

- Landing content: fixes legacy empty main_text hiding literal Classic text from the same frozen publication. A shared resolver is used by rendering, shortcodes and link snapshots. New explicit-blank flags retain intentional clears; native Classic plain-body saves are normalized without overwriting custom/Divi layouts. Auxiliary TinyMCE text is explicitly saved during submission/FormData, and the editor warns about saved-vs-published text differences. Old publication rows remain immutable.
- Account-linked partners: scoped WordPress user/venue/advertiser selection, stable opaque public partner codes, retained miscellaneous identifiers, and permission-aware report labels. Advertiser-only embed tools show third-party codes and default to the advertiser's own account. Associations grant no permissions.
- Individual Box QR attribution: signed opaque Box references, retained through internal landing/button/content links; visit schema 5 adds device_id and a reporting index. Scoped Box filtering and breakdowns preserve historic unassigned events without guessing. No device credential appears in the public reference.
- Engagement and landing-link reports: existing qualifying-play/screen-time separation, source/partner breakdowns, native widgets, charts, comparisons, IDs beneath placement titles, Total QR arrivals label, inline View links/Sources and explicit website-button included/subset wording.
- Interface and diagnostics: field containment, QR-editor/date controls from preceding releases, clearer iframe/shortcode instructions, bounded pending-record GET refresh, and corrected hidden Player Updates page registration. Retains shared native WordPress editors and permissions.
- Removes unnecessary Divi-option coupling for public-device/login logo fallback. Keeps optional Divi/Classic landing editing and stored-layout compatibility. The shortcode/page-content reference JSON remains a reference, not a Divi portability import.

## Install and validate

Back up HWADSTEST, upload the plugin ZIP and replace the existing plugin. Retain installed standalone Divi Builder 4.20.4 as requested; no theme or Builder upgrade is a prerequisite for this test. Reload an admin page to run normal schema upgrades. Expected visit marker is 5, web marker 4; do not manually advance markers.

For placement 2098: inspect saved landing text and private draft preview, then View Published Landing Page. Save, complete normal approval if required, and Update its containing playlist to freeze new text. Sync the Box so newly issued QR links refer to the new publication. Older signed URLs still display their original publication; do not alter publication 55 in place or expose drafts through old signatures. Verify the test sentence/link renders and one link activation increments only its intended metric.

Test account-linked and misc embed codes, two Boxes scanning the same placement, scoped Box/partner reports, internal landing attribution and existing historical totals. Compare event rows and dashboards under identical dates, timezone and permissions. Continue qualifying-video/duration verification after updated playlist publications.

The temporary diagnostic MU-plugin is outside the normal plugin ZIP. Its newer trace revision is not installed by this upload. Keep needed diagnostics until the same-page on/off comparison and installed checks finish, then remove only temporary hwads-request-trace.php and archive/delete its log. Do not remove unrelated MU-plugins. No cPanel Terminal or MultiPHP INI Editor is assumed.

## Validation

Passed during packaging: 10 landing-content/save regressions; 79 attribution checks; 75 dashboard/policy/actual-SQL adapter checks; six partner-account cases; nine inline and 18 Classic/optional-Builder contract checks; web/visit schema upgrades and lookup cache checks; 27 existing embed/QR route cases; eight content-link route cases; four older/current Box QR-wire cases; all 47 plugin PHP syntax checks. Isolated Chrome checks pass for auxiliary editor submission/source mode, dashboard dates/tabs/charts/comparisons/mobile, embed impression/source and account-code generation. Pending-record refresh unit checks pass.

These are local fixtures/adapters, not installed WordPress/MySQL, licensed Builder 4.20.4 or physical-TV acceptance. The regression reproduces a real content code path; the exact live cause for placement 2098/publication 55 is not established without its scoped saved/published evidence. Performance/403/green-video causes are not claimed fixed.

## Deferred and excluded

Commerce remains pinned and on the main pending list with its resume instructions. Its isolated code is not included. No financial/cart/checkout functionality is activated. Playback decoding changes, partner migration between installations, an importable original Divi portability template and guaranteed audience/conversions are not included.
