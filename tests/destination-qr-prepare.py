import json,sys
from pathlib import Path
root=Path(__file__).resolve().parent
b=json.loads((root/'featured-wordpress-blueprint.json').read_text())
for fixture in ['manual-vendor-fixture.php','destination-qr-fixture.php']:
 b['steps'].append({'step':'runPHP','code':'<?php try {'+(root/fixture).read_text().removeprefix('<?php')+'}catch(Throwable $e){echo get_class($e).": ".$e->getMessage()."\\n".$e->getTraceAsString();exit(1);}'})
b['steps'].append({'step':'writeFile','path':'/wordpress/destination-qr-fixture.php','data':"<?php require '/wordpress/wp-load.php';if(!current_user_can('manage_options'))wp_die('Denied',403);header('Content-Type: application/json');$f=get_option('destination_qr_fixture');$f['visits']=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.HPADS_Visit_Metrics::table());$f['web']=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.HPADS_Web_Metrics::table());echo wp_json_encode($f);"})
Path(sys.argv[1]).write_text(json.dumps(b))
