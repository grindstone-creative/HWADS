# Hivertise 0.0.51

The Devices list now displays the same 12-character playlist ID that the USB Writer uses. Device export details label it **Current playlist ID**. This restores the easy-to-match identifier and removes numeric `Playlist # · version #` values from the operator-facing display. Full playlist and publication IDs remain in export manifests for traceability.

The ID is the short form of the published content fingerprint. The Writer validates the full fingerprint when downloading and writing, so the displayed short value is for matching the selected published playlist across screens.
