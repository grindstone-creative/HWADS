# HWADS 0.15.34 — immediate editor QR preview

The shared editor now merges QR layout defaults before rendering, so an empty unsaved layout does not create an invisible width. Enabling Show QR displays a QR immediately and unsaved position/size edits are reflected. If no published QR link exists, the editor uses an explicitly described sample for positioning only; its encoded text is not a live URL. Native placement editors use signed published QR links when available, not untracked landing-page addresses. Public/runtime QR routing remains unchanged. Publish/update the playlist to make changes live.

Tracking URLs contain signed publication and attribution parameters, so their QR matrices can be denser than plain landing URLs. No shortening scheme or redirect contract change is included.

Isolated browser checks pass for immediate enable/disable, empty layout defaults, unsaved decimal position/size and published QR rendering. Native editor PHP lint passes. Full WordPress save/reload testing remains pending. No Box update required.
