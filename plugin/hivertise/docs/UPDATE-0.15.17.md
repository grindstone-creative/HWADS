# HWADS 0.15.17 / Hivertise Box 0.6.0 — branding and appliance setup

Implementation follows the requested order: startup branding, separate displays, logo fallback, installer and pre-downloaded updates. Video-lag investigation is deferred.

## Plugin

Venue and Location editors now have a native Media Library PNG logo control. A location image overrides the venue image; absence uses a built-in HWADS placeholder. Saving uses existing entity authorization, nonce/revision handling and media ownership checks. Branding is included in the authenticated Box payload with size/SHA-256 metadata and in selective import/export with remapped media IDs.

This release also fixes an API projection omission: the signed QR URL generated in 0.15.16 was being removed before reaching the Box. The actual authenticated REST response now retains that URL, with explicit contract coverage.

## Box runtime and setup bundle

Box 0.6.0 verifies and atomically caches branding. A failed replacement retains the prior image and retries without blocking normal playlist activation. The selected logo is also available as offline playback fallback. Existing custom local placeholders remain available when no venue/location image is selected.

The **separate one-time setup bundle** installs a dedicated Plymouth theme and a dedicated customer/operator X11/Openbox session. It backs up boot/login files and keeps vendor theme files intact. Ordinary desktop panels, icons and wastebasket are not launched. Customer playback is assigned to its output; the independent operator menu is assigned to the other output. Stopping playback leaves the logo background visible. A single-output Box does not show operator controls on the customer screen.

The current test hardware is a Pi 4 Model B Rev 1.5 running Debian 13/Trixie 13.7. The incoming Zero 2 W uses single-customer-output mode. The first-boot tools prepare a mounted clean compatible OS image and consume unique per-card enrollment settings. They reset cloned machine/SSH host identity, protect credentials and reject a standard already-configured customer Box as a base. A raw flashable OS image is not included or generated.

## Pre-downloaded updates

A refreshed stable bootstrap advertises staged-update support. The server sends supported Boxes a signed download policy before the due time. Downloading/verifying does not stop playback. Installation happens at the selected time while powered, or at the **next startup after download**, including a startup before the selected time. Cached verified files permit offline installation. Restarting only the updater process is not counted as a new Box boot. Enabled playback waits for the current desktop session before startup installation.

The existing journal, checksum verification and rollback remain in effect. Older bootstraps keep their original due-time delivery path. Refreshing the stable bootstrap requires the one-time setup/install step; a normal remote runtime ZIP does not replace it.

An already downloaded update is not considered cancelled until the Box acknowledges the signed cancellation. An offline Box may install its cached update before receiving cancellation; the UI reports that distinction and blocks replacement requests while acknowledgement is pending.

## Validation and rollout

All 123 Python runtime/setup tests pass. WordPress checks include 12 branding/API cases, 16 executable-update cases, 21 legacy scheduling cases and 11 prepared-update API cases, plus selective/full migration regressions. Native browser logo clear/save, Media Library selection/save and reload pass; PHP→Python scheduled-policy signature verification passes. PHP syntax passes for all 39 plugin files, and branding JavaScript/setup-script syntax checks pass. Local tests cover PNG validation/inheritance/cache/failure retention, native logo choosing/clearing/saving, the authenticated Box REST contract, selective migration, generated display/session configuration, image/enrollment boundaries, current-boot readiness, prepared offline installation, signed timing, cancellation, legacy scheduling and rollback. Physical firmware splash timing, display mapping/hotplug, OS login and power-cut behavior still require a Pi 4 trial and a separate Zero 2 W trial.

Install plugin 0.15.17 first. Use `hwads-box-installer-0.6.0.zip` for one-time system/bootstrap setup; use `hwads-pi-0.6.0.zip` for ordinary runtime updating afterward. Follow BOX-INSTALLER.md. No live Box, system partition, card or website has been modified during this work.
