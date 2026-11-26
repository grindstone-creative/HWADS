# Hivertise

Current packaged source: **Hivertise 0.0.16**, **Hivertise Box 0.6.7**, **Hivertise theme 1.0.0**, and **Site Identity 1.0.0**.

The current plugin source is `plugin/hivertise/`. It replaces the retired `plugin/hpads/` development snapshot; internal HPADS class/API/database names remain for compatibility. Old HWADS version numbers in historical documentation do not identify the current Hivertise release.

## Installable packages

- [Hivertise 0.0.16](dist/hivertise-0.0.16.zip) — upload through Plugins. Includes automatic ad-output featured images, video thumbnail choices and custom-image overrides, retaining Quick Ad Editor.
- [Hivertise Box 0.6.7](dist/hivertise-box-0.6.7.zip) — runtime update package; not a WordPress plugin or complete operating-system image.
- [Hivertise theme 1.0.0](dist/hivertise-theme-1.0.0.zip) — upload through Appearance → Themes.
- [Site Identity 1.0.0](dist/site-identity-1.0.0.zip) — optional admin-footer/login-logo plugin.

Do not install GitHub's whole-repository ZIP as a WordPress plugin. Back up the test installation before replacement. Repository synchronization does not deploy a website or physical device.

## Source and validation

- `plugin/hivertise/`: exact plugin source from the 0.0.16 package.
- `player/`: packaged 0.6.7 runtime plus engineering tests.
- `pending/box-after-0.6.7/`: post-package local runtime changes retained separately for reconciliation; not a released update.
- `themes/` and `standalone-plugins/`: companion sources.
- `tests/quick-ads/`: temporary local WordPress/Chrome regression fixtures.
- [0.0.15 release and validation](docs/HIVERTISE-0.0.16.md).
- [Repository snapshot and known limits](docs/REPOSITORY-SNAPSHOT-2026-11-25.md).
- [Release and GitHub synchronization procedure](docs/RELEASE-WORKFLOW.md).

Quick Ad Editor saves, fresh reads, stale-write refusal, field isolation, upload, scrolling and mobile fit were checked in temporary WordPress Playground and Chrome. Playground uses SQLite; this does not establish live MySQL, hosting, Divi or physical Box acceptance. Earlier Chrome/session freezes and hardware playback failures are not declared fixed.

Build packages with `python3 tools/build_plugin.py`, `python3 tools/build_player.py`, or `python3 tools/build_companion.py theme|identity`. Builders refuse to overwrite an existing release ZIP. Canonical source must be reconciled and updated before version allocation; do not package an older development copy over a newer release.

Historical notes and legacy tests are retained for engineering reference; not every old test targets the current ad-slot/library workflow. Isolated speculative development is not automatically merged into this release. No credentials, live databases, uploaded customer media or diagnostic logs are included.
