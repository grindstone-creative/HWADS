> **Hivertise Box 0.6.17** displays one photo per album turn and caches every photo for offline playback. Pair with Hivertise 0.0.72.

> **Hivertise Box 0.6.11:** adds the standalone Writer playlist screensaver. Run `python3 hwads-control.py screensaver configure` and `python3 hwads-control.py screensaver run` on the Writer desktop. Hivertise 0.0.24 is required for screensaver downloads.

> **Hivertise Box 0.6.10:** loads checksum-verified published Font Library assets offline. Preserves the released 0.6.9 USB writer controls. Physical playback/USB checks remain required.

> **Hivertise Box 0.6.6:** client-facing hardware wording updated. Secondary playback behavior is unchanged from 0.6.5. Physical testing remains required; this package is not installed automatically.

> **Hivertise Box 0.6.7:** handles disconnected local status/event replies without noisy request tracebacks. Saved status, accepted analytics and playlist selection are not retried. This does not diagnose a blank display.

> **Hivertise Box 0.6.5 / Hivertise 0.0.7:** optional Secondary playlist sync and offline playback. Select Primary, Secondary and House on the location editor; choose Secondary fallback or interleave. Weighted mix remains authoritative. Physical device verification is still required; building this package does not install it.

> **Hivertise Box 0.6.3 / plugin 0.15.23:** explicit signed next-startup installs and verified stable-updater refresh. Existing Wayland Boxes need the two SSH commands in UPDATE-0.15.23.md after installing runtime 0.6.3 through Install Now. No desktop migration is needed again.

> **Hivertise Box 0.6.2 / plugin 0.15.22:** returns to the native Wayland desktop, retains automatic playback and independent branding, adds staff-only startup modes and Box-level overrides. Existing X11 trial Boxes need the SSH migration in WAYLAND-MIGRATION.md inside the installer bundle; a runtime ZIP cannot change the login session. Hardware/Connect verification follows installation.

> **Hivertise Box 0.6.1 / plugin 0.15.21:** independent startup and desktop logos, concurrent playback-status write fix, and corrected nonfatal desktop background setup. Existing Boxes need the refreshed setup bundle over SSH to change the boot-logo service and dedicated session. See UPDATE-0.15.21.md for the rollout steps.

> **Hivertise Box 0.6.0 / plugin 0.15.17:** adds cached location/venue branding and versioned QR URLs through the Box API. The separate `hwads-box-installer-0.6.0.zip` performs one-time branded startup, customer/operator session setup and stable-updater refresh. Supported bootstraps pre-download signed updates, then install at the selected time or next Box startup using verified cached files. See `BOX-INSTALLER.md` in the setup bundle. Ordinary runtime updates do not change firmware/desktop setup; older bootstrap behavior is preserved. Video-lag investigation is deferred. Earlier version-specific notes below are historical.

> **Hivertise Box 0.5.4 / plugin 0.15.9:** supports acknowledged pending-analytics checkpoint purge. Update the plugin and Box runtime to use purge; older runtimes ignore that command. No updater protocol, runtime filenames or dependency changes. Playback and reported history are preserved. Snapshot purges can discard unreported metrics; active plays can enqueue fresh checkpoints.

> **Pi 0.5.3** reports RAM, CPU usage/load/cores, CPU temperature and uptime with the existing heartbeat. Pair with HWADS 0.14.4. No new dependencies or updater protocol changes. Missing Linux probes remain unknown.

> **Pi 0.5.2:** supports location Playback mix with HWADS 0.14.2, using observed playback time, offline shuffle state, fallback and original playlist analytics. Existing updater-ready devices can install this ZIP through Devices → Player Updates. No new dependencies or runtime filenames are needed. Older version-specific bootstrap steps below remain a reference; use the matching current ZIP for a fresh install.

> Pi **0.5.1** fixes legacy house fallback/order, reports playing files for cleanup protection and preserves truthful disabled/error heartbeat states. Chromium remains the default; mpv is an explicitly selectable alternative.

> Integrated candidate: WordPress **0.13.0** / Pi **0.4.2**. Includes screen analytics and native list thumbnails. See `docs/UPDATE-0.13.0.md` at the project root for installation and counting limits. Earlier version-specific instructions below describe the updater baseline.

# HWADS Pi player 0.4.0 / 0.4.1

Local Chromium kiosk playback with transitions and placement QR overlays. Existing verified/offline sync remains in Python; WordPress is not loaded on the screen. Requires Raspberry Pi OS Desktop, Python 3.9+, Chromium and mpv (fallback). Run installation as the desktop user, not root.

## One-time updater installation

Install the WordPress 0.12.0 plugin first. Download hwads-pi-0.4.0.zip to the Pi's Downloads folder. In a terminal on the Pi desktop (not a root shell):

