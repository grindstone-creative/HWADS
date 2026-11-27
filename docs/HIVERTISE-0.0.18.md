# Hivertise 0.0.18 — native WordPress password handling

November 27, 2026. Not deployed. No Box update required; 0.6.10 remains current.

Removed the Hivertise-only 12-character minimum from team-account creation and its field label/error text. An initial password is still required by this form; nonempty passwords pass to the existing wp_insert_user() flow for standard WordPress hashing/storage. This does not add a password-strength system, change existing passwords, alter native WordPress profile/reset screens, or bypass account-management permissions and team scopes.

Temporary actual WordPress 7.1.5/PHP 8.3/SQLite checks cover shorter, one-character and longer passwords verified by wp_check_password(), plus missing-password, duplicate-account and unauthorized-creation rejection. Local Chrome checks the form label/attributes and creates an account with a seven-character password through the authenticated Save User form. PHP syntax and ZIP/source parity checks pass. No live installation/database was changed.

Preserves 0.0.17 Font Library, automatic featured images, Quick Ad Editor and all prior changes. Google Fonts browse/preview-on-demand is explicitly tabled at the user's request; it has not been implemented. Other pending work remains in PENDING-WORK.md.

Install hivertise-0.0.18.zip through WordPress Plugins → Add New → Upload Plugin. Existing account passwords remain unchanged.
