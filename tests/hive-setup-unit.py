import importlib.util,json,tempfile,unittest,zipfile,hashlib,sys
from pathlib import Path
from unittest.mock import patch
root=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('hive_setup',root/'plugin/hivertise/setup/hive_setup.py');setup=importlib.util.module_from_spec(spec);spec.loader.exec_module(setup)
class Tests(unittest.TestCase):
 def setUp(self):self.settings={'site_url':'https://example.test','device_id':123,'version':'0.6.13','sha256':hashlib.sha256((root/'dist/hivertise-box-0.6.13.zip').read_bytes()).hexdigest()};self.key='h'*43
 def test_input(self):
  self.assertEqual(setup.validate_settings(self.settings,self.key)['device_id'],123)
  for field,value in [('site_url','http://example.test'),('site_url','https://user:pass@example.test'),('device_id',True),('device_id',0)]:
   with self.assertRaises(ValueError):setup.validate_settings(dict(self.settings,**{field:value}),self.key)
  with self.assertRaises(ValueError):setup.validate_settings(self.settings,'bad')
 def test_unpack_and_tamper(self):
  with tempfile.TemporaryDirectory() as d:
   base=Path(d);(base/'runtime.zip').write_bytes((root/'dist/hivertise-box-0.6.13.zip').read_bytes())
   with patch.object(setup,'BASE',base):
    target=base/'extract';target.mkdir();self.assertTrue((setup.unpack(self.settings,target)/'hwads_update.py').is_file())
    (base/'runtime.zip').write_bytes(b'bad')
    with self.assertRaises(ValueError):setup.unpack(self.settings,target)
 def test_install_sequence_and_private_key(self):
  calls=[]
  class Response:
   def __enter__(self):return self
   def __exit__(self,*args):pass
   def read(self,*args):return b'{"device_id":123}'
  class Opener:
   def open(inner,request,timeout):
    self.assertEqual(request.get_header('Authorization'),'Bearer '+self.key);return Response()
  def run(args,**kwargs):calls.append(args);return type('Result',(),{'returncode':0})()
  with tempfile.TemporaryDirectory() as d,patch.object(setup.sys,'platform','linux'),patch.object(setup.os,'geteuid',return_value=1000),patch.object(setup.shutil,'which',return_value='/usr/bin/tool'),patch.object(setup.urllib.request,'build_opener',return_value=Opener()),patch.object(setup,'unpack',return_value=Path(d)),patch.object(setup.subprocess,'run',side_effect=run):
   target=Path(d)/'install';setup.install(self.settings,self.key,target);config=target/'config/device.json';self.assertEqual(config.stat().st_mode&0o777,0o600);self.assertEqual(json.loads(config.read_text())['device_key'],self.key);self.assertEqual(calls[0][0],'bash');self.assertIn('--once',calls[2]);self.assertEqual(calls[3][-1],'browser');self.assertNotIn(self.key,str(calls))
   with self.assertRaises(ValueError):setup.install(self.settings,self.key,target)
 def test_non_linux(self):
  with patch.object(setup.sys,'platform','darwin'),self.assertRaises(ValueError):setup.install(self.settings,self.key)
if __name__=='__main__':unittest.main()
