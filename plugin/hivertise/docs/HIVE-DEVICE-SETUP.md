# Hivertise 0.0.30 — HIVE device pages and local setup

November 28, 2026. Includes released 0.0.29 and its approval-safe QR publication changes. No site or device deployment.

## HIVE branding and compatibility

Visible plugin labels use HIVE; playback hardware is called a Hive device. Device lists, public pages, role names, editor messages and reporting labels are updated. Existing role capabilities, database records, signed publications, API paths, CSS/JavaScript identifiers and file names remain compatible. This is a presentation change, not a destructive database/protocol rename. Existing role names containing the old brand are updated without changing capabilities or custom unrelated names.

New device QR links use action=hive_device. Existing printed hpads_device_settings links continue to work. New [hive_device], [hive_playlist], [hive_placement] and landing-content aliases coexist with legacy shortcodes; new generated snippets use the HIVE names. Migration recognizes both forms. Historical documents retain their original technical names.

## Device page updates

The signed-in QR route now stays on the device page, with a Device settings link to the native editor. The shared/custom page still works with the existing [hwads_device] shortcode or [hive_device]. Visitors see published-content preview and login, with no private update controls. Authenticated pages are marked uncacheable.

Software controls require the existing SuperAdmin/owner permission, device-management access and no View As session. They do not expand role capabilities. Actions use device-bound nonces and the existing locked, signed updater queue: upload a release, install now, install on next startup, cancel a deferred request, and restore the reported previous release. Uploading does not deploy. Device readiness, newer-release validation, pending-command protection and rollback restrictions remain enforced server-side. Progress is reported by the target device; the browser does not run the installer remotely.

Use the same page from a phone or from Hivertise opened on the device desktop. USB Writer rows explain that the separate station installer is required; playback setup/update packages are refused for Writers.

## Initial setup

Upload the accompanying Hive device 0.6.13 runtime ZIP through Player Updates or the device page. Select it and choose Download initial setup kit. Extract the kit on the intended device and open Start Hive Setup (allow the desktop launcher to run if prompted). Enter its one-time device key in the local window. The ZIP contains the site address/device ID and verified runtime, never the device key.

The kit requires a supported existing desktop, Python 3, playback components and user services; it is not an operating-system image and does not modify startup branding/session configuration. It supports a device with no Hivertise installation in its desktop account. It verifies HTTPS credentials and package hashes, writes a private configuration, installs the existing stable updater, starts sync and enables playback after successful initial sync. Existing installations are refused so setup cannot replace their identities or media. Review a partial installation after failure rather than deleting configuration to force a retry. Later updates use the authenticated page.

The local setup window binds only to loopback with an unpredictable session URL, checks request origin, clears the entered key, refuses repeated installs and records no request bodies/tokens. Real device keys are never included in release artifacts or command-line arguments.

## Validation and remaining acceptance

Temporary WordPress/PHP 8.3/SQLite fixtures check setup archive generation and no bundled key, denied anonymous/non-owner/Writer actions, per-device signed queue attribution and HIVE aliases. Local Chrome checks old/new QR routes, phone-width layout, actual setup ZIP download, nonce rejection, next-startup/cancel, signed-out privacy and a custom WordPress page using the old shortcode. Local setup Chrome checks form submission, rejected foreign origins/unknown paths, completion and cleared key, using a simulated installer. Python tests verify input/archive corruption handling, private key permissions, command order and refusal to overwrite an installation. Runtime suite: 151 tests. Legacy landing-content regression and PHP/JavaScript/shell syntax checks pass. Release archives are integrity/source/checksum verified.

Physical Hive desktop launcher behavior, actual service installation/restart, power interruption/recovery, first synchronization/playback, live hosting/MySQL and licensed Divi remain installed-environment acceptance. No physical installation is claimed by the simulated installer tests.
