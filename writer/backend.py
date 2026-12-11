"""Writer application model. Hardware operations stay outside the interface server."""
from contextlib import contextmanager
from datetime import datetime, timezone
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import threading
import time
import zipfile

VERSION = '1.0.19'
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
        manifests=[info for info in archive.infolist() if info.filename=='adpoc-export.json']
        if len(manifests)>1:
            raise ValueError('The export contains duplicate metadata.')
        if manifests:
            info=manifests[0]
            if info.flag_bits&1 or info.compress_type!=zipfile.ZIP_STORED or not 0<info.file_size<=65536:
                raise ValueError('The export manifest is invalid.')
            clean=io.BytesIO()
            with zipfile.ZipFile(clean,'w',zipfile.ZIP_STORED) as stripped:
                for entry in archive.infolist():
                    if entry.filename!='adpoc-export.json':
                        stripped.writestr(entry.filename,archive.read(entry))
            raw=clean.getvalue()
    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
        folders = control.usb_exports(archive)
        data = {tv: {name: archive.read(info) for name, info in files.items()} for tv, files in folders.items()}
    for files in data.values():
        if any(not value.startswith(b'\xff\xd8') or not value.endswith(b'\xff\xd9') for value in files.values()):
            raise ValueError('The export contains an invalid JPEG.')
    return data


def export_manifest(raw):
    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
        try:
            info=archive.getinfo('adpoc-export.json')
        except KeyError:
            return None
        if info.file_size>65536 or info.compress_type!=zipfile.ZIP_STORED:
            raise ValueError('The export manifest is invalid.')
        try:
            manifest=json.loads(archive.read(info))
        except (ValueError, UnicodeError):
            raise ValueError('The export manifest is unreadable.')
    if not isinstance(manifest,dict) or manifest.get('schema')!=1:
        raise ValueError('The export manifest is invalid.')
    return manifest


def verify_export_manifest(raw, row):
    expected=row.get('export_fingerprint') or row.get('export_version')
    if not expected:
        return
    manifest=export_manifest(raw)
    # Retained pre-manifest exports remain downloadable and readable.
    if manifest is None and not row.get('published_playlist_fingerprint'):
        return
    playlist_ids=list(dict.fromkeys(x.get('playlist_id') for x in row.get('published_playlists',[]) if x.get('playlist_id')))
    version_ids=list(dict.fromkeys(x.get('published_version_id') for x in row.get('published_playlists',[]) if x.get('published_version_id')))
    if (manifest is None or manifest.get('export_id')!=row.get('id') or
            manifest.get('device_id')!=int(row.get('device_id',0)) or
            manifest.get('created_at')!=row.get('created_at') or
            manifest.get('content_version')!=row.get('content_version') or
            manifest.get('export_fingerprint')!=expected or
            manifest.get('published_playlist_fingerprint')!=row.get('published_playlist_fingerprint') or
            manifest.get('published_playlists')!=row.get('published_playlists') or
            manifest.get('playlist_ids')!=playlist_ids or manifest.get('published_version_ids')!=version_ids or
            manifest.get('placement_ids')!=row.get('placement_ids') or
            manifest.get('filters')!=row.get('filters')):
        raise ValueError('The export manifest does not match the selected published playlist.')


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


DRIVE_RECEIPT = 'adpoc-export.json'
MEDIA_SUFFIXES = {'.jpg', '.jpeg', '.png', '.gif', '.bmp', '.webp', '.tif', '.tiff',
                  '.mp4', '.mov', '.mkv', '.webm', '.avi', '.mpg', '.mpeg', '.m4v'}


def export_fingerprint(files):
    digest = hashlib.sha256()
    for name, (size, checksum) in sorted(files.items()):
        digest.update(f'{name}:{size}:{checksum}\n'.encode('ascii'))
    return digest.hexdigest()


def fat_time_offset():
    """Tell the VFAT mount how this station's local clock differs from UTC."""
    offset = datetime.now().astimezone().utcoffset()
    return int(offset.total_seconds() / 60) if offset else 0


