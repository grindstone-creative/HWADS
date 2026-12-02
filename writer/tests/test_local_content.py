from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from test_writer import backend, exported
import local_content


class LocalContentTest(unittest.TestCase):
    def test_existing_export_passes_through(self):
        with tempfile.TemporaryDirectory() as root:
            path = Path(root) / 'export.zip'
            path.write_bytes(exported())
            self.assertEqual(local_content.read_export('zip', [path]), exported())

    def test_prepared_folders_preserve_tv_and_file_number(self):
        with tempfile.TemporaryDirectory() as root:
            folder = Path(root) / 'TV-03'
            folder.mkdir()
            (folder / '.DS_Store').touch()
            jpeg = b'\xff\xd8fixture\xff\xd9'
            (folder / '001.jpg').write_bytes(jpeg)
            expected = {'TV-03': {'001.jpg': jpeg}}
            self.assertEqual(backend.archive_data(local_content.read_export('folder', [root])), expected)
            self.assertEqual(backend.archive_data(local_content.read_export('folder', [folder])), expected)

    def test_loose_images_are_numbered_in_filename_order(self):
        with tempfile.TemporaryDirectory() as root:
            files = [Path(root) / name for name in ('b.jpeg', 'a.jpg')]
            for path in files:
                path.write_bytes(b'\xff\xd8' + path.name.encode() + b'\xff\xd9')
            archive = backend.archive_data(local_content.read_export('images', files, 'TV-02'))
            self.assertEqual(archive, {'TV-02': {'001.jpg': files[1].read_bytes(), '002.jpg': files[0].read_bytes()}})

    def test_oversize_selection_is_rejected(self):
        with tempfile.TemporaryDirectory() as root, patch.object(local_content, 'LIMIT', 4):
            path = Path(root) / 'oversized.jpg'
            path.write_bytes(b'12345')
            for kind in ('zip', 'images'):
                with self.assertRaisesRegex(ValueError, 'no larger'):
                    local_content.read_export(kind, [path], 'TV-01')
