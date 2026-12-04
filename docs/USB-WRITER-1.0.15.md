# USB Writer 1.0.15

The Writer's FAT timestamp offset was rejected by the default UDisks VFAT allowlist, which stopped drive preparation during its read-only pre-write check. The installer now adds only `time_offset` to the existing VFAT allowlist, preserving the other configured options and keeping a one-time backup of the prior file. It restarts UDisks so the setting takes effect. This restores the local-time FAT timestamp behavior without changing the drive-writing flow.

## Checks

- Writer unit and simulated-drive tests: 53 passed; five native image-generation cases skipped because native generation libraries are installed by the Writer installer.
- New installer-policy tests verify a fresh configuration, preservation of existing settings, and idempotent repeat installs.
- The reported failure was reproduced by the user's direct UDisks command as `OptionNotPermitted` for `time_offset=-360`. A physical mount/write verification on pi007 is still required after installing this update.
- No Hivertise Box package is required; no device was remotely changed or deployed.
