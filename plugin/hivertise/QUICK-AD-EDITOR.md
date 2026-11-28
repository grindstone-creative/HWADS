Current upload behavior (0.0.25): Upload destination is required. A single eligible location or compatible selected Location is selected automatically; otherwise choose explicitly. All accessible locations filters the list only. See docs/AD-DESTINATIONS-AND-QR.md.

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
