#!/usr/bin/env python3
"""Prepare a clean, mounted OS image for per-card first-boot enrollment."""
import argparse,json,os,shutil,sys
from pathlib import Path
import startup_branding

def prepare(root,bundle):
    root=Path(root).resolve();bundle=Path(bundle).resolve()
    if root==Path('/') or not (root/'etc/os-release').is_file():raise ValueError('Choose a mounted, clean OS root partition')
    for relative in ['etc','etc/ssh','home','var/lib/dbus','opt','etc/systemd/system']:
        if not (root/relative).resolve().is_relative_to(root):raise ValueError('Image contains a path that escapes its mounted root')
    for config in (root/'home').glob('*/hpads/config/device.json'):
        try:value=json.loads(config.read_text())
        except (ValueError,OSError):continue
        if value.get('device_id') or value.get('device_key','').startswith('REPLACE_') is False:raise ValueError('Use a clean base image without a configured Box identity or customer data')
    for path in (root/'home').glob('*/.ssh/id_*'):
        if not path.name.endswith('.pub'):raise ValueError('Remove personal SSH private keys from the base image')
    if any(p.is_symlink() for p in bundle.rglob('*')):raise ValueError('Installer bundle cannot contain links')
    if list(bundle.rglob('hwads-box.json')):raise ValueError('Do not bundle real per-card enrollment files')
    dest=root/'opt/hwads-installer'
    if dest.exists():raise ValueError('This image already has an installer; use a fresh base')
    shutil.copytree(bundle,dest,symlinks=False,ignore=shutil.ignore_patterns('__pycache__','*.pyc'))
    startup_branding.atomic(root/'etc/machine-id',b'')
    dbus=root/'var/lib/dbus/machine-id'
    if dbus.exists() or dbus.is_symlink():dbus.unlink()
    for path in (root/'etc/ssh').glob('ssh_host_*'):
        if path.is_file():path.unlink()
    startup_branding.atomic(root/'etc/systemd/system/ssh.service.d/10-hwads-hostkeys.conf',b'[Unit]\nRequires=hwads-ssh-hostkeys.service\nAfter=hwads-ssh-hostkeys.service\n')
    startup_branding.atomic(root/'etc/systemd/system/hwads-ssh-hostkeys.service',b'[Unit]\nDescription=Generate unique HWADS Box host keys\nBefore=ssh.service\n[Service]\nType=oneshot\nExecStart=/usr/bin/ssh-keygen -A\nRemainAfterExit=yes\n')
    unit='''[Unit]
Description=Provision HWADS Box identity and customer displays
Wants=network-online.target
After=network-online.target
Before=display-manager.service
ConditionPathExists=!/var/lib/hwads-firstboot/completed
StartLimitIntervalSec=0
[Service]
Type=oneshot
ExecStart=/usr/bin/python3 /opt/hwads-installer/provisioning/first_boot.py
TimeoutStartSec=1800
Restart=on-failure
RestartSec=60
[Install]
WantedBy=multi-user.target
'''
    startup_branding.atomic(root/'etc/systemd/system/hwads-firstboot.service',unit.encode())
    wants=root/'etc/systemd/system/multi-user.target.wants';wants.mkdir(parents=True,exist_ok=True);(wants/'hwads-firstboot.service').symlink_to('../hwads-firstboot.service')

def main():
    p=argparse.ArgumentParser();p.add_argument('--rootfs',required=True);p.add_argument('--bundle',required=True);args=p.parse_args()
    if os.geteuid()!=0 or sys.platform!='linux':raise SystemExit('Run image preparation on Linux against an offline mounted OS image')
    if not Path(args.rootfs).is_mount():raise SystemExit('The target must be a mounted OS root partition, never the running system')
    prepare(args.rootfs,args.bundle);print('Base image prepared. Each card still needs its own hwads-box.json enrollment file.')
if __name__=='__main__':main()
