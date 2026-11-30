"""Disposable application fixture. Never packaged with the Writer."""
import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parent))
from test_writer import exported,drive
import backend
import app
import tempfile
import threading
import time
with tempfile.TemporaryDirectory() as name:
    drives={}
    def write(node,selected,tv,files,progress):
        for phase,n in [('Formatting',5),('Copying',40),('Verifying',85)]:
            progress(phase,n);time.sleep(.5)
    model=backend.Writer(name,detector=lambda:dict(drives),write=write)
    backend.control.ROOT=Path(name)
    model.stage(exported(),{'label':'Nov 30, 2026 · 2:15 PM','location':1})
    model.credentials={'site':'https://example.test/a','writer':22,'key':'A'*43}
    model.locations=[{'id':1,'name':'High Pockets','venue_name':'High Pockets'}]
    model.location=1;model.connected=True
    model.devices={'1':[{'id':21,'name':'Front room TV','folder':'TV-01'}]}
    backend.format_drive=lambda node,selected,tv:drives[node].update(label=tv)
    model.history=[{'tv':'TV-03','success':True,'message':'Verified · Safe to remove','time':'14:20'},
                   {'tv':'TV-02','success':True,'message':'Verified · Safe to remove','time':'14:18'}]
    server,token=app.server_for(model,9492)
    # Test controls are a separate file trigger, not an application API route.
    trigger=Path('/private/tmp/hive-writer-test-drive')
    trigger.unlink(missing_ok=True)
    def poll():
        while not model.closed.wait(.1):
            if trigger.exists():drives['/dev/sda1']=drive()
            else:drives.clear()
            model.poll()
    threading.Thread(target=poll,daemon=True).start()
    print('http://'+server.authority,flush=True)
    server.serve_forever()
