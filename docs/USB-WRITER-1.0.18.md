# USB Writer 1.0.18

The alphanumeric playlist ID now appears immediately after the TV name in the version selector. The previous label placed the ID after a long date/time string, so the selector's end ellipsis hid it. The selected export still shows its date/time and latest or saved status after the ID.

Website playlist setup remains in the location's **Playlists** list. Open **Website**, select the published source playlists to include, leave **Menus & Promo** unchecked when it should not appear, then publish the Website playlist.

## Verification

- Writer model/source suite: 57 tests passed; 5 native-render tests are skipped on this Mac because the installer's system image/font/QR libraries are unavailable.
- GTK screen smoke test requires PyGObject and a graphical Linux session; it was not run in this environment.
- Package manifest, archive integrity, checksum and source parity are checked during packaging.
