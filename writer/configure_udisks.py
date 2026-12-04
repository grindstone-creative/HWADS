#!/usr/bin/env python3
"""Allow USB Writer's FAT timestamp offset without changing other UDisks policy."""
from pathlib import Path
import os
import re
import sys

DEFAULT_VFAT_ALLOW = (
    'uid=$UID,gid=$GID,flush,utf8,shortname,umask,dmask,fmask,'
    'codepage,iocharset,usefree,showexec'
)


def configure(path):
    path = Path(path)
    original = path.read_text(encoding='utf-8') if path.exists() else ''
    lines = original.splitlines()
    section_start = next((i for i, line in enumerate(lines)
                          if re.fullmatch(r'\s*\[defaults\]\s*(?:[;#].*)?', line, re.I)), None)
    if section_start is None:
        if lines and lines[-1].strip():
            lines.append('')
        lines.extend(['[defaults]', 'vfat_allow=' + DEFAULT_VFAT_ALLOW + ',time_offset'])
    else:
        section_end = next((i for i in range(section_start + 1, len(lines))
                            if re.match(r'\s*\[', lines[i])), len(lines))
        allow_index = next((i for i in range(section_start + 1, section_end)
                            if re.match(r'\s*vfat_allow\s*=', lines[i], re.I)), None)
        if allow_index is None:
            lines.insert(section_start + 1, 'vfat_allow=' + DEFAULT_VFAT_ALLOW + ',time_offset')
        else:
            prefix, value = lines[allow_index].split('=', 1)
            options = [part.strip() for part in value.split(',') if part.strip()]
            if not any(option == 'time_offset' or option.startswith('time_offset=') for option in options):
                options.append('time_offset')
            lines[allow_index] = prefix + '=' + ','.join(options)

    updated = '\n'.join(lines).rstrip() + '\n'
    if updated == original:
        return False
    path.parent.mkdir(parents=True, exist_ok=True)
    if path.exists():
        backup = path.with_name(path.name + '.pre-usb-writer')
        if not backup.exists():
            backup.write_text(original, encoding='utf-8')
            os.chmod(backup, path.stat().st_mode & 0o777)
        mode = path.stat().st_mode & 0o777
    else:
        mode = 0o644
    temporary = path.with_name(path.name + '.usb-writer.tmp')
    temporary.write_text(updated, encoding='utf-8')
    os.chmod(temporary, mode)
    os.replace(temporary, path)
    return True


if __name__ == '__main__':
    target = sys.argv[1] if len(sys.argv) > 1 else '/etc/udisks2/mount_options.conf'
    changed = configure(target)
    print('Enabled the VFAT timestamp offset in UDisks.' if changed
          else 'UDisks already allows the VFAT timestamp offset.')
