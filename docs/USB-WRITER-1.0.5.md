# USB Writer 1.0.5

Removes nested scrolling in drive, export, status and history panels. The document is the single main scroller when content exceeds the display. Interface labels/buttons no longer select text during dragging; editable fields retain text selection. The currently selected location is not repeated in the compact export card.

The desktop shortcut now links to a root-installed system application entry. This follows libfm's per-shortcut system-menu exception, avoiding the native executable-text Open/Execute chooser for this app without changing the global executable-file preference. Source reference: https://github.com/lxde/libfm/blob/master/src/base/fm-file-info.c and fm-file-launcher.c. Actual desktop click behavior remains a station acceptance check.

Verified in Chrome at 800×480, 800×420, 1024×600 and 1280×720: side-by-side controls, no nested panel scrollers, no label selection on Select All, accessible export/local-content buttons, drive recognition and fitting erase confirmation. All 22 Writer checks and installer shell syntax checks pass. Package and manifest/checksum validation completed. No physical-device deployment was performed.

A browser-only manual-copy workflow is possible using permission-based file access. The full automatic/formatting workflow still requires a local component; no new hosted Writer architecture is included in this release.
