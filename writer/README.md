# USB Writer 1.0.6

A native GTK desktop application for preparing TV USB drives on a Raspberry Pi 4 running Raspberry Pi OS Desktop. It opens directly from the USB Writer icon. The installer adds the system GTK bindings. This standalone update works with the existing Hivertise plugin and Box release.

## First use

Unpack the ZIP on the Writer station, open its `usb-writer` folder, and open **Install USB Writer**. Approve installation when prompted. Setup installs the application, creates the desktop/menu shortcut and opens it. Some desktop file managers require marking a newly downloaded launcher as trusted or executable first; `install.sh` is the equivalent maintenance entry point.

The new desktop icon is **USB Writer**. Existing saved Writer connection details are reused. If none exist, the app opens guided setup for the site address, Writer record ID and key. Existing location permissions apply. Installation requires internet access and administrator approval once; routine drive preparation runs through the application.

## Daily use

- **Detect and confirm** is the default. Insert a named TV drive, verify its TV/content in the confirmation, then erase and load.
- **Manual** accepts an export ZIP, a prepared folder with TV-01 through TV-09 subfolders, or selected JPEGs for a chosen TV. Loose JPEGs are numbered in filename order; review the selected TV before writing.
- **Automatic** uses explicitly authorized drives with stable serial identities. Authorize a named TV drive once in the app, then resume automatic writing. It starts paused on every app launch and whenever content is changed. Missing, empty or invalid content prevents writing. A matching label alone never authorizes automatic erasure. Drives without stable serials use confirmation mode.
- **Check for export** checks the server. The Writer also checks after connecting to a property. **Use this export** downloads and selects it; refresh does not silently replace selected content. One verified cached batch is reused across its TV drives and remains available offline.
- Copying finishes with readback verification and unmounting. Only a successful write says **SAFE TO REMOVE**. A completed or failed automatic attempt is not repeated until the drive is removed and reinserted. A failed drive can also be retried explicitly.
- Keep only the target removable drive attached. Supported drives have one existing data partition and use a recognized removable USB filesystem. Use **Format new drive** for an uninitialized drive: confirm erasure first, then select an existing enabled playback device at the selected location. The app uses that device’s prepared-export TV label when available. For a device with no export slot, choose an unused TV label and use that same slot when preparing its export. Formatting creates FAT32 storage and labels the drive; it does not copy ads or enroll it for automatic writing. Blank disks with no partitions are initialized with one data partition. Existing multi-partition disks and boot-image writing are excluded.
- Use the window **×** to close. If a write is in progress, choose **Finish and close** to keep the window open until the current drive finishes. Closing pauses automatic writing.

Connection credentials, local cache, mode, drive authorization and recent activity stay in the existing private `~/.config/hivertise-writer` directory. Settings never return the stored key to the interface. Selecting another location clears the old selection. Use Hivertise 0.0.44 or later for the location device picker and the new adpoc API namespace. Update Hivertise before the new Writer/Box clients; existing connected clients remain supported through authenticated API compatibility routes. Writer heartbeat uses the existing server endpoint and runtime version reporting. The application records verified-write history locally; server-side per-TV completed-write reporting is not added by this desktop release.

Existing screensaver configuration is retained. Inserting a drive dismisses the existing screensaver and writing shares its inhibition lock. This release does not add a new screensaver configuration screen or take over an independently started screensaver process.

## Engineering validation and acceptance

The GTK window talks directly to the local Writer model. Network and drive operations run outside the UI thread. The installed formatting helper is root-owned and accepts only a matching insertion identity on one eligible removable USB drive. It rejects internal disks and arbitrary commands.

Run the model tests with `python3 -m unittest discover -s writer/tests`. Run `python3 writer/tests/native_smoke.py` in a graphical session with GTK 3 and PyGObject. The latter exercises the native window with simulated USB drives. Real FAT32 formatting, USB readback and ejection, screen fit and TV playback need to be checked on the station.
