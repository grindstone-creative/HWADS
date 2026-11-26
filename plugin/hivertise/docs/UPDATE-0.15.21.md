# HWADS 0.15.21 / Box 0.6.1

## Changes

- Separate Startup logo and Desktop / fallback logo controls in HWADS Settings and native venue/location editors. Each inherits location → venue → parent → built-in HWADS image independently. Existing venue/location logos remain desktop logos; startup now uses the independent default unless overridden.
- Authenticated Box API carries both verified PNG payloads. Independent cached files preserve offline branding; startup images are excluded from fallback playback slides. Startup media relationships are included in selective export/remapping.
- Fix logo watcher PathChanged syntax (no quotes around its absolute path).
- Replace nonexistent feh --bg-contain with --image-bg black --bg-max. Background command failures no longer terminate the dedicated session.
- Unique temporary files for concurrent playback-status writes prevent the observed player-state.json.tmp replacement race.

## Install from the management computer

1. Upload hwads-0.15.21.zip through WordPress Plugins → Add Plugin → Upload Plugin and replace HWADS.
2. Upload hwads-pi-0.6.1.zip through HWADS Player Updates, select the Box and Install Now. Wait for its reported version to become 0.6.1.
3. Refresh system setup once using SSH, as below. Do not upload the installer ZIP to Player Updates.
4. Set your HWADS startup logo in HWADS Settings, retain the venue desktop logo, and save. Allow a polling cycle and the boot image refresh to finish before rebooting. Check both logos after reboot. Boot logo changes appear on subsequent startup; desktop changes apply during the current session.

From the Mac's Terminal (not a grind@HPADS prompt):

```sh
scp "/Users/grindstone/Documents/ChatGPT/HWADS/updater/dist/hwads-box-installer-0.6.1.zip" grind@10.0.0.92:~/
ssh grind@10.0.0.92
```

At the grind@HPADS prompt:

```sh
unzip -o ~/hwads-box-installer-0.6.1.zip -d ~/Downloads
cd ~/Downloads/hwads-box-installer
sudo python3 provisioning/install_box.py \
  --user "$USER" \
  --runtime "$PWD/runtime" \
  --enrollment "$HOME/hpads/config/device.json" \
  --customer auto --operator auto
```

Only after “Hivertise Box setup completed”:

```sh
sudo reboot
```

SSH remains the maintenance connection. This release retains X11/Openbox and does not restore Raspberry Pi Connect screen sharing. Credentials and cached media are preserved. No live Box or WordPress installation was changed while producing these packages.

## Validation

127 Python tests passed, including simultaneous status writers, independent startup cache, exclusion of startup images from fallback slides, wallpaper command failures, watcher paths, updates and rollback. Package checksums and ZIP integrity verified. PHP/WordPress integration tests could not run in this session because the local PHP/WordPress runtime is unavailable; added integration assertions cover inheritance, independent clearing and migration. Physical boot/display behavior still requires the Box trial.
