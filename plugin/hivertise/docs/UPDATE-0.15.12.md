# HWADS 0.15.12 — native menu access

Fixes WordPress's “Sorry, you are not allowed to access this page” error when HWADS Admin opens Venues, Locations, Devices, Advertisers or Ads from the sidebar. Their native list routes now register under HWADS rather than falling back to the unrelated WordPress Posts menu permission check.

Authorized Add New routes are registered as hidden navigation metadata, so creation works without adding duplicate visible sidebar items. Native editors and sidebar highlighting continue to work. No WordPress Posts capability is granted; existing HWADS section, owner/location scope and record-level authorization remain in effect. View As remains read-only but can open the permitted pages.

Validation: 32 native-menu/capability/parent/highlight checks, plus browser navigation through all five lists, existing editors and creation screens as a real HWADS Admin; the five menus in View As HWADS Admin; and denial of the unrelated WordPress Posts page. PHP syntax passed for all 36 plugin files. Previous Plugin Upload access is retained.

This package also retains the working-source Device uptime column, reading the existing uptime_seconds heartbeat field, in place of Player software. Missing values remain unknown. No new Box telemetry or Box runtime change is required.

Plugin-only update. No live site or Hivertise Box was modified.