```sh
cd ~/Downloads
unzip -o hwads-pi-0.4.0.zip
bash hwads-pi/install.sh
systemctl --user enable --now hwads-sync
python3 ~/hpads/scripts/hwads_sync.py --once
python3 ~/hpads/scripts/hwads-control.py enable --engine browser
```

If already extracted, run the installer from the extracted hwads-pi directory. Chromium, mpv and Python3 must already be installed. Installation preserves device.json, cached media and placeholders, installs stable user updater/launcher services, and leaves playback disabled until the enable command. On a fresh device, edit ~/hpads/config/device.json with your HTTPS site URL, device ID and device key before enabling sync. Never put that key into an update ZIP or chat.

Once the player has run from the desktop, its display environment is recorded for remote restarts. Under WordPress → HWADS → Devices → Player Updates, wait for the device to report updater readiness and installed version 0.4.0. Upload hwads-pi-0.4.1.zip there, select the Pi, and install. 0.4.1 intentionally has the same functionality and a newer reported runtime version so the first remote update can be verified. A startup failure restores the previous code. Roll back is an explicit action after a successful remote update. User configuration and media are outside releases and are preserved.

Updates are manual, next-check-in deployments. The shared automatic update window / TV-off scheduling is not active. Updating the stable updater protocol or OS dependencies still requires a manual install. Check logs/updater.log and WordPress status if anything fails. Hardware/systemd/Chromium recovery must be verified on the actual Pi; automated tests simulate services and rollback.

## Stop or switch players

```sh
python3 ~/hpads/scripts/hwads-control.py disable
python3 ~/hpads/scripts/hwads-control.py enable --engine mpv
python3 ~/hpads/scripts/hwads-control.py enable --engine browser
python3 ~/hpads/scripts/hwads-control.py status
```

Disable persists across reboot and overrides browser recovery. Desktop autostart uses the selected engine. mpv remains available for video troubleshooting; it does not render QR overlays or transitions. Stop sync separately with `systemctl --user stop hwads-sync`.

## Playback and recovery

- Files download with declared size/SHA-256 verification; only a complete manifest is activated atomically. Polling uses ETags at the server interval (default five minutes) plus jitter. Wi-Fi loss retains the last working playlist. A previous complete manifest is retained for safe cleanup.
- One browser window plays local media via a small loopback server. The server binds only `127.0.0.1`, uses a random route token and exposes no device configuration/API key. Video byte ranges are supported. No WordPress/theme/Divi page, CDN, QR service or internet dependency is needed for playback.
- Images use published durations; videos run to completion, subject to scheduled end. Media load/decoding errors and stalled videos advance to another placement. Empty assignments clear old ads. Primary/house scheduling and local placeholder fallback are retained.
- Independent entrance/exit animations: fade, slide, zoom, directional wipes, diagonal wipe, circular and split reveals. They use browser animation effects; no extra video assets or animation library. Actual smoothness depends on Pi GPU/browser setup and requires a device test.
- Placement QR is generated locally with the same bundled encoder as WordPress. It has a white quiet zone and appears bottom right at a responsive size. It links to the published placement landing page, tagged `hwads_source=qr`. Device-settings QR is separate and never overlaid here. Changing QR position/size in the editor and engagement tracking are deferred; this channel marker does not itself count scans.
- Videos autoplay muted in this initial browser build. H.264 MP4/AAC is the intended upload profile after validation on the Pi’s Chromium build. WebM also depends on browser decoding support. No automatic transcoding is provided. Test your actual Canva files; fallback to mpv if needed.
- Browser has its own profile, kiosk/autoplay startup flags and no first-run flow. An unresponsive page is restarted after 120 seconds; three rapid browser failures persistently disable playback instead of trapping you in a fullscreen restart loop. Check `logs/browser.log`; enable resumes it. OS update prompts and compositor screen blanking are outside the player: disable screen blanking in Raspberry Pi’s display settings and test reboot behavior before unattended use. GPU acceleration is not forcibly disabled.

## Device health and cleanup (WordPress 0.9.0+)

Heartbeat carries player/sync version, browser/mpv engine, current placement/version, last successful sync and free disk space. Device page readings are snapshots at the configured heartbeat interval; refresh the page for new values. No proof-of-play or engagement counters are collected.

Purge unused media queues a command for the next heartbeat. Only unused direct files in `media/` older than 24 hours are deleted. Current/previous playlist media and reported playing files are protected; config, placeholders, subdirectories and symlinks are untouched. Cleanup completion is acknowledged on the following heartbeat. Disabled playback may continue syncing/cleaning. Only users with device-management access can queue cleanup, and unsaved editor changes are not saved by that button.

## Validation and limits

Automated Python tests cover verified activation, offline retention, cache cleanup safety, heartbeat, loopback access controls, video ranges and persistent mpv fallback. Local Chromium tests exercise actual image/video playback, wipes, QR toggling and empty playlists with no external requests. These are workstation tests: Raspberry Pi hardware acceleration, H.264 support, desktop autostart, screen blanking, recovery under OS failure and sustained operation still need on-device testing. Do not treat this as a completed Pi deployment.

