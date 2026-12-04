# USB Writer 1.0.13

Mounts FAT32 with the Writer station’s current UTC offset. FAT stores timestamps without timezone information; the explicit offset keeps file dates aligned with the station’s local time when viewed on a Mac. The receipt continues to store an unambiguous UTC `written_at` timestamp.

A verified drive receipt now lists the expected JPEG filenames and count. If writing or verification stops, the app reports how many files were copied and names the file being copied when applicable. The Writer still prepares one selected TV folder per drive and verifies every expected file before marking it safe to remove.

## Checks

- Writer unit and simulated drive tests pass.
- Native UI smoke checks verify the updated completion summary.
- FAT32 formatting and timestamp display on physical pi007/Mac media need a hardware confirmation; no physical drive was available during local checks.

The local GTK smoke test could not run here because this Mac does not have Python GTK bindings (`gi`). FAT32 behavior is covered with simulated drives; the physical check on pi007 remains important because the kernel and macOS must agree on the drive timestamp.
