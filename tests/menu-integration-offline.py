"""Real WordPress-generated published payloads + rendered media through production sync.
Only the TLS transport is replaced by the browser-fetched local fixture bytes.
"""
import copy,hashlib,io,json,sys,tempfile,unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'player'))
import hwads_sync as sync
import hwads_player as player
class Response(io.BytesIO):
 def __enter__(self):return self
 def __exit__(self,*_):self.close()
class MenuOffline(unittest.TestCase):
 def test_menu_revisions_sync_and_survive_connection_loss(self):
  fixtures=Path('/private/tmp/menu-sync-fixture')
  for output in ['landscape','portrait']:
   with self.subTest(output=output),tempfile.TemporaryDirectory() as root:
    initial=json.loads((fixtures/('initial-'+output+'.json')).read_text());client=sync.Sync({'site_url':'https://menu-fixture.test','device_id':initial['device_id'],'device_key':'a'*43},root)
    def activate(phase,fail_download=False):
     payload=json.loads((fixtures/(phase+'-'+output+'.json')).read_text())
     for item in payload['primary']['items']:item['url']='https://menu-fixture.test/'+item['sha256']+'.png'
     def download(request,**kwargs):
      self.assertFalse(request.has_header('Authorization'))
      if fail_download:raise OSError('connection lost during image download')
      return Response((fixtures/Path(request.full_url).name).read_bytes())
     with patch.object(sync,'request',return_value=(payload,'"'+phase+'"')),patch.object(sync.OPENER,'open',side_effect=download):client.sync()
     return payload
    activate('initial');old=client.active_path.read_bytes();oldrows=player.items(Path(root));self.assertTrue(oldrows);self.assertEqual(oldrows[0]['duration'],17)
    with patch.object(sync,'request',side_effect=OSError('offline')):
     with self.assertRaises(OSError):client.sync()
    self.assertEqual(client.active_path.read_bytes(),old);self.assertTrue(player.media_path(Path(root),player.items(Path(root))[0]).is_file())
    if output=='portrait':
     activate('pending');self.assertEqual(json.loads(client.active_path.read_text())['primary'][0]['file'],oldrows[0]['file'])
    with self.assertRaises(OSError):activate('approved',True)
    self.assertTrue(player.media_path(Path(root),player.items(Path(root))[0]).is_file());activate('approved');new=player.items(Path(root))[0];self.assertNotEqual(new['file'],oldrows[0]['file']);self.assertEqual(new['width'],1080 if output=='portrait' else 1920)
    with patch.object(sync,'request',side_effect=OSError('offline again')):
     with self.assertRaises(OSError):client.sync()
    self.assertTrue(player.media_path(Path(root),player.items(Path(root))[0]).is_file())
    self.assertEqual(hashlib.sha256(player.media_path(Path(root),new).read_bytes()).hexdigest(),new['file'].split('.')[0])
if __name__=='__main__':unittest.main()
