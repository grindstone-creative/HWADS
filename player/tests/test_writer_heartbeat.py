import importlib.util
import io
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch


SPEC = importlib.util.spec_from_file_location(
    'writer_control_heartbeat', Path(__file__).resolve().parents[1] / 'hwads-control.py'
)
CONTROL = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(CONTROL)


class WriterHeartbeatTest(unittest.TestCase):
    def test_post_is_scoped_to_writer_and_carries_version(self):
        connection = CONTROL.USBWriterConnection('https://example.test/a/', 22, 'A' * 43)
        with patch.object(connection.opener, 'open', return_value=io.BytesIO(b'{"ok":true}')) as send:
            connection.heartbeat()
        request = send.call_args.args[0]
        self.assertEqual(request.get_method(), 'POST')
        self.assertIn('usb-writers%2F22%2Fheartbeat', request.full_url)
        self.assertEqual(request.get_header('Authorization'), 'Bearer ' + 'A' * 43)
        from hwads_sync import VERSION
        self.assertEqual(json.loads(request.data), {'version': VERSION})

    def test_setup_persists_one_key_and_creates_desktop_and_timer(self):
        with tempfile.TemporaryDirectory() as temp:
            home = Path(temp)
            root = home / '.config/hivertise-writer'
            options = ['--site', 'https://example.test/a/', '--writer', '22']
            with (patch.object(CONTROL, 'ROOT', root),
                  patch.object(CONTROL.Path, 'home', return_value=home),
                  patch.object(CONTROL.shutil, 'which', return_value=None),
                  patch.object(CONTROL.subprocess, 'run') as run,
                  patch.object(CONTROL.getpass, 'getpass', return_value='A' * 43) as prompt,
                  patch.object(CONTROL.USBWriterConnection, 'heartbeat') as heartbeat):
                self.assertEqual(CONTROL.writer_setup_main(options), 0)
                self.assertEqual(CONTROL.writer_setup_main(options), 0)
                prompt.assert_called_once()
                self.assertEqual(CONTROL.writer_heartbeat_main(), 0)
                self.assertEqual(heartbeat.call_count, 3)
                # A normal session authenticates with the same saved key even without site/ID flags.
                with patch.object(CONTROL.USBWriterConnection, 'choose_location', return_value=None):
                    self.assertEqual(CONTROL.usb_main(['--check']), 0)
                self.assertEqual(prompt.call_count, 1)
            config = root / 'heartbeat.json'
            self.assertEqual(config.stat().st_mode & 0o777, 0o600)
            self.assertEqual(json.loads(config.read_text())['writer'], 22)
            entry = home / 'Desktop/hivertise-usb-writer.desktop'
            self.assertTrue(entry.stat().st_mode & 0o100)
            self.assertIn('Terminal=true', entry.read_text())
            self.assertIn('writer-desktop', entry.read_text())
            self.assertNotIn('A' * 43, entry.read_text())
            self.assertEqual(
                entry.read_bytes(),
                (home / '.local/share/applications/hivertise-usb-writer.desktop').read_bytes(),
            )
            timer = home / '.config/systemd/user/hivertise-writer-heartbeat.timer'
            self.assertIn('OnUnitActiveSec=60s', timer.read_text())
            self.assertIn('hivertise-writer-heartbeat.timer', run.call_args.args[0])


if __name__ == '__main__':
    unittest.main()
