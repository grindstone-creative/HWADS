# USB Writer 1.0.17

The TV and playlist-version controls are now one selector beside **Load USB drive**. It lists the five newest available exports for each TV, shows each export's date/time and playlist ID, and selects the latest published version by default. Selecting a version downloads and verifies it on the Writer; it does not write or erase the USB drive. **All TVs · Latest published** remains available to download all devices at once; choose an individual TV afterward to prepare its drive. **Load USB drive** remains a separate confirmed action. Formatting remains separate from loading.

The Writer remembers the selected TV and export version. Historical exports remain selectable in Manual and Detect and confirm modes. Automatic mode continues to use only the latest published version. Local files remain available through the same selector after using **Choose local files**. Devices without a current saved export show **Latest published · export required**; selecting it prepares and downloads that version first.

## Verification

- Writer model/source suite: 57 tests passed; 5 native-render tests skipped because the system image/font/QR libraries supplied by the installer are not installed in this development environment.
- Python syntax compilation and `git diff --check` passed.
- GTK screen smoke test requires a graphical Linux session with PyGObject and was not run on this Mac.
- USB formatting, physical write/readback, and playback need station testing.
- The local WordPress/browser embed test passed with a hosting-style `X-Frame-Options: SAMEORIGIN` header. Hivertise 0.0.51 permits public website playlist embeds through its content security policy. This Writer update does not change the Hivertise plugin; the production refusal therefore still needs its exact iframe response headers checked for an additional restrictive policy or a different/stale embed URL.
