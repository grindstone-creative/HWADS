# HWADS 0.15.29 — QR scan sources

QR reporting now separates Hivertise Box / TV, client-site embeds, third-party embeds, and Unknown / legacy. Third-party scans also show the optional partner identifier. These appear in Screen Engagement on placements and in the existing engagement reports.

## Behavior

- Authenticated Box playback responses issue TV-tagged QR URLs for primary, house, weighted and fallback playlists. Public previews do not claim TV attribution.
- Signed client/third-party embed codes from 0.15.28 now receive QR links with the same source and optional partner. Generic web embeds remain Unknown. Use the tagged code generator to classify an embed.
- Source and partner are signed into each QR URL. Changing or removing them invalidates the link. Copying an issued code retains its source; this is attribution of issued links, not verification of the physical display or unique people.
- Historical events and older signed/legacy QR links remain Unknown / legacy. Existing links continue to work; old events are not reclassified.
- External QR destinations still redirect directly without adding HWADS landing loads or website-button clicks. Internal destinations can also generate a separate landing-page load. Do not add these metrics together.

## Installation

Upload the plugin ZIP through WordPress and replace the existing HWADS plugin. No playlist republication, Box software update or SSH action is required. The next successful Box sync supplies the new QR URLs, even when publication IDs are unchanged; a subsequently displayed placement uses the updated URL. Offline cached links retain their previous attribution until sync succeeds.

The visit-events schema upgrades from 1 to 2, adding source (default Unknown) and partner (default empty). The upgrade marker advances only after both columns and the table are verified. Existing counts are preserved. Retention remains 90 days, without visitor identifiers.

## Validation

Passed: 40 PHP syntax checks; 44 attribution contract checks; 11 QR route cases covering all sources, legacy links, tampering and HEAD requests; schema upgrade contract checks; four actual sync compatibility cases using Box 0.6.2 and 0.6.3 with regular and weighted/fallback playlists; three headless-browser checks of the actual QR encoder for Box, client and third-party payloads. Existing embed redirect/generator and branding/editor/engagement/preview fixtures also pass.

Tests use isolated WordPress/database adapters. Full live WordPress/MySQL migration and physical scans still need verification after installation. No live site or Box was changed by packaging this release.
