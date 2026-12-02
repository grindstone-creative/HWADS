#!/usr/bin/env python3
"""Enable/disable HWADS playback without interrupting media sync."""
import argparse
from contextlib import contextmanager
import fcntl
import getpass
import hashlib
import json
import os
from pathlib import Path
import re
import shlex
import shutil
import signal
import subprocess
import sys
import threading

def stop_players(root):
    # Match only this installation's legacy launcher or new Python player.
    # Snapshot descendants before stopping the launcher so mpv cannot respawn.
    targets, parents = [], {}
    for p in Path('/proc').glob('[0-9]*'):
        try:
            argv = [s.decode() for s in (p / 'cmdline').read_bytes().split(b'\0') if s]
            stat = (p / 'stat').read_text().rsplit(')', 1)[1].split()
            pid = int(p.name)
            parents[pid] = int(stat[1])
            scripts = {str(root / 'scripts/start-player.sh'), str(root / 'scripts/hwads_player.py'), str(root / 'scripts/hwads_browser.py'), str(root / 'scripts/hwads_launch.py')}
            if pid != os.getpid() and '--operator' not in argv and any(a in scripts for a in argv[:3]):
                targets.append(pid)
        except (OSError, ValueError, UnicodeError):
            continue
    descendants = set(targets)
    while True:
        extra = {pid for pid, parent in parents.items() if parent in descendants}
        if extra <= descendants:
            break
        descendants |= extra
    for pid in targets + sorted(descendants - set(targets)):
        try:
            os.kill(pid, signal.SIGTERM)
        except ProcessLookupError:
            pass

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('command', choices=['disable', 'enable', 'status'])
    p.add_argument('--root', default='~/hpads')
    p.add_argument('--engine', choices=['browser','mpv'])
    args = p.parse_args()
    root = Path(args.root).expanduser().resolve()
    (root / 'config').mkdir(parents=True, exist_ok=True)
    flag = root / 'config/player.disabled'
    if args.command == 'disable':
        flag.touch(mode=0o600)
        stop_players(root)
        print('Playback disabled. Media sync can continue. Use enable to resume.')
    elif args.command == 'enable':
        if args.engine:
            flag.touch(mode=0o600)
            stop_players(root)
            from hwads_sync import atomic_json
            atomic_json(root / 'config/player-engine.json', {'engine':args.engine})
            import time
            time.sleep(1)
        flag.unlink(missing_ok=True)
        (root / 'logs').mkdir(exist_ok=True)
        with (root / 'logs/launcher.log').open('ab') as log:
            subprocess.Popen([sys.executable, str(root / 'scripts/hwads_launch.py'), '--root', str(root)], stdout=log, stderr=log, start_new_session=True)
        print('Playback enabled. See logs/player.log if the display does not start.')
    else:
        print('Playback disabled' if flag.exists() else 'Playback enabled (check player-state.json for actual activity)')
        try:
            print((root / 'config/player-state.json').read_text())
        except OSError:
            pass


def usb_partitions():
    """Recognize removable USB disks with exactly one data partition."""
    import stat

    result = subprocess.run(
        ['lsblk', '-bJpo', 'NAME,TYPE,TRAN,RM,SIZE,FSTYPE,LABEL,MOUNTPOINTS,MAJ:MIN'],
        check=True, capture_output=True, text=True,
    )
    found = {}
    for disk in json.loads(result.stdout)['blockdevices']:
        children = disk.get('children', [])
        if disk['type'] != 'disk' or disk['tran'] != 'usb' or not disk['rm'] or len(children) != 1:
            continue
        part = children[0]
        if part['type'] != 'part' or part.get('children'):
            continue
        if any(disk.get('mountpoints') or []):
            continue
        mounts = [path for path in (part.get('mountpoints') or []) if path]
        if len(mounts) > 1 or any(not path.startswith(('/media/', '/run/media/')) for path in mounts):
            continue
        if part.get('fstype') not in (None, '', 'vfat', 'exfat', 'ntfs'):
            continue
        node = Path(part['name'])
        try:
            device = node.stat()
            media_generation = (Path('/sys/class/block') / Path(disk['name']).name / 'diskseq').read_text().strip()
        except OSError:
            continue
        if not stat.S_ISBLK(device.st_mode):
            continue
        part['identity'] = (device.st_rdev, media_generation)
        part['mount'] = mounts[0] if mounts else None
        found[str(node)] = part
    return found


