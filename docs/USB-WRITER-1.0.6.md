# USB Writer 1.0.6

The Raspberry Pi 4 desktop launcher opens the native GTK Writer. The installer uses Raspberry Pi OS packages for GTK and Python. The ZIP includes the existing signed-in Writer workflow and uses the Hivertise 0.0.44 `adpoc/v1` endpoints. Existing saved Writer credentials, authorized locations, cached exports, drive assignments and heartbeat setup carry forward. No WordPress plugin or Box runtime update is required for this Writer release.

- The app displays the selected property, available export, drive state, write progress and recent activity. An authorized location can be selected directly in the window. The app checks the available export after connecting and lets the operator choose when to download and activate it.
- Detect and confirm, Manual and Automatic use the existing safe-drive checks, FAT32 formatting, verified copy and unmount. Automatic begins paused and requires a stable, previously authorized drive identity. Format new drive prompts before erasure and offers the authorized location's TVs and saved TV labels. Format-only operations leave the drive ready for a subsequent copy.
- Local content accepts a downloaded ZIP, a prepared TV folder or loose JPEGs in filename order. Downloaded exports retain the TV mapping returned by the current Writer device-list endpoint.
- The interface remains responsive during downloads and writes. The close prompt can finish a drive before closing.

## Validation

- 26 Python Writer tests and installer/package checks cover content import and cache validation, confirmation, identity and enrollment, format-only operations, readback verification and safe unmounting.
- The macOS GTK smoke test uses simulated drives and the real native widget toolkit. It verifies the small window, format confirmation and TV picker, write progress, safe-removal status, automatic authorization and shutdown.
- Temporary WordPress with the released Hivertise 0.0.44 plugin exercises authenticated device selection, out-of-scope denial, heartbeat and batch metadata in Chrome. The native Writer backend connects to the temporary site over HTTPS, checks the batch, downloads and verifies its ZIP, and reloads the saved connection and TV content.

## Raspberry Pi 4 acceptance

Open **Install USB Writer** from the extracted ZIP and approve installation. It opens USB Writer and reuses the saved connection. Send a prepared batch for the selected property in Hivertise and choose **Use this export** in USB Writer.

Test a spare drive with **Format new drive…**, select its TV, then choose **Format and load**. Repeat with an authorized labeled drive in **Automatic** mode. Wait for **Safe to remove** before unplugging either drive and check that each plays the expected files on its TV. Confirm the window fits the station monitor and that it opens from the desktop again after closing. Physical drive and TV checks remain open.
