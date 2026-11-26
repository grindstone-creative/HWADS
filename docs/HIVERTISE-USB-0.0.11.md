# Hivertise USB slideshow delivery

Install **hivertise-0.0.11.zip** over Hivertise 0.0.10 in WordPress. Open the Hivertise admin menu and choose **Export for USB**. If the menu is absent, make sure your account can edit at least one Devices record and its location. Create a Devices record per screen so each has a separate reporting identity. For a USB-only screen, no player pairing is needed.

1. Choose the Devices records next to the intended drive numbers.
2. Pick a single-copy rotation or weighted repeats, with up to 60 JPEGs per TV. Set the TV's slideshow interval to calculate the approximate loop length. The export uses the selected device's published playback mix or playlist assignments and includes currently scheduled still ads matching the screen orientation. In the weighted mode each eligible ad appears at least once, so actual ratios can differ from the requested weights.
3. Click **Preview export**, review the counts, then **Download ZIP**. Downloading generates separate image files per TV and includes published overlays and the signed QR where enabled. The browser must be able to read the published image URLs, including any image overlays. Export fewer TVs at once if the 250 MB batch limit is reached.
4. Unzip and copy the numbered JPEGs from the matching folder directly to the drive, or use the writer in the player ZIP.

The USB export reflects the schedule at the time of preview. USB media players continue playing those files until the drive is refreshed. QR scans and subsequent tracked landing actions can be attributed to the TV record. The files do not measure delivered plays or screen time.

## Drive writer over SSH or a local monitor

On Raspberry Pi OS, install `udisks2` and `dosfstools` using your normal package manager if needed. Unzip the player package, transfer the Hivertise export ZIP to the Pi and run:

```sh
python3 hwads-pi/hwads-control.py usb hivertise-usb.zip --mode label --format
```

Use `--mode manual` to pick the TV folder yourself. Label mode recognizes labels such as `TV-03` and prompts for a selection if needed. Connect one removable drive at a time. The writer shows the detected partition, label and size and asks you to confirm each erase. It writes FAT32 to an existing single partition, keeps the partition layout, sets the TV label, writes and verifies the images, and unmounts the drive. The utility runs directly from the archive after extraction, so a Pi used only to prepare drives needs no signage player installation or credentials.

Omit `--format` to try replacing only the loose slideshow files in the root of an already FAT-formatted drive. Hidden files, nested folders and other file types remain in that mode. Use a fresh format for the first High Pockets test, given the reported replacement issue. Test ordering, dwell time, loop behavior and one QR scan on one TV before preparing all nine. The TV controls its slideshow interval.

## Verification

Verified the export in temporary local WordPress 6.8.3 using Chrome, including two separate TV folders and distinct signed QR links. The browser ZIP passed CRC and numbered image validation in the writer. Verified the 3 House, 15 Vendor, 5 Community example with a 60-slide weighted rotation. Ran the 145 existing player tests. Physical formatting, playback, USB power and mounting permissions still need a test on the Pi and TV.
