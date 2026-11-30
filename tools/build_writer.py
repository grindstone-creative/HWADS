"""Package the standalone desktop Writer, without changing managed Box releases."""
import hashlib
import json
from pathlib import Path
import re
import zipfile
root=Path(__file__).resolve().parents[1]
source=root/'writer'
version=re.search(r"VERSION = '([^']+)'",(source/'backend.py').read_text()).group(1)
target=root/'dist'/f'usb-writer-{version}.zip'
files={}
for name in ['app.py','backend.py','format-helper.py','install.sh','install-system.sh','shortcut.py','Install.desktop','README.md']:
    files[name]=(source/name).read_bytes()
for path in sorted((source/'assets').rglob('*')):
    if path.is_file():files[str(path.relative_to(source))]=path.read_bytes()
# Exact released runtime dependency; no credentials, tests or private settings.
manifest=json.loads((root/'player/update-manifest.json').read_text())
for name,digest in manifest['files'].items():
    raw=(root/'player'/name).read_bytes()
    assert hashlib.sha256(raw).hexdigest()==digest, f'Runtime drift: {name}'
    files['runtime/'+name]=raw
files['runtime/update-manifest.json']=(root/'player/update-manifest.json').read_bytes()
files['manifest.json']=json.dumps({'version':version,'runtime_version':manifest['version'],'files':{name:hashlib.sha256(raw).hexdigest() for name,raw in files.items()}},indent=2).encode()+b'\n'
with zipfile.ZipFile(target,'x',zipfile.ZIP_DEFLATED) as archive:
    for name,raw in files.items():
        info=zipfile.ZipInfo('usb-writer/'+name)
        info.external_attr=((0o100755 if name.endswith('.sh') or name=='Install.desktop' else 0o100644)<<16)
        info.compress_type=zipfile.ZIP_DEFLATED
        archive.writestr(info,raw)
with zipfile.ZipFile(target) as archive:
    assert archive.testzip() is None
    for name,digest in json.loads(archive.read('usb-writer/manifest.json'))['files'].items():
        assert hashlib.sha256(archive.read('usb-writer/'+name)).hexdigest()==digest
checksum=hashlib.sha256(target.read_bytes()).hexdigest()
target.with_suffix('.zip.sha256').write_text(checksum+'  '+target.name+'\n')
print(target)
