from pathlib import Path
import argparse,re,zipfile
root=Path(__file__).resolve().parents[1];p=argparse.ArgumentParser();p.add_argument('kind',choices=['theme','identity']);a=p.parse_args()
source=root/('themes/hivertise' if a.kind=='theme' else 'standalone-plugins/site-identity')
version=re.search(r'Version:\s*([\d.]+)',(source/('style.css' if a.kind=='theme' else 'site-identity.php')).read_text()).group(1)
name='hivertise-theme' if a.kind=='theme' else 'site-identity';target=root/f'dist/{name}-{version}.zip'
with zipfile.ZipFile(target,'x',zipfile.ZIP_DEFLATED) as z:
    for f in sorted(source.rglob('*')):
        if f.is_file() and f.name!='.DS_Store':z.write(f,source.name+'/'+str(f.relative_to(source)))
with zipfile.ZipFile(target) as z:assert z.testzip() is None
print(target)
