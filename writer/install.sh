#!/bin/sh
set -eu
[ "$(id -u)" -ne 0 ] || { echo 'Run this installer as your normal desktop account.'; exit 1; }
SOURCE=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
command -v pkexec >/dev/null || { echo 'PolicyKit is required to install USB Writer.'; exit 1; }
LOG=$(mktemp)
trap 'rm -f "$LOG"' EXIT
if command -v zenity >/dev/null; then
    zenity --question --title='USB Writer setup' --text='Install or update USB Writer on this station? Your saved connection and prepared content will be kept.' --ok-label='Install' --cancel-label='Cancel' || exit 0
    zenity --info --title='USB Writer setup' --text='Setup may request administrator approval and download required components. USB Writer will open when setup finishes.' --timeout=8 >/dev/null 2>&1 &
fi
if pkexec /bin/sh "$SOURCE/install-system.sh" "$SOURCE" >"$LOG" 2>&1; then
    python3 "$SOURCE/shortcut.py"
else
    if command -v zenity >/dev/null; then
        zenity --error --title='USB Writer setup' --text='Setup did not complete. Check your internet connection and administrator approval, then try again. Your saved connection and content have not been removed.'
    else
        cat "$LOG"
    fi
    exit 1
fi
