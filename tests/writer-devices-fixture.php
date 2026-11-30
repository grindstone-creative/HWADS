<?php
require '/wordpress/wp-load.php';
wp_set_current_user(1);
$f=get_option('usb_writer_qr_fixture');
$writer=HPADS_Core::get($f['writer'],'device');$location=(int)$writer['parent_id'];
$data=$writer['data'];$data['key_hash']=hash('sha256',str_repeat('A',43));
HPADS_Core::put('device',$writer['title'],$location,$data,$writer['id'],$writer['revision']);
$disabled=HPADS_Core::put('device','Disabled TV',$location,['enabled'=>false,'type'=>'mixed']);
update_option(HPADS_USB_Batches::option($location),['devices'=>[$f['tv']=>'TV-01']]);
$tv=HPADS_Core::get($f['tv'],'device');$tvdata=$tv['data'];$tvdata['key_hash']=hash('sha256',str_repeat('B',43));HPADS_Core::put('device',$tv['title'],$tv['parent_id'],$tvdata,$tv['id'],$tv['revision']);
$_SERVER['HTTPS']='on';wp_set_current_user(0);
$call=function($location,$key)use($f){$r=new WP_REST_Request('GET','/hpads/v1/usb-writers/'.$f['writer'].'/locations/'.$location.'/devices');$r->set_header('Authorization','Bearer '.$key);return rest_do_request($r);};
$r=$call($location,str_repeat('A',43));
if($r->get_status()!==200)throw new Exception('Writer devices route failed: '.wp_json_encode($r->get_data()));
$devices=$r->get_data()['devices'];$ids=array_column($devices,'id');
if(!in_array($f['tv'],$ids,true)||in_array($f['writer'],$ids,true)||in_array($disabled,$ids,true))throw new Exception('Device filtering failed');
foreach($devices as $device){if(array_diff(array_keys($device),['id','name','folder']))throw new Exception('Private device fields exposed');if($device['id']===$f['tv']&&$device['folder']!=='TV-01')throw new Exception('Export mapping lost');}
if($call(999999,str_repeat('A',43))->get_status()!==403)throw new Exception('Out-of-scope location allowed');
if($call($location,str_repeat('B',43))->get_status()===200)throw new Exception('Wrong Writer key accepted');
foreach (['adpoc','hpads'] as $namespace) {
    $box=new WP_REST_Request('GET','/'.$namespace.'/v1/devices/'.$f['tv'].'/playlist');$box->set_header('Authorization','Bearer '.str_repeat('B',43));$boxResponse=rest_do_request($box);
    if($boxResponse->get_status()!==200 || empty($boxResponse->get_data()['primary']))throw new Exception('Box manifest compatibility failed');
    $wrong=new WP_REST_Request('GET','/'.$namespace.'/v1/locations/999999/playlist');$wrong->set_param('device_id',$f['tv']);$wrong->set_header('Authorization','Bearer '.str_repeat('B',43));
    if(rest_do_request($wrong)->get_status()!==403)throw new Exception('Box location scope failed');
    $r=new WP_REST_Request('GET','/'.$namespace.'/v1/usb-writers/'.$f['writer'].'/locations/'.$location.'/devices');$r->set_header('Authorization','Bearer '.str_repeat('A',43));
    if(rest_do_request($r)->get_status()!==200)throw new Exception('Writer API compatibility failed');
    $r=new WP_REST_Request('POST','/'.$namespace.'/v1/usb-writers/'.$f['writer'].'/heartbeat');$r->set_header('Authorization','Bearer '.str_repeat('A',43));$r->set_header('Content-Type','application/json');$r->set_body('{"version":"0.6.15"}');
    if(rest_do_request($r)->get_status()!==200)throw new Exception('Writer heartbeat compatibility failed');
}
update_option('writer_devices_test',['ok'=>true,'writer'=>$f['writer'],'location'=>$location,'tv'=>$f['tv']]);
echo "PASS authenticated Writer device list, enabled playback devices only, export label mapping, no private fields and scope/key rejection\n";
