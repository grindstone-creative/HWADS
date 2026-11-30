# USB Writer 1.0.4

A dark desktop application for preparing TV USB drives. It replaces the terminal-style Writer launcher. It is a separate application package, not a WordPress plugin or a managed playback update.

## First use

Unpack the ZIP on the Writer station, open its `usb-writer` folder, and open **Install USB Writer**. Approve installation when prompted. Setup installs the application, creates the desktop/menu shortcut and opens it. Some desktop file managers require marking a newly downloaded launcher as trusted or executable first; `install.sh` is the equivalent maintenance entry point.

The new desktop icon is **USB Writer**. Existing saved Writer connection details are reused. If none exist, the app opens guided setup for the site address, Writer record ID and key. Existing location permissions apply. Installation requires internet access and administrator approval once; routine drive preparation runs through the application.

## Daily use

- **Detect and confirm** is the default. Insert a named TV drive, verify its TV/content in the confirmation, then erase and load.
- **Manual** accepts an export ZIP, a prepared folder with TV-01 through TV-09 subfolders, or selected/dragged JPEGs for a chosen TV. Loose JPEGs are numbered in selection order; review the selected TV before writing.
- **Automatic** uses explicitly authorized drives with stable serial identities. Authorize a named TV drive once in the app, then resume automatic writing. It starts paused on every app launch and whenever content is changed. Missing, empty or invalid content prevents writing. A matching label alone never authorizes automatic erasure. Drives without stable serials use confirmation mode.
- **Refresh exports** checks the server. **Use this export** downloads and selects it; refresh does not silently replace selected content. One verified cached batch is reused across its TV drives and remains available offline.
- Copying finishes with readback verification and unmounting. Only a successful write says **SAFE TO REMOVE**. A completed or failed automatic attempt is not repeated until the drive is removed and reinserted. A failed drive can also be retried explicitly.
- Keep only the target removable drive attached. Supported drives have one existing data partition and use a recognized removable USB filesystem. Use **Format new drive** for an uninitialized drive: confirm erasure first, then select an existing enabled playback device at the selected location. The app uses that device’s prepared-export TV label when available. For a device with no export slot, choose an unused TV label and use that same slot when preparing its export. Formatting creates FAT32 storage and labels the drive; it does not copy ads or enroll it for automatic writing. Blank disks with no partitions are initialized with one data partition. Existing multi-partition disks and boot-image writing are excluded.
- Close with the normal window **×** or the application **×** in its upper-right corner. If a write is in progress, the application close control offers to finish that drive before closing. Closing the native window also lets the in-progress write finish in the background; the app never starts another automatic job while shutting down.

Connection credentials, local cache, mode, drive authorization and recent activity stay in the existing private `~/.config/hivertise-writer` directory. Settings never return the stored key to the interface. Selecting another location clears the old selection. Use Hivertise 0.0.44 or later for the location device picker and the new adpoc API namespace. Update Hivertise before the new Writer/Box clients; existing connected clients remain supported through authenticated API compatibility routes. Writer heartbeat uses the existing server endpoint and runtime version reporting. The application records verified-write history locally; server-side per-TV completed-write reporting is not added by this desktop release.

Existing screensaver configuration is retained. Inserting a drive dismisses the existing screensaver and writing shares its inhibition lock. This release does not add a new screensaver configuration screen or take over an independently started screensaver process.

## Engineering validation and acceptance

The app binds only to loopback, uses a per-launch request token, checks Host and Origin, and refuses framing. The installed formatting helper is root-owned and accepts only a matching insertion identity on one eligible removable USB partition; it rejects internal disks and arbitrary commands. An active local desktop operator may format eligible removable drives through this narrow helper without a password prompt per drive.

Local tests exercise private storage, invalid exports, matching, confirmation, stable enrollment, insertion deduplication, write failures, corruption, drive swaps, close behavior, host/origin checks and real Chrome interface actions. No physical USB drive was erased during development. Formatting permissions, native launcher installation, drive serial support, physical copy/removal, station screen fit, and existing screensaver wake must be accepted on the actual station. Low-memory original hardware compatibility is not established by desktop Chrome tests.
