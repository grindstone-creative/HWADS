"""Build a disposable WordPress site for the Writer heartbeat check."""
import json
from pathlib import Path
import sys

bp = {'login': True, 'steps': [
    {'step': 'activatePlugin', 'pluginPath': 'hivertise/hpads.php'},
    {'step': 'runPHP', 'code': """<?php
require '/wordpress/wp-load.php';
wp_set_current_user(1);
$venue=HPADS_Core::put('company','Writer check-in venue',0,['active'=>true]);
$local=HPADS_Core::put('location','Writer check-in location',$venue,[]);
$key=hash('sha256',str_repeat('A',43));
$writer=HPADS_Core::put('device','Heartbeat fixture writer',$local,['type'=>'usb_writer','enabled'=>true,'usb_locations'=>[$local],'key_hash'=>$key]);
$tv=HPADS_Core::put('device','Heartbeat fixture TV',$local,['type'=>'mixed','enabled'=>true,'key_hash'=>$key]);
$disabled=HPADS_Core::put('device','Disabled fixture writer',$local,['type'=>'usb_writer','enabled'=>false,'usb_locations'=>[$local],'key_hash'=>$key]);
foreach([$venue,$local,$writer,$tv,$disabled] as $record){if(is_wp_error($record))throw new RuntimeException($record->get_error_message());}
file_put_contents('/wordpress/wp-content/writer-heartbeat-fixture.json',wp_json_encode(compact('writer','tv','disabled')));
"""},
    {'step': 'writeFile', 'path': '/wordpress/wp-content/mu-plugins/writer-heartbeat-local.php',
     'data': """<?php
// The test proxy forwards requests from its local HTTPS listener to Playground.
if (isset($_SERVER['HTTP_X_WRITER_FIXTURE_HTTPS'])) { $_SERVER['HTTPS']='on'; }
"""},
]}
Path(sys.argv[1]).write_text(json.dumps(bp))
