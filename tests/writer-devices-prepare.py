import json,sys
from pathlib import Path
root=Path(__file__).resolve().parent
b=json.loads((root/'featured-wordpress-blueprint.json').read_text())
for name in ('usb-writer-qr-fixture.php','writer-devices-fixture.php'):
    b['steps'].append({'step':'runPHP','code':'<?php try {'+(root/name).read_text().removeprefix('<?php')+'}catch(Throwable $e){echo $e->getMessage()." at ".$e->getFile().":".$e->getLine();exit(1);}'})
b['steps'].append({'step':'writeFile','path':'/wordpress/writer-device-test.php','data':"<?php require '/wordpress/wp-load.php';header('Content-Type: application/json');echo wp_json_encode(get_option('writer_devices_test'));"})
Path(sys.argv[1]).write_text(json.dumps(b))
