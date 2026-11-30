# USB Writer 1.0.3

Fixes installation on Debian Trixie by requesting `polkitd` and `pkexec` directly instead of the retired `policykit-1` transitional package. The application workflow and saved connection/content are unchanged.

Existing 1.0.2 downloads can continue installation by replacing that package name in `install-system.sh`, running the system installer again, then creating the graphical shortcut and background timer. The failed apt invocation occurred before application files were installed; copying the ZIP alone did not complete installation.

Validated shell syntax and built/verified the new installable ZIP and manifest/checksum. Dependency names follow the station's actual apt replacement report. A successful apt installation on the physical station remains to be confirmed; no live deployment was performed.
