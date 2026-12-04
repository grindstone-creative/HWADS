# USB Writer 1.0.14

The Writer validates the selected export against its `adpoc-export.json` manifest before preparing the USB files. The manifest records the export ID, device ID, published playlist version IDs, placement IDs and export fingerprint. After a successful verified write, the Writer places a receipt with the installed export ID on the drive and reports that ID back to Hivertise. The app displays the current playlist version, selected export version and installed version for the selected TV, and warns when a historical version is selected. Automatic mode refuses an export that no longer matches the TV's latest published version.

The export's internal manifest is not copied into the TV's playback folder; the Writer writes the playable media and stores the installed receipt at the drive root. This keeps existing Hivertise Box playback compatible.

## Checks

- Writer unit and simulated-drive tests: 50 passed; five native image-generation cases skipped because native generation libraries are installed by the Writer installer.
- Local WordPress/browser export and Writer API checks passed, including manifest validation, download, matching-TV write simulation and installed receipt reporting.
- Hivertise Box sync tests passed against the existing runtime. Physical write/readback on pi007 and live playback of a hot-updated USB were not available locally.
- No Hivertise Box package is required for this update; no device was deployed or changed.
