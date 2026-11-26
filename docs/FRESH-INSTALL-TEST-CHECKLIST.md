# HWADS fresh-install test checklist

Prepared November 18, 2026. Assumes a fresh HWADS Box using the existing venue's ads and playlists. Do not erase the working venue installation to run this test.

## Before starting

- [ ] Keep the working card intact; use a separate test card and back up WordPress files/database.
- [ ] Record the venue/location, assigned playlists, mix weights, schedules, overlays and current Box overrides. Capture a short reference video of normal playback.
- [ ] Use a separate test Box record and unique credentials. Assign it the same location/content; do not run two Boxes with the same identity.
- [ ] Record the plugin, player and installer versions used. Existing packages: plugin 0.15.23 and player 0.6.2. The optional Divi editor switch is unreleased.
- [ ] Confirm the fresh installer before provisioning. Source supports native Wayland setup, but this workspace currently has only the older 0.6.0 installer ZIP; there is no 0.6.2 installer ZIP here. Do not use that older installer expecting the new setup. No new package was generated for this checklist.

If also rebuilding WordPress, use a separate staging copy. HWADS export is not a full backup: devices/keys, users, approvals, publications and site settings are excluded. Its 64 MB JSON limit also makes it unsuitable for transferring a 66 MB video. Review and publish imported content before expecting playback.

## Installation and startup

- [ ] Confirm fresh enrollment, authenticated heartbeat and the correct location/playlist assignments.
- [ ] Confirm automatic playback after reboot without opening a terminal.
- [ ] Check startup logo, background branding, cursor visibility and remote access after reboot. Native Wayland setup still needs physical hardware validation.
- [ ] Check the expected device address separately from any approximate IP location; approximate location must not imply an exact address.

## Existing venue content

- [ ] Confirm every currently active image/video appears, including both advertising and house playlists.
- [ ] Check the configured mix, durations, start/end dates, orientation, audio and transitions on the actual TV.
- [ ] Check overlays, QR placement and QR destination. Confirm ads are readable and nothing is clipped.
- [ ] Check saved video thumbnails in the Ads list, playlist editor and other thumbnail views.
- [ ] Compare the location preview and QR-page preview with the published content and selected Box overrides. A preview is not a synchronized live feed.

## Editing and publishing

- [ ] Reopen an ad in the Classic Editor; verify editing and saving without Divi loading into the ad editor.
- [ ] Choose an existing small video, save, then repeat with the existing large video. Record save time, spinner behavior and whether another admin tab remains responsive.
- [ ] Confirm media selection references the existing library item rather than requiring another upload.
- [ ] Check Edit placement next to Remove, removal confirmation, thumbnail frame selection and replacement media.
- [ ] Complete required approval/publication steps. Save the containing playlist as needed; saving an ad alone does not prove the Box received a new publication.
- [ ] Confirm the newly published revision reaches the Box and its actual TV output changes. Capture fresh sync log lines, not only older entries.

## Offline and disabled behavior

- [ ] Disconnect networking after a complete sync. Confirm cached content continues through a normal reboot.
- [ ] Reconnect and confirm updated content and heartbeat recover.
- [ ] Disable the test Box while online. Once it receives disabled status, verify all videos, images, playlists and overlays disappear and only this fullscreen message remains: “This device has been disabled. Please return it to Grindstone Creative.”
- [ ] While disabled, disconnect networking and reboot. Confirm the disabled screen persists.
- [ ] Re-enable on the server while the Box remains offline; confirm playback stays disabled until authenticated server contact, then resumes after re-enablement is received.

## Logs and results

- [ ] Collect a fresh WordPress log and fresh Box logs for the test window. Record exact times, versions, failing action and screenshot/video for each failure. Omit credentials.
- [ ] Check sync, heartbeat and update requests separately; a successful playlist request does not establish that analytics uploads work.
- [ ] Check rejected analytics observations and separate test-device activity from venue reporting.
- [ ] After collecting evidence, turn off temporary debugging and remove public debug logs. Hiding warnings is not a compatibility repair.

## Remaining development work

- [ ] Package the native Wayland fresh installer when requested; validate boot, branding, cursor behavior and remote access on hardware.
- [ ] Verify the large-video save fix on the real host; investigate any remaining freeze with measured request timing.
- [ ] Update/test Divi and its add-ons against the host's PHP version.
- [ ] Improve connection-error diagnostics and resolve rejected analytics observations.
- [ ] Include the optional Classic/Divi landing-page editor setting in a later release; Classic remains the default. Source changes are queued, not packaged.
- [ ] Address measured scaling issues: media export memory, analytics cleanup indexes and repeated full-record permission scans.
- [ ] Finalize billing rules, then implement location-playlist slot-month inventory, monthly allocation/availability, multi-slot discounts and separate review/resubmission charges. Decide waivers, credit expiry and location-transfer policy. No guaranteed views.

This is a test plan, not a record of passed checks or a deployment report.
