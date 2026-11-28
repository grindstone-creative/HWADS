"""Prepare a disposable Playground instance for the USB writer regression."""
import json
import sys
from pathlib import Path

tests = Path(__file__).resolve().parent
blueprint = json.loads((tests / 'featured-wordpress-blueprint.json').read_text())
fixture = (tests / 'usb-writer-qr-fixture.php').read_text().removeprefix('<?php')
blueprint['steps'].append({'step': 'runPHP', 'code': '<?php ' + fixture})
blueprint['steps'].append({'step': 'writeFile', 'path': '/wordpress/usb-writer-qr-fixture.php', 'data': """<?php
require '/wordpress/wp-load.php';
if (!current_user_can('manage_options')) { wp_die('Denied', '', ['response'=>403]); }
header('Content-Type: application/json');
$f=get_option('usb_writer_qr_fixture');
$ad=HPADS_Core::get($f['ads'][1],'creative');
$writer=HPADS_Core::get($f['writer'],'device');
$f['writerData']=array_intersect_key($writer['data'],array_flip(['remote_shell_url','screen_share_url','usb_locations','key_hash']));
$f['current']=HPADS_Core::get($f['playlist'],'playlist')['data']['published_version'];
$f['draftHasQR']=!empty($ad['data']['qr_enabled']);
$f['historicalFlags']=array_map(function($item){return !empty($item['qr_enabled']);},HPADS_Core::version($f['before'])['items']);
echo wp_json_encode($f);
"""})
Path(sys.argv[1]).write_text(json.dumps(blueprint))
