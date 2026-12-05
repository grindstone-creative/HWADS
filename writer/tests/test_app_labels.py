import sys
from pathlib import Path
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import app


class PlaylistLabelTests(unittest.TestCase):
    def setUp(self):
        self.record = {
            'content_version': '721c0cae4485abcdef0123456789',
            'published_playlists': [{'playlist_id': 19, 'published_version_id': 42}],
        }

    def test_playlist_id_uses_shared_content_version_not_database_numbers(self):
        self.assertEqual(app.short_playlist_id(self.record), '721c0cae4485')
        self.assertEqual(app.playlist_label('TV-01 · 60 images', self.record),
                         'TV-01 · 721c0cae4485 · 60 images')
        self.assertEqual(app.playlist_label('TV-01 · Latest · Dec 04, 2026 at 10:42 pm', self.record),
                         'TV-01 · 721c0cae4485 · Latest · Dec 04, 2026 at 10:42 pm')

    def test_legacy_records_without_content_version_do_not_show_misleading_numbers(self):
        record = {'published_playlists': [{'playlist_id': 19, 'published_version_id': 42}]}
        self.assertEqual(app.short_playlist_id(record), '')
        self.assertEqual(app.playlist_label('Saved export', record), 'Saved export')


if __name__ == '__main__':
    unittest.main()
