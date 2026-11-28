import importlib.util,json,sys
from pathlib import Path
p=Path(__file__).resolve().parents[1]/'plugin/hivertise/setup/hive_setup.py'
s=importlib.util.spec_from_file_location('hive_setup',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
settings={'site_url':'https://example.test','device_id':123,'title':'Local Hive fixture'}
def installer(settings,key):
 if key!='h'*43:raise ValueError('Wrong test key')
server,url=m.make_server(settings,installer);print(url,flush=True);server.serve_forever()
