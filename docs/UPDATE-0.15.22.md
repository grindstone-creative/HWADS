# HWADS 0.15.22 / Box 0.6.2

Restores the native Wayland desktop behavior while retaining the current playback/update fixes. No downgrade to Box 0.5.5.

- Independent startup and venue/desktop logo inheritance: Box → location → company → global/default.
- Startup branding modes: Inherit, Use global HWADS startup logo, or Custom. Controls are shown only to HWADS staff, including scoped HWADS account managers; backend saves reject unauthorized changes. Ordinary venue edits preserve staff settings.
- Venue branding starts at the company with location and Box overrides. The global desktop image is only a generic fallback. Explicit default mode bypasses intermediate custom images.
- Existing custom images infer Custom mode; empty fields infer Inherit. Clearing one logo does not clear the other. Missing/unreadable custom media falls back to a valid ancestor.
- Box API ETags include effective branding. The regular content poll downloads only changed/uncached images; no new heartbeat or remote-SSH mechanism. Offline last-good logos remain in stable paths.
- Native wallpaper helper reapplies saved branding at login and when content changes, using PCManFM commands and its actual running profile. Wallpaper failures retry without closing the desktop or playback. The startup theme refresh service is retained.
- SSH migration discovers the installed labwc desktop, configures automatic login and native autostart, clears stale X11 display state and preserves rollback backups. Regular Box ZIPs cannot modify login/system setup.
- The full installer now selects the native desktop. X11/Openbox dual-screen operator mode is no longer installed as the active session. Existing packages remain available for rollback.

Install plugin 0.15.22 and Box runtime 0.6.2, then follow WAYLAND-MIGRATION-0.6.2.md for the one-time SSH change. Fresh/older Boxes use the full installer guide. This release does not change video decoding or investigate video lag.

Validation: 139 Python tests pass; 25 isolated PHP branding/API/authorization checks pass using the actual classes with host adapters; all 39 plugin PHP files pass syntax checks. Full WordPress browser/database integration and physical Wayland/Connect/boot tests are not run in this environment. Packages are candidates for the testing Box, not a claim of verified on-device behavior.
