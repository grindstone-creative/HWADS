import sys
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import backend


class DriveCopyTest(unittest.TestCase):
    def exercise(self, corrupt=False, removed=False):
        with tempfile.TemporaryDirectory() as name:
            root=Path(name)
            selected={'identity':(root.stat().st_dev,'1'),'size':16_000_000,'mount':None}
            current=dict(selected)
            calls=[]
            def run(args,**kwargs):
                calls.append(args)
                if args[1]=='mount':current['mount']=str(root)
                if args[1]=='unmount':current['mount']=None
            def format(*args):calls.append(['format']);current['fstype']='vfat'
            phases=[]
            def progress(phase,n):
                phases.append(phase)
                if corrupt and phase.startswith('Verifying'):(root/'001.jpg').write_bytes(b'corrupt')
                if removed and phase.startswith('Verifying'):current['identity']=(selected['identity'][0],'2')
            with patch.object(backend.subprocess,'run',side_effect=run),patch.object(Path,'is_mount',return_value=True),patch.object(backend,'fat_time_offset',return_value=-360):
                if corrupt:
                    with self.assertRaisesRegex(ValueError,'Verification failed'):
                        backend.write_drive('/dev/sda1',selected,'TV-01',{'001.jpg':b'abc'},progress,lambda:{'/dev/sda1':current},format)
                elif removed:
                    # Removal before a verification callback must also be caught
                    # before the operation can publish success.
                    with self.assertRaises(ValueError):
                        backend.write_drive('/dev/sda1',selected,'TV-01',{'001.jpg':b'abc'},progress,lambda:{'/dev/sda1':current},format)
                    self.assertFalse(any(x[:2]==['udisksctl','unmount'] for x in calls))
                else:
                    backend.write_drive('/dev/sda1',selected,'TV-01',{'001.jpg':b'abc'},progress,lambda:{'/dev/sda1':current},format)
                    self.assertEqual((root/'001.jpg').read_bytes(),b'abc')
                    self.assertEqual(phases[-1],'Verified')
                    self.assertIn(['udisksctl','mount','-b','/dev/sda1','--options','time_offset=-360'],calls)
                    self.assertIsNone(current['mount'])
                if corrupt or removed:self.assertNotIn('Verified',phases)
    def test_copy_readback_and_unmount(self):self.exercise()
    def test_corruption_never_reports_success(self):self.exercise(corrupt=True)
    def test_removal_does_not_unmount_replacement(self):self.exercise(removed=True)


if __name__=='__main__':unittest.main()
