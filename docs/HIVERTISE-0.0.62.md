# Hivertise 0.0.62

Fixes false “This entry changed” errors while saving ad landing content.

- Ad forms now compare the submitted **content revision**. Approval and other status-only updates can advance the storage revision without making the ad copy stale, so they no longer block a save.
- The final write still uses the latest storage revision as a compare-and-swap, so a concurrent content edit is rejected instead of overwritten.
- Stale recovery no longer restores either revision token. The editor loads the current tokens while keeping the user's submitted fields available for review.
- Added regressions for rebasing after a non-content record update, rejecting stale authored content, and preserving fresh revision tokens during editor recovery.

Validation: the temporary local WordPress/Playwright profile and landing-layout suite passed on desktop and mobile. The local WordPress native-editor fixture passed the new rebase and stale-content cases, but later stopped at its existing “native placement saves destination and media” setup assertion, before the remaining native-permalink browser checks. The standalone editor-recovery browser regression passed. Physical hosting behavior was not tested.

For the venue test, open the ad and save its landing-page text once with this version. The new warning will appear only when another edit has changed the ad content itself; status-only review updates will not block the save.
