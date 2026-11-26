# HWADS 0.15.23 / Box 0.6.3

## Required fields and rejected saves

Native editors now check names, required venue/location/owner/playlist/media choices, custom branding images, date order, duration ranges and active limits before submission. Errors appear in the editor and focus the missing field, opening a closed settings box when necessary. Rejected client submissions do not navigate away or start the workspace's save/preview shutdown handlers.

Playlist location/purpose/limit checks also run before WordPress writes the post. Server-side validation failures redirect to the editor with a per-user, per-post recovery token instead of a standalone error page. Submitted fields, landing text and playlist item JSON are retained for 15 minutes and restored before workspace initialization. Sensitive keys, nonces, passwords and action buttons are excluded. Authorization, ownership and revision checks remain enforced. If a concurrent edit caused the error, the revision conflict is not bypassed: review/copy the restored edits before reloading the current saved record. A later publish-stage error may follow a successful draft save; the notice says changes were not fully saved rather than claiming the entire operation rolled back.

## Software updates

Removed location/device software-update time-window controls and the Schedule Selected Devices action. The actions are now Install Now and Install on Next Startup. Uploading alone does not deploy software. Old timed requests remain visible/cancellable and retain their already authorized timing; they are not silently cancelled or converted.

Next-startup installation uses a signed startup-only policy. A ready Box downloads/verifies while powered; it installs only at a later actual boot after download, including offline. It does not become due merely because time passed or the updater process restarted. No download before power-off means it needs another powered connection to download and a subsequent boot. Cancellation after download still requires Box acknowledgement.

Startup-only commands require the stable updater's startup_updates_v1 capability. Older bootstraps are blocked from receiving this policy; they are never given an immediate fallback command. Install Now remains compatible with them.

## Install on the existing Wayland Box

1. Install hwads-0.15.23.zip through WordPress plugin upload.
2. Upload hwads-pi-0.6.3.zip through HWADS Player Updates and use **Install Now** to upgrade the testing Box. Wait for reported version 0.6.3.
3. At the existing grind@HPADS SSH prompt, run these as the desktop user (no sudo):

```sh
python3 ~/hpads/scripts/hwads_update.py refresh-bootstrap --root ~/hpads
systemctl --user restart hwads-updater.service
```

The first command checks the installed release manifest and updater checksum before replacing the user-owned stable updater. The second activates it. It does not change the desktop session, reset branding, reboot the Box or deliberately stop playback. Allow a fresh updater check-in before choosing Install on Next Startup.

No new Wayland migration or full installer is needed on the already migrated 0.6.2 Box. Fresh/older installations can use the 0.6.3 full setup bundle, which installs the current stable updater directly. Existing Wayland setup, screen sharing, wallpaper, icon/panel preferences and media remain in place.

## Validation

142 Box tests pass, including startup-only timing, process-restart distinction, signing, offline preparation, rollback and verified bootstrap refresh. 27 isolated editor/update-policy checks and 25 branding checks pass against actual PHP classes with host adapters. 40 plugin PHP files pass syntax validation. Isolated browser checks confirm missing-location submission stays on-page and retained fields/item JSON restore. Cross-language PHP-to-Python startup-policy signatures pass. Full WordPress deployment/browser integration and physical Box startup installation remain to be tested on the testing site/Box.
