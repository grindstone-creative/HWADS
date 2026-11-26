"""Exercise signed link redirects against actual PHP routes and published catalogs."""
import os,json,subprocess
from pathlib import Path
php=os.environ.get('PHP_BIN','php');script=Path(__file__).with_name('embed-attribution-standalone.php')
for mode in ['content-success','content-store-failure','content-bad-grant','content-bad-id','content-tamper-source','content-external-injection','content-head','content-prefetch']:
    result=subprocess.run([php,str(script),mode],capture_output=True,text=True,check=True)
    data=json.loads(result.stdout)
    if mode in ['content-bad-grant','content-bad-id','content-tamper-source']:
        assert data['status']==404 and not data['visits'],data
    else:
        assert data['status']==302 and data['target']=='https://example.test/tickets?a=1&b=2',data
        if mode in ['content-head','content-prefetch','content-store-failure']:assert not data['visits'],data
        else:
            assert data['visits']==['landing_content'] and not data['web'],data
            row=data['visit_rows'][0]
            assert row['source']=='third_party' and row['partner']=='partner-a' and row['link_id'].startswith('content_') and row['version_id']==41 and row['revision']==2,data
    print('PASS',mode)
