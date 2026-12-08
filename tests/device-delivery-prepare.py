"""Reproducible local WordPress fixture for device exports and standard location playlists."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile
root=Path(__file__).resolve().parent
with tempfile.TemporaryDirectory() as name:
    source=Path(name)/'base.json'
    subprocess.run([sys.executable,str(root/'website-editor-prepare.py'),str(source)],check=True)
    blueprint=json.loads(source.read_text())
blueprint['steps'].append({'step':'runPHP','code':'''<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);$_SERVER['DOCUMENT_ROOT']='/wordpress';
$f=get_option('usb_writer_qr_fixture');$location=HPADS_Core::get(HPADS_Core::get($f['tv'],'device')['parent_id'],'location');
$new=HPADS_Core::put('location','Default playlist test',$location['parent_id'],[]);
if(is_wp_error($new))throw new RuntimeException($new->get_error_message());
$defaults=get_option('hive_location_defaults_'.$new);
if(count($defaults['screen']??[])!==3 || empty($defaults['website']))throw new RuntimeException('Missing standard playlists');
$titles=array_map(function($id){return HPADS_Core::get($id,'playlist')['title'];},$defaults['screen']);
if($titles!==['Vendor Ads','Menus & Promo','Community'])throw new RuntimeException('Wrong standard playlists');
$website=HPADS_Website_Playlists::record($defaults['website']);
if($website['title']!=='Website'||$website['sources']!==$defaults['screen'])throw new RuntimeException('Wrong default website sources');
HIVE_Location_Defaults::create($new);if(get_option('hive_location_defaults_'.$new)!==$defaults)throw new RuntimeException('Default setup not idempotent');
foreach($defaults['screen'] as $id)if(!empty(HPADS_Core::get($id,'playlist')['data']['published_version']))throw new RuntimeException('Empty defaults were published');
file_put_contents('/wordpress/wp-content/delivery-fixture-ids.json',wp_json_encode(['device'=>$f['tv'],'writer'=>$f['writer'],'location'=>$location['id']]));
echo 'PASS four standard playlists and default website sources, idempotent setup, unpublished screen drafts';
'''})
blueprint['steps'].append({'step':'runPHP','code':(root/'device-delivery-fixture.php').read_text()})
blueprint['steps'].append({'step':'writeFile','path':'/wordpress/device-delivery-fixture.php','data':'''<?php
require '/wordpress/wp-load.php';if(!current_user_can('manage_options')){status_header(403);exit;}
$_SERVER['DOCUMENT_ROOT']='/wordpress';$f=get_option('usb_writer_qr_fixture');$d=HPADS_Core::get($f['tv'],'device');
$historical=json_decode(file_get_contents('/wordpress/wp-content/delivery-tests.json'),true);
$exports=HIVE_Device_Delivery::history($historical['device']);
header('Content-Type: application/json');echo wp_json_encode(['device'=>$f['tv'],'writer'=>$f['writer'],'location'=>$d['parent_id'],'url'=>HIVE_Device_Delivery::url($f['tv']),'writer_url'=>HIVE_Device_Delivery::url($f['writer']),'nonce'=>wp_create_nonce('hive_delivery'),'history_url'=>HIVE_Device_Delivery::url($historical['device']),'latest_id'=>$exports[0]['id'],'oldest_id'=>end($exports)['id'],'older_count'=>count($exports)-1]);
'''})
Path(sys.argv[1]).write_text(json.dumps(blueprint))
