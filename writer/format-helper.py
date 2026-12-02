#!/usr/bin/python3
"""Root-owned helper for one validated removable USB disk/partition only."""
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys


def format_partition(node, identity, label, operation='format'):
    if os.geteuid() != 0 or not re.fullmatch(r'/dev/[a-zA-Z0-9]+', node) or not re.fullmatch(r'TV-(?:0[1-9]|[1-9][0-9])', label):
        raise ValueError('Invalid format request.')
    if not re.fullmatch(r'\d+:\d+', identity) or operation not in ('format', 'initialize'):
        raise ValueError('Invalid drive identity.')
    initialize = operation == 'initialize'
    def locate(after_initialize=False):
        data=json.loads(subprocess.check_output(['/usr/bin/lsblk','-bJpo','NAME,TYPE,TRAN,RM,FSTYPE,MOUNTPOINTS'],text=True))
        for disk in data['blockdevices']:
            children=disk.get('children',[])
            if disk.get('type')!='disk' or disk.get('tran')!='usb' or not disk.get('rm') or any(disk.get('mountpoints') or []):
                continue
            if initialize:
                if disk['name'] != node or disk.get('fstype'):
                    continue
                if not after_initialize and children:
                    raise ValueError('The drive is no longer blank.')
                if after_initialize and (len(children)!=1 or children[0].get('type')!='part' or children[0].get('children')):
                    raise ValueError('Unexpected partition layout.')
                part=children[0] if after_initialize else disk
                identity_node=node
            else:
                if len(children)!=1:
                    continue
                part=children[0]
                if part.get('name')!=node or part.get('type')!='part' or part.get('children') or part.get('fstype') not in (None,'','vfat','exfat','ntfs'):
                    continue
                identity_node=node
            mounts=[x for x in part.get('mountpoints',[]) if x]
            if len(mounts)>1 or any(not x.startswith(('/media/','/run/media/')) for x in mounts):
                raise ValueError('Unexpected mount.')
            info=os.stat(identity_node)
            generation=(Path('/sys/class/block')/Path(disk['name']).name/'diskseq').read_text().strip()
            if not stat.S_ISBLK(info.st_mode) or identity!=str(info.st_rdev)+':'+generation:
                raise ValueError('Drive changed.')
            return part['name'], mounts
        raise ValueError('Not an eligible removable USB drive.')
    target,mounts=locate()
    if initialize:
        # Only a disk with no filesystem and no partitions reaches this branch.
        subprocess.run(['/usr/sbin/sfdisk','--wipe','always',node],input='label: dos\n\n,,c\n',text=True,check=True)
        subprocess.run(['/usr/bin/udevadm','settle','--timeout=10'],check=True)
        target,mounts=locate(True)
    if mounts:
        subprocess.run(['/usr/bin/umount','--',target],check=True)
    checked,mounts=locate(initialize)
    if mounts or checked!=target:
        raise ValueError('Drive remains mounted or changed.')
    subprocess.run(['/usr/sbin/mkfs.vfat','-F','32','-n',label,target],check=True)
    subprocess.run(['/usr/bin/udevadm','settle','--timeout=10'],check=True)


if __name__=='__main__':
    try:
        if len(sys.argv) not in (4,5):
            raise ValueError('Invalid arguments.')
        format_partition(*sys.argv[1:])
    except Exception:
        print('Drive formatting refused or failed.',file=sys.stderr)
        sys.exit(1)
