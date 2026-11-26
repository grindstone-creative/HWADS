import hashlib,importlib.util,json,struct,sys,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import hwads_sync as sync
import hwads_player as player
spec=importlib.util.spec_from_file_location('startup_branding',Path(__file__).resolve().parents[2]/'provisioning/startup_branding.py');startup=importlib.util.module_from_spec(spec);spec.loader.exec_module(startup)
class BrandingTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup);self.root=Path(self.tmp.name)
        self.client=sync.Sync({'site_url':'https://example.test','device_id':7,'device_key':'a'*43},self.root)
    def test_default_logo_is_png_and_kept_offline(self):
        self.client.sync_branding({'source':'default','name':'Venue'})
        target=self.root/'placeholders/00-hwads-branding.png';self.assertEqual(startup.valid_png(target.read_bytes()),sync.default_logo());self.assertEqual(struct.unpack('>II',target.read_bytes()[16:24]),(640,360));self.assertEqual(len(player.placeholders(self.root)),1)
    def test_verified_logo_becomes_the_placeholder(self):
        raw=sync.default_logo();self.client.media.mkdir(exist_ok=True);(self.client.media/'a.png').write_bytes(raw)
        with patch.object(self.client,'download',return_value='a.png'):
            self.client.sync_branding({'source':'location','url':'https://example.test/a.png','sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw),'mime':'image/png'})
        (self.root/'placeholders/other.png').write_bytes(raw)
        self.assertEqual(len(player.placeholders(self.root)),1);self.assertTrue(player.placeholders(self.root)[0]['file'].endswith('00-hwads-branding.png'))
    def test_invalid_new_logo_preserves_last_good(self):
        self.client.sync_branding({'source':'default'});target=self.root/'placeholders/00-hwads-branding.png';old=target.read_bytes();self.client.media.mkdir(exist_ok=True);(self.client.media/'bad.png').write_bytes(b'bad')
        with patch.object(self.client,'download',return_value='bad.png'):
            with self.assertRaises(ValueError):self.client.sync_branding({'source':'company','bytes':3,'mime':'image/png'})
        self.assertEqual(target.read_bytes(),old)
    def test_existing_placeholder_wins_over_builtin_default(self):
        self.client.sync_branding({'source':'default'});custom=self.root/'placeholders/custom.png';custom.write_bytes(sync.default_logo());self.assertEqual([x['file'] for x in player.placeholders(self.root)],[str(custom.resolve())])
    def test_boot_command_line_preserves_other_settings(self):
        text='root=PARTUUID=abc rw console=serial0,115200 console=tty1 fsck.repair=yes\n';changed=startup.cmdline(text)
        self.assertIn('root=PARTUUID=abc',changed);self.assertIn('console=serial0,115200',changed);self.assertNotIn('console=tty1',changed);self.assertEqual(startup.cmdline(changed),changed)
    def test_startup_rejects_oversized_dimensions(self):
        raw=bytearray(sync.default_logo());raw[16:24]=struct.pack('>II',9000,2)
        with self.assertRaises(ValueError):startup.valid_png(bytes(raw))
    def test_refresh_identical_logo_does_not_rebuild_initramfs(self):
        path=self.root/'usr/share/plymouth/themes/hwads/logo.png';path.parent.mkdir(parents=True);path.write_bytes(sync.default_logo())
        with patch.object(startup,'read_user_logo',return_value=sync.default_logo()),patch.object(startup.subprocess,'run') as command:
            self.assertFalse(startup.refresh({},base=self.root));command.assert_not_called()
    def test_failed_rebuild_restores_previous_logo(self):
        path=self.root/'usr/share/plymouth/themes/hwads/logo.png';path.parent.mkdir(parents=True);path.write_bytes(b'previous')
        with patch.object(startup,'read_user_logo',return_value=sync.default_logo()):
            with self.assertRaises(RuntimeError):startup.refresh({},base=self.root,run=lambda *a,**k:(_ for _ in ()).throw(RuntimeError('failed')))
        self.assertEqual(path.read_bytes(),b'previous')
    def test_theme_install_failure_restores_current_boot_files(self):
        import types
        home=self.root/'home/hwads';installation=home/'hpads';installation.mkdir(parents=True);boot=self.root/'boot/firmware';boot.mkdir(parents=True);command=boot/'cmdline.txt';command.write_text('root=PARTUUID=abc console=tty1\n');config=boot/'config.txt';config.write_text('[all]\ngpu_mem=128\n');original=(command.read_bytes(),config.read_bytes())
        entry=types.SimpleNamespace(pw_uid=1000,pw_gid=1000,pw_dir=str(home))
        def run(args,**kwargs):
            if args==['plymouth-set-default-theme']:return types.SimpleNamespace(stdout=b'pix\n')
            if args==['plymouth-set-default-theme','-R','hwads']:raise RuntimeError('initramfs failed')
            return types.SimpleNamespace(stdout=b'')
        with patch.object(startup.pwd,'getpwnam',return_value=entry),patch.object(startup,'read_user_logo',return_value=sync.default_logo()):
            with self.assertRaises(RuntimeError):startup.install('hwads',installation,base=self.root,run=run)
        self.assertEqual((command.read_bytes(),config.read_bytes()),original)

    def test_watcher_path_is_an_unquoted_absolute_path(self):
        import types
        home=self.root/'home/hwads';installation=home/'hpads';installation.mkdir(parents=True)
        boot=self.root/'boot/firmware';boot.mkdir(parents=True)
        (boot/'cmdline.txt').write_text('root=PARTUUID=abc console=tty1\n')
        (boot/'config.txt').write_text('[all]\n')
        entry=types.SimpleNamespace(pw_uid=1000,pw_gid=1000,pw_dir=str(home))
        def run(args,**kwargs):
            return types.SimpleNamespace(stdout=b'pix\n' if args==['plymouth-set-default-theme'] else b'')
        with patch.object(startup.pwd,'getpwnam',return_value=entry),patch.object(startup,'read_user_logo',return_value=sync.default_logo()):
            startup.install('hwads',installation,base=self.root,run=run)
        unit=(self.root/'etc/systemd/system/hwads-branding.path').read_text()
        path=next(line.split('=',1)[1] for line in unit.splitlines() if line.startswith('PathChanged='))
        self.assertTrue(Path(path).is_absolute())
        self.assertEqual(path,str(installation.resolve()/'placeholders/00-hwads-startup.png'))

    def test_startup_logo_is_independent_and_never_used_as_a_slide(self):
        self.client.sync_branding({'source':'default'})
        desktop=self.root/'placeholders/00-hwads-branding.png';original=desktop.read_bytes()
        raw=sync.default_logo();self.client.media.mkdir(exist_ok=True);(self.client.media/'parent.png').write_bytes(raw)
        with patch.object(self.client,'download',return_value='parent.png'):
            self.client.sync_branding({'source':'parent','bytes':len(raw),'mime':'image/png'},startup=True)
        self.assertEqual(desktop.read_bytes(),original)
        self.assertEqual((self.root/'placeholders/00-hwads-startup.png').read_bytes(),raw)
        self.assertEqual(json.loads((self.root/'config/startup-branding.json').read_text())['source'],'parent')
        self.assertEqual([x['file'] for x in player.placeholders(self.root)],[str(desktop.resolve())])

    def test_concurrent_status_writers_use_distinct_temporary_files(self):
        import concurrent.futures,threading
        target=self.root/'config/player-state.json';barrier=threading.Barrier(8)
        replace=sync.os.replace
        def synchronized(source,dest):
            if Path(dest)==target:barrier.wait(timeout=5)
            return replace(source,dest)
        with patch.object(sync.os,'replace',side_effect=synchronized):
            with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
                list(pool.map(lambda i:sync.atomic_json(target,{'writer':i}),range(8)))
        self.assertIn(json.loads(target.read_text())['writer'],range(8))
        self.assertEqual(list(target.parent.glob('*.tmp')),[])