def usb_exports(archive):
    import re

    folders = {}
    size = 0
    for info in archive.infolist():
        if info.is_dir() and re.fullmatch(r'TV-(?:0[1-9]|[1-9][0-9])/', info.filename):
            continue
        match = re.fullmatch(r'(TV-(?:0[1-9]|[1-9][0-9]))/(\d{3}\.jpg)', info.filename)
        if not match or info.flag_bits & 1 or not 0 < info.file_size <= 20 * 1024 * 1024:
            raise ValueError(f'Unexpected export entry: {info.filename}')
        tv, name = match.groups()
        files = folders.setdefault(tv, {})
        if name in files:
            raise ValueError('Duplicate JPEG name in export.')
        files[name] = info
        size += info.file_size
    if not folders or size > 250 * 1024 * 1024:
        raise ValueError('Empty or oversized export.')
    for tv, files in folders.items():
        expected = {f'{n:03}.jpg' for n in range(1, len(files) + 1)}
        if len(files) > 60 or set(files) != expected:
            raise ValueError(f'{tv} must have 1–60 consecutively numbered JPEGs.')
    return folders


def load_usb_drive(node, selected, tv, files, reformat, authorize=None):
    import hashlib
    import shutil

    def check():
        current = usb_partitions().get(node)
        if not current or current['identity'] != selected['identity']:
            raise ValueError('The selected drive changed. Insert it again.')
        return current

    def unmount():
        if check()['mount']:
            subprocess.run(['udisksctl', 'unmount', '-b', node], check=True)
        if check()['mount']:
            raise ValueError('The drive is still mounted.')

    data_size = sum(len(data) for data in files.values())
    if data_size >= int(selected['size']):
        raise ValueError('This export is too large for the selected drive.')

    if reformat:
        print(f'Erase all files on {node} ({int(selected["size"]) / 1e9:.1f} GB) and label it {tv}.')
        if input(f'Type ERASE {tv} to continue: ').strip() != f'ERASE {tv}':
            print('Cancelled.')
            return False
        subprocess.run(['sudo', '-v'], check=True)
        if authorize:
            authorize()
        unmount()
        check()
        subprocess.run(['sudo', '-n', 'mkfs.vfat', '-F', '32', '-n', tv, node], check=True)
        subprocess.run(['udevadm', 'settle', '--timeout=10'], check=True)
    else:
        if check().get('fstype') != 'vfat':
            raise ValueError('Use a FAT drive or run with --format to apply FAT32.')
        if authorize:
            authorize()

    if not check()['mount']:
        subprocess.run(['udisksctl', 'mount', '-b', node], check=True)
    mount = check()['mount']
    if not mount:
        raise ValueError('Could not locate the mounted drive.')
    root = Path(mount)
    def check_mount():
        if check()['mount'] != mount or not root.is_mount() or root.stat().st_dev != selected['identity'][0]:
            raise ValueError('The drive mount changed. Insert the drive again.')

    check_mount()
    old_files = [path for path in root.iterdir() if not path.name.startswith('.') and
                 path.suffix.lower() in {'.jpg', '.jpeg', '.png', '.webp', '.gif', '.bmp', '.mp4', '.mov', '.webm', '.mkv'}
                 and path.is_file() and not path.is_symlink()]
    if data_size > shutil.disk_usage(root).free + sum(p.stat().st_size for p in old_files):
        raise ValueError('Not enough free space on the drive.')
    print(f'{tv} · replacing {len(old_files)} media files with {len(files)} numbered JPEGs.')
    try:
        for path in old_files:
            check_mount()
            path.unlink()
        for name, data in sorted(files.items()):
            check_mount()
            path = root / name
            with path.open('xb') as handle:
                handle.write(data)
                handle.flush()
                os.fsync(handle.fileno())
        for name, data in files.items():
            check_mount()
            if hashlib.sha256((root / name).read_bytes()).digest() != hashlib.sha256(data).digest():
                raise ValueError(f'Verification failed for {name}.')
    finally:
        unmount()
    print(f'{tv} verified and unmounted. You can remove the drive.')
    return True


class USBWriterResponseError(ValueError):
    def __init__(self, status, message):
        super().__init__(message)
        self.status = status


