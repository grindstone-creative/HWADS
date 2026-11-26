from pathlib import Path
import json,re,base64
root=Path(__file__).resolve().parent
code=json.loads((root/'wordpress-blueprint.json').read_text())['steps'][1]['code']
(root/'upload.png').write_bytes(base64.b64decode(re.search(r"base64_decode\('([^']+)'\)",code).group(1)))
print(root/'upload.png')
