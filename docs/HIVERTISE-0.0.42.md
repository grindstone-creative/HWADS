# Hivertise 0.0.42 and station 0.6.14

The USB Writer now shows **Online** and its last check-in in **Devices**. **Player Updates** also shows the Writer's reported software version. The status becomes **Offline** after three minutes without a check-in. A Writer check-in reports station connectivity and version. Saved batches, USB writes and TV playback remain separate.

## Set up the station once

1. Upload the Hivertise 0.0.42 plugin ZIP. Copy and unpack the 0.6.14 ZIP on the Writer station where it will stay.
2. Run `python3 hwads-pi/hwads-control.py writer-setup --site https://hivertise.example.com --writer 123` from that unpacked directory as the regular desktop user. Use the final site URL and existing Writer record ID.
3. Paste the existing key at the prompt. Hivertise validates it and setup stores it in `~/.config/hivertise-writer/heartbeat.json` with mode 0600. Keep using the same key. Only rotate it to replace or revoke it.
4. Open **Hivertise USB Writer** on the desktop or in the applications menu. The shortcut opens the existing terminal Writer and uses the saved credentials. Batch selection and write confirmation continue in that terminal.

The user timer checks in every minute and can run without a desktop when the user manager is configured to start at boot. For a station without an active sign-in, enable that with `sudo loginctl enable-linger "$USER"`. This uses the station's existing Writer authorization and does not launch playback.

## Verification

The packaged logic was checked with Python tests for HTTPS request identity, private credential storage, key reuse, launcher creation, and timer configuration. Temporary WordPress and local Chrome checked authorization, validation, Last check-in and Writer version display, and separation from playback status. The Raspberry Pi desktop launcher and user timer still need physical-device verification.
