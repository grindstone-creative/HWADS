# Connected USB Writer setup

Install Hivertise 0.0.14. Under **Devices**, create a **USB Writer** and choose its home location and the properties it may serve. A global administrator can grant all locations. The home location organizes the record, while the authorized locations control access to exports. Save its Devices record ID and the one-time device key. Screen records continue to own playlist selection and QR attribution.

On a private Raspberry Pi OS preparation station, unpack **hivertise-box-0.6.9.zip**. The USB writer runs from that folder without installing the display player. Install `udisks2` if needed and `dosfstools` for FAT32 formatting. Use the Pi's regular account. The writer requests sudo only when formatting a confirmed drive.

In WordPress, open **Export for USB**, select the TVs for one location, preview, then click **Send to USB writers**. Every authorized writer for that location can retrieve the same batch. Sending again replaces the location's previous batch. Include all intended TV folders when replacing a batch. **Download ZIP** still supports copying by hand or loading a local archive. Exported stills and TV-specific QR codes are generated when you send the batch. Publishing a playlist updates the source content for the next export.

The plugin requires PHP ZIP support to send batches. Secure storage defaults to the server's temporary directory when it is outside the website, accessible to PHP and writable. To keep batches across host temp cleanup, create a private writable directory outside your website folders, then add its absolute path to wp-config.php as `HIVERTISE_USB_BATCH_DIR`. Batch size is limited by the host's upload settings and the export limit of 250 MB. If your host removes a temporary batch, send it again.

On the Pi, use the site's final HTTPS address, including any WordPress subdirectory. Replace `123` with the USB Writer's Devices record ID.

```sh
python3 hwads-pi/hwads-control.py usb --site https://hivertise.example.com --writer 123 --mode label --format
```

The writer prompts for its key, lists its authorized properties and locations, and downloads the selected location's latest batch. One authorized property/location is selected automatically. The writer verifies SHA-256 before asking for a drive and checks that the location is still authorized and its batch is still current before each write. Start a new session to switch locations. Add `--check` to verify download and archive contents without touching a drive. Use `--key-file` to read a user-owned key file with mode 600. Use `--mode manual` to choose a TV folder yourself. The existing local ZIP syntax still works.

With `--format`, confirm each erase by typing the specified TV label. The writer verifies the numbered JPEGs and unmounts each drive. Test one drive on a representative TV for format, order, repeat, and QR attribution before preparing all nine. Plain USB playback cannot report measured plays or screen time.
