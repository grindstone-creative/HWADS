# Hivertise Writer screensaver

Requires Hivertise 0.0.24 on WordPress and the standalone Writer from Hivertise Box 0.6.11. Upgrade the existing plugin through **Plugins → Add New → Upload Plugin**. Keep the existing Writer record, its authorized locations and its key. The screensaver reads published playlists assigned to those locations. Publishing a newer playlist version updates what the Writer downloads.

**Export for USB** fills the nine TV slots from the selected location. If only one location has editable TVs, it fills them when the page opens. Every slot still offers **Skip** and can be changed before previewing. Sending a batch replaces the previous batch for that location.

## Set up on the Writer

1. Copy and unpack the 0.6.11 archive in a new folder. Leave the previous standalone Writer available for rollback. Use the new folder for USB writes once the new screensaver is running so both processes share the write lock.
2. From the Writer desktop, confirm `swayidle`, `wlr-randr` and Chromium are installed. On Raspberry Pi OS, install missing utilities with `sudo apt install swayidle wlr-randr`.
3. In the new archive's `hwads-pi` folder, run `python3 hwads-control.py screensaver configure`. Enter the final WordPress HTTPS address, the USB Writer record ID and its key. Choose the property, authorized location and published playlist. The default inactivity period is 300 seconds. Audio is muted by default. Optional blanking blackens the screensaver window and mutes playback after the configured time. It leaves the monitor powered and defaults to never.
4. Run `python3 hwads-control.py screensaver run` from a desktop terminal on the station. For an initial test, use a short inactivity time, then return it to 300 seconds. Touch the screen, move the mouse or press a key to return to the desktop. Restart the process after changing settings. To launch it at login, add the same command with the absolute path to `hwads-control.py` to the desktop's autostart configuration.
5. Let the playlist download once, then test offline playback. Start a USB export in another terminal and confirm the screensaver stays inactive through the write and verification. Keep the 32 GB PNY boot backup disconnected. Use a separate identified test drive.

Settings and the key are stored in a private file under `~/.config/hivertise-writer`. Stop the screensaver and rerun configuration if the Writer key is rotated. Restarting reuses a matching verified cache. Transport failures retain the last completed playlist, while an explicit server revocation removes the active cached playlist. Downloads run independently of the idle window and USB write session.

## Optional output selection on Labwc

Leave the display setting empty on a station with one connected screen. With multiple outputs, the Writer requires an explicit output name and a matching Labwc rule. Use `wlr-randr` to find the display name. Add the rule inside the existing `<windowRules>` section of `~/.config/labwc/rc.xml`, substituting the name selected during configuration. Reload Labwc with `labwc --reconfigure` from the desktop and test that the screensaver opens on the intended output.

```xml
<windowRule identifier="hivertise-writer-screensaver">
  <action name="MoveToOutput" output="HDMI-A-1" />
  <action name="SetFullscreen" />
</windowRule>
```

The Writer uses its own cached media, browser profile and window identity. The rule applies only to that window. The feature does not change the display configuration or control other playback windows. [Labwc window rules](https://labwc.github.io/labwc-config.5.html#window-rules) · [Labwc output actions](https://labwc.github.io/labwc-actions.5.html)

## Verification

The screensaver uses the existing Hivertise browser playback engine, published order and schedules, existing media checksum validation, overlays and QR layout. Screensaver playback has no analytics recorder or play grant. QR codes link directly to the destination or to a signed Hivertise landing page that suppresses Hivertise engagement recording for that visit.

The local tests cover WordPress playlist scope and unpublished playlist exclusion, manifest order, screen-agnostic QR destinations, TV preselection with Skip, cached playback, write-session exclusion and browser wake. Live plugin installation, device deployment, touchscreen behavior and physical display placement require station acceptance. Server-side USB completed-write version reporting is outside this update.
