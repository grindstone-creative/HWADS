# Hivertise 0.0.22 — duplicate devices

Not deployed. No Box update required. Includes the released 0.0.21 Menu Manager integration.

Use Duplicate in the Devices list or Duplicate device in a saved playback device editor. Copies saved settings only: type, orientation, custom label, playlist overrides, playback source, branding and enabled state. Creates another device at the same location. Unsaved editor changes are not copied. Rename the copy as needed.

The copy has its own identity and an unrecoverable random key hash, so the original key cannot connect it. Use Rotate device key and save when connecting the new Hivertise Box. No remote links, expected address, status, delivery records, queued commands or arbitrary data are copied. USB preparation can use the separate device record now. USB writer credentials/authorization records cannot be duplicated.

Permission and source/location scope are enforced server-side, with an action-specific WordPress nonce. Existing records and publications are untouched.

Validation: temporary actual WordPress/PHP 8.3/SQLite fixture verifies unique identity/key, setting retention, source unchanged, secret/history isolation, writer exclusion and unauthorized rejection. Local Chrome verifies the real list action opens a new native editor with copied orientation and empty remote connection fields, repeated after reconciling 0.0.21. All plugin PHP files lint; package bytes match source and ZIP integrity/checksum pass. Installed MySQL, physical USB writer/TV and licensed Divi acceptance are not claimed.

Analytics design: company defaults, optional location overrides (inherit/custom/disabled). Shared IDs allowed. Every eligible event includes location context. This release does not ship the pending GA4/Meta connector. Separate linked setup documentation remains required.
