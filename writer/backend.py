"""Writer application model. Hardware operations stay independent of the desktop interface."""
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import threading
import time
import zipfile

VERSION = '1.0.6'
PLAYER = Path(__file__).resolve().parent.parent / 'player'
if not PLAYER.exists():
    PLAYER = Path(__file__).resolve().parent / 'runtime'
sys.path.insert(0, str(PLAYER))
spec = importlib.util.spec_from_file_location('writer_control', PLAYER / 'hwads-control.py')
control = importlib.util.module_from_spec(spec)
spec.loader.exec_module(control)
from hwads_sync import atomic_json


def private_json(path, default):
    try:
        with path.open() as stream:
            info = os.fstat(stream.fileno())
            if info.st_uid != os.getuid() or info.st_mode & 0o077:
                raise ValueError('Saved settings must be private and owned by this account.')
            return json.load(stream)
    except FileNotFoundError:
        return default


def stamp(drive):
    return ':'.join(str(x) for x in drive['identity'])


def enrollment(drive):
    """Serial identity survives formatting/reinsertion; labels never authorize erasure."""
    serial = str(drive.get('serial', '')).strip()
    if not serial:
        return None
    return hashlib.sha256(serial.encode()).hexdigest()


def detect():
    drives = control.usb_partitions()
    raw = json.loads(subprocess.check_output(['lsblk', '-bJpo', 'NAME,TYPE,TRAN,RM,SIZE,FSTYPE,LABEL,MOUNTPOINTS'], text=True))
    for disk in raw['blockdevices']:
        if (disk.get('type') == 'disk' and disk.get('tran') == 'usb' and disk.get('rm')
                and not disk.get('children') and not disk.get('fstype') and not any(disk.get('mountpoints') or [])):
            import stat
            node = Path(disk['name'])
            info = node.stat()
            if stat.S_ISBLK(info.st_mode):
                disk['identity'] = (info.st_rdev, (Path('/sys/class/block') / node.name / 'diskseq').read_text().strip())
                disk['mount'] = None
                disk['blank'] = True
                drives[str(node)] = disk
    # Resolve serial on the whole USB disk, never persist a device path as identity.
    for node, drive in drives.items():
        parent = Path(node).name if drive.get('blank') else subprocess.run(['lsblk', '-nro', 'PKNAME', node], capture_output=True, text=True, check=True).stdout.strip()
        if parent and '\n' not in parent:
            drive['serial'] = subprocess.run(['lsblk', '-dnro', 'SERIAL', '/dev/' + Path(parent).name], capture_output=True, text=True, check=True).stdout.strip()
    return drives


def archive_data(raw):
    if not 0 < len(raw) <= 250 * 1024 * 1024:
        raise ValueError('Choose an export no larger than 250 MB.')
    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
        folders = control.usb_exports(archive)
        data = {tv: {name: archive.read(info) for name, info in files.items()} for tv, files in folders.items()}
    for files in data.values():
        if any(not value.startswith(b'\xff\xd8') or not value.endswith(b'\xff\xd9') for value in files.values()):
            raise ValueError('The export contains an invalid JPEG.')
    return data


def format_drive(node, drive, tv):
    helper = Path('/usr/local/libexec/hivertise-writer-format')
    if not helper.is_file():
        raise ValueError('Writer setup is incomplete. Reinstall the Writer application to enable drive formatting.')
    command = ['pkexec', str(helper), node, stamp(drive), tv]
    if drive.get('blank'):
        command.append('initialize')
    result = subprocess.run(command, capture_output=True, text=True)
    if result.returncode:
        raise ValueError('Drive formatting was not completed. Check the drive and try again.')


