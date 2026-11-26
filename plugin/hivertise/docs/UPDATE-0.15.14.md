# HWADS 0.15.14 — plugin uploads in View As

The native plugin upload form was visible in View As HWADS Admin, but the general read-only preview guard rejected its submission. View As now permits native ZIP installation, replacement and activation when the effective HWADS Admin role has the required capabilities. WordPress continues to validate its own permissions and nonces.

The preview banner explicitly identifies these plugin operations as real site changes. Content edits, approvals and other preview mutations remain blocked. Roles without plugin installation permission do not receive this exception. No new user account or role reassignment is needed.

To install this fix, first Return to SuperAdmin and upload this release through Add New Plugin. Once installed, View As HWADS Admin can perform the native upload, replacement and activation workflow.

Validation: 33 role, route and read-only guard checks; actual browser installation, activation and replacement of a fixture plugin while viewing as HWADS Admin; invalid native upload nonce rejection; PHP syntax checks. Plugin-only update; no live site or Hivertise Box modified.
