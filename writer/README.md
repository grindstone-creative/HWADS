# USB Writer 1.0.19

A native GTK desktop application for preparing TV USB drives on a Raspberry Pi 4 running Raspberry Pi OS Desktop. It opens directly from the USB Writer icon. The installer adds the system GTK bindings. This update requires Hivertise 0.0.45 for device export generation and history.

## First use

Unpack the ZIP on the Writer station, open its `usb-writer` folder, and open **Install USB Writer**. Approve installation when prompted. Setup installs the application, creates the desktop/menu shortcut and opens it. Some desktop file managers require marking a newly downloaded launcher as trusted or executable first; `install.sh` is the equivalent maintenance entry point.

The new desktop icon is **USB Writer**. Existing saved Writer connection details are reused. If none exist, the app opens guided setup for the site address, Writer record ID and key. Existing location permissions apply. Installation requires internet access and administrator approval once; routine drive preparation runs through the application. Installation enables only the VFAT `time_offset` option in UDisks' existing allowlist, preserving other configured mount policies, so FAT timestamps can be written in the station's local time.

## Daily use

- **Check for updates** prepares and downloads missing or newer playlists for the selected property. The Writer skips copies it already verified. A USB drive can be connected later.
- **Detect and confirm** is the default. Insert a named TV drive and confirm the TV and playlist ID beside **Load USB drive**. Choose **Load USB drive** and confirm the write when ready.
- **Manual** accepts an export ZIP, a prepared folder with TV-01 through TV-99 subfolders, or selected JPEGs for a chosen TV. Loose JPEGs are numbered in filename order; review the selected TV before writing.
- **Automatic** uses explicitly authorized drives with stable serial identities. Authorize a named TV drive once in the app, then resume automatic writing. It starts paused on every app launch and whenever content is changed. Missing, empty or invalid content prevents writing. A matching label alone never authorizes automatic erasure. Drives without stable serials use confirmation mode.
- For one TV, choose its playlist and click **Download selected playlist**. Each TV defaults to its latest published playlist. The selector also shows saved versions in Manual and Detect and confirm. **Choose local files** accepts an export ZIP, a prepared folder, or JPEGs.
- The Writer checks the selected TV’s existing files on a read-only mount before formatting. If every numbered JPEG matches and the drive has the correct label, it shows **Already up to date** and leaves the JPEGs untouched. A matching older drive receives a receipt with the verification date if it had no receipt. New writes mount FAT32 with the station’s current UTC offset so Finder reports the correct local time. A new write is verified before **Safe to remove**; the completion receipt lists every verified JPEG, and failures report how many files were copied. A completed or failed automatic attempt is not repeated while the drive stays inserted. A failed drive can be retried explicitly.
- After a verified write the Writer saves an `adpoc-export.json` receipt on the drive with its TV assignment, export version or local ZIP label, write or verification time and a fingerprint of the complete ordered export. The receipt identifies what was originally written. The JPEGs are compared even when the receipt is missing. Extra root-level playable files prevent an up-to-date result. A failed drive check stops the operation. If a receipt names another TV or property, Automatic stops for review.
- Keep only the target removable drive attached. Supported drives have one existing data partition and use a recognized removable USB filesystem. Use **Format USB drive** for an uninitialized drive: confirm erasure first, then select an existing enabled playback device at the selected location. The app uses that device’s prepared-export TV label when available. For a device with no export slot, choose an unused TV label and use that same slot when preparing its export. Formatting creates FAT32 storage and labels the drive; it does not copy ads or enroll it for automatic writing. Blank disks with no partitions are initialized with one data partition. Existing multi-partition disks and boot-image writing are excluded.
- Use the window **×** to close. If a write is in progress, choose **Finish and close** to keep the window open until the current drive finishes. Closing pauses automatic writing.

Connection credentials, local cache, mode, drive authorization and recent activity stay in the existing private `~/.config/hivertise-writer` directory. Settings never return the stored key to the interface. Selecting another location clears the old selection. Use Hivertise 0.0.45 or later for the location device picker and the new adpoc API namespace. Update Hivertise before the new Writer/Box clients; existing connected clients remain supported through authenticated API compatibility routes. Writer heartbeat uses the existing server endpoint and runtime version reporting. The application keeps local history and queues separate per-device downloaded, installed and failed reports. Installed is reported only after verification and safe unmount. Offline reports retry later.

Existing screensaver configuration is retained. Inserting a drive dismisses the existing screensaver and writing shares its inhibition lock. This release does not add a new screensaver configuration screen or take over an independently started screensaver process.

## Engineering validation and acceptance

The GTK window talks directly to the local Writer model. Network and drive operations run outside the UI thread. The installed formatting helper is root-owned and accepts only a matching insertion identity on one eligible removable USB drive. It rejects internal disks and arbitrary commands.

Run the model tests with `python3 -m unittest discover -s writer/tests`. Run `python3 writer/tests/native_smoke.py` in a graphical session with GTK 3 and PyGObject. The latter exercises the native window with simulated USB drives. Real FAT32 formatting, USB readback and ejection, screen fit and TV playback need to be checked on the station.

## Device exports

The combined TV/version selector is directly beside **Load USB drive**. It lists the five newest website exports for every TV, with the newest published version first, and keeps the selected TV and version across restarts. The download controls verify the ZIP manifest and file count before making the files available. Downloads save files on the Writer. **Load USB drive** remains a separate confirmed action. Formatting is a separate action and never copies playlist files. Each export identifies published playlist versions and placement IDs in `adpoc-export.json`; the Writer validates that manifest before writing and records the installed export ID after verification. Native generation uses system image/font/QR libraries and does not need Chromium. The installer adds those dependencies.

See [1.0.8 release notes](../docs/USB-WRITER-1.0.8.md) for the reinsertion acceptance test.

Each website version in the selector shows the same 12-character playlist ID used in the Hivertise Devices list, plus its saved date and time. This identifier matches the content version the Writer validates before loading the drive; numeric database playlist/version numbers are not used as the operator-facing identifier.