class USBWriterConnection:
    """HTTPS client for a USB Writer's own location and batch endpoints."""

    def __init__(self, site, writer, key):
        import re
        from urllib.parse import urlsplit
        from urllib.request import HTTPRedirectHandler, build_opener

        class NoRedirect(HTTPRedirectHandler):
            def redirect_request(self, request, response, code, message, headers, new_url):
                return None

        parsed = urlsplit(site)
        if parsed.scheme != 'https' or not parsed.hostname or parsed.username or parsed.password or parsed.query or parsed.fragment:
            raise ValueError('Use the final HTTPS WordPress site address, including its subdirectory if any.')
        if writer < 1 or not re.fullmatch(r'[A-Za-z0-9_-]{43}', key):
            raise ValueError('Enter the Devices record ID and key for this USB Writer.')
        self.root = site.rstrip('/') + '/'
        self.route = f'/adpoc/v1/usb-writers/{writer}'
        self.key = key
        self.opener = build_opener(NoRedirect())

    def open(self, path='', **query):
        return self.request('/locations' + path, **query)

    def request(self, path, data=None, **query):
        from urllib.error import HTTPError
        from urllib.parse import urlencode
        from urllib.request import Request

        url = self.root + '?' + urlencode({'rest_route': self.route + path, **query})
        headers = {'Authorization': 'Bearer ' + self.key}
        if data is not None:
            headers['Content-Type'] = 'application/json'
            data = json.dumps(data).encode('utf-8')
        request = Request(url, data=data, headers=headers)
        try:
            return self.opener.open(request, timeout=15 if path == '/heartbeat' else 45)
        except HTTPError as error:
            with error:
                if error.code in (401, 403):
                    raise USBWriterResponseError(error.code, 'The writer key or location authorization was rejected.') from None
                if path.endswith('/delivery'):
                    if error.code == 404:
                        raise USBWriterResponseError(error.code, 'Device exports are not available on this site yet. Update Hivertise before updating the Writer.') from None
                    try:
                        detail = json.loads(error.read(8192)).get('message', '')
                    except (ValueError, AttributeError):
                        detail = ''
                    message = ''.join(c for c in str(detail) if c.isprintable())[:300]
                    raise USBWriterResponseError(error.code, message or f'Device export request failed (HTTP {error.code}).') from None
                if error.code == 404 and path == '/heartbeat':
                    raise USBWriterResponseError(error.code, 'This WordPress site does not expose the USB Writer heartbeat. Update Hivertise and check the site URL.') from None
                if error.code == 404:
                    raise USBWriterResponseError(error.code, 'No batch is available. Send an export for this location in Hivertise.') from None
                if error.code == 409:
                    raise USBWriterResponseError(error.code, 'A newer batch is ready. Run the writer again to use it.') from None
                raise USBWriterResponseError(error.code, f'Hivertise returned HTTP {error.code}. Use the final HTTPS address.') from None

    def heartbeat(self):
        from hwads_sync import VERSION

        with self.request('/heartbeat', data={'version': VERSION}) as response:
            body = response.read(1025)
        if len(body) > 1024 or json.loads(body) != {'ok': True}:
            raise ValueError('Hivertise did not confirm the heartbeat.')

    def json(self, path=''):
        with self.open(path) as result:
            raw = result.read(2 * 1024 * 1024 + 1)
        if len(raw) > 2 * 1024 * 1024:
            raise ValueError('Hivertise returned an oversized response.')
        data = json.loads(raw)
        if not isinstance(data, dict):
            raise ValueError('Hivertise returned an invalid response.')
        return data

    def choose_location(self):
        locations = self.json().get('locations')
        if not isinstance(locations, list) or not locations:
            raise ValueError('This writer has no authorized locations.')
        venues = {}
        for location in locations:
            if any(type(location.get(key)) is not int or location[key]<1 for key in ('id', 'venue_id')):
                raise ValueError('Invalid location information from Hivertise.')
            venues.setdefault(location['venue_id'], []).append(location)

        def label(value):
            return ''.join(c for c in str(value) if c.isprintable())[:180]

        def pick(options, prompt):
            if len(options) == 1:
                return options[0][1]
            for index, (name, _) in enumerate(options, 1):
                print(f'{index}. {label(name)}')
            while True:
                answer = input(prompt + ' (Q to quit): ').strip()
                if answer.lower() == 'q':
                    return None
                if answer.isascii() and answer.isdigit() and len(answer) <= 8 and 1 <= int(answer) <= len(options):
                    return options[int(answer)-1][1]
                print('Choose one of the displayed numbers.')

        rooms = pick([(rooms[0]['venue_name'], rooms) for rooms in venues.values()], 'Property number')
        if rooms is None:
            return None
        location = pick([(room['name'], room) for room in rooms], 'Location number')
        if location is not None:
            print(f"Working on {label(location['venue_name'])} / {label(location['name'])}.")
        return location

    def metadata(self, location):
        import re

        batch = self.json(f'/{location}/batch')
        if (not re.fullmatch(r'[a-f0-9]{32}', str(batch.get('id', ''))) or
            not re.fullmatch(r'[a-f0-9]{64}', str(batch.get('sha256', ''))) or
            type(batch.get('bytes')) is not int or not 1 <= batch['bytes'] <= 250 * 1024 * 1024):
            raise ValueError('Hivertise returned invalid batch metadata.')
        return batch

    def download(self, location, batch, destination):
        import hashlib

        count = 0
        digest = hashlib.sha256()
        with self.open(f'/{location}/batch', download=batch['id']) as response, destination.open('xb') as target:
            if response.headers.get_content_type() != 'application/zip':
                raise ValueError('Hivertise did not return a ZIP archive.')
            for chunk in iter(lambda: response.read(1024 * 1024), b''):
                count += len(chunk)
                if count > batch['bytes']:
                    raise ValueError('Batch download exceeded the expected size.')
                target.write(chunk)
                digest.update(chunk)
        if count != batch['bytes'] or digest.hexdigest() != batch['sha256']:
            raise ValueError('Batch download did not match the expected size and checksum.')


