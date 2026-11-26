# Placement actions — 0.15.15

Edit placement now follows Remove in the playlist footer and tracks the selected placement. It is removed from the thumbnail settings panel. Empty playlists and single-ad editors do not show this link.

Remove uses the native browser confirmation used for standard confirmation prompts. Cancel retains the selected slide and playlist. Confirm removes the draft playlist entry; the saved playlist remains unchanged until Save/Update. The existing restore path remains available.

Changed assets/workspace.js and assets/admin.js; version and changelog updated. Added tests/placement-actions-browser.mjs. Both edited JavaScript files pass syntax checks. Real disposable WordPress browser checks pass for footer position, removal from the old panel, a single confirmation, Cancel preserving rows/selection, confirmed removal, hiding Edit on an empty playlist and reload preserving the saved playlist. No live deployment or device update.