@contextmanager
def read_drive_file(directory, name, device):
    fd = os.open(name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=directory)
    with os.fdopen(fd, 'rb') as stream:
        info = os.fstat(stream.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_dev != device:
            raise ValueError('The drive contains an unexpected file. Check it before preparing it.')
        yield stream, info.st_size


def saved_drive_receipt(directory, device):
    try:
        with read_drive_file(directory, DRIVE_RECEIPT, device) as (stream, size):
            if size > 4096:
                return {}
            receipt = json.loads(stream.read(4097))
    except (FileNotFoundError, UnicodeError, ValueError):
        return {}
    if not isinstance(receipt, dict) or receipt.get('schema') != 1:
        return {}
    if not re.fullmatch(r'TV-(?:0[1-9]|[1-9][0-9])', str(receipt.get('tv', ''))):
        return {}
    if not re.fullmatch(r'[0-9a-f]{64}', str(receipt.get('fingerprint', ''))):
        return {}
    return receipt


def matches_export(directory, device, expected):
    names = {name for name in os.listdir(directory) if not name.startswith('.') and
             Path(name).suffix.lower() in MEDIA_SUFFIXES}
    if names != expected.keys():
        return False
    for name, (size, checksum) in sorted(expected.items()):
        with read_drive_file(directory, name, device) as (stream, actual_size):
            if actual_size != size:
                return False
            digest = hashlib.sha256()
            for chunk in iter(lambda: stream.read(1024 * 1024), b''):
                digest.update(chunk)
            if digest.hexdigest() != checksum:
                return False
    return True


@contextmanager
def open_drive_directory(root, device):
    directory = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        if os.fstat(directory).st_dev != device:
            raise ValueError('The drive mount changed. Reinsert it before trying again.')
        yield directory
    finally:
        os.close(directory)


def write_drive_receipt(directory, source, tv, fingerprint, timestamp_field, files=None):
    receipt = {'schema': 1, **source, 'tv': tv, 'fingerprint': fingerprint,
               timestamp_field: datetime.now(timezone.utc).isoformat()}
    if files is not None:
        receipt.update(file_count=len(files), files=sorted(files))
    fd = os.open(DRIVE_RECEIPT, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644, dir_fd=directory)
    with os.fdopen(fd, 'w', encoding='utf-8') as stream:
        json.dump(receipt, stream, ensure_ascii=True, separators=(',', ':'))
        stream.write('\n')
        stream.flush()
        os.fsync(stream.fileno())
    return receipt


def write_drive(node, selected, tv, files, progress, detector=detect, formatter=format_drive,
                *, source=None, automatic=False):
    """Inspect before erasing, then write, verify and unmount if content changed."""
    device = selected['identity'][0]
    source = source or {}

    def current():
        value = detector().get(node)
        if not value or stamp(value) != stamp(selected):
            raise ValueError('The drive was removed or changed. Reinsert it before trying again.')
        return value

    def check_mount(root):
        if current().get('mount') != str(root) or not root.is_mount() or root.stat().st_dev != device:
            raise ValueError('The drive mount changed. Reinsert it before trying again.')

    @contextmanager
    def mounted_drive(read_only=False):
        if current().get('mount'):
            subprocess.run(['udisksctl', 'unmount', '-b', node], check=True, capture_output=True)
            if current().get('mount'):
                raise ValueError('The drive could not be safely unmounted.')
        mount_args = ['udisksctl', 'mount', '-b', node]
        mount_options = []
        if current().get('fstype') == 'vfat':
            mount_options.append('time_offset=' + str(fat_time_offset()))
        if read_only:
            mount_options.insert(0, 'ro')
        if mount_options:
            mount_args.extend(['--options', ','.join(mount_options)])
        subprocess.run(mount_args, check=True, capture_output=True)
        try:
            mounted = current().get('mount')
            if not mounted:
                raise ValueError('The drive could not be mounted.')
            root = Path(mounted)
            check_mount(root)
            yield root
            check_mount(root)
        finally:
            value = detector().get(node)
            if value and stamp(value) == stamp(selected) and value.get('mount'):
                subprocess.run(['udisksctl', 'unmount', '-b', node], check=True, capture_output=True)
        if current().get('mount'):
            raise ValueError('The drive could not be safely unmounted.')

    if not files or any(not re.fullmatch(r'\d{3}\.jpg', name) for name in files):
        raise ValueError('Unexpected or empty TV export.')
    expected = {name: (len(data), hashlib.sha256(data).hexdigest()) for name, data in files.items()}
    size = sum(size for size, _ in expected.values())
    fingerprint = export_fingerprint(expected)

    if current().get('fstype'):
        progress('Checking existing files', 2)
        with mounted_drive(read_only=True) as root, open_drive_directory(root, device) as directory:
            missing_receipt = DRIVE_RECEIPT not in os.listdir(directory)
            receipt = saved_drive_receipt(directory, device)
            if automatic and receipt and (
                receipt['tv'] != tv or any(receipt.get(key) and source.get(key) and receipt[key] != source[key]
                                            for key in ('location', 'device'))
            ):
                raise ValueError('The drive receipt belongs to a different TV or property. Review it in Manual mode.')
            unchanged = current().get('label') == tv and matches_export(directory, device, expected)
        if unchanged:
            if missing_receipt:
                progress('Saving receipt for existing files', 95)
                with mounted_drive() as root, open_drive_directory(root, device) as directory:
                    if not matches_export(directory, device, expected):
                        raise ValueError('The drive changed while checking it. Reinsert it before trying again.')
                    check_mount(root)
                    receipt = write_drive_receipt(directory, source, tv, fingerprint, 'verified_at')
            progress('Already up to date', 100)
            return {'unchanged': True, 'receipt': receipt if receipt.get('fingerprint') == fingerprint and receipt.get('tv') == tv else {}}

    if size + 4 * 1024 * 1024 >= int(selected['size']):
        raise ValueError('This drive is too small for the selected content.')
    progress('Formatting', 5)
    current()
    formatter(node, selected, tv)
    copied = 0
    current_file = ''
    try:
        with mounted_drive() as root:
            if size > shutil.disk_usage(root).free:
                raise ValueError('Not enough free space on the drive.')
            for index, (name, data) in enumerate(sorted(files.items())):
                current_file = name
                check_mount(root)
                progress('Copying ' + name, 10 + int(60 * index / len(files)))
                with (root / name).open('xb') as stream:
                    stream.write(data)
                    stream.flush()
                    os.fsync(stream.fileno())
                copied += 1
            for index, name in enumerate(sorted(expected)):
                current_file = name
                check_mount(root)
                progress('Verifying ' + name, 75 + int(20 * index / len(files)))
                if hashlib.sha256((root / name).read_bytes()).hexdigest() != expected[name][1]:
                    raise ValueError('Verification failed for ' + name + '. Try another drive.')
            check_mount(root)
            with open_drive_directory(root, device) as directory:
                receipt = write_drive_receipt(directory, source, tv, fingerprint, 'written_at', expected)
    except Exception as error:
        where = (' while copying ' + current_file) if current_file and copied < len(files) else ''
        raise ValueError(f'Write stopped after copying {copied} of {len(files)} files{where}. Check the drive before retrying. {error}') from error
    progress('Verified', 100)
    return {'unchanged': False, 'receipt': receipt}


def drive_receipt_source(meta, tv):
    source = {'location': meta.get('location'), 'label': str(meta.get('label') or 'Local export')[:160]}
    for device, folder in meta.get('devices', {}).items():
        if folder == tv:
            source['device'] = int(device)
            version = meta.get('versions', {}).get(str(device), {})
            source.update({key: version[key] for key in ('export', 'content_version', 'created_at',
                'export_fingerprint','published_playlist_fingerprint', 'published_playlists', 'placement_ids', 'filters') if key in version})
            if version.get('export'):
                source['installed_export_id']=version['export']
            break
    return source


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
        try:
            self.selected_device = int(self.config.get('selected_device', 0))
        except (TypeError, ValueError):
            self.selected_device = 0
        saved_exports = self.config.get('selected_exports', {})
        self.selected_exports = ({str(int(key)): str(value) for key, value in saved_exports.items()
                                  if str(key).isdigit() and isinstance(value, str)}
                                 if isinstance(saved_exports, dict) else {})
        self.selected_local = str(self.config.get('selected_local', ''))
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
        self.receipts = private_json(self.root / 'delivery-receipts.json', [])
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

    def is_enrolled(self, drive):
        token=enrollment(drive)
        if not token or self.enrolled.get(token)!=drive.get('label'):return False
        mapping=(self.content_meta or {}).get('devices',{})
        assigned=self.config.get('drive_assignments',{}).get(token,{})
        return not mapping or str(assigned.get('device')) in [str(k) for k,v in mapping.items() if v==drive.get('label')]

    def save(self):
        self.config.update(mode=self.mode, location=self.location, enrolled=self.enrolled,
                           selected_device=self.selected_device, selected_exports=self.selected_exports,
                           selected_local=self.selected_local)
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

    def import_export(self, load, location, label='Local export'):
        raw = load()
        with self.mutex:
            if self.location != location:
                raise ValueError('The selected property changed. Choose local content again.')
            self.stage(raw, {'label':label,'location':location})

    def require_idle(self):
        if self.closed.is_set():
            raise ValueError('The Writer is closing.')
        if self.busy or self.network_busy:
            raise ValueError('Wait for the current operation to finish.')

    def launch_network(self, job, *, pause_writes=False):
        with self.mutex:
            self.require_idle()
            self.network_busy = True
            if pause_writes:
                self.paused = True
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
                    self.catalogs = []
                    self.selected_device = 0
                    self.selected_exports = {}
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
                    self.selected_device = 0
                    self.content, self.content_meta = {}, None
                    self.catalogs = []
                self.save()
                self.notice = 'Connected. Check for updates to download the latest playlists.'
        self.launch_network(job)

    def delivery(self, data):
        """Only devices returned by this Writer's authorized location can be requested."""
        device = int(data.get('device', 0))
        if device not in [x['id'] for x in self.devices.get(str(self.location), [])]:
            raise ValueError('Choose an authorized device at this location.')
        with self.connection.request('/locations/' + str(self.location) + '/delivery', data=data) as response:
            if data.get('operation') == 'download':
                raw = response.read(250 * 1024 * 1024 + 1)
                if len(raw) > 250 * 1024 * 1024:
                    raise ValueError('Export exceeds 250 MB.')
                return raw
            result = json.loads(response.read(2 * 1024 * 1024 + 1))
        if data.get('operation') == 'plan':
            self.delivery_assets = {}
            def collect(value):
                if isinstance(value,dict):
                    for key,item in value.items():
                        if key=='url' and isinstance(item,str):self.delivery_assets[hashlib.sha256(item.encode()).hexdigest()]=item
                        else:collect(item)
                elif isinstance(value,list):
                    for item in value:collect(item)
            collect(result['plan']['slides'])
        return result

    def delivery_asset(self, url):
        from urllib.parse import urlsplit
        from urllib.request import Request
        digest=hashlib.sha256(url.encode()).hexdigest()
        if getattr(self, 'delivery_assets', {}).get(digest)!=url:
            raise ValueError('Generate a device plan before loading its artwork.')
        parsed, site = urlsplit(url), urlsplit(self.credentials['site'])
        # Fetch only plan-issued assets on the configured HTTPS origin; redirects are disabled.
        if parsed.scheme != 'https' or (parsed.hostname, parsed.port) != (site.hostname, site.port) or parsed.username or parsed.password:
            raise ValueError('Artwork must be hosted on the configured Hivertise site for Writer generation.')
        with self.connection.opener.open(Request(url), timeout=45) as response:
            raw = response.read(20 * 1024 * 1024 + 1)
            kind = response.headers.get_content_type()
        if len(raw) > 20 * 1024 * 1024 or kind not in ('image/jpeg', 'image/png', 'image/webp', 'font/woff2', 'font/woff', 'application/font-woff'):
            raise ValueError('Unsupported or oversized artwork asset.')
        return raw

    def generate_exports(self, catalogs):
        import base64
        from native_render import render

        for catalog in catalogs:
            identifier, name = catalog['device'], catalog['title']
            if catalog.get('error'):
                raise ValueError(f"{name}: {catalog['error']}")
            data = self.delivery({'device': identifier, 'operation': 'plan'})
            plan = data['plan']
            prepared = getattr(self, '_generated', None)
            if prepared and prepared[0] == plan['export_id']:
                raw = prepared[1]
            else:
                output, cache = io.BytesIO(), {}
                manifest={'schema':1,'export_id':plan['export_id'],'device_id':plan['device_id'],
                          'created_at':plan['created_at'],'content_version':plan['content_version'],
                          'export_fingerprint':plan['export_fingerprint'],
                          'published_playlist_fingerprint':plan['published_playlist_fingerprint'],
                          'published_playlists':plan['published_playlists'],
                          'playlist_ids':list(dict.fromkeys(x['playlist_id'] for x in plan['published_playlists'])),
                          'published_version_ids':list(dict.fromkeys(x['published_version_id'] for x in plan['published_playlists'])),
                          'placement_ids':plan['placement_ids'],'filters':plan['filters']}
                with zipfile.ZipFile(output, 'w', zipfile.ZIP_STORED) as archive:
                    for index, item in enumerate(plan['slides']):
                        self.notice = f"Preparing {name} · {index + 1} / {len(plan['slides'])}"
                        key = json.dumps(item, sort_keys=True)
                        if key not in cache:
                            cache[key] = render(item, self.delivery_asset)
                        archive.writestr(plan['folder'] + f'/{index + 1:03}.jpg', cache[key])
                        if output.tell() > 250 * 1024 * 1024:
                            raise ValueError('Device export exceeds 250 MB.')
                    archive.writestr('adpoc-export.json',json.dumps(manifest,ensure_ascii=True,separators=(',',':')))
                raw = output.getvalue()
                self._generated = (plan['export_id'], raw)
            for offset in range(0, len(raw), data['chunk_bytes']):
                self.notice = f"Saving {name} to Hivertise · {offset * 100 // len(raw)}%"
                chunk = raw[offset:offset + data['chunk_bytes']]
                self.delivery({'device': identifier, 'operation': 'chunk', 'ticket': data['ticket'],
                               'offset': offset, 'data': base64.b64encode(chunk).decode()})
            self.notice = 'Verifying the saved playlist…'
            self.delivery({'device': identifier, 'operation': 'finish', 'ticket': data['ticket'],
                           'bytes': len(raw), 'sha256': hashlib.sha256(raw).hexdigest()})

    def refresh(self):
        self.launch_network(self.check_catalogs)

    def check_catalogs(self, device_id=0):
        if not self.connection or not self.location:
            raise ValueError('Connect this Writer and choose a location first.')
        self.notice = 'Checking for published playlists…'
        path = f'/{self.location}/devices'
        devices = self.connection.json(path).get('devices', [])
        catalogs = []
        for device in devices:
            if device_id and device['id'] != device_id:
                continue
            with self.connection.request(f'/locations/{self.location}/delivery',
                                         data={'device': device['id'], 'operation': 'catalog'}) as response:
                catalogs.append(json.loads(response.read(2 * 1024 * 1024 + 1)))
        with self.mutex:
            self.devices[str(self.location)] = devices
            atomic_json(self.root / 'devices.json', self.devices)
            if device_id:
                authorized = {device['id'] for device in devices}
                current = [entry for entry in getattr(self, 'catalogs', [])
                           if entry['device'] != device_id and entry['device'] in authorized]
                self.catalogs = current + catalogs
            else:
                self.catalogs = catalogs
            available = {int(row['id']) for row in devices}
            if self.selected_device and self.selected_device not in available:
                self.selected_device = 0
                self.save()
            if self.selected_device:
                catalog = next((row for row in self.catalogs
                                if int(row.get('device', 0)) == self.selected_device), None)
                selected = self.selected_exports.get(str(self.selected_device), 'latest')
                if selected != 'latest' and (not catalog or selected not in
                                              [row.get('id') for row in catalog.get('history', [])]):
                    self.selected_exports[str(self.selected_device)] = 'latest'
                    self.save()
            self.connection_error = ''
            self.notice = ''
        return catalogs

    def download(self, device=0, export=''):
        if export and not device:
            raise ValueError('Choose a TV before choosing a saved version.')
        if export and self.mode == 'automatic':
            raise ValueError('Choose Detect and confirm or Manual to download a saved version.')

        def job():
            selected = self.check_catalogs(device)
            if not selected:
                raise ValueError('Choose an authorized TV at this property.')
            unavailable = []
            if not export:
                unavailable = [entry['title'] for entry in selected if entry.get('error')]
                if unavailable and (device or len(unavailable) == len(selected)):
                    raise ValueError(selected[0]['error'])
                selected = [entry for entry in selected if not entry.get('error')]
                changed = [entry for entry in selected if entry['needs_generation']]
                if changed:
                    self.generate_exports(changed)
                    updated = {entry['device']: entry for entry in self.check_catalogs(device)}
                    selected = [updated.get(entry['device']) for entry in selected]
                    if any(not entry or entry['needs_generation'] for entry in selected):
                        raise ValueError('The published playlists changed while preparing them. Check for updates again.')

            rows = {}
            for entry in selected:
                row = next((item for item in entry['history'] if not export or item['id'] == export), None)
                if not row:
                    raise ValueError('The selected playlist is unavailable. Check the saved versions for this TV.')
                rows[str(entry['device'])] = row

            meta = self.content_meta or {}
            same_location = (meta.get('site'), meta.get('writer'), meta.get('location')) == (
                self.credentials['site'], self.credentials['writer'], self.location
            )
            authorized = {str(item['id']) for item in self.devices.get(str(self.location), [])}
            mappings = {key: folder for key, folder in meta.get('devices', {}).items()
                        if same_location and key in authorized and folder in self.content}
            versions = {key: value for key, value in meta.get('versions', {}).items() if key in mappings}
            content = {folder: self.content[folder] for folder in mappings.values()}

            pending = {}
            for identifier, row in rows.items():
                folder = row['folder']
                cached = versions.get(identifier, {})
                if cached.get('export') != row['id'] or cached.get('sha256') != row['sha256'] or mappings.get(identifier) != folder:
                    pending[identifier] = row
                mappings[identifier] = folder
            if len(set(mappings.values())) != len(mappings):
                raise ValueError('These TVs have conflicting drive labels. Assign unique labels in Hivertise.')

            for index, (identifier, row) in enumerate(pending.items(), 1):
                self.notice = f"Downloading {row['folder']} · {index} / {len(pending)}"
                if not 0 < row['bytes'] <= 250 * 1024 * 1024:
                    raise ValueError('The saved playlist has an invalid download size.')
                with self.connection.request(f'/locations/{self.location}/delivery',
                                             data={'device': int(identifier), 'operation': 'download', 'export': row['id']}) as response:
                    raw = response.read(row['bytes'] + 1)
                if len(raw) != row['bytes'] or hashlib.sha256(raw).hexdigest() != row['sha256']:
                    raise ValueError('Downloaded playlist failed checksum verification.')
                verify_export_manifest(raw, row)
                extracted = archive_data(raw)
                if set(extracted) != {row['folder']}:
                    raise ValueError('The downloaded playlist belongs to another TV.')
                files = extracted[row['folder']]
                if row.get('file_count') is not None and len(files) != int(row['file_count']):
                    raise ValueError('The saved playlist is missing one or more required files.')
                content[row['folder']] = files
                versions[identifier] = {'export': row['id'], 'device_id': int(identifier), 'sha256': row['sha256'],
                                        'content_version': row['content_version'], 'created_at': row.get('created_at'),
                                        'published_playlist_fingerprint': row.get('published_playlist_fingerprint', ''),
                                        'published_playlists': row.get('published_playlists', []),
                                        'placement_ids': row.get('placement_ids', []), 'filters': row.get('filters', {}),
                                        'export_version': row.get('export_version'), 'export_fingerprint': row.get('export_fingerprint')}

            with self.mutex:
                if pending:
                    output = io.BytesIO()
                    with zipfile.ZipFile(output, 'w', zipfile.ZIP_STORED) as combined:
                        for folder in mappings.values():
                            for name, raw in content[folder].items():
                                combined.writestr(f'{folder}/{name}', raw)
                                if output.tell() > 250 * 1024 * 1024:
                                    raise ValueError('The prepared playlists exceed the Writer’s 250 MB cache limit.')
                    self.network_busy = False
                    try:
                        self.stage(output.getvalue(), {'label': 'Downloaded playlists', 'location': self.location,
                                                       'site': self.credentials['site'], 'writer': self.credentials['writer'],
                                                       'devices': mappings, 'versions': versions})
                    finally:
                        self.network_busy = True
                    self.selected_local = ''
                for identifier in rows:
                    self.selected_exports[identifier] = export or 'latest'
                self.save()
                if pending:
                    count = len(pending)
                    self.notice = f'Downloaded playlists for {count} ' + ('TV.' if count == 1 else 'TVs.')
                else:
                    self.notice = ('This playlist is already on this Writer.' if device else
                                   'The latest playlists are already on this Writer.')
                if unavailable:
                    self.notice += ' No published export available for ' + ', '.join(unavailable) + '.'
            for identifier, row in pending.items():
                self.queue_receipt(int(identifier), row, 'downloaded')

        self.launch_network(job, pause_writes=True)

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
            if automatic and (not self.is_enrolled(drive) or drive.get('label') != tv):
                raise ValueError('This drive is not authorized for automatic writing.')
            if automatic:
                device_ids=[key for key, folder in mapped.items() if folder==tv]
                for device_id in device_ids:
                    prepared=(self.content_meta or {}).get('versions',{}).get(str(device_id),{})
                    catalog=next((row for row in getattr(self,'catalogs',[]) if int(row.get('device',0))==int(device_id)),{})
                    latest=catalog.get('published_playlist_fingerprint')
                    if latest and prepared.get('export_version')!=catalog.get('export_version'):
                        raise ValueError('This drive has an older published playlist. Download the latest version before automatic writing.')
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
            outcome = {}
            try:
                source = drive_receipt_source(meta, tv)
                # Existing screensaver observes this shared inhibit lock.
                with control.inhibit():
                    outcome = self.write(node, drive, tv, files, progress, source=source, automatic=automatic) or {}
                unchanged = outcome.get('unchanged', False)
                success = True
                message = 'Selected export matches this drive. Safe to remove.' if unchanged else 'Verified · Safe to remove'
            except Exception as error:
                success, message = False, 'Write failed. ' + str(error)
            with self.mutex:
                self.busy = False
                self.result = {'identity': identity, 'tv': tv, 'success': success, 'message': message, **outcome}
                self.error = '' if success else message
                row = {'tv': tv, 'success': success, 'message': message, 'time': time.strftime('%H:%M'),
                       'at': time.time(), 'export': meta.get('sha256'), 'batch': meta.get('batch'),
                       'operation': 'unchanged' if outcome.get('unchanged') else 'write'}
                self.history = ([row] + self.history)[:30]
                atomic_json(self.root / 'activity.json', self.history)
                for device, folder in meta.get('devices', {}).items():
                    version = meta.get('versions', {}).get(str(device))
                    if folder == tv and version and not outcome.get('unchanged'):
                        receipt = outcome.get('receipt') or {}
                        self.queue_receipt(int(device), version, 'installed' if success else 'failed',
                                           file_count=receipt.get('file_count') if success else None)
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
        if not re.fullmatch(r'TV-(?:0[1-9]|[1-9][0-9])', tv):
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
        if name == 'check_updates':
            self.download(); return
        if name == 'download':
            self.download(int(data.get('device', 0)), str(data.get('export', ''))); return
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
                self.selected_device = 0
                self.selected_local = ''
                self.catalogs = []
                self.content, self.content_meta = {}, None
                self.paused = True
                for name in ('selected.json', 'selected.zip'):
                    (self.root / name).unlink(missing_ok=True)
                self.save()
            elif name == 'select_device':
                device = int(data.get('device', 0))
                if device and device not in [int(row['id']) for row in self.devices.get(str(self.location), [])]:
                    raise ValueError('Choose a TV at this property.')
                self.selected_device = device
                self.save()
            elif name == 'select_write_source':
                source = str(data.get('source', 'website'))
                device = int(data.get('device', 0))
                export = str(data.get('export', 'latest')) or 'latest'
                available = [int(row['id']) for row in self.devices.get(str(self.location), [])]
                if source == 'local':
                    if export not in self.content:
                        raise ValueError('Those local files are no longer available on this Writer.')
                    self.selected_device = 0
                    self.selected_local = export
                    self.config['selected_local'] = export
                    self.save()
                    return
                if source != 'website':
                    raise ValueError('Choose a website playlist or local files.')
                if device and device not in available:
                    raise ValueError('Choose a TV at this property.')
                if not device and export != 'latest':
                    raise ValueError('Choose one TV before choosing a saved playlist version.')
                if device and export != 'latest':
                    if self.mode == 'automatic':
                        raise ValueError('Automatic writing always uses the latest published playlist. Choose Detect and confirm or Manual to select a saved version.')
                    catalog = next((row for row in getattr(self, 'catalogs', [])
                                    if int(row.get('device', 0)) == device), None)
                    if not catalog or export not in [row.get('id') for row in catalog.get('history', [])]:
                        raise ValueError('That saved playlist version is no longer available. Check for updates.')
                self.selected_device = device
                self.selected_local = ''
                if device:
                    self.selected_exports[str(device)] = export
                self.save()
            elif name == 'select_export':
                device = int(data.get('device', 0))
                export = str(data.get('export', 'latest')) or 'latest'
                available = [int(row['id']) for row in self.devices.get(str(self.location), [])]
                if device not in available:
                    if export != 'latest':
                        raise ValueError('Choose a TV before choosing a saved version.')
                elif export:
                    if export != 'latest':
                        if self.mode == 'automatic':
                            raise ValueError('Automatic writing only uses the latest published version. Choose Detect and confirm or Manual to load a historical export deliberately.')
                        catalog = next((row for row in getattr(self, 'catalogs', [])
                                        if int(row.get('device', 0)) == device), None)
                        if not catalog or export not in [row.get('id') for row in catalog.get('history', [])]:
                            raise ValueError('That saved playlist version is no longer available. Check for updates.')
                if device:
                    self.selected_exports[str(device)] = export
                self.save()
            elif name == 'enroll':
                drive = self.drives.get(data.get('node'))
                if not drive or stamp(drive) != data.get('identity') or drive.get('label') not in self.content:
                    raise ValueError('Insert a named TV drive with matching prepared content first.')
                token = enrollment(drive)
                if not token:
                    raise ValueError('This drive has no stable serial number. Use Detect and confirm for this drive.')
                self.enrolled[token] = drive['label']
                matches=[key for key,value in (self.content_meta or {}).get('devices',{}).items() if value==drive['label']]
                if len(matches)==1:self.config.setdefault('drive_assignments',{})[token]={'device':int(matches[0]),'tv':drive['label']}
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
                       'identity': stamp(value), 'enrolled': self.is_enrolled(value),
                       'can_enroll': bool(enrollment(value)), 'blank': bool(value.get('blank'))} for node, value in self.drives.items()]
            location = next((x for x in self.locations if x['id'] == self.location), None)
            return {'version': VERSION, 'mode': self.mode, 'paused': self.paused, 'drives': drives,
                    'busy': self.busy, 'network_busy': self.network_busy, 'phase': self.phase, 'percent': self.percent,
                    'error': self.error, 'notice': self.notice, 'result': self.result, 'history': self.history[:8],
                    'connected': self.connected, 'connection_error': self.connection_error, 'locations': self.locations,
                    'devices': self.devices.get(str(self.location), []), 'location': self.location, 'location_label': (' / '.join((location['venue_name'], location['name'])) if location else 'Choose a location'),
                    'content': self.content_meta, 'folders': {tv: len(files) for tv, files in self.content.items()},
                    'catalogs': getattr(self, 'catalogs', []), 'site': self.credentials.get('site', ''), 'writer': self.credentials.get('writer', ''),
                    'selected_device': self.selected_device, 'selected_exports': dict(self.selected_exports),
                    'selected_local': self.selected_local,
                    'setup': not bool(self.credentials)}

    def queue_receipt(self, device, row, state, file_count=None):
        with self.mutex:
            receipt={'site':self.credentials.get('site'), 'writer':self.credentials.get('writer'), 'location':self.location,
                     'device':device, 'operation':'receipt', 'export':row.get('id') or row.get('export'), 'sha256':row['sha256'], 'state':state}
            if file_count is not None:
                receipt['file_count'] = int(file_count)
            if receipt not in self.receipts: self.receipts.append(receipt)
            self.receipts=self.receipts[-100:]
            atomic_json(self.root / 'delivery-receipts.json', self.receipts)

    def flush_receipts(self):
        with self.mutex:
            pending=list(self.receipts)
        for row in pending:
            if (row['site'], row['writer']) != (self.credentials.get('site'), self.credentials.get('writer')): continue
            payload={k:v for k,v in row.items() if k not in ('site','writer','location')}
            with self.connection.request('/locations/'+str(row['location'])+'/delivery', data=payload) as response:
                result=json.loads(response.read(1024))
            if result.get('ok') is not True: raise ValueError('The USB write report was not confirmed.')
            with self.mutex:
                if row in self.receipts:self.receipts.remove(row)
                atomic_json(self.root / 'delivery-receipts.json', self.receipts)

    def loop(self):
        while not self.closed.wait(1):
            self.poll()
            if self.connection and time.monotonic() - self.last_heartbeat >= 60:
                self.last_heartbeat = time.monotonic()
                try:
                    self.connection.heartbeat()
                    self.flush_receipts()
                    with self.mutex:
                        self.connected = True
                except Exception:
                    with self.mutex:
                        self.connected = False
