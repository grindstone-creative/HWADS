# Restore normal desktop — HWADS Box 0.6.2

This migration returns the Box to its installed Wayland/labwc desktop. It retains the current player, updater, offline cache, startup branding and identity. It stops selecting the custom X11/Openbox login session and removes stale second-screen geometry/environment records. Old desktop packages/files remain installed for rollback; no second-screen operator controls are started.

The desktop uses its normal PCManFM wallpaper support. The HWADS desktop autostart entry starts playback and re-applies the saved venue image at login. When the verified image changes, it uses the desktop's own reload/set-wallpaper commands, fits the image on black, and preserves unrelated icon preferences. Native panels and desktop icons are restored with the desktop; this release does not add new panel-hiding behavior. The helper detects the running desktop profile and retries wallpaper errors without stopping playback. No extra wallpaper application or replacement compositor is launched.

## Existing Box 0.6.1 trial installation

1. Install plugin `hwads-0.15.22.zip` through WordPress plugin upload.
2. Upload `hwads-pi-0.6.2.zip` to HWADS Player Updates. Select your Box and Install Now. Wait until the device reports 0.6.2 before continuing.
3. Save `hwads-box-installer-0.6.2.zip` to your Mac's Downloads folder. Transfer it from the Mac's Terminal:

```sh
scp ~/Downloads/hwads-box-installer-0.6.2.zip grind@10.0.0.92:~/
ssh grind@10.0.0.92
```

4. At the `grind@HPADS` prompt:

```sh
unzip -o ~/hwads-box-installer-0.6.2.zip -d ~/Downloads
cd ~/Downloads/hwads-box-installer
sudo python3 provisioning/wayland_setup.py --user "$USER" --root "$HOME/hpads"
```

This validates the installed desktop and new runtime before changing login settings. It discovers the existing labwc session rather than assuming its name. It preserves the greeter and unrelated LightDM configuration. No credentials are printed or changed; no reboot occurs automatically. If it reports a missing/ambiguous desktop or runtime, stop and retain the output rather than rebooting.

5. Only after **HWADS Wayland migration completed**, restart:

```sh
sudo reboot
```

Reconnect over SSH after startup and check:

```sh
loginctl list-sessions
rpi-connect status
cat ~/hpads/config/desktop-branding-state.json
```

Open Raspberry Pi Connect and test screen sharing. Existing Connect enrollment is preserved; this migration does not create an account, sign in or change its screen-sharing permissions. A compatible desktop is required for screen sharing but does not by itself prove Connect is authenticated and healthy. Do not interpret package tests as an on-device Connect test.

Check that playback starts, the current venue wallpaper appears when playback is stopped, the startup logo appears at reboot, and a changed venue logo updates after the normal content poll without a reboot. Unchanged image bytes cause no further wallpaper commands. Keep the Box powered while a startup-logo boot-image refresh completes.

## Rollback through SSH

If the new desktop fails, this restores the login/autostart/display settings captured before the first migration. It retains the newer runtime and existing startup branding.

```sh
cd ~/Downloads/hwads-box-installer
sudo python3 provisioning/wayland_setup.py --user "$USER" --root "$HOME/hpads" --rollback
sudo reboot
```

The root-only backup is `/var/lib/hwads-wayland/previous.json`. Repeat migration runs preserve the original backup. A failed configuration write restores the immediately preceding configuration automatically. This rollback does not undo manual wallpaper choices or updates made after migration.

## Older or newly provisioned Boxes

For a Box without the independent 0.6.1 boot-logo service, use the full installer in BOX-INSTALLER.md instead of only the migration. It installs the current runtime, stable updater, boot branding and native desktop autostart. It preserves credentials/media and does not reboot automatically.

## References

- Connect requirements: https://www.raspberrypi.com/documentation/services/connect.html
- Native desktop wallpaper interface: https://github.com/raspberrypi-ui/pcmanfm-pi/blob/master/src/pcmanfm/pcmanfm.c
- Native desktop background rendering/cache: https://github.com/raspberrypi-ui/pcmanfm-pi/blob/master/src/pcmanfm/desktop.c
