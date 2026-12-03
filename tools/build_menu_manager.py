"""Build and verify an immutable standalone Menu Manager release."""
from pathlib import Path
import hashlib,re,zipfile
root=Path(__file__).resolve().parents[1]
source=root/'standalone-plugins/high-pockets-menu-manager'
version=re.search(r'Version:\s*([0-9.]+)',(source/'menu-manager.php').read_text()).group(1)
target=root/f'dist/high-pockets-menu-manager-{version}.zip'
if target.exists():raise SystemExit('Release already exists; existing ZIP was not overwritten.')
files={str(f.relative_to(source)):f for f in source.rglob('*') if f.is_file() and f.name!='.DS_Store'}
with zipfile.ZipFile(target,'x',zipfile.ZIP_DEFLATED) as archive:
 for name,file in sorted(files.items()):archive.write(file,'high-pockets-menu-manager/'+name)
with zipfile.ZipFile(target) as archive:
 assert archive.testzip() is None
 assert set(archive.namelist())=={'high-pockets-menu-manager/'+name for name in files}
 assert all(archive.read('high-pockets-menu-manager/'+name)==file.read_bytes() for name,file in files.items())
digest=hashlib.sha256(target.read_bytes()).hexdigest()
target.with_suffix('.zip.sha256').write_text(digest+'  '+target.name+'\n')
print(f'{target}\nSHA-256 {digest}\nVerified ZIP integrity and source parity ({len(files)} files).')