def usb_write_batch(archive, args, authorize=None, location_label=''):
    with inhibit():
        return write_usb_drives(archive, args, authorize, location_label)


def write_usb_drives(archive, args, authorize=None, location_label=''):
    import time

    folders = usb_exports(archive)
    print('Available export folders: ' + ', '.join(sorted(folders)))
    print('Insert one TV drive. Keep other removable disks disconnected.')
    completed = set()
    while len(completed) < len(folders):
        drives = usb_partitions()
        if not drives:
            time.sleep(1)
            continue
        if len(drives) != 1:
            raise ValueError('Disconnect extra removable drives and start again.')
        node, selected = next(iter(drives.items()))
        label = selected.get('label') or '(unlabeled)'
        print(f'Detected {node}, {label}, {int(selected["size"]) / 1e9:.1f} GB.')
        if args.mode == 'label' and label in folders and label not in completed:
            tv = label
        else:
            choices = ', '.join(sorted(set(folders) - completed))
            tv = input(f'TV folder ({choices}, or Q to quit): ').strip().upper()
            if tv == 'Q':
                return 0
            if tv not in folders or tv in completed:
                print('Choose an available TV folder.')
                continue
        if location_label:
            print(f'{location_label} / {tv}')
        files = {name: archive.read(info) for name, info in folders[tv].items()}
        if any(not data.startswith(b'\xff\xd8') or not data.endswith(b'\xff\xd9') for data in files.values()):
            raise ValueError('Export contains an invalid JPEG.')
        if not args.format and input(f'Replace the slideshow on {node} with {tv}? [y/N] ').lower() != 'y':
            return 0
        if not load_usb_drive(node, selected, tv, files, args.format, authorize):
            return 0
        completed.add(tv)
        if len(completed) < len(folders):
            print('Remove this drive, then insert the next one.')
            while any(part['identity'] == selected['identity'] for part in usb_partitions().values()):
                time.sleep(1)
    print('All selected TV folders loaded and verified.')
    return 0