Rollback without uninstalling: disable, then `enable --engine mpv`. To restore the original legacy shell player, stop/disable sync and restore the `.pre-hwads` launcher/autostart/playlist backups. Legacy list-only playback cannot read the new object playlist. No media is deleted by installation.

## Keyboard controls

In browser mode, with the player focused, Right Arrow skips to the next placement and Left Arrow returns to the previous placement, wrapping at either end. Videos can be skipped manually; automatic playback resumes with the new placement. Held keys do not repeatedly skip. The mpv fallback uses its own controls.

The dedicated kiosk profile uses `--password-store=basic` to avoid desktop keyring prompts. Do not save website passwords in this profile; its password store is unencrypted.

## 0.3.1 visual overlays

Text, Media Library logos and custom QR geometry/colors use plain HTML/CSS/SVG in the dedicated Chromium player. All image assets are downloaded and verified before atomic playlist activation, retained offline, and protected from cleanup while active/previous/in playback. No design library, remote font or QR service is loaded. Matching fade-out/fade-in uses an opaque incoming slide under the fading outgoing slide to avoid a black dip.

Install this player update together with plugin 0.10.0. The installer preserves device configuration and media, stops the old player, and leaves playback disabled. Sync once, then enable browser mode. Confirm video performance and QR scanning on the actual Pi/TV before unattended use.

## Prepare USB slideshow drives

Hivertise plugin **0.15.42** adds **Export for USB**. Select a Devices record for
each TV, preview the published stills and download the ZIP. To copy by hand,
unzip it and copy the contents of the matching TV folder to the root of the drive.

On a Raspberry Pi Zero W or Pi 4 running Raspberry Pi OS, transfer that export ZIP
to the preparation station. Install `udisks2` and, if formatting, `dosfstools`.
The writer runs directly from the unpacked player ZIP, without installing or
configuring playback software. Run it as your regular user.

```sh
python3 hwads-pi/hwads-control.py usb hivertise-usb.zip --mode manual
python3 hwads-pi/hwads-control.py usb hivertise-usb.zip --mode label
python3 hwads-pi/hwads-control.py usb hivertise-usb.zip --mode label --format
```

Connect a single removable USB drive with one existing partition at a time.
Label mode matches a volume label such as `TV-03` to the export folder and
prompts for the TV when it cannot match. Following confirmation, normal loading
deletes old slideshow media files in the drive root and writes the numbered
JPEGs in sequence. It does not remove nested folders or hidden files. Use
`--format` for a clean drive. It erases the selected partition, creates FAT32,
and applies the TV label after you type the requested confirmation. It keeps the
existing partition layout. To use a drive without a partition, create one first.

The writer checks the drive identity, verifies the copied files and unmounts it
before prompting for the next drive. If Raspberry Pi OS denies mounting over SSH,
use a logged-in local desktop session with permission to mount removable media.
Test one drive on a representative TV for filename order, supported format,
looping and slide interval before preparing the rest.

USB playback is offline. Its QR codes attribute scans and resulting internal
landing activity to the TV record. The TV does not upload play or screen-time
counts, and a fresh export is needed for updated ads or schedules.

## Set up the USB Writer desktop shortcut

Install Hivertise 0.0.42 in WordPress and unpack the 0.6.14 station ZIP. Run
the setup below as the account that uses the station desktop, substituting
the final WordPress site URL and the USB Writer record ID.

```sh
python3 hwads-pi/hwads-control.py writer-setup --site https://hivertise.example.com --writer 123
```

The command asks for the existing Writer key once, verifies it, and saves it
in a user-owned mode-0600 file. Open **Hivertise USB Writer** from the desktop
or applications menu. The shortcut opens the existing Writer in a terminal
in label mode. A new local terminal can also run
`python3 hwads-pi/hwads-control.py usb --check` from the extracted directory
and use the saved credentials. If the desktop asks to trust the new launcher,
approve the one installed by this setup.

The user timer sends a small check-in every minute. Keep this package in its
extracted directory. Run setup again from a newer package to repoint the
shortcut and timer. For stations that must report while no one is signed in,
enable the account's user manager at boot with
`sudo loginctl enable-linger "$USER"`. Check the timer with
`systemctl --user status hivertise-writer-heartbeat.timer`. If you rotate the
Writer key in WordPress, run setup again to update the saved key.

## Download a location batch from Hivertise

With Hivertise 0.0.14, create a USB Writer record and authorize its locations.
Use **Send to USB writers** in the plugin's USB export screen for one location.

```sh
python3 hwads-control.py usb --site https://hivertise.example.com --writer 123 --mode label --format
```

Enter the writer's key and choose its property/location. The writer downloads
and verifies the current batch before accepting a drive. Use `--check` to
verify without writing, or supply a private `--key-file` with mode 600.
