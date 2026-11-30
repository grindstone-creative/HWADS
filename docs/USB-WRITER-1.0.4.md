# USB Writer 1.0.4

Adds a compact landscape layout for station displays such as 800×480. Drive controls and prepared content stay side by side; recent activity becomes expandable, and export/local-content actions remain visible. The application opens maximized rather than requesting a fixed 1200×880 window. Larger and portrait layouts remain responsive.

Replaces the known legacy launcher with a fresh `USB Writer` desktop/menu entry; recognized old launcher files are retained in the user's launcher-backups directory to avoid stale-name cache conflicts. Startup without a graphical session now explains the problem, and failed window startup saves private diagnostics and displays an error instead of silently exiting.

Validated in Chrome at 800×480, 800×420, 1024×600 and 1280×720, including side-by-side placement, no page overflow at compact sizes, visible export/local-content actions and fitting confirmation. The 22 Writer checks pass, including legacy shortcut migration, formatting restrictions and timer setup. Python compilation and package manifest/integrity/checksum checks pass. Physical display/desktop acceptance remains pending. No deployment was performed.
