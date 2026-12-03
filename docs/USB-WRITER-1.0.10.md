# USB Writer 1.0.10

The native Writer opens maximized so the desktop compositor sizes it to the available screen. A fixed vertical scrollbar keeps **Recent activity** and lower export controls reachable on short displays. **Ctrl+End** jumps to the bottom and **Ctrl+Home** returns to the top. The version appears directly beneath **USB Writer** in the header.

This is a standalone Writer update compatible with Hivertise 0.0.45. Drive verification and saved export handling use the existing workflow.

## Validation

- Native GTK test at 800 × 480 verifies that the scrollbar is visible, the content can scroll to both edges, and the version is visible in the header.
- All 44 Writer tests pass. The installer script syntax and packaged ZIP checksum were checked.
- Check the maximized window and scrolling on the actual pi007 display and through Raspberry Pi Connect.
