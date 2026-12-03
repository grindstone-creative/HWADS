# USB Writer 1.0.8

Before formatting an existing USB drive, the Writer checks the drive label and reads the selected TV's numbered JPEGs from a read-only mount. It compares the full set of root-level playable filenames, the expected lengths, and SHA-256 of the content of every expected JPEG. The ordered names and checksums form one stable content fingerprint. An identical drive shows **Already up to date** and is safely unmounted without changing the JPEGs or generating a new Hivertise write report. The check runs when a preparation job starts, including on a new authorized insertion in Automatic mode.

A changed export follows the existing formatting, copy, readback and unmount workflow. The Writer stores `adpoc-export.json` only after confirming the copied JPEGs. It records the TV, available property and device IDs, export version or local ZIP label, the content fingerprint and the write time. Identical images across two exports keep their original receipt. If an older drive has no receipt, the Writer verifies its JPEGs and adds the receipt without reformatting. This records the verification time because the original write time is unknown. A corrupt receipt cannot cause a false match. A valid receipt for another TV or property stops automatic erasure, and mount or I/O errors stop the job before formatting. A deliberate **Format new drive** action remains separate.

This is a standalone Writer update for Hivertise 0.0.45. It keeps the saved connection and export workflows. The desktop has the dark preview styling, with drive status beside the device exports at wider sizes and above them on smaller monitors.

## Local verification

- 44 Writer tests pass. They cover 60 identical JPEGs, matching names and sizes with changed slide 37, a corrupt final slide with a stale receipt, adding only a receipt to an old drive, and stopping before erasure when a drive cannot be checked.
- The native GTK smoke test covers the wide and compact layouts, the export picker, preparation, the already-up-to-date state and automatic mode. USB devices are simulated.
- Temporary WordPress with Hivertise 0.0.45 passed the browser device-export workflow and the native Writer's per-TV generation, download and verified-write reporting workflow.

## Pi 4 and TV acceptance

1. Prepare a spare TV-02 drive with a selected export. Wait for **Safe to remove** and verify playback, including slide order and that the TV ignores the JSON receipt.
2. Reinsert it with the same export selected and Automatic active. Confirm **Already up to date**, with the original version and write time.
3. Select different content for TV-02, then prepare the drive again. Confirm a verified write, a new receipt, and the expected playback.