def usb_main(argv):
    import getpass
    import shutil
    import tempfile
    import zipfile

    parser = argparse.ArgumentParser(description='Load Hivertise numbered JPEG exports onto TV USB drives.')
    parser.add_argument('export', type=Path, nargs='?', help='Local Hivertise export ZIP')
    parser.add_argument('--site', help='Final HTTPS WordPress site URL')
    parser.add_argument('--writer', type=int, help='USB Writer Devices record ID')
    parser.add_argument('--key-file', type=Path, help='Read the writer key from a private file instead of prompting')
    parser.add_argument('--device', type=int, help='Download one playback device instead of all devices at the location')
    parser.add_argument('--check', action='store_true', help='Download or inspect the ZIP without writing a drive')
    parser.add_argument('--mode', choices=['label', 'manual'], default='manual')
    parser.add_argument('--format', action='store_true', help='Confirm and reformat the selected partition as FAT32')
    args = parser.parse_args(argv)
    if args.export and (args.site or args.writer or args.key_file) or bool(args.site) != bool(args.writer):
        parser.error('Provide a local export ZIP, both --site and --writer, or run writer-setup.')
    if not args.check:
        dependencies = ['lsblk', 'udisksctl']
        if args.format:
            dependencies += ['sudo', 'mkfs.vfat', 'udevadm']
        missing = [name for name in dependencies if not shutil.which(name)]
        if missing:
            parser.error('Missing tools: ' + ', '.join(missing) + '. On Raspberry Pi OS, install udisks2 and dosfstools.')
        if os.geteuid() == 0:
            parser.error('Run as your regular user. Only formatting requests sudo.')
    try:
        if args.export:
            with zipfile.ZipFile(args.export) as archive:
                return usb_check(archive) if args.check else usb_write_batch(archive, args)
        saved = None
        if not args.key_file:
            try:
                saved = writer_settings()
            except FileNotFoundError:
                pass
        if not args.site:
            if not saved:
                raise ValueError('Run writer-setup first, or pass --site and --writer.')
            args.site, args.writer = saved['site'], saved['writer']
        if args.key_file:
            with args.key_file.open('r') as file:
                info = os.fstat(file.fileno())
                if info.st_uid != os.getuid() or info.st_mode & 0o077:
                    raise ValueError('The key file must be owned by you and private (chmod 600).')
                key = file.read(256).strip()
        elif saved and (args.site.rstrip('/'), args.writer) == (saved['site'].rstrip('/'), saved['writer']):
            key = saved['key']
        else:
            key = getpass.getpass('USB Writer key: ').strip()
        connection = USBWriterConnection(args.site, args.writer, key)
        location = connection.choose_location()
        if location is None:
            return 0
        location_id = location['id']
        location_label = ' / '.join(''.join(c for c in str(location[k]) if c.isprintable())[:180] for k in ('venue_name','name'))
        devices = connection.json('/' + str(location_id) + '/devices').get('devices', [])
        devices = [d for d in devices if not args.device or d['id'] == args.device]
        if not devices:
            raise ValueError('No authorized playback devices match this selection.')
        def catalog(device):
            with connection.request('/locations/' + str(location_id) + '/delivery', data={'device':device,'operation':'catalog'}) as response:
                return json.loads(response.read(2 * 1024 * 1024 + 1))
        selected = []
        for device in devices:
            current = catalog(device['id'])
            if not current.get('history') or current.get('needs_generation'):
                raise ValueError(device['name'] + ': generate updated device exports in USB Writer first.')
            selected.append((device['id'], current['history'][0]))
        with tempfile.TemporaryDirectory(prefix='hivertise-usb-') as workspace:
            path = Path(workspace) / 'hivertise-usb.zip'
            names, total = set(), 0
            with zipfile.ZipFile(path, 'w', zipfile.ZIP_STORED) as combined:
                for device, row in selected:
                    print(f"Downloading {row['folder']} ({row['bytes'] / 1048576:.1f} MB)…")
                    with connection.request('/locations/' + str(location_id) + '/delivery', data={'device':device,'operation':'download','export':row['id']}) as response:
                        raw = response.read(row['bytes'] + 1)
                    import io, hashlib
                    if len(raw) != row['bytes'] or hashlib.sha256(raw).hexdigest() != row['sha256']:
                        raise ValueError('Downloaded export failed checksum verification.')
                    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
                        usb_exports(archive)
                        for name in archive.namelist():
                            if name in names: raise ValueError('Devices have conflicting TV drive labels.')
                            data = archive.read(name); total += len(data)
                            if total > 250 * 1024 * 1024: raise ValueError('Select one device; combined exports exceed 250 MB.')
                            names.add(name); combined.writestr(name, data)
            def authorize():
                for device, row in selected:
                    current = catalog(device)
                    if current.get('needs_generation') or not current.get('history') or current['history'][0]['id'] != row['id']:
                        raise ValueError('Device content changed. Check exports again before writing.')
            with zipfile.ZipFile(path) as archive:
                if args.check:
                    return usb_check(archive)
                return usb_write_batch(archive, args, authorize, location_label)
    except (KeyboardInterrupt, EOFError):
        print('\nStopped.')
        return 130
    except (OSError, ValueError, RuntimeError, KeyError, TypeError, zipfile.BadZipFile, subprocess.CalledProcessError) as error:
        print(f'USB load stopped: {error}', file=sys.stderr)
        return 1


def usb_check(archive):
    folders = usb_exports(archive)
    if archive.testzip() is not None:
        raise ValueError('Invalid ZIP content checksum.')
    print('Verified batch: ' + ', '.join(f'{tv} ({len(files)} files)' for tv, files in sorted(folders.items())))
    return 0


SCRIPT = Path(__file__).resolve().parent
ROOT = Path.home() / '.config/hivertise-writer'
DEFAULTS = {'enabled': False, 'timeout': 300, 'audio': False, 'display': '', 'blank': 0}


@contextmanager
def lock(name, wait=True):
    ROOT.mkdir(parents=True, exist_ok=True, mode=0o700)
    with (ROOT / (name + '.lock')).open('a') as handle:
        try:
            fcntl.flock(handle, fcntl.LOCK_EX | (0 if wait else fcntl.LOCK_NB))
        except BlockingIOError:
            yield False
        else:
            yield True


@contextmanager
def inhibit():
    with lock('usb'), lock('screensaver-display'):
        yield


