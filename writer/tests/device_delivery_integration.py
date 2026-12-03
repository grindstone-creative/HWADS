"""Local WordPress/native-renderer integration; the HTTP adapter is test-only."""
import io
import json
import os
from pathlib import Path
import sys
import tempfile
import time
import urllib.request
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import backend
BASE=os.environ.get('HIVERTISE_TEST_URL','http://127.0.0.1:9503')
COOKIE={'Cookie':'playground_auto_login_already_happened=1'}
def read(url):return urllib.request.urlopen(urllib.request.Request(url,headers=COOKIE))
ids=json.load(read(BASE+'/wp-content/delivery-fixture-ids.json'))
class LocalConnection:
    def request(self,path,data=None):
        url=BASE+'/?rest_route=/adpoc/v1/usb-writers/'+str(ids['writer'])+path
        raw=json.dumps(data).encode() if data is not None else None
        response=urllib.request.urlopen(urllib.request.Request(url,data=raw,headers={**COOKIE,'Authorization':'Bearer '+'A'*43,'Content-Type':'application/json'}))
        if data and data.get('operation')=='catalog':
            value=json.load(response);value['needs_generation']=True
            return io.BytesIO(json.dumps(value).encode())
        return response
    def json(self,path):
        with self.request('/locations'+path) as response:return json.load(response)
def wait(model):
    end=time.monotonic()+120
    while model.network_busy or model.busy:
        if time.monotonic()>end:raise AssertionError('Delivery did not finish')
        time.sleep(.05)
    if model.connection_error or model.error:raise AssertionError(model.connection_error or model.error)
with tempfile.TemporaryDirectory() as name:
    drives={};writes=[]
    model=backend.Writer(name,detector=lambda:dict(drives),write=lambda node,drive,tv,files,progress,**kwargs:writes.append((tv,sorted(files))))
    model.credentials={'site':BASE.replace('http:','https:'),'writer':ids['writer']}
    model.connection=LocalConnection();model.location=ids['location'];model.connected=True
    model.devices={str(model.location):model.connection.json('/'+str(model.location)+'/devices')['devices']}
    def asset(url):
        if not url.startswith(BASE+'/'):raise AssertionError('Unexpected artwork origin')
        with read(url) as response:return response.read()
    model.delivery_asset=asset
    model.generate(ids['device']);wait(model)
    assert not model.content, 'Saving must not silently select content'
    catalog=next(x for x in model.catalogs if x['device']==ids['device'])
    assert catalog['history'] and len(catalog['history'])<=5
    chosen=catalog['history'][0];model.download(ids['device'],chosen['id']);wait(model)
    assert model.content_meta['versions'][str(ids['device'])]['export']==chosen['id']
    assert [x['state'] for x in model.receipts]==['downloaded']
    folder=chosen['folder'];drives['/dev/test']={'identity':(123,'1'),'serial':'test-only','label':folder,'size':16_000_000_000,'mount':None}
    model.poll();model.action('write',{'node':'/dev/test','tv':folder,'identity':'123:1','confirmed':True});wait(model)
    assert writes and writes[0][0]==folder
    assert model.receipts[-1]['state']=='installed'
    model.flush_receipts();assert not model.receipts
    print('PASS native generation → saved per-device history → selected verified download → matching simulated TV drive → server installed receipt; no Chromium')
