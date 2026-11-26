import importlib.util,json,os,sys,tempfile,types,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/'provisioning'))
import hwads_launch as launch
import wayland_setup as setup

class WaylandTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.base=Path(self.tmp.name).resolve();self.home=self.base/'home/grind';self.root=self.home/'hpads'
        (self.root/'scripts').mkdir(parents=True);(self.root/'config').mkdir()
        (self.root/'scripts/hwads_launch.py').write_text("p.add_argument('--desktop',action='store_true')")
        self.entry=types.SimpleNamespace(pw_uid=1000,pw_gid=1000,pw_dir=str(self.home))
        self.sessions=self.base/'usr/share/wayland-sessions';self.sessions.mkdir(parents=True)
        (self.sessions/'rpd-labwc.desktop').write_text('[Desktop Entry]\nType=Application\nName=Pi labwc desktop\nExec=labwc-pi\n')
        self.main=self.base/'etc/lightdm/lightdm.conf';self.main.parent.mkdir(parents=True)
        self.original='[Seat:*]\nautologin-user=grind\nautologin-session=hwads-box\ngreeter-session=pi-greeter-labwc\n[Seat:seat0]\nuser-session=hwads-box\n'
        self.main.write_text(self.original)
    def test_migration_restores_native_session_and_clears_stale_x11_state(self):
        for name in ['display.json','player-environment.json','desktop-session.json']:(self.root/'config'/name).write_text('{}')
        (self.root/'config/device.json').write_text('secret-identity')
        session=setup.configure('grind',self.root,self.base,self.entry)
        self.assertEqual(session,'rpd-labwc');text=self.main.read_text()
        self.assertNotIn('=hwads-box',text);self.assertIn('autologin-session=rpd-labwc',text);self.assertIn('greeter-session=pi-greeter-labwc',text)
        desktop=(self.home/'.config/autostart/hpads.desktop').read_text();self.assertIn('--desktop',desktop)
        self.assertNotIn('openbox',desktop);self.assertNotIn('xrandr',desktop)
        for name in ['display.json','player-environment.json','desktop-session.json']:self.assertFalse((self.root/'config'/name).exists())
        self.assertEqual((self.root/'config/device.json').read_text(),'secret-identity')
        self.assertEqual(json.loads((self.root/'config/desktop-mode.json').read_text())['mode'],'wayland')
    def test_repeat_migration_keeps_original_backup_and_rollback_restores_state(self):
        display=self.root/'config/display.json';display.write_text('{"old":"geometry"}')
        setup.configure('grind',self.root,self.base,self.entry)
        backup=self.base/'var/lib/hwads-wayland/previous.json';original=backup.read_bytes()
        setup.configure('grind',self.root,self.base,self.entry);self.assertEqual(backup.read_bytes(),original)
        setup.rollback('grind',self.root,self.base,self.entry)
        self.assertEqual(self.main.read_text(),self.original);self.assertEqual(display.read_text(),'{"old":"geometry"}')
        self.assertFalse((self.home/'.config/autostart/hpads.desktop').exists())
    def test_missing_desktop_or_old_runtime_leaves_login_untouched(self):
        (self.sessions/'rpd-labwc.desktop').unlink()
        with self.assertRaises(ValueError):setup.configure('grind',self.root,self.base,self.entry)
        self.assertEqual(self.main.read_text(),self.original)
        self.assertFalse((self.base/'var/lib/hwads-wayland/previous.json').exists())
    def test_previous_installed_labwc_session_is_preferred(self):
        (self.sessions/'custom-labwc.desktop').write_text('[Desktop Entry]\nName=labwc desktop\nExec=labwc\n')
        self.main.with_name('lightdm.conf.pre-hwads').write_text('[Seat:*]\nautologin-session=custom-labwc\n')
        self.assertEqual(setup.choose_session(self.base),'custom-labwc')
    def test_transaction_failure_restores_login_configuration(self):
        actual=setup.startup_branding.atomic
        def write(path,data,*args):
            if path.name=='hpads.desktop':raise OSError('disk full')
            return actual(path,data,*args)
        with patch.object(setup.startup_branding,'atomic',side_effect=write):
            with self.assertRaises(OSError):setup.configure('grind',self.root,self.base,self.entry)
        self.assertEqual(self.main.read_text(),self.original)
    def test_wayland_window_arguments_ignore_old_x11_geometry(self):
        (self.root/'config/display.json').write_text('{"customer":{"x":999,"y":0}}')
        with patch.dict(os.environ,{'WAYLAND_DISPLAY':'wayland-0'}):
            args=launch.window_args(self.root)
        self.assertIn('--ozone-platform=wayland',args);self.assertFalse(any('--window-position' in x for x in args))
    def test_wallpaper_uses_existing_desktop_commands_and_preserves_preferences(self):
        directory=self.home/'.config/pcmanfm/LXDE-pi';directory.mkdir(parents=True)
        conf=directory/'desktop-items-0.conf';conf.write_text('[*]\nshow_trash=0\nwallpaper=old.png\n')
        calls=[]
        launch.refresh_wallpaper(self.root/'placeholders/00-hwads-branding.png',self.home,'LXDE-pi',run=lambda args,**kw:calls.append(args))
        text=conf.read_text();self.assertIn('show_trash=0',text);self.assertIn('desktop_bg=#000000',text);self.assertIn('wallpaper_mode=fit',text)
        self.assertTrue(all(x[:3]==['pcmanfm','--profile','LXDE-pi'] for x in calls))
        self.assertIn('--reconfigure',calls[0]);self.assertIn('--set-wallpaper',calls[-1])
    def test_desktop_profile_discovery_uses_actual_running_manager(self):
        proc=self.base/'proc';folder=proc/'123';folder.mkdir(parents=True)
        (folder/'cmdline').write_bytes(b'/usr/bin/pcmanfm\0--desktop\0--profile\0LXDE-pi\0')
        self.assertEqual(launch.desktop_profile(proc),'LXDE-pi')
        (folder/'cmdline').write_bytes(b'/usr/bin/pcmanfm\0--desktop-pref\0')
        self.assertIsNone(launch.desktop_profile(proc))
    def test_rejects_symbolic_link_configuration(self):
        other=self.base/'other';other.mkdir();(self.home/'.config').symlink_to(other)
        with self.assertRaises(ValueError):setup.configure('grind',self.root,self.base,self.entry)
        self.assertEqual(self.main.read_text(),self.original)

    def test_wallpaper_reload_failure_retries_without_restarting_playback(self):
        import subprocess
        logo=self.root/'placeholders/00-hwads-branding.png';logo.parent.mkdir();logo.write_bytes(b'fixture')
        with patch.dict(os.environ,{'WAYLAND_DISPLAY':'wayland-0'}),patch.object(Path,'is_socket',side_effect=[True,True,True,False]),patch.object(launch,'desktop_profile',return_value='default'),patch.object(launch,'refresh_wallpaper',side_effect=[subprocess.TimeoutExpired(['pcmanfm'],10),None]) as refresh,patch.object(launch.subprocess,'Popen') as popen,patch.object(launch.time,'sleep'):
            self.assertEqual(launch.wayland_desktop(self.root),0)
        self.assertEqual(refresh.call_count,2);self.assertEqual(popen.call_count,1)
        self.assertTrue((self.root/'config/desktop-branding-state.json').exists())
    def test_unchanged_wallpaper_does_not_repeat_commands(self):
        logo=self.root/'placeholders/00-hwads-branding.png';logo.parent.mkdir();logo.write_bytes(b'fixture')
        with patch.dict(os.environ,{'WAYLAND_DISPLAY':'wayland-0'}),patch.object(Path,'is_socket',side_effect=[True,True,True,False]),patch.object(launch,'desktop_profile',return_value='default'),patch.object(launch,'refresh_wallpaper') as refresh,patch.object(launch.subprocess,'Popen'),patch.object(launch.time,'sleep'):
            launch.wayland_desktop(self.root)
        self.assertEqual(refresh.call_count,1)
    def test_disabled_player_still_records_current_desktop_for_offline_updates(self):
        (self.root/'config/player.disabled').touch()
        with patch.dict(os.environ,{'WAYLAND_DISPLAY':'wayland-0'}),patch.object(Path,'is_socket',side_effect=[True,False]),patch.object(launch.subprocess,'Popen') as popen:
            launch.wayland_desktop(self.root)
        popen.assert_not_called()
        self.assertIn('boot_id',json.loads((self.root/'config/desktop-session.json').read_text()))
        self.assertEqual(json.loads((self.root/'config/player-environment.json').read_text())['WAYLAND_DISPLAY'],'wayland-0')
