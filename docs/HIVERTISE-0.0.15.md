# Hivertise 0.0.15 — Quick Ad Editor

Based on the complete released hivertise-0.0.14.2.zip, not the older updater/plugin/hpads branch. All existing files except the bootstrap/version are preserved byte-for-byte. No demo content is added. No Box runtime change or deployment.

## Included

Hivertise → Quick Ad Editor is a separate, basic-settings workspace. It shows accessible editable ads (not templates, archived or trashed ads), a media preview, full-width thumbnail strip, location/search filters and drag-and-drop multi-file upload. The individual native ad editor and landing editing remain unchanged.

Every thumbnail selection fetches current server data with a noncached authenticated request. Save ad submits only that ad's ID, revision and supported basic fields. No page-wide batch save; no landing fields, owner, attachment or publication arguments are accepted by the settings endpoint. Existing save validation, workflow/approval invalidation and storage compare-and-swap protection remain active. A conflict preserves form inputs with an explicit reload instruction. The workspace does not poll or coordinate other open editors; users should avoid editing the same ad in both interfaces.

Supported fields: name, Active, image seconds override, start/end date/time in site timezone, external URL, Show QR code and entrance/exit. Videos retain full-length playback. Content-only accounts cannot change scheduling controls. The preview shows the uploaded media; this release does not add QR positioning or overlay editing to this workspace.

Switching/refreshing/reloading with edits offers Save and continue, Discard or Stay. Network requests have a bounded timeout. Writes are never automatically retried: a timeout can leave the result uncertain, so check the current record before retrying. Existing drafts remain safe when upload processing stops.

Uploads use the existing validated media pipeline, explicit owner and optional selected location, preserving resolution/type/permission checks. Each file creates one independent draft. Uploads do not assign reservations, spend credits, publish playlists or change existing live snapshots. Ad-library mode and upload permission are required. Landscape/portrait resolution requirements remain unchanged. Files with unreadable/square geometry may need preparation before uploading; unsupported formats are rejected.

Desktop settings scroll naturally, with panel height aligned to the preview and thumbnails below both columns. Mobile stacks preview/settings with normal page scrolling. No extra landing builder or playlist editor is loaded.

## Local validation

Temporary real WordPress Playground (PHP 8.3) and Chrome:
- Real record saves preserve description, landing text, title/media switches, media attachment, owner and locations; unselected ad revision remains unchanged.
- Rejects stale revisions, unsupported fields, invalid duration and unauthorized subscriber access.
- Browser selection/save, independent-client edit followed by reload, stale-save refusal with input retention, Save/Discard/Stay, nonce rejection and file-input upload/new draft.
- Actual drag-and-drop, aligned preview/settings, full-width strip and wheel scroll chaining checked separately.
- Mobile 390px containment and no unexpected browser script errors.
- All plugin PHP syntax checks and new JavaScript syntax check.

The local instance uses SQLite through Playground, not the host's MySQL. Hosting upload limits, real videos and role-specific acceptance still require user installation testing. No claim of fixing the earlier Chrome/session freezes.

## Install / next ZIP

Install hivertise-0.0.15.zip via Plugins → Add New → Upload Plugin and replace the existing Hivertise version after a backup. Activate and open Hivertise → Quick Ad Editor. Start with one test ad, save basic settings, reopen it normally and confirm the landing content is unchanged. Upload two test files, then assign/publish them through the existing workflow if desired.

No additional credentials, schema changes, Box update or user decisions are required for this build. Do not upload the separate source/tests folder as a plugin.

## Focused installed acceptance — November 27

Use two disposable draft ads (one image, one video), record their names/IDs, and avoid editing the same ad in the individual editor during this ordinary workflow test. General exploration is useful after these reproducible checks:

1. Select an image ad. Change name, Active, seconds, start/end, external URL, QR switch and entrance/exit; save. Select another ad, return and reopen in the individual editor. Confirm each field persisted, the other ad was unchanged and the landing content/media/owner were not altered. Videos should retain full-length playback rather than use an image seconds override.
2. Make an unsaved change and switch ads. Exercise Stay (retain edits), Discard (reload saved state), and Save and continue (save the first ad before switching). Use Reload selected ad to confirm fresh saved data. Optionally test the intentionally protected stale-edit case once, separately from routine testing: an independently saved change must not be silently overwritten.
3. Drag/drop two small supported test media files with the correct owner/location. Confirm two separate drafts, previews and no duplicate files/ad creation. They should not appear live or consume booked slots/credits merely from upload. Try one unsupported file and confirm a useful error and continued editor operation.
4. Open the individual editor and verify generated featured images, selected/uploaded video thumbnails and custom featured-image preservation through a Quick save. Quick Ad Editor does not offer text/font/QR-layout editing; test installed WordPress fonts in the individual Elements editor. Do not expect the raw-media Quick preview itself to be a complete overlay editor.
5. Confirm draft saves do not change current published playback or landing content. Approve/assign/publish one disposable test deliberately through the normal workflow and verify only then that the new publication becomes available.
6. Check location/search filtering, the applicable role's edit restrictions, full-width thumbnails, desktop scroll behavior and a phone-sized view. Report exact ad ID, field/action, expected/actual result, any message, and whether it persisted after reopen. If a freeze occurs, stop repeating saves and capture the stalled request/logs before restarting.

Local checks already exercised these contracts, but hosted uploads/media, actual permissions, saved browser sessions and physical devices need installed acceptance. Restore or remove disposable test content afterward through normal controls; do not reset reporting history.
