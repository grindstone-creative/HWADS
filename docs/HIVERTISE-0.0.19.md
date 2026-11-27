# Hivertise 0.0.19 — role-specific team assignment controls

November 27, 2026. Not deployed. No Box update required.

Team role selection now shows only relevant assignment controls:

- Venue roles: venue memberships.
- Advertiser roles: advertiser memberships.
- Designer: venue memberships, advertiser memberships and optional individual location assignments.
- Account Manager (including legacy scoped role): venue and advertiser memberships.
- Global SuperAdmin/Admin/Producer/Sales roles: no membership controls.

Designer location assignments give a Designer access to ads at specific locations without adding the whole venue. They do not grant playlist, team, device or approval management. This supplements the existing Designer permission model; it does not create a new role or access rule.

Hidden controls are disabled and omitted from form submission, so choosing a Designer location then changing to a non-Designer role no longer submits incompatible values. Switching back before saving restores the checkbox selection. Initial existing-user selections are retained; a saved role change clears inapplicable scopes through the existing save defaults. Role-specific help updates in an accessible live description. Without JavaScript, the existing controls and explanatory text remain available and server validation still rejects incompatible/unauthorized submissions.

Local actual WordPress 7.1.5/PHP 8.3/SQLite and Chrome checks: all available roles show/disable the expected fields; selections survive switching back; a Designer-location selection followed by Producer saves successfully without a location assignment; an existing Designer reopens with its location preserved. Forged non-Designer location assignments and unauthorized account creation remain rejected. Short-password creation from 0.0.18 remains verified. All 64 PHP files and edited JavaScript pass syntax checks; ZIP integrity and exact source parity pass. Hosting, licensed Divi and physical hardware are not involved in this change.

Install hivertise-0.0.19.zip through WordPress Plugins → Add New → Upload Plugin. Preserves all earlier plugin changes. Google Fonts browsing remains explicitly tabled; installed-font support is retained. Other pending work remains in PENDING-WORK.md. GitHub synchronization does not deploy the plugin.
