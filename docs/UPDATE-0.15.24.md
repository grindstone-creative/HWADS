# HWADS 0.15.24 — venue dashboard preview navigation

The selected-location preview on the venue dashboard now displays the same Previous slide and Next slide buttons as Preview Playlist. The two views share their button markup and styling. Controls remain inside the authorized private location-preview iframe; ordinary public embeds do not gain navigation buttons. The all-locations overview still has no single compilation preview.

For weighted compilations, Previous revisits the previously displayed slide and Next returns forward through preview history before selecting more weighted content. History is local to this browser preview, bounded to 100 selections, and ignores slides no longer eligible. Automatic playback continues after navigation. No Box commands or playback settings are changed.

Install hwads-0.15.24.zip through WordPress plugin upload. No Box update, SSH action or reboot is required. This release also includes the 0.15.23 editor-validation/recovery and update-interface changes.

Validation: actual shared markup and embed scripts passed isolated browser Previous/Next tests for normal and weighted compilations. Modified PHP files pass syntax checks; package integrity/source parity checked. Full live WordPress dashboard testing remains to be verified after installation.