def settings():
    try:
        with (ROOT / 'screensaver.json').open() as source:
            info = os.fstat(source.fileno())
            if info.st_uid != os.getuid() or info.st_mode & 0o077:
                raise ValueError('Screensaver settings must be owned by you and private.')
            return {**DEFAULTS, **json.load(source)}
    except FileNotFoundError:
        return dict(DEFAULTS)


def menu(choices, label):
    if not choices:
        raise ValueError(f'No {label.lower()} is available.')
    if len(choices) == 1:
        return choices[0]
    for i, choice in enumerate(choices, 1):
        name = ''.join(c for c in str(choice['name']) if c.isprintable())
        print(f'{i}. {name}')
    while True:
        answer = input(f'{label} number: ').strip()
        if answer.isascii() and answer.isdecimal() and len(answer) < 9 and 1 <= int(answer) <= len(choices):
            return choices[int(answer) - 1]
        print('Choose a displayed number, or press Ctrl+C to cancel.')


def seconds(label, default, minimum):
    while True:
        value = input(f'{label} [{default}]: ').strip() or str(default)
        if value.isascii() and value.isdecimal() and len(value) <= 5 and minimum <= int(value) <= 86400:
            return int(value)
        print(f'Enter a whole number from {minimum} to 86400.')


def configure(connection_type):
    from hwads_sync import atomic_json

    current = settings()
    print('Screensaver')
    if input('Enable screensaver? [y/N] ').strip().lower() != 'y':
        atomic_json(ROOT / 'screensaver.json', {**current, 'enabled': False})
        return
    site = (input('Hivertise site URL: ').strip() or current.get('site', '')).rstrip('/')
    writer = int(input('USB Writer device ID: ').strip() or current.get('writer', 0))
    key = getpass.getpass('USB Writer key: ').strip() or (
        current.get('key', '') if (site, writer) == (current.get('site'), current.get('writer')) else '')
    connection = connection_type(site, writer, key)
    location = connection.choose_location()
    if location is None:
        return
    choices = connection.json(f"/{location['id']}/screensaver")['playlists']
    playlist = menu(choices, 'Playlist')
    timeout = seconds('Inactivity in seconds', current['timeout'], 1)
    audio = input('Enable audio? [y/N] ').strip().lower() == 'y'
    blank = seconds('Blank after activation in seconds (0 = never)', current['blank'], 0)
    display = input('Display name (Enter for single-screen mode): ').strip()
    if display and not re.fullmatch(r'[A-Za-z0-9_.-]{1,64}', display):
        raise ValueError('Enter a display name such as HDMI-A-1.')
    atomic_json(ROOT / 'screensaver.json', {
        'enabled': True, 'site': site, 'writer': writer, 'key': key,
        'location': location['id'], 'playlist': playlist['id'], 'timeout': timeout,
        'audio': audio, 'blank': blank, 'display': display,
    })
    if display:
        print(f'Configure the Labwc screensaver window rule for {display} before starting.')
    print('Screensaver settings saved. Restart the desktop screensaver process to apply changes.')


def cache_root(config):
    identity = [config[name] for name in ('site', 'writer', 'location', 'playlist', 'key')]
    return ROOT / 'cache' / hashlib.sha256(json.dumps(identity).encode()).hexdigest()[:32]


def sync_playlist(connection, config, root):
    from hwads_player import items
    from hwads_sync import Sync, atomic_json

    path = f"/{config['location']}/screensaver/{config['playlist']}"
    manifest = connection.json(path)
    if (manifest.get('schema') != 1 or manifest.get('playlist_id') != config['playlist']
            or type(manifest.get('version_id')) is not int or not isinstance(manifest.get('items'), list)):
        raise ValueError('Unexpected screensaver playlist.')
    sync = Sync({'site_url': config['site'], 'device_id': config['writer']}, root)
    # Reuse downloads by content hash and activate only after every item validates.
    rows = sync.cache_items(manifest, screensaver=True)
    atomic_json(sync.active_path, rows)
    return bool(items(root))


def outputs():
    result = subprocess.run(['wlr-randr', '--json'], check=True, capture_output=True, timeout=3)
    return {output['name'] for output in json.loads(result.stdout) if output['enabled']}


def display_ready(display):
    active = outputs()
    if not display:
        return len(active) == 1
    return display in active


def check_display_rule(display):
    import xml.etree.ElementTree as xml

    config = Path(os.environ.get('XDG_CONFIG_HOME', Path.home() / '.config')) / 'labwc/rc.xml'
    try:
        rules = xml.parse(config).findall('./windowRules/windowRule')
    except (OSError, xml.ParseError):
        rules = []
    for rule in rules:
        if rule.attrib != {'identifier': 'hivertise-writer-screensaver'}:
            continue
        actions = [action.attrib for action in rule.findall('action')]
        if actions == [{'name': 'MoveToOutput', 'output': display}, {'name': 'SetFullscreen'}]:
            return
    raise ValueError('Add the documented Labwc screensaver rule for the selected display and reload Labwc.')


