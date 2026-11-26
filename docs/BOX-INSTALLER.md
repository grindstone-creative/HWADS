# HWADS Box system setup — 0.6.3

The setup bundle is separate from the normal Box update ZIP. It installs the current runtime/stable updater, independent boot branding, and automatic playback/branding on the normal Wayland/labwc desktop. It preserves identity and media. It does not flash/repartition the card, investigate video decoding, or start second-screen controls.

For an existing 0.6.1 trial Box, use **WAYLAND-MIGRATION.md** in this bundle after installing the regular 0.6.2 update. That is a smaller system-only change with rollback.

## Full setup: existing older Box or new enrollment

Install plugin 0.15.23 first. Use a compatible Raspberry Pi OS desktop with labwc, PCManFM and LightDM; the installer refuses a missing/ambiguous native desktop before changing login configuration. It does not silently replace another display manager. Select the intended global startup logo in HWADS Settings; venue/desktop branding starts at the venue company. Locations and Boxes can inherit or override. Startup controls require HWADS staff access.

Extract the bundle on the Box. Use the existing desktop account. An existing `~/hpads/config/device.json` is accepted as enrollment and retains its device ID/key. Never paste its contents into chat.

```sh
cd ~/Downloads/hwads-box-installer
sudo python3 provisioning/install_box.py \
  --user "$USER" \
  --runtime "$PWD/runtime" \
  --enrollment "$HOME/hpads/config/device.json" \
  --customer auto --install-packages
```

`--customer` is retained for compatibility with old enrollment scripts; native desktop display settings determine output arrangement. No second-screen placement or operator controls are configured. Existing desktop panel/icon preferences remain.

After **HWADS Box setup completed**, restart manually. The installer does not restart automatically. Use SSH during testing. Existing Connect account/settings are preserved; Connect connectivity must be checked after the new desktop starts.

## Clean-image first boot

A compatible clean mounted OS image and Linux build host are required. No ready-to-flash `.img` is included. Do not clone a configured customer Box or customer credentials/media.

```sh
sudo python3 provisioning/prepare_image.py \
  --rootfs /mnt/clean-box-image \
  --bundle "$PWD"
```

Prepare the desktop user and network through the OS image/Imager. Place a separate `hwads-box.json` on each card's boot partition, using the example in provisioning and a unique HWADS device ID/key. Leave hostname blank to derive a unique value. First boot validates enrollment, generates SSH host keys, installs setup and removes enrollment files. First enrollment/package installation needs networking unless dependencies were baked into the image. Successful first-boot setup restarts once by default; set `reboot_after_setup` false to restart manually. The preparer rejects configured customer identities, private SSH keys and the running root filesystem.

## Branding and prepared updates

Two stable cached files are used: `~/hpads/placeholders/00-hwads-startup.png` and `00-hwads-branding.png`. The native desktop applies the latter at login and after a successful content change. The restricted system service refreshes the boot theme from the former; new startup branding appears on a later reboot. Invalid/failed downloads keep the last good file. A software update is not needed for routine logo changes.

The stable updater supports verified pre-downloads and explicit next-startup installation after download, including offline startup. Install Now remains an immediate action. New time-based scheduling has been retired; previously queued timed commands retain compatibility. Existing 0.6.2 Boxes can use the verified refresh-bootstrap command in UPDATE-0.15.23.md instead of full setup. Cancellation remains pending until acknowledged by the Box; an offline Box can install a cached authorized update before receiving cancellation.

## Recovery

Native-desktop migration rollback is documented in WAYLAND-MIGRATION.md. To restore the pre-HWADS boot theme separately:

```sh
sudo python3 /usr/local/libexec/hwads-branding.py restore
```

Keep SSH access and test boot/login, native wallpaper updates, offline playback and Connect screen sharing on the test Box before wider rollout.
