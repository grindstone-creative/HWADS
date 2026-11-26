# HWADS 0.15.35 — date and time controls

The shared placement/playlist workspace uses separate native date and time inputs for Start and End. Selecting a date blurs the date control to dismiss its native picker; time remains separately editable. New empty schedules show 00:00 in the time control and selecting a date commits midnight instead of the browser's current time. A blank date remains unscheduled. Existing saved/custom times are preserved when changing dates. Content-only permissions disable both controls. Existing combined schedule storage and site-timezone/UTC conversion remain unchanged.

Isolated Chrome checks pass for midnight defaults, blank schedules, custom times, date changes, clearing, existing times and permission restrictions. Picker appearance/dismissal depends on browser/platform and needs installed-browser confirmation. No Box update needed.
