# USB Writer 1.0.11

The Writer uses separate actions for getting playlists and loading a drive.

1. Select one TV or **All TVs at this property**.
2. Leave **Latest published** selected and choose **Download updated playlists**. The Writer checks the saved export against published content, prepares and saves an updated export when required, and verifies and caches the files. An already-cached matching version is reused. For a dated version, select it and choose **Download saved playlist**.
3. Insert the drive and select **Load USB drive**. The Writer checks the existing contents before formatting. Automatic mode stays paused after requesting a download and can be resumed when ready to write authorized drives.

**Choose local files** accepts a ZIP, prepared folder, or JPEGs. **Format USB drive** formats and assigns the drive; loading playlists remains a separate action.

Compatible with Hivertise 0.0.45. This release changes the standalone Writer app.

## Verification

46 Writer tests and the native GTK workflow passed. A temporary Hivertise 0.0.45 site verified one-action export preparation and download, cached reuse, simulated USB write reporting, and the site's device export and download flow. Physical acceptance remains on pi007.
