import json,time,unittest
from unittest.mock import patch
import test_updates
u=test_updates.u
class PreparedUpdateTests(unittest.TestCase):
    def setUp(self):
        self.f=test_updates.UpdateTests();self.f.setUp();self.addCleanup(self.f.doCleanups);self.root=self.f.root;self.command=self.f.command
        self.command.update(not_before=int(time.time())+600,stage_policy='scheduled_or_next_boot');self.f.sign()
    def prepare(self):
        with patch.object(u,'boot_id',return_value='boot-a'),patch.object(u,'download',return_value=self.f.zip):return u.prepare(self.root,self.command)
    def test_download_does_not_stop_or_switch_playback(self):
        current=u.release_target(self.root)
        with patch.object(u,'stop_player') as stop:self.prepare();stop.assert_not_called()
        self.assertEqual(u.release_target(self.root),current);self.assertEqual(u.status(self.root)['status'],'staged')
    def test_same_boot_waits_for_due_time_but_next_boot_can_install(self):
        receipt=self.prepare();self.assertFalse(u.prepared_ready(receipt,now=self.command['not_before']-1,current_boot='boot-a'));self.assertTrue(u.prepared_ready(receipt,now=self.command['not_before'],current_boot='boot-a'));self.assertTrue(u.prepared_ready(receipt,now=self.command['not_before']-1,current_boot='boot-b'))
    def test_offline_install_uses_verified_prepared_files(self):
        self.prepare()
        with patch.object(u,'boot_id',return_value='boot-b'),patch.object(u,'download',side_effect=AssertionError('network used')),patch.object(u,'stop_player'),patch.object(u,'start_player'),patch.object(u,'service'),patch.object(u,'healthy',return_value=True) as health:u.apply(self.root,self.command,prepared=True)
        self.assertTrue(health.call_args.kwargs['allow_offline']);self.assertEqual(u.status(self.root)['status'],'completed');self.assertFalse((self.root/'config/prepared-player-update.json').exists())
    def test_modified_timing_policy_fails_authentication(self):
        self.command['not_before']=0
        with self.assertRaises(ValueError):u.verify_command(self.command,self.f.config)
    def test_corrupt_prepared_runtime_is_not_installed(self):
        receipt=self.prepare();(self.root/'releases'/self.command['release_id']/'hwads_sync.py').write_text('changed')
        with self.assertRaises(ValueError):u.prepared_target(self.root,receipt)
    def test_long_offline_period_does_not_require_a_new_download_grant(self):
        receipt=self.prepare()
        with patch.object(u.time,'time',return_value=time.time()+30*86400):
            with self.assertRaises(ValueError):u.verify_command(self.command,self.f.config)
            self.assertTrue(u.prepared_target(self.root,receipt).is_dir())
    def test_cancelled_prepared_update_cannot_be_prepared_again(self):
        self.prepare();cancel=dict(self.command,type='cancel_player');cancel.pop('not_before');cancel.pop('stage_policy');self.f.command=cancel;self.f.sign();u.cancel_prepared(self.root,cancel)
        self.assertEqual(u.status(self.root)['status'],'cancelled');self.assertFalse((self.root/'config/prepared-player-update.json').exists());self.assertIsNone(u.prepare(self.root,self.command))
    def test_cancellation_does_not_relabel_an_already_installed_update(self):
        self.prepare();u.state(self.root,id=self.command['id'],status='completed');cancel=dict(self.command,type='cancel_player');cancel.pop('not_before');cancel.pop('stage_policy');self.f.command=cancel;self.f.sign();u.cancel_prepared(self.root,cancel);self.assertEqual(u.status(self.root)['status'],'completed')

    def test_next_boot_waits_for_its_current_desktop_session(self):
        u.atomic(self.root/'config/desktop-session.json',{'boot_id':'old-boot'})
        with patch.object(u,'boot_id',return_value='new-boot'):
            self.assertFalse(u.desktop_ready(self.root));u.atomic(self.root/'config/desktop-session.json',{'boot_id':'new-boot'});self.assertTrue(u.desktop_ready(self.root))
        (self.root/'config/player.disabled').touch()
        with patch.object(u,'boot_id',return_value='unknown'):self.assertTrue(u.desktop_ready(self.root))

    def test_offline_health_uses_local_startup_and_player_proof(self):
        import os
        stamp=time.time();u.atomic(self.root/'config/sync-runtime.json',{'pid':os.getpid(),'version':'0.4.1','started_at':stamp,'local_healthy_at':stamp});u.atomic(self.root/'config/player-state.json',{'updated_at':stamp,'state':'playing'})
        with patch.object(u.time,'sleep'):self.assertFalse(u.healthy(self.root,'0.4.1',stamp,False,timeout=.01))
        self.assertTrue(u.healthy(self.root,'0.4.1',stamp,False,timeout=.1,allow_offline=True))
        with patch.object(u,'process_alive',return_value=False),patch.object(u.time,'sleep'):self.assertFalse(u.healthy(self.root,'0.4.1',stamp,False,timeout=.01,allow_offline=True))

    def test_sync_records_local_startup_without_a_network_request(self):
        import os,hwads_sync as sync
        client=sync.Sync({'site_url':'https://example.test','device_id':1,'device_key':'a'*43},self.root);u.atomic(self.root/'config/sync-runtime.json',{'pid':os.getpid(),'version':sync.VERSION,'started_at':time.time()})
        with patch.object(sync,'request',side_effect=AssertionError('network used')):client.mark_local_health()
        self.assertGreater(u.read(self.root/'config/sync-runtime.json')['local_healthy_at'],0)

    def test_startup_only_never_becomes_due_in_the_same_boot(self):
        self.command.update(stage_policy='next_boot',not_before=0);self.f.sign()
        receipt=self.prepare()
        self.assertFalse(u.prepared_ready(receipt,now=time.time()+365*86400,current_boot='boot-a'))
        self.assertTrue(u.prepared_ready(receipt,now=time.time(),current_boot='boot-b'))
        self.assertFalse(u.prepared_ready(receipt,now=time.time(),current_boot='unknown'))
    def test_startup_policy_is_authenticated_and_updater_restart_is_not_a_boot(self):
        self.command.update(stage_policy='next_boot',not_before=0);self.f.sign();receipt=self.prepare()
        self.assertFalse(u.prepared_ready(receipt,current_boot='boot-a'))
        self.command['stage_policy']='scheduled_or_next_boot'
        with self.assertRaises(ValueError):u.verify_command(self.command,self.f.config)
    def test_stable_bootstrap_refresh_checks_installed_runtime(self):
        source=u.release_target(self.root)
        # Fixture's current manifest is synthetic; use the complete package for verification.
        from pathlib import Path
        import json,hashlib
        actual=(Path(__file__).resolve().parents[1]/'hwads_update.py').read_bytes()
        for name in u.RUNTIME:
            target=source/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes((Path(__file__).resolve().parents[1]/name).read_bytes())
        manifest={'schema':1,'updater_protocol':1,'version':'0.6.3','release_id':source.name,'files':{name:hashlib.sha256((source/name).read_bytes()).hexdigest() for name in u.RUNTIME}}
        (source/'release.json').write_text(json.dumps(manifest))
        u.refresh_bootstrap(self.root)
        self.assertEqual((self.root/'bootstrap/hwads_update.py').read_bytes(),actual)
        (source/'hwads_update.py').write_bytes(b'tampered')
        with self.assertRaises(ValueError):u.refresh_bootstrap(self.root)
