# HWADS 0.15.11 — capability-based plugin sidebar link

HWADS → Add New Plugin is now controlled by the effective install_plugins capability. The original WordPress administrator receives the shortcut, as do supported HWADS Admin accounts and View As → HWADS Admin. Roles without plugin-install access do not see the link.

The link opens the standard WordPress upload screen. View As can display that screen, while its existing server-side read-only protection still blocks upload and activation actions. This adds no Test As mode, changes no account role, and requires no extra user account.

Validation: 25 role/menu/route checks; real native upload, activation and replacement as HWADS Admin; existing administrator sidebar and View As browser checks. PHP syntax passed for all 36 plugin files. No live installation performed. Plugin-only update; no Box update needed.
