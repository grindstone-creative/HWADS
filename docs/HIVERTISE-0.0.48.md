# Hivertise 0.0.48

This package includes the 0.0.47 source and adds:

- Select several approved ads and add them together to the next open playlist positions in one save.
- See the newest selected playlist publication date and time under each device's latest playlist ID.
- Website playlists use a cached JPEG rendition for still-image ads, limited to 1280 pixels and quality 78. Video playback and QR overlays remain dynamic. Images are prepared when a website playlist is saved or a source playlist is published, then reused across page loads.

If WordPress cannot create an optimized image, the website playlist falls back to the original published image. No current public embed URL or tracking behavior changes.

## Local checks

- The standalone playlist workflow regression completed 22 checks, including multi-ad insertion, selection order, one-time publish behavior, capacity limits and stale edits.
- WordPress Playground PHP syntax checks passed for the website playlist, device delivery, device dashboard and core files.
- A temporary WordPress image fixture exercised JPEG conversion, the 1280-pixel bound and cache reuse.
- Changed JavaScript passed Node syntax checks.
- The temporary local WordPress public page opened in the browser. The administrator view could not be checked in that browser session, so the Devices column should still be visually confirmed after installation.

No live website was changed or deployed. The published Hivertise Box player does not need an update for these changes.
