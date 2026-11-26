from pathlib import Path
import re,zipfile
root=Path(__file__).resolve().parents[1];source=root/'plugin/hivertise'
version=re.search(r"define\('HPADS_VERSION', '([^']+)'\)",(source/'hpads.php').read_text()).group(1)
target=root/f'dist/hivertise-{version}.zip';target.parent.mkdir(exist_ok=True)
if target.exists():raise SystemExit('Release exists; allocate a new version. Existing ZIP was not overwritten.')
with zipfile.ZipFile(target,'x',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(source.rglob('*')):
        if p.is_file() and p.name!='.DS_Store':z.write(p,'hivertise/'+str(p.relative_to(source)))
with zipfile.ZipFile(target) as z:assert z.testzip() is None
print(target)
