# Hivertise 0.0.29

USB Writer records now have the same **Remote shell URL** and **Screen share URL** fields as playback devices. Set the HTTPS addresses provided by your remote access service. Saved links open in a new tab. Existing device access rules, location grants, and writer keys apply as before.

A manually managed playlist could keep using the approved ad snapshot selected before a QR change, even after an explicit playlist update. That left the QR visible in the ad editor while the USB export still received the earlier snapshot. **Publish** or **Update** now picks up the newer eligible, approved ad revision when its QR settings changed. It freezes the complete revision so each signed QR points to the destination in that publication. Edits awaiting approval and pending replacements remain subject to the existing approval flow. Paid reservations still use the approved revision explicitly assigned to the slot.

After installing the plugin, update the affected playlists and generate a fresh USB export. If you use a USB Writer, choose **Send to USB writers** to replace the batch for that location. Historical publications retain their original signed QR context. No Box software update is required.

## Validation

Run `tests/usb-writer-qr-prepare.py` to create a temporary WordPress Playground blueprint, mount `plugin/hivertise` and serve it locally on port 9458, then run `tests/usb-writer-qr-browser.mjs` in local Chrome. The fixtures exercise the native Writer edit screen, reject invalid or unauthorized changes, confirm the key and location grants are preserved, reject publication of an unapproved QR edit, and verify the export plan before publication and the actual exported JPEGs after publication. Physical TV and live-host validation remain separate.
