import copy
import importlib.util
import json
from pathlib import Path
import stat
from types import SimpleNamespace
import unittest
from unittest.mock import patch
spec=importlib.util.spec_from_file_location('writer_format',Path(__file__).resolve().parents[1]/'format-helper.py')
helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)


class HelperTest(unittest.TestCase):
    def run_helper(self,disk,identity='8:7',initialize=True):
        disk=copy.deepcopy(disk);calls=[]
        def run(args,**kwargs):
            calls.append(args)
            if args[0].endswith('sfdisk'):
                disk['children']=[{'name':'/dev/sdz1','type':'part','fstype':None,'mountpoints':[]}]
        with patch.object(helper.os,'geteuid',return_value=0),patch.object(helper.os,'stat',return_value=SimpleNamespace(st_mode=stat.S_IFBLK,st_rdev=8)),patch.object(Path,'read_text',return_value='7'),patch.object(helper.subprocess,'check_output',side_effect=lambda *a,**k:json.dumps({'blockdevices':[disk]})),patch.object(helper.subprocess,'run',side_effect=run):
            helper.format_partition('/dev/sdz',identity,'TV-01','initialize' if initialize else 'format')
        return calls
    def test_blank_usb_gets_partition_then_fat_label(self):
        calls=self.run_helper({'name':'/dev/sdz','type':'disk','tran':'usb','rm':True,'fstype':None,'mountpoints':[]})
        self.assertTrue(any(x[0].endswith('sfdisk') for x in calls))
        self.assertIn(['/usr/sbin/mkfs.vfat','-F','32','-n','TV-01','/dev/sdz1'],calls)
    def test_internal_disk_and_identity_swap_refused(self):
        for extra,identity in [({'tran':'sata'},'8:7'),({'rm':False},'8:7'),({},'8:8'),({'mountpoints':['/']},'8:7'),({'children':[{'name':'/dev/sdz1'}]},'8:7')]:
            with self.subTest(extra=extra),self.assertRaises(ValueError):
                self.run_helper({'name':'/dev/sdz','type':'disk','tran':'usb','rm':True,'fstype':None,'mountpoints':[],**extra},identity)
    def test_injection_labels_never_reach_commands(self):
        with patch.object(helper.os,'geteuid',return_value=0),patch.object(helper.subprocess,'run') as run:
            with self.assertRaises(ValueError):helper.format_partition('/dev/sdz','8:7','TV-01;rm')
            run.assert_not_called()

if __name__=='__main__':unittest.main()
