import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

from test_writer import backend


class DriveReceiptTest(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.root = Path(self.directory.name)
        self.node = '/dev/sda1'
        self.drive = {'identity': (self.root.stat().st_dev, '1'), 'size': 16_000_000,
                      'fstype': 'vfat', 'label': 'TV-02', 'mount': None}
        self.calls = []
        self.phases = []
        self.files = {f'{n:03}.jpg': f'JPEG {n:02}'.encode() for n in range(1, 61)}
        for name, raw in self.files.items():
            (self.root / name).write_bytes(raw)
        for mock in (patch.object(backend.subprocess, 'run', side_effect=self.udisks),
                     patch.object(Path, 'is_mount', return_value=True)):
            mock.start()
            self.addCleanup(mock.stop)

    def udisks(self, command, **kwargs):
        self.calls.append(command)
        if command[1] == 'mount':
            self.drive['mount'] = str(self.root)
        elif command[1] == 'unmount':
            self.drive['mount'] = None

    def format(self, *_):
        self.calls.append(['format'])
        for path in self.root.iterdir():
            path.unlink()

    def write(self, files=None, source=None, tv='TV-02'):
        return backend.write_drive(
            self.node, dict(self.drive), tv, self.files if files is None else files,
            lambda phase, _: self.phases.append(phase), lambda: {self.node: dict(self.drive)}, self.format,
            source=source, automatic=True,
        )

    def test_all_60_match_on_receiptless_drive_adds_only_receipt(self):
        original = {path.name: (path.stat().st_mtime_ns, path.read_bytes()) for path in self.root.iterdir()}
        result = self.write(source={'content_version': 'd' * 64})
        self.assertTrue(result['unchanged'])
        self.assertEqual(self.calls, [
            ['udisksctl', 'mount', '-b', self.node, '--options', 'ro,time_offset=-360'],
            ['udisksctl', 'unmount', '-b', self.node],
            ['udisksctl', 'mount', '-b', self.node, '--options', 'time_offset=-360'],
            ['udisksctl', 'unmount', '-b', self.node],
        ])
        self.assertEqual({path.name: (path.stat().st_mtime_ns, path.read_bytes()) for path in self.root.glob('*.jpg')}, original)
        receipt = self.root / backend.DRIVE_RECEIPT
        self.assertIn('verified_at', result['receipt'])
        self.assertNotIn('written_at', result['receipt'])
        self.assertEqual(result['receipt']['content_version'], 'd' * 64)
        written = (receipt.stat().st_mtime_ns, receipt.read_bytes())
        self.calls.clear()
        self.assertTrue(self.write()['unchanged'])
        self.assertEqual(len(self.calls), 2)
        self.assertEqual((receipt.stat().st_mtime_ns, receipt.read_bytes()), written)

    def test_same_slide_one_and_sizes_but_changed_slide_37_rewrites_once(self):
        new = {**self.files, '037.jpg': b'NEW  37'}
        source = {'device': 12, 'location': 5, 'content_version': 'b' * 64}
        self.assertEqual(len(new['037.jpg']), len(self.files['037.jpg']))
        self.assertFalse(self.write(new, source)['unchanged'])
        self.assertEqual(self.calls.count(['format']), 1)
        self.assertEqual((self.root / '001.jpg').read_bytes(), self.files['001.jpg'])
        self.assertEqual((self.root / '037.jpg').read_bytes(), b'NEW  37')
        receipt = json.loads((self.root / backend.DRIVE_RECEIPT).read_text())
        self.assertEqual(receipt['content_version'], 'b' * 64)
        self.assertEqual(receipt['tv'], 'TV-02')
        self.assertIn('written_at', receipt)
        self.assertEqual(receipt['file_count'], 60)
        self.assertEqual(receipt['files'], sorted(self.files))
        self.drive['identity'] = (self.drive['identity'][0], '2')
        selected = {**source, 'content_version': 'c' * 64}
        result = self.write(new, selected)
        self.assertTrue(result['unchanged'])
        self.assertEqual(result['receipt'], receipt)
        self.assertEqual(self.calls.count(['format']), 1)

    def test_receipt_cannot_hide_corrupt_last_slide(self):
        source = {'device': 12, 'location': 5}
        self.write({**self.files, '060.jpg': b'NEW  60'}, source)
        (self.root / '060.jpg').write_bytes(b'BAD  60')
        self.assertFalse(self.write({**self.files, '060.jpg': b'NEW  60'}, source)['unchanged'])
        self.assertEqual(self.calls.count(['format']), 2)

    def test_wrong_tv_receipt_stops_automatic_erasure(self):
        receipt = {'schema': 1, 'tv': 'TV-01', 'fingerprint': 'a' * 64}
        (self.root / backend.DRIVE_RECEIPT).write_text(json.dumps(receipt))
        with self.assertRaisesRegex(ValueError, 'different TV'):
            self.write()
        self.assertNotIn(['format'], self.calls)
        self.assertIsNone(self.drive['mount'])

    def test_matching_label_cannot_override_receipt_property(self):
        receipt = {'schema': 1, 'tv': 'TV-02', 'location': 4, 'fingerprint': 'a' * 64}
        (self.root / backend.DRIVE_RECEIPT).write_text(json.dumps(receipt))
        with self.assertRaisesRegex(ValueError, 'different TV or property'):
            self.write(source={'location': 5})
        self.assertNotIn(['format'], self.calls)

    def test_receipt_for_two_digit_tv_labels_is_kept(self):
        self.drive['label'] = 'TV-42'
        new = {**self.files, '060.jpg': b'NEW  60'}
        first = self.write(new, tv='TV-42')
        second = self.write(new, tv='TV-42')
        self.assertTrue(second['unchanged'])
        self.assertEqual(second['receipt'], first['receipt'])

    def test_failed_read_only_mount_stops_before_erasing(self):
        with patch.object(backend.subprocess, 'run', side_effect=subprocess.CalledProcessError(1, 'udisksctl')):
            with self.assertRaises(subprocess.CalledProcessError):
                self.write()
        self.assertNotIn(['format'], self.calls)
        self.assertEqual((self.root / '060.jpg').read_bytes(), self.files['060.jpg'])

    def test_vfat_timezone_option_is_not_sent_to_other_filesystems(self):
        self.drive['fstype'] = 'ntfs'
        self.write()
        self.assertFalse(any('time_offset=' in str(call) for call in self.calls))

    def test_extra_playable_file_is_not_current(self):
        (self.root / '061.jpg').write_bytes(b'extra')
        self.assertFalse(self.write()['unchanged'])
        self.assertFalse((self.root / '061.jpg').exists())
