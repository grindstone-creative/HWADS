"""Isolated Secondary playlist sync and offline selection checks."""
import copy,json,os,subprocess,sys,tempfile
from pathlib import Path
from unittest.mock import patch
root=Path(__file__).resolve().parents[1];sys.path.insert(0,str(root/'player'))
import hwads_player,hwads_sync
php=os.environ.get('PHP_BIN','/private/tmp/hwads-php-test/php-8.4.27/sapi/cli/php')
payload=json.loads(subprocess.check_output([php,str(root/'tests/embed-attribution-standalone.php'),'wire-tv']))
payload['secondary']=copy.deepcopy(payload['primary']);payload['secondary']['version_id']+=10000;payload['secondary_mode']='interleave'
with tempfile.TemporaryDirectory() as w:
    base=Path(w);sync=hwads_sync.Sync({'site_url':'https://example.test','device_id':7,'device_key':'a'*43},base)
    with patch.object(hwads_sync,'request',return_value=(payload,'"secondary"')),patch.object(sync,'download',return_value='fixture.png'):
        sync.sync()
    stored=json.loads(sync.active_path.read_text())
    assert stored['secondary_mode']=='interleave' and stored['versions']['secondary']==payload['secondary']['version_id'] and stored['secondary']
    print('PASS sync preserves Secondary publication, media and configured mode')
with tempfile.TemporaryDirectory() as w:
    base=Path(w);(base/'config').mkdir();(base/'media').mkdir()
    def row(n):
        (base/'media'/str(n)).write_text('fixture');return {'file':str(n),'placement_id':n,'order':n}
    data={'primary':[row(1),row(2)],'secondary':[row(3)],'house':[row(4)],'house_in_rotation':False,'secondary_mode':'fallback'}
    def ids():
        (base/'config/playlist.json').write_text(json.dumps(data));return [r['placement_id'] for r in hwads_player.items(base)]
    assert ids()==[1,2]
    data['secondary_mode']='interleave';assert ids()==[1,3,2]
    data['house_in_rotation']=True;assert ids()==[1,3,2,4]
    data['primary']=[];assert ids()==[3,4]
    data['secondary'][0]['end_utc']='2000-01-01T00:00:00Z';assert ids()==[4]
    print('PASS offline Secondary fallback/interleave, schedules and House behavior')