def write_drive(node, selected, tv, files, progress, detector=detect, formatter=format_drive):
    """Format, copy, fsync, read back, and unmount, checking insertion identity throughout."""
    def current():
        value = detector().get(node)
        if not value or stamp(value) != stamp(selected):
            raise ValueError('The drive was removed or changed. Reinsert it before trying again.')
        return value

    if sum(map(len, files.values())) + 4 * 1024 * 1024 >= int(selected['size']):
        raise ValueError('This drive is too small for the selected content.')
    progress('Formatting', 5)
    current()
    formatter(node, selected, tv)
    mounted = None
    try:
        current()
        subprocess.run(['udisksctl', 'mount', '-b', node], check=True, capture_output=True)
        mounted = current().get('mount')
        if not mounted:
            raise ValueError('The drive could not be mounted after formatting.')
        root = Path(mounted)
        def check_mount():
            if current().get('mount') != mounted or not root.is_mount() or root.stat().st_dev != selected['identity'][0]:
                raise ValueError('The drive mount changed. Reinsert it before trying again.')
        check_mount()
        if sum(map(len, files.values())) > shutil.disk_usage(root).free:
            raise ValueError('Not enough free space on the drive.')
        for index, (name, data) in enumerate(sorted(files.items())):
            check_mount()
            if not re.fullmatch(r'\d{3}\.jpg', name):
                raise ValueError('Unexpected content filename.')
            progress('Copying ' + name, 10 + int(60 * index / len(files)))
            with (root / name).open('xb') as stream:
                stream.write(data)
                stream.flush()
                os.fsync(stream.fileno())
        for index, (name, data) in enumerate(sorted(files.items())):
            check_mount()
            progress('Verifying ' + name, 75 + int(20 * index / len(files)))
            if hashlib.sha256((root / name).read_bytes()).digest() != hashlib.sha256(data).digest():
                raise ValueError('Verification failed for ' + name + '. Try another drive.')
        check_mount()
    finally:
        # Never unmount a replacement drive that appeared at the same node.
        value = detector().get(node)
        if value and stamp(value) == stamp(selected) and value.get('mount'):
            subprocess.run(['udisksctl', 'unmount', '-b', node], check=True, capture_output=True)
    if current().get('mount'):
        raise ValueError('The drive could not be safely unmounted.')
    progress('Verified', 100)


