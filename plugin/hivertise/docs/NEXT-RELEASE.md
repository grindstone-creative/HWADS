# Hivertise 0.0.10

Hivertise 0.0.10 — single landing-page editor and Divi fix

INSTALL
Upload hivertise-0.0.10.zip through WordPress Plugins > Add New > Upload Plugin.
Replace Hivertise when prompted. No reset or demo import is needed. Existing ads,
credits, orders and approved published snapshots are preserved.

CHANGES
- Removed the duplicate Landing page content section and its separate text editor.
- The standard WordPress editor now owns the complete landing-page content.
- Existing separate text is inlined into that editor when an authorized user opens
  an old ad or template. Existing layouts and additional text are preserved.
  This prepares the native draft; it does not approve or publish it.
- Show ad placement on page and Show page title switches now live in the Save sidebar.
- Ad Editor remains in its own section below the native editor.
- Removed the old Hivertise Classic preference that disabled native Divi controls.
  Both ad post types register for Divi even before the theme finishes loading.
- Builder save synchronization registers early and preserves approval requirements.
- Native permalinks and standard WordPress Preview from 0.0.9 are retained.

TEST
1. Open an existing ad: its previous landing text should appear in the top editor.
   There should be no second Landing page content text editor below the Ad Editor.
2. With Divi installed and ads enabled in its settings, confirm its normal controls
   appear above the main editor. Switch between Classic and Divi backend editing;
   the separate Ad Editor should remain available below either editor.
3. Change content and preview, then save and reopen. Confirm edits persist, old
   separate text does not return, and Divi save prompts work normally.
4. Confirm title/media switches in the Save sidebar persist. Those switches affect
   the built-in layout or corresponding shortcodes, not arbitrary custom modules.
5. Verify View Ad still shows approved content until fresh approval/publication.
6. Continue physical Box, two-device attribution and translation-notice tests.
7. LAST: live WooCommerce checkout and payment lifecycle testing.

VERIFIED LOCALLY
Temporary WordPress 7.1.5/PHP 8.3/SQLite with local Chrome: legacy text migration,
single editor, native saving/reopening, sidebar switches, unchanged approval revision
on opening, frozen public snapshot, and Ad Editor visibility when the Classic editor
area is hidden. Native preview, permalink, nonce, oEmbed, old-link and slug regressions
also passed. PHP syntax passed for all 58 plugin PHP files. Focused tests cover Divi's
late initialization, post-type support, builder metadata, canonical body saves and
fresh-approval rules, plus landing-content and existing editor/approval regressions.
The actual licensed Divi package is not present locally; its installed controls and
complete builder interaction still need your test. No live site or hardware changed.

Menu Manager's separate Publish label/publication-note change is not included:
that screen's source has not been supplied in this workspace.
