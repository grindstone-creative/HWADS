"""Verify a source URL update is activated with unchanged publication IDs."""
import importlib.util,json,os,subprocess,sys,tempfile,zipfile
from pathlib import Path
from unittest.mock import patch
root=Path(__file__).resolve().parents[1];sys.path.insert(0,str(root/'player'))
import hwads_sync
php=os.environ.get('PHP_BIN','php');clients=[hwads_sync]
with tempfile.TemporaryDirectory() as temporary:
    base=Path(temporary);archive=root/'dist/hwads-pi-0.6.2.zip'
    if archive.exists():
        with zipfile.ZipFile(archive) as z:(base/'old_sync.py').write_bytes(z.read('hwads-pi/hwads_sync.py'))
        spec=importlib.util.spec_from_file_location('old_qr_sync',base/'old_sync.py');old_sync=importlib.util.module_from_spec(spec);sys.modules[spec.name]=old_sync;spec.loader.exec_module(old_sync);clients.append(old_sync)
    for module in clients:
        for mode in ['wire-tv','wire-tv-mix']:
            payload=json.loads(subprocess.check_output([php,str(root/'tests/embed-attribution-standalone.php'),mode]))
            old=json.loads(json.dumps(payload))
            for slot in ['primary','house']:
                for row in (old.get(slot) or {}).get('items',[]):row['qr_url']='https://hwads.example/?legacy-qr'
            if old.get('playback_mix',{}).get('enabled'):
                for group in old['playback_mix']['groups']:
                    for row in group['manifest']['items']:row['qr_url']='https://hwads.example/?legacy-qr'
                for row in old['playback_mix']['fallback']['items']:row['qr_url']='https://hwads.example/?legacy-qr'
            directory=base/(module.VERSION+'-'+mode);directory.mkdir();client=module.Sync({'site_url':'https://hwads.example','device_id':7,'device_key':'a'*43},directory)
            with patch.object(module,'request',side_effect=[(old,'"old"'),(payload,'"new"')]),patch.object(client,'download',return_value='fixture.png'):
                client.sync();before=json.loads(client.active_path.read_text());client.sync();after=json.loads(client.active_path.read_text())
            assert before['versions']==after['versions'] and 'qr_source=box' in after['primary'][0]['qr_url']
            if mode=='wire-tv-mix':assert 'qr_source=box' in after['playback_mix']['groups'][0]['items'][0]['qr_url'] and 'qr_source=box' in after['playback_mix']['fallback'][0]['qr_url']
            print('PASS existing Box',module.VERSION,mode)
