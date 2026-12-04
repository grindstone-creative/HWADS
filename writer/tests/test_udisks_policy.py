import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from configure_udisks import configure


class UDisksPolicyTests(unittest.TestCase):
    def test_new_config_keeps_builtin_vfat_allowlist_and_adds_offset(self):
        with tempfile.TemporaryDirectory() as tmp:
            target = Path(tmp) / 'udisks' / 'mount_options.conf'
            self.assertTrue(configure(target))
            text = target.read_text()
            self.assertIn('[defaults]', text)
            self.assertIn('vfat_allow=uid=$UID,gid=$GID,flush,utf8,shortname,umask,dmask,fmask,codepage,iocharset,usefree,showexec,time_offset', text)
            self.assertFalse(configure(target))

    def test_existing_settings_comments_and_allowlist_are_preserved(self):
        with tempfile.TemporaryDirectory() as tmp:
            target = Path(tmp) / 'mount_options.conf'
            target.write_text('[defaults]\n# keep this\nallow=ro,rw\nvfat_allow=uid=$UID,gid=$GID,flush,custom_option\n\n[exfat]\nexfat_allow=umask\n')
            self.assertTrue(configure(target))
            text = target.read_text()
            self.assertIn('# keep this\nallow=ro,rw', text)
            self.assertIn('vfat_allow=uid=$UID,gid=$GID,flush,custom_option,time_offset', text)
            self.assertIn('[exfat]\nexfat_allow=umask', text)
            self.assertEqual(target.with_name('mount_options.conf.pre-usb-writer').read_text().count('vfat_allow='), 1)

    def test_existing_offset_value_is_not_duplicated(self):
        with tempfile.TemporaryDirectory() as tmp:
            target = Path(tmp) / 'mount_options.conf'
            target.write_text('[defaults]\nvfat_allow=showexec,time_offset=0\n')
            self.assertFalse(configure(target))
            self.assertEqual(target.read_text().count('time_offset'), 1)


if __name__ == '__main__':
    unittest.main()
