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
        self.model=backend.Writer(self.root,detector=lambda:dict(self.drives),write=lambda *args, **kwargs:self.writes.append(args))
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
    def test_published_manifest_must_match_saved_export_and_legacy_remains_readable(self):
        import hashlib
        row={'id':'a'*32,'device_id':9,'created_at':'2026-12-04T18:00:00Z','content_version':'b'*64,
             'export_fingerprint':'c'*64,'published_playlist_fingerprint':'d'*64,
             'published_playlists':[{'playlist_id':4,'published_version_id':17,'placement_ids':[23]}],
             'placement_ids':[23],'filters':{'orientation':'horizontal'}}
        manifest={'schema':1,'export_id':row['id'],'device_id':9,'created_at':row['created_at'],
                  'content_version':row['content_version'],'export_fingerprint':row['export_fingerprint'],
                  'published_playlist_fingerprint':row['published_playlist_fingerprint'],
                  'published_playlists':row['published_playlists'],'playlist_ids':[4],
                  'published_version_ids':[17],'placement_ids':[23],'filters':row['filters']}
        raw=exported()
        archive=io.BytesIO()
        with zipfile.ZipFile(io.BytesIO(raw)) as source,zipfile.ZipFile(archive,'w',zipfile.ZIP_STORED) as target:
            for name in source.namelist():target.writestr(name,source.read(name))
            target.writestr('adpoc-export.json',json.dumps(manifest,separators=(',',':')))
        backend.verify_export_manifest(archive.getvalue(),row)
        self.assertEqual(list(backend.archive_data(archive.getvalue())['TV-01']),['001.jpg'])
        manifest['published_version_ids']=[16]
        with zipfile.ZipFile(archive,'w',zipfile.ZIP_STORED) as target:
            target.writestr('TV-01/001.jpg',b'\xff\xd8fixture\xff\xd9')
            target.writestr('adpoc-export.json',json.dumps(manifest,separators=(',',':')))
        with self.assertRaisesRegex(ValueError,'does not match'):
            backend.verify_export_manifest(archive.getvalue(),row)
        backend.verify_export_manifest(raw,{'id':'old','content_version':'old'})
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
        def fail(*args, **kwargs):self.writes.append(args);raise ValueError('removed')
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
    def test_combined_tv_version_selection_persists_without_downloading(self):
        self.model.location=1
        self.model.devices={'1':[{'id':9,'name':'TV One'}]}
        self.model.catalogs=[{'device':9,'history':[{'id':'a'*32}]}]
        with patch.object(self.model, 'download') as download:
            self.model.action('select_write_source',{'source':'website','device':9,'export':'a'*32})
            download.assert_not_called()
        saved=backend.Writer(self.root)
        self.assertEqual(saved.selected_device,9)
        self.assertEqual(saved.selected_exports,{'9':'a'*32})
        with self.assertRaises(ValueError):
            self.model.action('select_write_source',{'source':'website','device':9,'export':'b'*32})
        with patch.object(self.model, 'download') as download:
            self.model.action('select_write_source',{'source':'website','device':9,'export':'latest'})
            download.assert_not_called()
        self.assertEqual(self.model.state()['selected_exports']['9'],'latest')

    def test_combined_selector_can_choose_existing_local_files(self):
        self.stage()
        self.model.action('select_write_source',{'source':'local','device':0,'export':'TV-01'})
        self.assertEqual(self.model.state()['selected_local'],'TV-01')
        saved=backend.Writer(self.root)
        self.assertEqual(saved.selected_local,'TV-01')
        with self.assertRaisesRegex(ValueError,'no longer available'):
            self.model.action('select_write_source',{'source':'local','device':0,'export':'TV-02'})

    def test_refresh_does_not_activate_content(self):
        self.stage()
        class Connection:
            def json(_,path):return{'devices':[{'id':9,'name':'TV One'}]}
            def request(_,path,data):return io.BytesIO(json.dumps({'device':9,'history':[{'id':'new'}]}).encode())
        self.model.connection=Connection();self.model.location=1
        self.model.refresh();wait_idle(self.model)
        self.assertEqual(self.model.content_meta['label'],'test export')
        self.assertEqual(self.model.catalogs[0]['history'][0]['id'],'new')
    def delivery_connection(self, corrupt=False, stale=False):
        import hashlib
        raw = exported()
        row = {'id': 'a' * 32, 'folder': 'TV-01', 'bytes': len(raw),
               'sha256': hashlib.sha256(raw).hexdigest(), 'content_version': 'b' * 64}

        class Connection:
            def __init__(self):
                self.stale = stale
                self.downloads = []
                self.history = [row]

            def json(self, path):
                return {'devices': [{'id': 9, 'name': 'TV One'}]}

            def request(self, path, data):
                if data['operation'] == 'catalog':
                    catalog = {'device': 9, 'title': 'TV One', 'history': self.history, 'needs_generation': self.stale}
                    return io.BytesIO(json.dumps(catalog).encode())
                self.downloads.append(data['export'])
                return io.BytesIO(b'corrupt' if corrupt else raw)

        self.model.connection = Connection()
        self.model.credentials = {'site': 'https://example.test', 'writer': 22}
        self.model.location = 1
        return row

    def test_download_latest_prepares_stale_export_and_does_not_touch_usb(self):
        row = self.delivery_connection(stale=True)
        connection = self.model.connection
        connection.history = []
        self.model.mode = 'automatic'
        self.model.paused = False

        def generate(entries):
            self.assertEqual([entry['device'] for entry in entries], [9])
            connection.stale = False
            connection.history = [row]

        with patch.object(self.model, 'generate_exports', side_effect=generate) as prepare:
            self.model.action('download', {'device': 9})
            wait_idle(self.model)
            self.assertFalse(self.model.connection_error)
            prepare.assert_called_once()
            self.assertTrue(self.model.paused)
            self.assertEqual(self.model.content_meta['versions']['9']['export'], row['id'])
            self.assertEqual(connection.downloads, [row['id']])
            self.assertFalse(self.writes)
            self.model.action('download', {'device': 9})
            wait_idle(self.model)
            prepare.assert_called_once()
            self.assertEqual(connection.downloads, [row['id']])
            self.assertIn('already on this Writer', self.model.notice)

    def test_check_updates_downloads_only_missing_or_changed_tvs(self):
        import hashlib
        first = self.delivery_connection()
        raw_second = exported('TV-02/001.jpg', b'\xff\xd8second TV\xff\xd9')
        second = {**first, 'id': 'b' * 32, 'folder': 'TV-02', 'bytes': len(raw_second),
                  'sha256': hashlib.sha256(raw_second).hexdigest()}
        newest = {**first, 'id': 'd' * 32}
        connection = self.model.connection
        initial_request = connection.request
        device_rows = [{'id': 9, 'name': 'TV One'}, {'id': 10, 'name': 'TV Two'}, {'id': 11, 'name': 'TV Three'}]
        connection.json = lambda path: {'devices': device_rows}

        def request(path, data):
            if data['device'] == 9:
                return initial_request(path, data)
            if data['operation'] == 'catalog':
                entry = {'device': data['device'], 'title': 'TV Two', 'history': [second], 'needs_generation': False}
                if data['device'] == 11:
                    entry.update(title='TV Three', history=[], error='No published playlists')
                return io.BytesIO(json.dumps(entry).encode())
            self.assertEqual(data['device'], 10)
            connection.downloads.append(data['export'])
            return io.BytesIO(raw_second)

        connection.request = request
        self.model.action('check_updates', {})
        wait_idle(self.model)
        self.assertEqual(connection.downloads, [first['id'], second['id']])
        self.assertIn('TV Three', self.model.notice)
        connection.history = [newest, first]
        self.model.action('check_updates', {})
        wait_idle(self.model)
        self.assertEqual(connection.downloads, [first['id'], second['id'], newest['id']])
        self.assertEqual(self.model.content_meta['versions']['9']['export'], newest['id'])
        self.assertEqual(self.model.content_meta['versions']['10']['export'], second['id'])
        self.model.action('check_updates', {})
        wait_idle(self.model)
        self.assertEqual(connection.downloads, [first['id'], second['id'], newest['id']])
        self.model.action('download', {'device': 9, 'export': first['id']})
        wait_idle(self.model)
        self.assertEqual(connection.downloads, [first['id'], second['id'], newest['id'], first['id']])
        self.assertEqual(self.model.content_meta['versions']['9']['export'], first['id'])
        self.assertEqual(self.model.content_meta['versions']['10']['export'], second['id'])
        reopened = backend.Writer(self.root)
        self.assertEqual(set(reopened.content), {'TV-01', 'TV-02'})
        self.assertEqual(reopened.selected_exports, {'9': first['id'], '10': 'latest'})
        self.assertFalse(self.model.connection_error)
        self.assertFalse(self.writes)

    def test_explicit_saved_playlist_download_skips_generation(self):
        latest = self.delivery_connection(stale=True)
        old = {**latest, 'id': 'c' * 32}
        self.model.connection.history.append(old)
        with patch.object(self.model, 'generate_exports') as prepare:
            self.model.action('download', {'device': 9, 'export': old['id']})
            wait_idle(self.model)
            prepare.assert_not_called()
        self.assertFalse(self.model.connection_error)
        self.assertEqual(self.model.connection.downloads, [old['id']])
        self.assertEqual(self.model.content_meta['versions']['9']['export'], old['id'])
    def test_automatic_mode_rejects_a_historical_published_version(self):
        self.stage();self.model.mode='automatic';self.model.paused=False
        self.model.location=1;self.model.devices={'1':[{'id':9}]}
        self.model.catalogs=[{'device':9,'published_playlist_fingerprint':'current-fingerprint','export_version':'new'}]
        self.model.content_meta={'devices':{'9':'TV-01'},'versions':{'9':{'published_playlist_fingerprint':'old-fingerprint','export_version':'old'}}}
        self.drives['/dev/sda1']=drive()
        token=backend.enrollment(self.drives['/dev/sda1']);self.model.enrolled[token]='TV-01'
        self.model.config['drive_assignments']={token:{'device':9,'tv':'TV-01'}}
        with self.assertRaisesRegex(ValueError,'older published playlist'):
            self.model.start('/dev/sda1','TV-01','123:1',automatic=True)
        self.assertFalse(self.writes)

    def test_download_reports_downloaded_only_and_write_reports_installed(self):
        self.delivery_connection();self.model.download(9);wait_idle(self.model)
        self.assertEqual([x['state'] for x in self.model.receipts],['downloaded'])
        self.drives['/dev/sda1']=drive();self.model.poll()
        self.model.action('write',{'node':'/dev/sda1','tv':'TV-01','identity':'123:1','confirmed':True});wait_idle(self.model)
        self.assertEqual([x['state'] for x in self.model.receipts],['downloaded','installed'])
    def test_verified_matching_drive_does_not_report_new_install(self):
        self.delivery_connection();self.model.download(9);wait_idle(self.model)
        self.model.write = lambda *args, **kwargs: {'unchanged': True, 'receipt': {}}
        self.drives['/dev/sda1'] = drive()
        self.model.poll()
        self.model.action('write', {'node': '/dev/sda1', 'tv': 'TV-01', 'identity': '123:1', 'confirmed': True})
        wait_idle(self.model)
        self.assertTrue(self.model.result['unchanged'])
        self.assertEqual(self.model.history[0]['operation'], 'unchanged')
        self.assertEqual([x['state'] for x in self.model.receipts], ['downloaded'])

    def test_corrupt_download_keeps_previous_selection_and_reports_no_install(self):
        self.stage();before=self.model.content_meta.copy();self.delivery_connection(corrupt=True)
        self.model.download(9);wait_idle(self.model)
        self.assertEqual(self.model.content_meta,before);self.assertFalse(self.model.receipts)
    def test_failed_physical_write_is_never_reported_installed(self):
        self.delivery_connection();self.model.download(9);wait_idle(self.model)
        self.model.write=lambda *args, **kwargs: (_ for _ in ()).throw(ValueError('simulated readback failure'))
        self.drives['/dev/sda1']=drive();self.model.poll()
        self.model.action('write',{'node':'/dev/sda1','tv':'TV-01','identity':'123:1','confirmed':True});wait_idle(self.model)
        self.assertEqual([x['state'] for x in self.model.receipts],['downloaded','failed'])
    def test_generation_denies_unlisted_device_before_network_request(self):
        self.model.location=1;self.model.devices={'1':[{'id':9}]}
        with self.assertRaises(ValueError):self.model.delivery({'device':999,'operation':'plan'})
    def test_two_digit_device_labels_are_supported(self):
        self.model.stage(exported('TV-10/001.jpg'),{'label':'ten devices','location':1})
        self.assertIn('TV-10',self.model.content)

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


if __name__=='__main__':unittest.main()
