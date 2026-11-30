import io
import json
import os
from pathlib import Path
import sys
import tempfile
import threading
import time
import unittest
from unittest.mock import patch
import urllib.request
import urllib.error
import zipfile
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import backend
import app


def exported(path='TV-01/001.jpg',data=b'\xff\xd8fixture\xff\xd9'):
    result=io.BytesIO()
    with zipfile.ZipFile(result,'w') as archive:
        archive.writestr(path,data)
    return result.getvalue()


def drive(serial='pny-unique',label='TV-01',generation='1'):
    return {'identity':(123,generation),'serial':serial,'label':label,'size':16_000_000_000,'mount':None}


def wait_idle(model):
    end=time.monotonic()+3
    while (model.busy or model.network_busy) and time.monotonic()<end:
        time.sleep(.01)
    assert not model.busy and not model.network_busy


class WriterTest(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.root=Path(self.temp.name)
        self.drives={}
        self.writes=[]
        self.model=backend.Writer(self.root,detector=lambda:dict(self.drives),write=lambda *args:self.writes.append(args))
        self.inhibit=patch.object(backend.control,'ROOT',self.root)
        self.inhibit.start()
    def tearDown(self):
        wait_idle(self.model)
        self.inhibit.stop()
        self.temp.cleanup()
    def stage(self):
        self.model.stage(exported(),{'label':'test export','location':1})
    def test_empty_start_persistent_without_connection(self):
        self.model.poll()
        self.assertFalse(self.model.state()['drives'])
        self.assertEqual(self.model.state()['mode'],'confirm')
        self.assertTrue(self.model.state()['setup'])
    def test_bad_export_never_replaces_selected(self):
        self.stage()
        digest=self.model.content_meta['sha256']
        for raw in (exported('../001.jpg'),exported('TV-01/002.jpg'),exported(data=b'not a jpg'),b'not zip'):
            with self.assertRaises((ValueError,zipfile.BadZipFile)):
                self.model.stage(raw,{'label':'invalid'})
            self.assertEqual(self.model.content_meta['sha256'],digest)
    def test_cache_is_private_and_verified_on_restart(self):
        self.stage()
        self.assertEqual((self.root/'selected.zip').stat().st_mode&0o777,0o600)
        loaded=backend.Writer(self.root)
        self.assertIn('TV-01',loaded.content)
        (self.root/'selected.zip').write_bytes(b'corrupt')
        loaded=backend.Writer(self.root)
        self.assertFalse(loaded.content)
        self.assertIn('verification failed',loaded.error)
    def test_no_auto_by_label_alone_and_no_serial_enrollment(self):
        self.stage();self.drives['/dev/sda1']=drive(serial='')
        self.model.action('mode',{'mode':'automatic'})
        self.model.action('pause',{'paused':False});self.model.poll()
        self.assertFalse(self.writes)
        with self.assertRaises(ValueError):
            self.model.action('enroll',{'node':'/dev/sda1','identity':'123:1'})
    def test_auto_enrolled_once_per_insertion_and_safe_result(self):
        self.stage();self.drives['/dev/sda1']=drive();self.model.poll()
        self.model.action('enroll',{'node':'/dev/sda1','identity':'123:1'})
        self.model.action('mode',{'mode':'automatic'})
        self.assertTrue(self.model.paused)
        self.model.action('pause',{'paused':False});self.model.poll();wait_idle(self.model)
        self.assertTrue(self.model.result['success']);self.assertEqual(len(self.writes),1)
        self.model.poll();self.assertEqual(len(self.writes),1)
        self.drives.clear();self.model.poll();self.assertIsNone(self.model.result)
        self.drives['/dev/sda1']=drive(generation='2');self.model.poll();wait_idle(self.model)
        self.assertEqual(len(self.writes),2)
        loaded=backend.Writer(self.root);self.assertTrue(loaded.paused)
        self.assertEqual(len(loaded.history),2)
    def test_failed_auto_never_claims_verified_or_retries_automatically(self):
        self.stage();self.drives['/dev/sda1']=drive();self.model.poll()
        self.model.enrolled[backend.enrollment(self.drives['/dev/sda1'])]='TV-01'
        def fail(*args):self.writes.append(args);raise ValueError('removed')
        self.model.write=fail;self.model.mode='automatic';self.model.paused=False
        self.model.poll();wait_idle(self.model);self.model.poll()
        self.assertEqual(len(self.writes),1);self.assertFalse(self.model.result['success'])
        self.assertFalse(self.model.history[0]['success'])
    def test_drive_swap_and_multiple_drives_refused_before_write(self):
        self.stage();self.drives['/dev/sda1']=drive(generation='2')
        with self.assertRaises(ValueError):self.model.start('/dev/sda1','TV-01','123:1')
        self.drives['/dev/sdb1']=drive(generation='3')
        with self.assertRaises(ValueError):self.model.start('/dev/sda1','TV-01','123:2')
        self.assertFalse(self.writes)
    def test_manual_requires_confirmation(self):
        self.stage();self.drives['/dev/sda1']=drive()
        with self.assertRaises(ValueError):self.model.action('write',{'node':'/dev/sda1','tv':'TV-01','identity':'123:1'})
        self.model.action('write',{'node':'/dev/sda1','tv':'TV-01','identity':'123:1','confirmed':True})
        wait_idle(self.model);self.assertEqual(len(self.writes),1)
    def test_inserted_drive_wakes_existing_screensaver(self):
        (self.root/'idle').touch();self.drives['/dev/sda1']=drive();self.model.poll()
        self.assertFalse((self.root/'idle').exists())
    def test_saved_credential_never_returned_to_interface(self):
        self.model.credentials={'site':'https://example.test','writer':22,'key':'A'*43}
        self.assertNotIn('A'*43,json.dumps(self.model.state()))
    def test_refresh_does_not_activate_content(self):
        self.stage()
        class Connection:
            def metadata(_,location):return{'id':'new','created_at':'today'}
            def json(_,path):return{'devices':[]}
        self.model.connection=Connection();self.model.location=1
        self.model.refresh();wait_idle(self.model)
        self.assertEqual(self.model.content_meta['label'],'test export')
        self.assertEqual(self.model.available['id'],'new')
    def test_new_location_clears_cached_selection_and_pauses(self):
        self.stage();self.model.locations=[{'id':2}]
        self.model.action('location',{'location':2})
        self.assertFalse(self.model.content);self.assertFalse((self.root/'selected.zip').exists())
        self.assertTrue(self.model.paused)
    def test_format_requires_confirmation_and_local_device(self):
        self.drives['/dev/sda1']=drive();self.model.poll()
        self.model.devices={'1':[{'id':9,'name':'TV One','folder':'TV-01'}]}
        self.model.location=1
        request={'node':'/dev/sda1','identity':'123:1','device':9,'tv':'TV-01'}
        with self.assertRaises(ValueError):self.model.action('format',request)
        with self.assertRaises(ValueError):self.model.action('format',{**request,'confirmed':True,'device':99})
        with self.assertRaises(ValueError):self.model.action('format',{**request,'confirmed':True,'tv':'TV-02'})
        def formatter(node,selected,tv):
            self.drives[node]['label']=tv
        with patch.object(backend,'format_drive',side_effect=formatter):
            self.model.action('format',{**request,'confirmed':True});wait_idle(self.model)
        self.assertTrue(self.model.result['formatted'])
        self.assertIn('No ad files loaded',self.model.result['message'])
        self.assertEqual(self.model.history[0]['operation'],'format')
        self.assertFalse(self.writes)

    def test_close_pauses_automatic_and_keeps_running_job_intact(self):
        self.model.busy=True
        self.model.mode='automatic'
        self.model.paused=False
        self.model.action('close',{})
        self.assertTrue(self.model.closed.is_set())
        self.assertTrue(self.model.paused)
        self.assertTrue(self.model.busy)
        self.model.busy=False
        with self.assertRaises(ValueError):self.model.require_idle()

    def test_http_rejects_missing_token_wrong_origin_and_host(self):
        server,token=app.server_for(self.model)
        threading.Thread(target=server.serve_forever,daemon=True).start()
        base='http://'+server.authority
        def request(path,headers=None,data=None):
            return urllib.request.urlopen(urllib.request.Request(base+path,data=data,headers=headers or {}))
        try:
            for headers in ({},{'X-Writer-Token':token,'Host':'evil.test'}):
                with self.assertRaises(urllib.error.HTTPError):request('/state',headers)
            headers={'X-Writer-Token':token}
            self.assertEqual(json.load(request('/state',headers))['mode'],'confirm')
            with self.assertRaises(urllib.error.HTTPError):request('/action',{**headers,'Origin':'https://evil.test'},b'{"action":"mode","mode":"automatic"}')
            self.assertEqual(self.model.mode,'confirm')
            self.assertEqual(json.load(request('/action',{**headers,'Origin':base},b'{"action":"mode","mode":"manual"}')),{'ok':True})
            page=request('/').read().decode();self.assertIn(token,page)
            self.assertNotIn('A'*43,page)
        finally:server.shutdown();server.server_close()


if __name__=='__main__':unittest.main()
