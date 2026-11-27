"""Build a disposable blueprint. PYS is downloaded/mounted separately, never shipped."""
from pathlib import Path
import json,sys
root=Path(__file__).resolve().parents[2]
base=json.loads((root/'tests/featured-wordpress-blueprint.json').read_text());base['login']=False
fixture=Path(__file__).parent
base['steps'].insert(0,{'step':'writeFile','path':'/wordpress/wp-content/mu-plugins/hivertise-pys-local.php','data':(fixture/'guard.php').read_text()})
base['steps'].append({'step':'activatePlugin','pluginPath':'pixelyoursite/facebook-pixel-master.php'})
base['steps'].append({'step':'runPHP','code':(fixture/'setup.php').read_text()})
base['steps'].append({'step':'writeFile','path':'/wordpress/test-pys.php','data':(fixture/'controller.php').read_text()})
Path(sys.argv[1]).write_text(json.dumps(base))