class Writer:
    def __init__(self, root=None, detector=detect, write=write_drive):
        self.root = Path(root or control.ROOT)
        self.root.mkdir(parents=True, exist_ok=True, mode=0o700)
        self.mutex = threading.RLock()
        self.detector, self.write = detector, write
        self.config = private_json(self.root / 'app.json', {})
        self.credentials = private_json(self.root / 'heartbeat.json', {})
        self.mode = self.config.get('mode', 'confirm')
        if self.mode not in ('manual', 'confirm', 'automatic'):
            self.mode = 'confirm'
        self.paused = self.mode == 'automatic'  # Never resume unattended erasure on launch.
        self.locations = private_json(self.root / 'locations.json', [])
        self.devices = private_json(self.root / 'devices.json', {})
        self.location = self.config.get('location')
        self.content = {}
        self.content_meta = None
        self.connection = None
        self.connected = False
        self.connection_error = ''
        self.drives = {}
        self.handled = set()
        self.busy = False
        self.phase = ''
        self.percent = 0
        self.error = ''
        self.notice = ''
        self.result = None
        self.history = private_json(self.root / 'activity.json', [])[-30:]
        self.enrolled = self.config.get('enrolled', {})
        self.network_busy = False
        self.last_heartbeat = 0
        self.closed = threading.Event()
        self.load_cache()
        if self.credentials:
            try:
                self.connection = control.USBWriterConnection(self.credentials['site'], int(self.credentials['writer']), self.credentials['key'])
            except (ValueError, KeyError, TypeError):
                self.credentials = {}
                self.connection_error = 'Open Settings to repair the saved connection.'

    def save(self):
        self.config.update(mode=self.mode, location=self.location, enrolled=self.enrolled)
        atomic_json(self.root / 'app.json', self.config)

    def load_cache(self):
        try:
            meta = private_json(self.root / 'selected.json', None)
            if meta:
                raw = (self.root / 'selected.zip').read_bytes()
                if hashlib.sha256(raw).hexdigest() != meta['sha256']:
                    raise ValueError('Saved export verification failed. Choose content again.')
                self.content, self.content_meta = archive_data(raw), meta
        except (OSError, ValueError, KeyError, zipfile.BadZipFile) as error:
            self.error = str(error)

    def stage(self, raw, meta):
        content = archive_data(raw)
        with self.mutex:
            self.require_idle()
            # Cache first, then publish the selection. A failed write cannot change active content.
            temp = self.root / 'selected.zip.tmp'
            with temp.open('wb') as stream:
                os.chmod(temp, 0o600)
                stream.write(raw)
                stream.flush()
                os.fsync(stream.fileno())
            temp.replace(self.root / 'selected.zip')
            meta = {**meta, 'sha256': hashlib.sha256(raw).hexdigest()}
            atomic_json(self.root / 'selected.json', meta)
            self.content, self.content_meta = content, meta
            self.error = ''
            self.notice = 'Prepared content selected.'
            self.paused = self.mode == 'automatic'

    def import_export(self, load, location):
        raw = load()
        with self.mutex:
            if self.location != location:
                raise ValueError('The selected property changed. Choose local content again.')
            self.stage(raw, {'label': 'Local export', 'location': location})

    def require_idle(self):
        if self.closed.is_set():
            raise ValueError('The Writer is closing.')
        if self.busy or self.network_busy:
            raise ValueError('Wait for the current operation to finish.')

    def launch_network(self, job):
        with self.mutex:
            self.require_idle()
            self.network_busy = True
            self.notice = 'Connecting…'
        def run():
            try:
                job()
            except Exception as error:
                with self.mutex:
                    self.connection_error = str(error)
                    self.notice = ''
            finally:
                with self.mutex:
                    self.network_busy = False
        threading.Thread(target=run, daemon=True).start()

    def connect(self, supplied=None):
        def job():
            values = supplied or self.credentials
            connection = control.USBWriterConnection(values['site'], int(values['writer']), values['key'])
            locations = connection.json().get('locations', [])
            if not locations or any(type(x.get('id')) is not int or not x.get('name') or not x.get('venue_name') for x in locations):
                raise ValueError('This Writer has no available locations. Check its assignment in Hivertise.')
            connection.heartbeat()
            device_lists = {}
            for location in locations:
                try:
                    rows = connection.json('/' + str(location['id']) + '/devices').get('devices', [])
                    device_lists[str(location['id'])] = [x for x in rows if type(x.get('id')) is int and isinstance(x.get('name'), str)]
                except (ValueError, OSError):
                    pass
            with self.mutex:
                changed = (values['site'], values['writer']) != (self.credentials.get('site'), self.credentials.get('writer'))
                if changed:
                    self.content, self.content_meta = {}, None
                    self.available = None
                    self.paused = True
                    for name in ('selected.json', 'selected.zip'):
                        (self.root / name).unlink(missing_ok=True)
                atomic_json(self.root / 'heartbeat.json', values)
                self.credentials = values
                self.connection = connection
                self.locations = locations
                atomic_json(self.root / 'locations.json', locations)
                self.devices = device_lists
                atomic_json(self.root / 'devices.json', self.devices)
                self.connected = True
                self.last_heartbeat = time.monotonic()
                self.connection_error = ''
                if not any(x['id'] == self.location for x in locations):
                    self.location = locations[0]['id']
                    self.content, self.content_meta = {}, None
                    self.save()
                self.notice = 'Connected. Refresh exports to check prepared content.'
        self.launch_network(job)

    def refresh(self):
        def job():
            if not self.connection or not self.location:
                raise ValueError('Connect this Writer and choose a location first.')
            devices = self.connection.json('/' + str(self.location) + '/devices').get('devices', [])
            with self.mutex:
                self.devices[str(self.location)] = devices
                atomic_json(self.root / 'devices.json', self.devices)
            batch = self.connection.metadata(self.location)
            if self.content_meta and batch['id'] == self.content_meta.get('batch'):
                with self.mutex:
                    self.available = None
                    self.notice = 'The selected export is current.'
                    self.connection_error = ''
                return
            # Checking never silently activates a newer export.
            with self.mutex:
                self.available = batch
                self.notice = 'A prepared export is available. Select Use this export to download it.'
                self.connection_error = ''
        self.launch_network(job)

    def download(self):
        batch = getattr(self, 'available', None)
        if not batch:
            raise ValueError('Refresh exports first.')
        def job():
            import tempfile
            devices = self.connection.json(f'/{self.location}/devices').get('devices', [])
            mapping = {str(device['id']): device['folder'] for device in devices if device.get('folder')}
            with tempfile.TemporaryDirectory(dir=self.root) as name:
                path = Path(name) / 'export.zip'
                self.connection.download(self.location, batch, path)
                raw = path.read_bytes()
            # stage is guarded by the same network task, other mutations remain blocked.
            with self.mutex:
                self.network_busy = False
                try:
                    self.stage(raw, {'batch': batch['id'], 'label': batch.get('created_at', 'Prepared export'),
                                     'location': self.location, 'site': self.credentials['site'], 'writer': self.credentials['writer'], 'devices': mapping})
                finally:
                    self.network_busy = True
                self.available = None
        self.launch_network(job)

    def poll(self):
        try:
            drives = self.detector()
            with self.mutex:
                self.drives = drives
                if drives:
                    # The existing screensaver watches this marker, including while
                    # its window is active. A drive insertion wakes it immediately.
                    (control.ROOT / 'idle').unlink(missing_ok=True)
                present = {stamp(x) for x in drives.values()}
                self.handled.intersection_update(present)
                if self.result and self.result['identity'] not in present:
                    self.result = None
                    self.error = ''
                if self.mode == 'automatic' and not self.paused and not self.busy and not self.network_busy and len(drives) == 1:
                    node, drive = next(iter(drives.items()))
                    token = enrollment(drive)
                    if stamp(drive) not in self.handled and token and self.enrolled.get(token) == drive.get('label') and drive.get('label') in self.content:
                        self.start(node, drive['label'], stamp(drive), automatic=True)
        except Exception as error:
            with self.mutex:
                self.error = 'Drive detection: ' + str(error)

    def start(self, node, tv, identity, automatic=False):
        with self.mutex:
            self.require_idle()
            drives = self.detector()
            if len(drives) != 1 or node not in drives or stamp(drives[node]) != identity:
                raise ValueError('The detected drive changed. Check the drive and try again.')
            drive = drives[node]
            if drive.get('blank'):
                raise ValueError('Use Format new drive to assign this drive first.')
            assignment = self.config.get('drive_assignments', {}).get(enrollment(drive), {})
            mapped = (self.content_meta or {}).get('devices', {})
            if assignment and mapped and str(assignment['device']) not in [str(k) for k, v in mapped.items() if v == tv]:
                raise ValueError('This export assigns the TV slot to another device. Select the correct export before writing.')
            if tv not in self.content:
                raise ValueError('No prepared content is selected for this TV.')
            if identity in self.handled and automatic:
                return
            if automatic and (not enrollment(drive) or self.enrolled.get(enrollment(drive)) != tv or drive.get('label') != tv):
                raise ValueError('This drive is not authorized for automatic writing.')
            self.handled.add(identity)
            self.busy = True
            self.error = ''
            self.result = None
            self.phase, self.percent = 'Starting', 0
            files, meta = dict(self.content[tv]), dict(self.content_meta)
        def progress(phase, percent):
            with self.mutex:
                self.phase, self.percent = phase, percent
        def run():
            try:
                # Existing screensaver observes this shared inhibit lock.
                with control.inhibit():
                    self.write(node, drive, tv, files, progress)
                success, message = True, 'Verified · Safe to remove'
            except Exception as error:
                success, message = False, 'Write failed. ' + str(error)
            with self.mutex:
                self.busy = False
                self.result = {'identity': identity, 'tv': tv, 'success': success, 'message': message}
                self.error = '' if success else message
                row = {'tv': tv, 'success': success, 'message': message, 'time': time.strftime('%H:%M'),
                       'at': time.time(), 'export': meta.get('sha256'), 'batch': meta.get('batch')}
                self.history = ([row] + self.history)[:30]
                atomic_json(self.root / 'activity.json', self.history)
        threading.Thread(target=run, daemon=True).start()

    def start_format(self, data):
        self.require_idle()
        drives = self.detector()
        node = str(data.get('node', ''))
        if len(drives) != 1 or node not in drives or stamp(drives[node]) != data.get('identity'):
            raise ValueError('The detected drive changed. Insert it again.')
        selected = drives[node]
        device = next((x for x in self.devices.get(str(self.location), []) if x['id'] == data.get('device')), None)
        if not device:
            raise ValueError('Choose an available device at this location.')
        tv = str(data.get('tv', ''))
        if not re.fullmatch(r'TV-0[1-9]', tv):
            raise ValueError('Choose a TV drive label.')
        if device.get('folder') and device['folder'] != tv:
            raise ValueError('Use the TV label assigned to this device in the prepared export.')
        if any(x.get('folder') == tv and x['id'] != device['id'] for x in self.devices.get(str(self.location), [])):
            raise ValueError('This TV label belongs to another device. Choose an unused label.')
        self.busy = True
        self.paused = True
        self.handled.add(stamp(selected))
        self.phase, self.percent = 'Formatting new drive', 5
        self.error, self.result = '', None
        def run():
            try:
                with control.inhibit():
                    format_drive(node, selected, tv)
                    values = self.detector()
                    if selected.get('blank'):
                        candidates = [x for x in values.values() if x.get('label') == tv and
                                      x['identity'][1] == selected['identity'][1] and not x.get('blank')]
                        if len(candidates) != 1:
                            raise ValueError('The formatted drive was not recognized. Reinsert it and check the label.')
                        fresh = candidates[0]
                    else:
                        fresh = values.get(node)
                        if not fresh or stamp(fresh) != stamp(selected):
                            raise ValueError('The drive changed while formatting.')
                    if fresh.get('mount') or fresh.get('label') != tv:
                        raise ValueError('The formatted drive could not be confirmed. Reinsert it and check the label.')
                with self.mutex:
                    token = enrollment(selected)
                    if token:
                        self.config.setdefault('drive_assignments', {})[token] = {'device': device['id'], 'tv': tv}
                        self.enrolled.pop(token, None)
                    self.save()
                    self.handled.add(stamp(fresh))
                    self.result = {'identity': stamp(fresh), 'tv': tv, 'success': True, 'formatted': True,
                                   'message': 'Formatted for ' + device['name'] + '. No ad files loaded. Safe to remove.'}
                    self.history = ([{'tv': tv, 'success': True, 'message': self.result['message'], 'time': time.strftime('%H:%M'),
                                     'at': time.time(), 'operation': 'format', 'device': device['id']}] + self.history)[:30]
                    atomic_json(self.root / 'activity.json', self.history)
            except Exception as error:
                with self.mutex:
                    self.error = 'Formatting failed. ' + str(error)
                    self.result = {'identity': stamp(selected), 'tv': tv, 'success': False, 'message': self.error}
            finally:
                with self.mutex:
                    self.busy = False
        threading.Thread(target=run, daemon=True).start()

    def action(self, name, data):
        if name == 'close':
            with self.mutex:
                self.paused = True
                self.notice = 'Finishing the current drive before closing.' if self.busy else 'Closing Writer…'
                self.closed.set()
            return
        if name == 'connect':
            values = {'site': str(data.get('site', '')).strip(), 'writer': int(data.get('writer', 0)), 'key': str(data.get('key', '')).strip()}
            if not values['key'] and (values['site'], values['writer']) == (self.credentials.get('site'), self.credentials.get('writer')):
                values['key'] = self.credentials.get('key', '')
            self.connect(values)
            return
        if name == 'refresh':
            self.refresh(); return
        if name == 'download':
            self.download(); return
        with self.mutex:
            self.require_idle()
            if name == 'mode':
                if data.get('mode') not in ('manual', 'confirm', 'automatic'):
                    raise ValueError('Choose an operating mode.')
                self.mode = data['mode']
                self.paused = self.mode == 'automatic'
                self.save()
            elif name == 'pause':
                self.paused = bool(data.get('paused', True))
            elif name == 'location':
                location = int(data.get('location', 0))
                if not any(x['id'] == location for x in self.locations):
                    raise ValueError('Choose an available location.')
                self.location = location
                self.content, self.content_meta = {}, None
                self.available = None
                self.paused = True
                for name in ('selected.json', 'selected.zip'):
                    (self.root / name).unlink(missing_ok=True)
                self.save()
            elif name == 'enroll':
                drive = self.drives.get(data.get('node'))
                if not drive or stamp(drive) != data.get('identity') or drive.get('label') not in self.content:
                    raise ValueError('Insert a named TV drive with matching prepared content first.')
                token = enrollment(drive)
                if not token:
                    raise ValueError('This drive has no stable serial number. Use Detect and confirm for this drive.')
                self.enrolled[token] = drive['label']
                self.save()
                self.notice = drive['label'] + ' is authorized for automatic writing.'
            elif name == 'revoke':
                self.enrolled = {}
                self.paused = True
                self.save()
                self.notice = 'Automatic drive authorizations cleared.'
            elif name == 'format':
                if data.get('confirmed') is not True:
                    raise ValueError('Confirm erasure before formatting.')
                self.start_format(data)
            elif name == 'write':
                if data.get('confirmed') is not True:
                    raise ValueError('Confirm drive erasure before writing.')
                self.start(str(data.get('node')), str(data.get('tv')), str(data.get('identity')))
            else:
                raise ValueError('Unknown action.')

    def state(self):
        with self.mutex:
            drives = [{'node': node, 'label': value.get('label') or 'Unnamed drive', 'bytes': value['size'],
                       'identity': stamp(value), 'enrolled': bool(enrollment(value) and self.enrolled.get(enrollment(value)) == value.get('label')),
                       'can_enroll': bool(enrollment(value)), 'blank': bool(value.get('blank'))} for node, value in self.drives.items()]
            location = next((x for x in self.locations if x['id'] == self.location), None)
            return {'version': VERSION, 'mode': self.mode, 'paused': self.paused, 'drives': drives,
                    'busy': self.busy, 'network_busy': self.network_busy, 'phase': self.phase, 'percent': self.percent,
                    'error': self.error, 'notice': self.notice, 'result': self.result, 'history': self.history[:8],
                    'connected': self.connected, 'connection_error': self.connection_error, 'locations': self.locations,
                    'devices': self.devices.get(str(self.location), []), 'location': self.location, 'location_label': (' / '.join((location['venue_name'], location['name'])) if location else 'Choose a location'),
                    'content': self.content_meta, 'folders': {tv: len(files) for tv, files in self.content.items()},
                    'available': getattr(self, 'available', None), 'site': self.credentials.get('site', ''), 'writer': self.credentials.get('writer', ''),
                    'setup': not bool(self.credentials)}

    def loop(self):
        while not self.closed.wait(1):
            self.poll()
            if self.connection and time.monotonic() - self.last_heartbeat >= 60:
                self.last_heartbeat = time.monotonic()
                try:
                    self.connection.heartbeat()
                    with self.mutex:
                        self.connected = True
                except Exception:
                    with self.mutex:
                        self.connected = False
