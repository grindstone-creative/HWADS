# HWADS 0.15.33 — recognize primary event UUID indexes

Fixed schema validation incorrectly requiring the unique event-ID index to be named event_id. Existing web ledgers use PRIMARY(event_id), which is valid but left web schema at 3 and caused unavailable embed metrics in the engagement dashboard. The checker now accepts any full-length single-column unique event_id index, including PRIMARY, and rejects nonunique, composite and prefix indexes.

Replace the plugin and reload a WordPress page to rerun the normal upgrade. Web schema should become 4 and visit schema remain 3. Existing events are retained. No manual SQL update, Box update or republication is required. Reload the report afterward and reconcile identical filters.

Seven index cases, web/visit schema upgrade fixtures and all PHP syntax checks pass. Installed-site verification remains pending. Engagement changes from 0.15.32 are preserved.
