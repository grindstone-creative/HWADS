# HWADS Box setup 0.6.0 — local validation

User-approved order: startup branding → separate displays → logo fallback → installer → pre-downloaded updates. Video-lag investigation is explicitly deferred.

Hardware confirmed: current Pi 4 Model B Rev 1.5 on Debian 13/Trixie 13.7; incoming Zero 2 W. Dual-display controls are for the Pi 4/other multi-output hardware. Zero 2 W is single-customer-output mode.

Source implemented: native venue/location PNG selection and save/permissions; inherited and checksum-verified logo payload/cache/default; dedicated Plymouth theme and boot-file backups; independent operator controls and dedicated X11/Openbox session without normal desktop panels/icons; clean-image first-boot enrollment and unique identity preparation; signed scheduled-download policy and offline cached startup installation gated on the current display session; acknowledged cancellation and legacy bootstrap fallback.

Local tests: 123 Python tests pass; PHP branding/media/migration/API tests pass; original update/scheduling tests and new staged API tests pass; PHP→Python future-command signature verification passes. Native browser logo choosing, clearing, saving and reload pass. No actual Box/system partition has been modified. Release packages are built with integrity/source checks. On-device checks remain necessary before declaring physical startup/display behavior verified. A flashable base OS image has not been supplied or generated; the setup bundle contains tools to prepare a mounted clean compatible OS image.
