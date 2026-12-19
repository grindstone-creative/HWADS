import hashlib
import json
import os
import time
from pathlib import Path
import sys
import tempfile
from threading import Thread
import unittest
from urllib.error import HTTPError
from urllib.request import urlopen

PLAYER = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(PLAYER))
from hwads_browser import LocalServer
from hwads_sync import Sync, atomic_json


class PlacementPhotosTest(unittest.TestCase):
    def test_offline_album_media_stays_available_to_the_player(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            client = Sync(dict(site_url='https://example.test', device_id=1, device_key='test'), root)
            photos = []
            for body in [b'cover photo', b'next photo']:
                digest = hashlib.sha256(body).hexdigest()
                path = client.media / (digest + '.jpg')
                path.write_bytes(body)
                old = time.time() - 90000
                os.utime(path, (old, old))
                photos.append(dict(sha256=digest, mime='image/jpeg', bytes=len(body), width=1920, height=1080))
            placement = dict(photos[0], placement_id=14, duration_seconds=8, photos=photos)
            rows = client.cache_items(dict(version_id=3, items=[placement]))
            self.assertEqual(len(rows), 1)
            self.assertEqual(rows[0]['photo_files'], [photo['sha256'] + '.jpg' for photo in photos])
            atomic_json(client.active_path, dict(primary=rows, house=[]))
            client.purge()
            with LocalServer(root, PLAYER / 'browser', screensaver=True) as server:
                thread = Thread(target=server.serve_forever, daemon=True)
                thread.start()
                try:
                    base = f'http://127.0.0.1:{server.server_port}/{server.token}/'
                    with urlopen(base + 'playlist', timeout=3) as response:
                        playback = json.load(response)
                    self.assertEqual(len(playback), 1)
                    self.assertEqual(playback[0]['placement_id'], 14)
                    with urlopen(base + playback[0]['photos'][1]['url'], timeout=3) as response:
                        self.assertEqual(response.read(), b'next photo')
                    with self.assertRaises(HTTPError) as denied:
                        urlopen(base + 'media/unknown.jpg', timeout=3)
                    self.assertEqual(denied.exception.code, 404)
                finally:
                    server.shutdown()
                    thread.join(3)

    def test_per_photo_qr_and_optional_creative_id_survive_sync(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            client = Sync(dict(site_url='https://example.test', device_id=1, device_key='test'), root)
            photos = []
            for number in [1, 2]:
                body = f'photo {number}'.encode()
                digest = hashlib.sha256(body).hexdigest()
                (client.media / (digest + '.jpg')).write_bytes(body)
                photos.append(dict(sha256=digest, mime='image/jpeg', bytes=len(body), width=1920, height=1080,
                                   qr_url=f'https://example.test/photos/{number}'))
            photos[1]['variant_id'] = 42
            item = dict(photos[0], placement_id=14, duration_seconds=8, photos=photos)
            rows = client.cache_items(dict(version_id=3, items=[item]))
            self.assertEqual(rows[0]['photo_metadata'], [
                {'qr_url': photos[0]['qr_url']},
                {'qr_url': photos[1]['qr_url'], 'variant_id': 42},
            ])
