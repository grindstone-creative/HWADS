import hashlib
import importlib.util
import json
from pathlib import Path
import sys
import tempfile
from threading import Thread
import unittest
from unittest.mock import Mock, patch
from urllib.request import Request, urlopen

PLAYER = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(PLAYER))
from hwads_browser import LocalServer, STOP
from hwads_player import items

spec = importlib.util.spec_from_file_location('writer_control', PLAYER / 'hwads-control.py')
control = importlib.util.module_from_spec(spec)
spec.loader.exec_module(control)


class WriterScreensaverTests(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        root = patch.object(control, 'ROOT', self.root)
        root.start()
        self.addCleanup(root.stop)
        self.connection = Mock()
        self.config = dict(site='https://example.test', writer=22, key='A'*43, location=2, playlist=3)

    def test_usb_operation_holds_both_inhibitors(self):
        with control.inhibit():
            with control.lock('usb', wait=False) as usb:
                self.assertFalse(usb)
            with control.lock('screensaver-display', wait=False) as display:
                self.assertFalse(display)
        with control.lock('usb', wait=False) as usb:
            self.assertTrue(usb)

    def test_defaults_and_selection_specific_cache(self):
        self.assertEqual(control.settings(), {
            'enabled': False, 'timeout': 300, 'audio': False, 'display': '', 'blank': 0
        })
        old = control.cache_root(self.config)
        self.assertNotEqual(old, control.cache_root(dict(self.config, playlist=4)))
        self.assertNotEqual(old, control.cache_root(dict(self.config, key='B'*43)))

    def test_cached_media_is_reused_in_order_and_survives_failed_refresh(self):
        media = self.root / 'media'
        media.mkdir()
        manifest = dict(schema=1, playlist_id=3, version_id=5, analytics_grant='forbidden', items=[])
        for number in (2, 1):
            body = bytes([number])
            digest = hashlib.sha256(body).hexdigest()
            (media / (digest + '.jpg')).write_bytes(body)
            manifest['items'].append(dict(mime='image/jpeg', bytes=1, sha256=digest,
                                          placement_id=number, duration_seconds=8, qr_enabled=True,
                                          qr_url='https://example.test/destination'))
        self.connection.json.return_value = manifest
        with patch('hwads_sync.OPENER.open', side_effect=AssertionError('Existing cache must be reused')):
            self.assertTrue(control.sync_playlist(self.connection, self.config, self.root))
        self.connection.json.assert_called_once_with('/2/screensaver/3')
        rows = items(self.root)
        self.assertEqual([item['placement_id'] for item in rows], [2, 1])
        self.assertTrue(all(item['analytics_grant'] == '' for item in rows))
        self.assertTrue(all(item['qr_url'] == 'https://example.test/destination' for item in rows))
        manifest['items'][1]['sha256'] = 'invalid'
        with self.assertRaises(ValueError):
            control.sync_playlist(self.connection, self.config, self.root)
        self.assertEqual(items(self.root), rows)

    def test_screensaver_server_drops_analytics_and_accepts_wake(self):
        STOP.clear()
        self.addCleanup(STOP.clear)
        with patch('hwads_browser.Recorder', side_effect=AssertionError('Screensaver opened analytics')):
            server = LocalServer(self.root, PLAYER / 'browser', screensaver=True)
        worker = Thread(target=server.serve_forever, daemon=True)
        worker.start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        base = f'http://127.0.0.1:{server.server_port}'
        for endpoint, code in [('events', 202), ('wake', 200)]:
            request = Request(f'{base}/{server.token}/{endpoint}', json.dumps({}).encode(),
                              headers={'Origin': base, 'Content-Type': 'application/json'})
            with urlopen(request, timeout=3) as response:
                self.assertEqual(response.status, code)
        self.assertTrue(STOP.is_set())


if __name__ == '__main__':
    unittest.main()
