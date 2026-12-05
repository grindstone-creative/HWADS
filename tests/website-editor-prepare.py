"""Prepare the complete local WordPress URL/editor/Writer regression fixture."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile
root=Path(__file__).resolve().parent
with tempfile.TemporaryDirectory() as name:
    base=Path(name)/'base.json'
    subprocess.run([sys.executable,str(root/'website-community-prepare.py'),str(base)],check=True)
    b=json.loads(base.read_text())
code='''<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);
$f=json_decode(file_get_contents('/wordpress/wp-content/website-community-fixture.json'),true);
$vendor=HPADS_Core::get($f['vendor'],'playlist');$m=HPADS_Core::version($vendor['data']['published_version']);$shared=$m['items'][0]['placement_id'];
$p=HPADS_Core::get($f['community'],'playlist');$old=HPADS_Core::get($shared,'creative');
$ad=HPADS_Placements::save(['owner'=>'company:'.HPADS_Core::get($f['location'],'location')['parent_id'],'title'=>'Community one','record_type'=>'placement','attachment_id'=>$old['data']['attachment_id'],'locations'=>[$f['location']],'active'=>true,'orientation'=>'horizontal','qr_enabled'=>true]);
$items=[];foreach([$shared,$ad] as $id)$items[]=['creative_id'=>$id,'snapshot'=>HPADS_Playlist_Manager::snapshot(HPADS_Core::get($id,'creative'),$p)];
HPADS_Playlist_Manager::save($p,$items);$v=HPADS_Core::publish($p['id']);if(is_wp_error($v))throw new Exception($v->get_error_message());
$location=HPADS_Core::get($f['location'],'location');$data=$location['data'];$data['playback_mix']=['enabled'=>true,'groups'=>[
 ['playlist_id'=>(int)$f['vendor'],'weight'=>60],['playlist_id'=>(int)$f['community'],'weight'=>30],['playlist_id'=>(int)$f['menu'],'weight'=>10],
], 'fallback_id'=>0];$saved=HPADS_Core::put('location',$location['title'],$location['parent_id'],$data,$location['id'],$location['revision']);if(is_wp_error($saved))throw new Exception($saved->get_error_message());
$f['community_ad']=$ad;$f['shared']=$shared;file_put_contents('/wordpress/wp-content/website-community-fixture.json',wp_json_encode($f));
'''
b['steps'].append({'step':'runPHP','code':code})
for name in ['usb-writer-qr-fixture.php','writer-devices-fixture.php']:
    b['steps'].append({'step':'runPHP','code':'<?php try {'+(root/name).read_text().removeprefix('<?php')+'}catch(Throwable $e){echo $e->getMessage();exit(1);}'})
b['steps'].append({'step':'writeFile','path':'/wordpress/wp-content/mu-plugins/001-api-fixture.php','data':'''<?php
// Test-only transport shim; no HTTP API exception is included in the plugin.
if(preg_match('#^/(adpoc|hpads)/v1/#',$_GET['rest_route']??''))$_SERVER['HTTPS']='on';
add_filter('home_url',function($url){return str_replace('https://127.0.0.1','http://127.0.0.1',$url);});
'''})
b['steps'].append({'step':'writeFile','path':'/wordpress/url-release-test.php','data':'''<?php
require '/wordpress/wp-load.php';if(!current_user_can('manage_options')){status_header(403);exit;}
$f=get_option('usb_writer_qr_fixture');$f['location']=HPADS_Core::get($f['writer'],'device')['parent_id'];
$f['urls']=['device'=>HPADS_Device_QR::url($f['tv']),'embed'=>HPADS_Embeds::url('playlist',$f['playlist']),'qr'=>HPADS_Placements::qr_url($f['ads'][0]),'dashboard'=>HPADS_Admin::url('dashboard'),'list'=>HIVE_URLs::url(admin_url('edit.php?post_type=hpads_device'))];
header('Content-Type: application/json');echo wp_json_encode($f);
'''})
Path(sys.argv[1]).write_text(json.dumps(b))
