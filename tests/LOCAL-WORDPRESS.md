# Disposable WordPress browser checks

Use official @wp-playground/cli with the active plugin mounted at /wordpress/wp-content/plugins/hivertise. Activate Hivertise, create demo content, choose pretty permalinks and use the bundled hwads-base theme. Repeat with a site served under /demo. The verified runtime reported WordPress 7.1.5 and PHP 8.3, backed by SQLite.

Copy native-permalink-wordpress-fixture.php to the disposable WordPress root as hivertise-local-fixture.php. It requires an authenticated administrator and is a test-only fixture; never deploy it to a public site. Run native-permalink-wordpress-browser.mjs with HIVERTISE_TEST_URL set to the local site URL, then native-trash-wordpress-browser.mjs. The tests modify disposable demo drafts, slugs and permalink settings. Anonymous contexts disable Playground auto-login using its playground_auto_login_already_happened cookie.

These checks do not establish licensed Divi compatibility, real gateway behavior or MySQL transaction semantics. Stop the temporary servers after testing. No fixtures are shipped in the installable plugin ZIP.

For 0.0.10, run single-landing-wordpress-browser.mjs against an untouched demo House Promotion after the native permalink suite. It verifies conversion, canonical saves, sidebar display options and public snapshot isolation. Divi backend hiding is simulated only for the independent meta-box visibility check; a licensed Divi build is not bundled.

For 0.0.17, start Playground with tests/fonts-wordpress-blueprint.json and run tests/fonts-browser.mjs and tests/fonts-offline-browser.mjs (default local port 9447). These test-only endpoints require the disposable administrator and must never be deployed. Font bytes come from the bundled WordPress theme at fixture runtime.
