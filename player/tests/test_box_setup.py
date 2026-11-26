import importlib.util,json,sys,tempfile,unittest,xml.etree.ElementTree as ET
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'provisioning'))
import desktop_session as desktop,install_box,first_boot,prepare_image
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import hwads_launch
class BoxSetupTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup);self.root=Path(self.tmp.name)
    def test_independent_displays_and_actual_monitor_indices(self):
        rows=desktop.outputs('HDMI-1 connected 1920x1080+1280+0\nHDMI-2 connected primary 1280x720+0+0\n','Monitors: 2\n 0: +*HDMI-2 1280/10x720/10+0+0 HDMI-2\n 1: +HDMI-1 1920/10x1080/10+1280+0 HDMI-1\n')
        chosen=desktop.select_displays(rows,'HDMI-1','HDMI-2');self.assertEqual(chosen['customer']['screen_index'],1)
        xml=ET.fromstring(desktop.openbox_config(chosen,rows));ns={'o':'http://openbox.org/3.4/rc'}
        customer=xml.find("o:applications/o:application[@class='hwads-player']/o:position/o:monitor",ns);self.assertEqual(customer.text,'2')
        self.assertIsNone(xml.find('o:menu',ns))
    def test_single_display_does_not_put_controls_on_customer_screen(self):
        rows=desktop.outputs('HDMI-1 connected 1920x1080+0+0\n');chosen=desktop.select_displays(rows,'HDMI-1','HDMI-2');self.assertNotIn('operator',chosen)
        with self.assertRaises(ValueError):desktop.select_displays(rows,'HDMI-1','HDMI-1')
    def test_customer_geometry_is_validated(self):
        (self.root/'config').mkdir();(self.root/'config/display.json').write_text(json.dumps({'customer':{'x':1280,'y':0,'width':1920,'height':1080}}))
        self.assertIn('--window-position=1280,0',hwads_launch.window_args(self.root))
        (self.root/'config/display.json').write_text(json.dumps({'customer':{'x':'injected','y':0,'width':1920,'height':1080}}))
        with self.assertRaises(ValueError):hwads_launch.window_args(self.root)
    def test_session_has_no_default_desktop_or_terminal(self):
        files=install_box.session_files('hwads',self.root,'auto','auto');self.assertIn('autologin-session=hwads-box',files['etc/lightdm/lightdm.conf.d/90-hwads-box.conf']);self.assertNotIn('lxsession',files['usr/local/bin/hwads-box-session'])
        with self.assertRaises(ValueError):install_box.session_files('hwads',self.root,'HDMI-1; reboot','HDMI-2')
    def test_enrollment_moves_secrets_off_the_boot_partition(self):
        source=self.root/'boot/firmware/hwads-box.json';source.parent.mkdir(parents=True);source.write_text('{"device_key":"unique"}')
        private=first_boot.enroll_file(self.root);self.assertFalse(source.exists());self.assertEqual(private.stat().st_mode&0o777,0o600);self.assertEqual(first_boot.enroll_file(self.root),private)
    def test_image_preparation_resets_identity_and_installs_firstboot(self):
        (self.root/'etc/ssh').mkdir(parents=True);(self.root/'etc/os-release').write_text('ID=debian\n');(self.root/'etc/machine-id').write_text('copied');(self.root/'etc/ssh/ssh_host_ed25519_key').write_text('private');bundle=self.root/'bundle';bundle.mkdir();(bundle/'example.txt').write_text('installer')
        prepare_image.prepare(self.root,bundle);self.assertEqual((self.root/'etc/machine-id').read_text(),'');self.assertFalse((self.root/'etc/ssh/ssh_host_ed25519_key').exists());self.assertTrue((self.root/'etc/systemd/system/multi-user.target.wants/hwads-firstboot.service').is_symlink());self.assertIn('Requires=hwads-ssh-hostkeys.service',(self.root/'etc/systemd/system/ssh.service.d/10-hwads-hostkeys.conf').read_text())
    def test_image_preparation_rejects_a_configured_customer_box(self):
        (self.root/'etc').mkdir();(self.root/'etc/os-release').write_text('ID=debian\n');config=self.root/'home/hwads/hpads/config/device.json';config.parent.mkdir(parents=True);config.write_text('{"device_id":1,"device_key":"do-not-clone"}')
        with self.assertRaises(ValueError):prepare_image.prepare(self.root,self.root/'bundle')

    def test_corrected_boot_enrollment_can_replace_an_incomplete_attempt(self):
        source=self.root/'boot/firmware/hwads-box.json';source.parent.mkdir(parents=True);source.write_text('{"user":"typo"}');private=first_boot.enroll_file(self.root);source.write_text('{"user":"corrected"}');self.assertEqual(first_boot.enroll_file(self.root),private);self.assertEqual(json.loads(private.read_text())['user'],'corrected')

    def test_main_lightdm_file_cannot_override_the_box_session(self):
        original='[LightDM]\nlogind-check-graphical=true\n[Seat:*]\nautologin-user=old\nautologin-session=old-desktop\n[Seat:seat0]\nuser-session=other-desktop\n'
        changed=install_box.lightdm_config(original,'hwads');self.assertNotIn('=old',changed);self.assertNotIn('=other-desktop',changed);self.assertIn('logind-check-graphical=true',changed);self.assertEqual(install_box.lightdm_config(changed,'hwads'),changed)

    def test_new_enrollment_is_confirmed_before_it_can_be_saved(self):
        config={'site_url':'https://example.test','device_id':9,'device_key':'unique-key'}
        def get(url,headers):
            self.assertIn('/devices/9/playlist',url);self.assertEqual(headers['Authorization'],'Bearer unique-key');return {'schema':1,'device_id':9},''
        self.assertTrue(install_box.verify_enrollment(config,get=get))
        with self.assertRaises(ValueError):install_box.verify_enrollment(config,get=lambda *a:({'schema':1,'device_id':10},''))

    def test_package_setup_restores_service_policy_even_after_failure(self):
        policy=self.root/'usr/sbin/policy-rc.d';policy.parent.mkdir(parents=True);policy.write_text('original');policy.chmod(0o700)
        with self.assertRaises(RuntimeError):
            with install_box.deferred_package_services(self.root):
                self.assertIn('exit 101',policy.read_text());raise RuntimeError('apt failed')
        self.assertEqual(policy.read_text(),'original');self.assertEqual(policy.stat().st_mode&0o777,0o700)

    def test_stopping_customer_playback_preserves_operator_and_its_children(self):
        import importlib.util,signal
        spec=importlib.util.spec_from_file_location('control',Path(__file__).resolve().parents[1]/'hwads-control.py');control=importlib.util.module_from_spec(spec);spec.loader.exec_module(control)
        proc=self.root/'proc';proc.mkdir();rows=[(101,1,['python3',str(self.root/'scripts/hwads_launch.py')]),(102,1,['python3',str(self.root/'scripts/hwads_launch.py'),'--operator']),(103,101,['chromium']),(104,102,['operator-helper'])]
        for pid,parent,argv in rows:
            folder=proc/str(pid);folder.mkdir();(folder/'cmdline').write_bytes(b'\0'.join(x.encode() for x in argv));(folder/'stat').write_text(str(pid)+' (fixture) S '+str(parent))
        with patch.object(Path,'glob',return_value=list(proc.iterdir())),patch.object(control.os,'kill') as kill:control.stop_players(self.root)
        targets={call.args[0] for call in kill.call_args_list};self.assertEqual(targets,{101,103})

    def test_hostname_change_preserves_localhost_and_custom_aliases(self):
        text='127.0.0.1 localhost\n127.0.1.1 raspberrypi inventory-alias # retained\n::1 localhost ip6-localhost\n'
        value=install_box.hosts_config(text,'hwads-box-9','raspberrypi');self.assertIn('127.0.0.1 localhost',value);self.assertIn('hwads-box-9 inventory-alias # retained',value);self.assertNotIn('raspberrypi',value);self.assertIn('::1 localhost',value)

    def test_background_failure_does_not_end_session(self):
        import subprocess
        logo=self.root/'logo.png';logo.write_bytes(b'fixture')
        for error in (OSError('missing feh'),subprocess.CalledProcessError(1,['feh']),subprocess.TimeoutExpired(['feh'],10)):
            with patch.object(desktop.subprocess,'run',side_effect=error):
                self.assertIsNone(desktop.set_background(logo,1))
        with patch.object(desktop.subprocess,'run') as run:
            self.assertEqual(desktop.set_background(logo,2),logo.stat().st_mtime_ns)
            self.assertEqual(run.call_args.args[0],['feh','--no-fehbg','--image-bg','black','--bg-max',str(logo),str(logo)])
