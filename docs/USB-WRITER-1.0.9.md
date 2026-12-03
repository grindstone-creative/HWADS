# USB Writer 1.0.9

The native window opens within the desktop monitor's usable area. The Device exports panel stacks below the drive controls at narrower widths, and the operating-mode and drive action buttons stack when needed. Short windows use tighter spacing and a smaller drive heading. Long property and export names can truncate in selectors. Scrolling remains available when the display or desktop text size requires more room.

The update retains the configured property, Writer connection, verified export cache and existing drive behavior. It is compatible with Hivertise 0.0.45 and does not require a plugin update.

## Validation

- Native GTK workflow passed with a simulated 800 × 480 work area and a long property name. The window stayed within the display and needed no sideways scrolling. Wide and compact layout states also passed.
- All 44 Writer tests passed, including the pre-write verification and receipt regressions. The install scripts and ZIP checksum were verified.
- Confirm fit on the actual Pi display after installing and reopening USB Writer.
