# Hivertise 0.0.39 — WooCommerce panel redirect correction

Upload the installable plugin ZIP through WordPress Plugins. This includes all released 0.0.38 changes. No live deployment is performed.

WooCommerce redirects users lacking its expected WordPress admin capabilities to My Account before the Hivertise dashboard renders. Hivertise advertiser admins and advertiser-role previews hit that rule, so the Open Hivertise panel link returned to My Account despite having a valid destination. The earlier local test did not include WooCommerce and missed this interaction.

The correction uses WooCommerce's supported `woocommerce_prevent_admin_access` filter to allow authenticated users with Hivertise access through existing authorized Hivertise/profile routes. The admin index may reach the existing Hivertise dashboard redirect. Hivertise's own role, record, nonce and read-only checks still run. No edit-posts, plugin-management or store-management capabilities are granted. Ordinary customers retain WooCommerce's redirect, and unrelated admin routes retain their restrictions.

Validation: reproduce the original real-advertiser and SuperAdmin-preview redirect against WooCommerce 11.3.1 before the fix; then verify actual My Account panel-link clicks reach the scoped advertiser dashboard, preview exits to SuperAdmin without logout, engagement remains accessible, and ordinary customers/plugin/store administration remain blocked. Unit checks cover anonymous access and preserving existing allow/deny decisions. PHP syntax and ZIP/source parity/checksum verification accompany the release.

Fixture setup installs the official WooCommerce 11.3.1 package in disposable local WordPress and creates test accounts only. No live-site credentials or customer data are included. Other installed site plugins or custom redirects have not been inspected on the live host.
