# HWADS 0.15.27 — inline placement engagement

The Screen Engagement meta box on the native ad placement editor now renders its current-month report directly. It includes Box plays/completions/play time, per-Box breakdown, website embed impressions, QR arrivals, HWADS landing-page loads and configured website-link activity. The date range and WordPress timezone are shown explicitly. Refresh the editor to refresh these read-only totals.

The placement meta box and full Engagement page share the same authorized report renderer. Metrics remain available even when there are no Box playback observations. Unsaved placements retain the save-first message. No nested report form is introduced inside WordPress's post editor; the playlist editor keeps its existing report link and the full Engagement page retains its custom date-range controls.

Install hwads-0.15.27.zip through WordPress plugin upload. No Box update or SSH steps are needed. Includes the previous QR external-destination correction and dashboard preview changes.

Validation: nine isolated checks of the actual analytics renderer cover totals, component reports, per-Box rows, no navigation button/nested form, explicit dates, denied-access/no-query behavior, web-only activity, playlist compatibility and unsaved records. PHP syntax and package integrity/source parity pass. Full WordPress admin rendering remains to be verified on the testing installation.