def stop_process(process):
    if process is not None and process.poll() is None:
        process.terminate()
        try:
            process.wait(timeout=8)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()


def run(connection_type):
    from hwads_player import items

    config = settings()
    if not config['enabled']:
        return
    if not os.environ.get('WAYLAND_DISPLAY') or not all(shutil.which(tool) for tool in ('swayidle', 'wlr-randr')):
        raise ValueError('Start this in the Writer desktop with swayidle and wlr-randr installed.')
    if config['display']:
        check_display_rule(config['display'])
    connection = connection_type(config['site'], config['writer'], config['key'])
    root = cache_root(config)
    stopped = threading.Event()

    def background_sync():
        while not stopped.is_set():
            try:
                sync_playlist(connection, config, root)
            except USBWriterResponseError as error:
                if error.status in (401, 403, 404):
                    (root / 'config/playlist.json').unlink(missing_ok=True)
                print(str(error), file=sys.stderr)
            except (OSError, ValueError, KeyError, TypeError):
                print('Screensaver sync unavailable. Keeping the last complete download.', file=sys.stderr)
            stopped.wait(300)

    for signum in (signal.SIGTERM, signal.SIGINT):
        signal.signal(signum, lambda *_: stopped.set())
    with lock('screensaver-supervisor', wait=False) as acquired:
        if not acquired:
            raise ValueError('The Writer screensaver is already running.')
        marker = ROOT / 'idle'
        marker.unlink(missing_ok=True)
        name = shlex.quote(str(marker))
        watcher = subprocess.Popen(['swayidle', '-C', '/dev/null', '-w', 'timeout', str(config['timeout']),
                                    'touch -- ' + name, 'resume', 'rm -f -- ' + name])
        threading.Thread(target=background_sync, daemon=True).start()
        played_this_idle = False
        try:
            while watcher.poll() is None and not stopped.wait(.2):
                if not marker.exists():
                    played_this_idle = False
                    continue
                if played_this_idle or not items(root):
                    continue
                with lock('screensaver-display', wait=False) as display_lock:
                    if not display_lock:
                        continue
                    with lock('usb', wait=False) as permitted:
                        if not permitted or not display_ready(config['display']):
                            continue
                        command = [sys.executable, str(SCRIPT / 'hwads_browser.py'), '--root', str(root),
                                   '--screensaver', '--blank-after', str(config['blank'])]
                        if config['display']:
                            command.append('--compositor-fullscreen')
                        if config['audio']:
                            command.append('--audio')
                        player = subprocess.Popen(command)
                    played_this_idle = True
                    try:
                        while (marker.exists() and watcher.poll() is None and
                               (root / 'config/playlist.json').exists() and
                               player.poll() is None and not stopped.wait(.2)):
                            with lock('usb', wait=False) as permitted:
                                if not permitted:
                                    break
                    finally:
                        stop_process(player)
        finally:
            stop_process(watcher)
            marker.unlink(missing_ok=True)


def screensaver_main(argv):
    parser = argparse.ArgumentParser(description="Configure or run the Hivertise Writer screensaver.")
    parser.add_argument('command', choices=['configure', 'run'])
    args = parser.parse_args(argv)
    try:
        if args.command == 'configure':
            ROOT.mkdir(parents=True, exist_ok=True, mode=0o700)
            configure(USBWriterConnection)
        else:
            run(USBWriterConnection)
        return 0
    except (KeyboardInterrupt, EOFError):
        return 130
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        print(f'Screensaver stopped: {error}', file=sys.stderr)
        return 1



def writer_settings():
    with (ROOT / 'heartbeat.json').open(encoding='utf-8') as config:
        info = os.fstat(config.fileno())
        if info.st_uid != os.getuid() or info.st_mode & 0o077:
            raise ValueError('Writer settings must be owned by you and private.')
        return json.load(config)


