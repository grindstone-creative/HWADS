import json,os,subprocess
from pathlib import Path
php=os.environ.get('PHP_BIN','php');script=Path(__file__).with_name('embed-attribution-standalone.php')
for mode in ['qr-tv','qr-client','qr-partner','qr-unknown','qr-old-signed','legacy-qr','legacy-qr-tamper','qr-tamper','qr-strip','qr-partner-tamper','qr-head']:
    result=subprocess.run([php,str(script),mode],capture_output=True,text=True,check=True);data=json.loads(result.stdout)
    if mode in ['qr-tamper','qr-strip','qr-partner-tamper']:
        assert data['status']==404 and not data['visits'] and not data['web'],data
    else:
        assert data['status']==302 and data['target']=='https://tickets.example/event?ref=hwsite' and not data['web'],data
        if mode=='qr-head':assert not data['visits'],data
        else:
            assert data['visits']==(['qr_legacy'] if mode in ['legacy-qr','legacy-qr-tamper'] else ['qr']),data
            row=data['visit_rows'][0]
            source={'qr-tv':'box','qr-client':'client','qr-partner':'third_party'}.get(mode,'unknown')
            assert row['source']==source,data
            assert row['partner']==('comedy-blog' if mode=='qr-partner' else ''),data
    print('PASS',mode)
