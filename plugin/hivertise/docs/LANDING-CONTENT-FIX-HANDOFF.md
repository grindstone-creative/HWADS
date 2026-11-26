# Landing content fix — November 21, 2026

Source-only, ready for test packaging. No version allocation, ZIP or deployment. Preserve concurrent source work; current header remains 0.15.38.

## Reproduced failure and changes

An existing frozen landing record containing main_text='' and real literal Classic text in description rendered nothing for [hwads_ad_content]. The empty value masked its fallback. Regression test failed before the fix and passes after it. This establishes a real failing code path; live database values for placement 2098/publication 55 were not available, so the exact installed cause is not claimed proven.

- Added a shared frozen-text resolver in landing-layout.php. It uses nonempty main_text; legacy empty main_text can recover literal text from the SAME frozen description. Divi/custom-layout bodies and HWADS layout shortcodes are not inferred as simple text, avoiding recursive or duplicate layouts. It never reads unpublished text to populate a public page.
- New publications and private draft items include main_text_explicit, preserving intentionally empty dedicated fields. Existing publication rows are not updated in place.
- During a native Classic save, a changed plain body with an unchanged dedicated text field is normalized into landing_text. Dedicated text edits/explicit clearing win. Existing custom/Divi layouts remain independent; starter layout placeholders are preserved rather than overwritten when plain body is promoted.
- Explicitly saves the auxiliary landing-text TinyMCE editor during form submit/FormData construction, including when other builder handlers control the main editor. Source/text mode is preserved.
- Public rendering, shared content shortcode and publication link snapshotting use the same content resolution.
- Placement editor warns when saved text differs from the current published text, instead of leaving an unmarked draft/public discrepancy. Existing approval and playlist publication checks remain required.

## Files

plugin/hpads/includes/landing-layout.php, placements.php, core.php, landing-links.php, native-editor.php; assets/editor-guard.js.

Tests: new tests/landing-content-standalone.php and landing-text-save-browser.mjs; attribution fixture host adapter updated for the shared resolver.

## Validation

10 content/save-rule regressions pass: legacy blank shadowing, intentional new blank, frozen text priority, no recursive layout substitution, Classic text promotion, preserved starter layout, explicit field edits/clearing and custom/Divi independence. Isolated browser check passes for stale auxiliary textarea synchronization and source mode preservation. Existing 79 attribution, 75 dashboard/SQL, 9 inline, 18 Classic editor checks pass; 27 embed/QR routes and 8 landing-content routes pass; all 47 plugin PHP files lint clean.

These are local host adapters and browser fixtures, not the licensed Divi 4.20.4 runtime or live WordPress database. User's screenshots prove shared template literal text is rendered and title/media context works; the failing simple text requires installed verification after packaging.

## Installed verification after packaging

Keep Divi Builder 4.20.4 as explicitly requested. Check placement 2098 saved landing text, private draft preview and View Published Landing Page. For new saved text, complete normal approval and Update the containing playlist; then sync the Hivertise Box so newly issued QR links use the new publication. Old signed URLs continue to reference their original snapshots. Verify the test sentence and link appear and a single link click increments only the intended link metric. Do not alter publication IDs manually or expose draft text through old public links.

No additional user input is needed for local packaging; if the installed page remains blank, obtain scoped saved-vs-public text presence/version diagnostics before claiming a further cause. The failed native Chrome attempt supplied no evidence about live saved content and was abandoned.