def writer_shortcut():
    desktop = Path.home() / 'Desktop'
    locator = shutil.which('xdg-user-dir')
    if locator:
        folder = Path(subprocess.check_output([locator, 'DESKTOP'], text=True).strip())
        if folder.is_absolute() and folder != Path.home():
            desktop = folder
    menu = Path.home() / '.local/share/applications'
    script = str(SCRIPT / 'hwads-control.py')
    if any(not character.isprintable() for character in script):
        raise ValueError('Move the Writer files to a folder without control characters.')
    # Desktop entry values are unescaped before their Exec arguments are parsed.
    script = script.replace('\\', '\\\\').replace('"', '\\"').replace('`', '\\`').replace('$', '\\$').replace('%', '%%')
    shortcut = (
        '[Desktop Entry]\nType=Application\nName=Hivertise USB Writer\n'
        'Comment=Load the latest Hivertise batch onto a TV USB drive\n'
        'Icon=drive-removable-media-usb\nTerminal=true\nCategories=Utility;\n'
        f'Exec=/usr/bin/python3 "{script}" writer-desktop\n'
    )
    for folder in (desktop, menu):
        folder.mkdir(parents=True, exist_ok=True)
        entry = folder / 'hivertise-usb-writer.desktop'
        entry.write_text(shortcut, encoding='utf-8')
        entry.chmod(0o755)


def writer_setup_main(argv):
    from hwads_sync import atomic_json

    parser = argparse.ArgumentParser(description='Set up the Hivertise USB Writer desktop shortcut and check-ins.')
    parser.add_argument('--site', required=True, help='Final HTTPS WordPress site URL')
    parser.add_argument('--writer', required=True, type=int, help='USB Writer Devices record ID')
    args = parser.parse_args(argv)
    if os.geteuid() == 0:
        parser.error('Run as your regular user.')
    timer = 'hivertise-writer-heartbeat.timer'
    try:
        try:
            saved = writer_settings()
        except FileNotFoundError:
            saved = None
        site = args.site.rstrip('/')
        if saved and (site, args.writer) == (saved['site'], saved['writer']):
            key = saved['key']
            try:
                USBWriterConnection(site, args.writer, key).heartbeat()
            except USBWriterResponseError as error:
                if error.status not in (401, 403):
                    raise
                key = getpass.getpass('USB Writer key: ').strip()
                USBWriterConnection(site, args.writer, key).heartbeat()
        else:
            key = getpass.getpass('USB Writer key: ').strip()
            USBWriterConnection(site, args.writer, key).heartbeat()
        ROOT.mkdir(parents=True, exist_ok=True, mode=0o700)
        atomic_json(ROOT / 'heartbeat.json', {'site': site, 'writer': args.writer, 'key': key})
        writer_shortcut()
        print('Hivertise USB Writer added to the desktop and applications menu.')

        units = Path.home() / '.config/systemd/user'
        units.mkdir(parents=True, exist_ok=True)
        script = json.dumps(str(SCRIPT / 'hwads-control.py').replace('%', '%%').replace('$', '$$'),
                            ensure_ascii=False)
        (units / 'hivertise-writer-heartbeat.service').write_text(
            '[Unit]\nDescription=Hivertise USB Writer check-in\n'
            '[Service]\nType=oneshot\nTimeoutStartSec=30s\nUMask=0077\n'
            f'ExecStart=/usr/bin/python3 {script} writer-heartbeat\n',
            encoding='utf-8',
        )
        (units / timer).write_text(
            '[Unit]\nDescription=Check in to Hivertise every minute\n'
            '[Timer]\nOnStartupSec=15s\nOnUnitActiveSec=60s\nAccuracySec=5s\n'
            '[Install]\nWantedBy=timers.target\n',
            encoding='utf-8',
        )
        subprocess.run(['systemctl', '--user', 'daemon-reload'], check=True)
        subprocess.run(['systemctl', '--user', 'enable', '--now', timer], check=True)
        print('Writer check-in verified. The background timer is enabled.')
        return 0
    except (KeyboardInterrupt, EOFError):
        return 130
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        print(f'Writer setup stopped: {error}', file=sys.stderr)
        return 1


def writer_heartbeat_main():
    try:
        values = writer_settings()
        USBWriterConnection(values['site'], values['writer'], values['key']).heartbeat()
        print('Writer check-in verified.')
        return 0
    except (OSError, ValueError, KeyError, TypeError) as error:
        print(f'Writer check-in stopped: {error}', file=sys.stderr)
        return 1


if __name__ == '__main__':
    if sys.argv[1:2] == ['usb']:
        raise SystemExit(usb_main(sys.argv[2:]))
    if sys.argv[1:2] == ['screensaver']:
        raise SystemExit(screensaver_main(sys.argv[2:]))
    if sys.argv[1:2] == ['writer-setup']:
        raise SystemExit(writer_setup_main(sys.argv[2:]))
    if sys.argv[1:2] == ['writer-heartbeat']:
        raise SystemExit(writer_heartbeat_main())
    if sys.argv[1:2] == ['writer-desktop']:
        status = usb_main(['--mode', 'label'])
        if status == 1:
            try:
                input('Press Enter to close.')
            except (EOFError, KeyboardInterrupt):
                pass
        raise SystemExit(status)
    main()
