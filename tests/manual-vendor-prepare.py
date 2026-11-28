"""Create a disposable Playground blueprint using existing media fixtures."""
import json,sys
from pathlib import Path
root=Path(__file__).resolve().parent
b=json.loads((root/'featured-wordpress-blueprint.json').read_text())
b['steps'].append({'step':'runPHP','code':(root/'manual-vendor-fixture.php').read_text()})
b['steps'].append({'step':'writeFile','path':'/wordpress/manual-vendor-fixture.php','data':"<?php require '/wordpress/wp-load.php';if(!current_user_can('manage_options'))wp_die('Denied',403);header('Content-Type: application/json');echo wp_json_encode(get_option('manual_vendor_fixture'));"})
Path(sys.argv[1]).write_text(json.dumps(b))
