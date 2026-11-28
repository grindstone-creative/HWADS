"""Prepare a local WordPress Playground blueprint for fixed QR testing."""
import json
import sys
from pathlib import Path

tests = Path(__file__).resolve().parent
blueprint = json.loads((tests / 'featured-wordpress-blueprint.json').read_text())
fixture = (tests / 'usb-writer-qr-fixture.php').read_text().removeprefix('<?php')
blueprint['steps'].append({'step': 'runPHP', 'code': '<?php ' + fixture + """
$ids=get_option('usb_writer_qr_fixture');
$first=HPADS_Core::get($ids['tv'],'device');
$second=usb_qr_result(HPADS_Core::put('device','Second fixed QR TV',$first['parent_id'],$first['data']));
$ids['secondTv']=$second;
update_option('usb_writer_qr_fixture',$ids);
"""})
blueprint['steps'].append({'step': 'writeFile', 'path': '/wordpress/fixed-qr-fixture.php', 'data': """<?php
require '/wordpress/wp-load.php';
if(!current_user_can('manage_options'))wp_die('Denied','',['response'=>403]);
header('Content-Type: application/json');
$f=get_option('usb_writer_qr_fixture');
$id=$f['ads'][0];
$ad=HPADS_Core::get($id,'creative');
$f['adPost']=HPADS_Storage::post_id($id);
$f['fixed']=!empty($ad['data']['qr_fixed']);
$f['current']=HPADS_Core::get($f['playlist'],'playlist')['data']['published_version'];
$f['storedLegacy']=HPADS_Core::version($f['before'])['items'][0]['qr_url'];
foreach(['tv','secondTv'] as $device){
    $plan=HPADS_USB_Export::plan(HPADS_Core::get($f[$device],'device'),true,60,time());
    if(is_wp_error($plan))wp_die($plan->get_error_message());
    $f[$device.'Qr']=$plan['slides'][0]['qr_url'];
}
foreach(['client','third_party'] as $source){
    $embed=HPADS_Embeds::payload('playlist',$f['playlist'],['source'=>$source,'partner'=>$source==='third_party'?'fixture-partner':'']);
    $f[$source.'Qr']=$embed['items'][0]['qr_url'];
}
$f['events']=$wpdb->get_results($wpdb->prepare('SELECT version_id,placement_id,device_id,source,partner FROM '.HPADS_Visit_Metrics::table()." WHERE placement_id=%d AND channel='qr' ORDER BY id",$id),ARRAY_A);
echo wp_json_encode($f);
"""})
Path(sys.argv[1]).write_text(json.dumps(blueprint))
