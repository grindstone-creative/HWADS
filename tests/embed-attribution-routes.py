import json,os,subprocess
from pathlib import Path
php=os.environ.get('PHP_BIN','php');script=Path(__file__).with_name('embed-attribution-standalone.php')
for mode in ['click-store-failure','click-client','click-partner','click-unknown','click-head','click-bad','click-expired','click-limited','click-internal','landing-button','landing-page','qr-scan']:
    r=subprocess.run([php,str(script),mode],capture_output=True,text=True,check=True);data=json.loads(r.stdout)
    if mode in ['click-bad','click-expired']:assert data['status']==404 and not data['web'] and not data['visits'],data
    elif mode=='landing-page':assert data['visits']==['landing'] and not data['web'] and 'adpoc_visit=landing_link' in data['rendered']['landing']['external_url'],data
    elif mode=='qr-scan':assert data['visits']==['qr'] and not data['web'] and data['target']=='https://tickets.example/event?ref=hwsite',data
    elif mode=='landing-button':assert data['visits']==['landing_link'] and not data['web'],data
    else:
        assert data['status']==302 and not data['visits'],data
        if mode=='click-internal':
            assert data['safe'] is True and 'adpoc_ad=9' in data['target'],data
            landing=json.loads(subprocess.run([php,str(script),'follow-internal-landing',data['target']],capture_output=True,text=True,check=True).stdout)
            assert landing['visits']==['landing'] and not landing['web'],landing
            click=data['web'][0];arrival=landing['visit_rows'][0]
            assert arrival['source']==click['source']=='third_party' and arrival['partner']==click['partner']=='comedy-blog' and arrival['journey_id']==click['journey_id'],(click,arrival)
            assert not landing['rendered']['landing']['external_url'],landing
        else:assert data['target']=='https://tickets.example/event?ref=hwsite',data
        if mode in ['click-head','click-limited','click-store-failure']:assert not data['web'],data
        else:
            assert len(data['web'])==1 and data['web'][0]['event_kind']=='click',data
            expected='client' if mode=='click-client' else 'unknown' if mode=='click-unknown' else 'third_party'
            assert data['web'][0]['source']==expected,data
    print('PASS',mode)

for mode in ['code-success','code-invalid','code-denied','code-bad-nonce']:
    r=subprocess.run([php,str(script),mode],capture_output=True,text=True,check=True);data=json.loads(r.stdout)
    assert data['nonce_checked'],data
    if mode=='code-success':assert data['success'] and 'partner=comedy-blog' in data['data']['iframe'] and 'embed_sig=' in data['data']['iframe'],data
    else:assert not data['success'] and data['status']==403,data
    print('PASS',mode)
