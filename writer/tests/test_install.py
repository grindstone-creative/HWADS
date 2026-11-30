import sys
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import shortcut

class InstallTest(unittest.TestCase):
    def test_graphical_shortcut_and_existing_timer_use_new_installation(self):
        with tempfile.TemporaryDirectory() as name:
            home=Path(name)
            (home/'Desktop').mkdir()
            old=home/'Desktop/hivertise-usb-writer.desktop'
            old.write_text('Name=Hivertise USB Writer\nExec=/usr/bin/python3 /opt/hivertise-writer/app.py\n')
            with patch.object(shortcut.shutil,'which',side_effect=lambda x:'/usr/bin/systemctl' if x=='systemctl' else None),patch.object(shortcut.subprocess,'run') as run:
                shortcut.install(home,launch=False)
            entry=(home/'Desktop/usb-writer.desktop').read_text()
            self.assertIn('Name=USB Writer',entry)
            self.assertFalse(old.exists())
            self.assertTrue(list((home/'.local/share/hivertise-writer/launcher-backups').glob('*.desktop')))
            self.assertIn('Type=Link',entry)
            self.assertIn('URL=/usr/local/share/applications/usb-writer.desktop',entry)
            self.assertNotIn('Exec=',entry)
            self.assertIn('Terminal=false',(home/'.local/share/applications/usb-writer.desktop').read_text())
            unit=(home/'.config/systemd/user/hivertise-writer-heartbeat.service').read_text()
            self.assertIn('/opt/hivertise-writer/runtime/hwads-control.py writer-heartbeat',unit)
            self.assertIn('OnUnitActiveSec=60s',(home/'.config/systemd/user/hivertise-writer-heartbeat.timer').read_text())
            self.assertEqual(run.call_count,2)

if __name__=='__main__':unittest.main()
