# HWADS 0.15.25 — remembered venue dashboard preview source

The location preview source now saves automatically as a personal preference for the current WordPress user and location. Returning to that location restores the selected Box or landscape/portrait location defaults, including the initial iframe URL and aspect ratio. The selector reports saving, success or failure. If a saved Box becomes unavailable, disabled, moved or outside the user's access, the view falls back to location defaults without exposing it.

AJAX writes require a logged-in user, a nonce, location access and a source from the current accessible choices. Preferences store a validated source identifier, not an arbitrary iframe URL. They do not modify location playback assignments or Box configuration, and different users/locations keep independent choices.

Includes the 0.15.24 shared Previous/Next buttons in venue/location dashboard previews and weighted-preview back/forward history. All-locations remains a management overview without one compilation preview. Public embeds do not receive these private dashboard controls.

Install hwads-0.15.25.zip through WordPress plugin upload. No Box update or SSH change is required for these preview features.

Validation: 14 isolated PHP preference checks pass for persistence, initial URL/portrait restoration, per-user/location isolation, access rejection and unchanged playback records. Browser initialization/save-request checks pass. The shared navigation passed normal and weighted preview browser checks. Modified PHP files pass syntax checks; archive integrity/source parity verified. Live WordPress AJAX/deployment integration remains to be checked after installation.
