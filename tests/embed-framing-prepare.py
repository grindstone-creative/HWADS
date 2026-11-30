"""Disposable WordPress fixture with a host-injected SAMEORIGIN header."""
import json,sys
from pathlib import Path
root=Path(__file__).resolve().parent
b=json.loads((root/'featured-wordpress-blueprint.json').read_text())
b['steps'].append({'step':'runPHP','code':'<?php '+(root/'usb-writer-qr-fixture.php').read_text().removeprefix('<?php')})
b['steps'].append({'step':'writeFile','path':'/wordpress/wp-content/mu-plugins/frame-host.php','data':'''<?php
header_register_callback(function(){header('X-Frame-Options: SAMEORIGIN');});
add_filter('home_url',function($url){return str_replace('https://127.0.0.1','http://127.0.0.1',$url);});
'''})
b['steps'].append({'step':'writeFile','path':'/wordpress/frame-test.php','data':'''<?php require '/wordpress/wp-load.php';header('Content-Type: application/json');echo wp_json_encode(get_option('usb_writer_qr_fixture'));'''})
Path(sys.argv[1]).write_text(json.dumps(b))
