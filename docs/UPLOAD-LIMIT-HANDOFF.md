# App/upload chat handoff — 2026-11-16

User asks that this note be sent to the app-feedback/fixes chat. Direct chat messaging is unavailable in this analytics session, so this note has NOT been delivered to that chat.

Exact reported error: `HP.mp4: exceeds the server upload limit.`

Context: uploading a 32 MB video through the playlist editor.

Investigate the playlist uploader's client-side limit, WordPress's reported maximum, server upload_max_filesize/post_max_size, and whether the custom UI is incorrectly rejecting a file the hosting account should accept. Preserve the upload itself; do not treat this as a playback/analytics error. Request no credentials or server setting changes until the actual available hosting controls and current limits are known. The user's cPanel does not have MultiPHP INI Editor; do not suggest it.

Ownership: app/upload work. Analytics work continues separately in `engagement` until merged.

Follow-up from user: the same 32 MB `HP.mp4` upload is also rejected from the standard WordPress Media page, with the message: `HP.mp4 exceeds the maximum upload size for this site.`

This is not limited to the playlist editor. Prioritize checking WordPress/server upload limits and the maximum shown on Media → Add New before investigating a playlist-specific cap. This observation does not identify the exact PHP/hosting setting that needs adjustment.
