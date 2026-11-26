# Metrics sandbox and one-TV testing

Install Hivertise 0.0.12 on the source site and on a private test WordPress installation. The test installation can start with an empty Hivertise database. Use its own WordPress credentials and database. Set its WordPress timezone to match the source.

Enable import on the test installation only. In cPanel File Manager, edit the test site's `wp-config.php` before the line that loads `wp-settings.php`. Use the existing environment definition if one is already present.

```php
define('WP_ENVIRONMENT_TYPE', 'staging');
define('HIVERTISE_METRICS_SANDBOX', true);
```

1. On the source site, open **Hivertise → Metrics Sandbox** as a WordPress administrator. Download a snapshot for one to seven site-local days, including today.
2. On the test site, open **Hivertise → Metrics Sandbox** and import the downloaded JSON. Open **Snapshot Engagement** to use the normal reporting tabs, filters and comparisons against the snapshot. Compare only dates inside the displayed coverage.
3. Refresh the snapshot by importing a new file. The newest successful import replaces the active snapshot. The previous tables are retained through one refresh so a report already open can finish.
4. Use the test site's regular **Engagement** report for traffic your own tests generate. Those events are stored independently of the imported snapshot.

The snapshot includes playback, website embed observations, and QR and landing events, along with the reporting parts of their published context. Record names are replaced with labels based on internal IDs. Partner and link identifiers are pseudonyms. Media, credentials, source URLs, link destinations, visitor identifiers and request details are omitted. Exact event timing and business volume remain in the file. Treat it as internal data. The export includes up to 20,000 observations and 12 MB. Choose fewer days if the window is too large, and respect your host's upload limit.

## One-TV pilot

For a test of a new QR or landing route, create a dedicated placement and publish it on the sandbox itself. Use that sandbox URL on the test QR. Confirm the event appears in the sandbox's normal **Engagement** report. This keeps deliberate test scans out of customer totals.

For a Box test, prepare one designated Hivertise Box with a separate device record and key on the sandbox. To pilot a player package on the live site with real content, the existing **Player Updates** screen supports selecting only one Box. Upload the package, select that Box, review the selection and run **Install Now on Selected Devices**. Verify display, targeting, check-in and expected event attribution before expanding selection. Use **Roll back a device** on that same screen if needed. Putting a player package on one Box does not require updating the rest.

For a USB pilot, export the sandbox content for one TV and verify ordering, repeat behavior and one verified QR scan. The USB TV does not emit play metrics. Restore the intended drive after the test.

WordPress plugin code applies at the site level. Test the candidate ZIP in the sandbox before installing it on production. Individual new plugin features can add pilot switches when needed. This release uses the existing per-device update selection for the Box pilot.
