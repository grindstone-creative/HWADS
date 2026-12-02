<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);$_SERVER['DOCUMENT_ROOT']='/wordpress';
$f=get_option('usb_writer_qr_fixture');$device=HPADS_Core::get($f['tv'],'device');$id=HPADS_Core::put('device','History test device',$device['parent_id'],$device['data']);$actor=['user'=>1];
function delivery_assert($value,$message){if(!$value)throw new RuntimeException($message);}
function delivery_denied($callback,$message){try{$callback();}catch(RuntimeException $e){return;}throw new RuntimeException($message);}
$previous=[];
for($n=0;$n<7;$n++){
 $d=HPADS_Core::get($id,'device');$data=$d['data'];$data['orientation']='horizontal';
 HPADS_Core::put('device','Device delivery fixture',$d['parent_id'],$data,$id,$d['revision']);
 $l=HPADS_Core::get($d['parent_id'],'location');$settings=$l['data'];$settings['secondary_mode']=$n%2?'interleave':'fallback';
 HPADS_Core::put('location',$l['title'],$l['parent_id'],$settings,$l['id'],$l['revision']);
 $plan=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'plan'],$actor);$info=$plan['plan'];
 $path=tempnam(sys_get_temp_dir(),'delivery-test');$zip=new ZipArchive();$zip->open($path,ZipArchive::OVERWRITE);
 foreach($info['slides'] as $i=>$slide){$name=$info['folder'].'/'.sprintf('%03d.jpg',$i+1);$zip->addFromString($name,"\xff\xd8test".$n."\xff\xd9");$zip->setCompressionName($name,ZipArchive::CM_STORE);}$zip->close();$raw=file_get_contents($path);unlink($path);
 $chunk=['device'=>$id,'operation'=>'chunk','ticket'=>$plan['ticket'],'offset'=>0,'data'=>base64_encode($raw)];
 HIVE_Device_Delivery::operate($chunk,$actor);HIVE_Device_Delivery::operate($chunk,$actor);
 delivery_denied(function()use($chunk,$actor){$chunk['data']=base64_encode('bad');HIVE_Device_Delivery::operate($chunk,$actor);},'Changed retry accepted');
 $finish=['device'=>$id,'operation'=>'finish','ticket'=>$plan['ticket'],'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
 $row=HIVE_Device_Delivery::operate($finish,$actor);delivery_assert(HIVE_Device_Delivery::operate($finish,$actor)===$row,'Finish retry changed identity');
 $previous[]=$row;
}
$rows=HIVE_Device_Delivery::history($id);delivery_assert(count($rows)===5,'History must retain five');
delivery_assert(!file_exists(HPADS_USB_Batches::directory().'/'.$previous[0]['file']),'Evicted ZIP retained');
delivery_denied(function()use($id,$previous,$actor){HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'download','export'=>$previous[0]['id']],$actor);},'Evicted ZIP downloadable');
$renamed=HPADS_Core::get($id,'device');HPADS_Core::put('device','Renamed device',$renamed['parent_id'],$renamed['data'],$id,$renamed['revision']);
$catalog=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'catalog'],$actor);delivery_assert(!$catalog['needs_generation'],'Device rename requires unnecessary rendering');
$pending=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'plan'],$actor);
HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'chunk','ticket'=>$pending['ticket'],'offset'=>0,'data'=>base64_encode($raw)],$actor);
$l=HPADS_Core::get($device['parent_id'],'location');$settings=$l['data'];$settings['secondary_mode']='interleave';HPADS_Core::put('location',$l['title'],$l['parent_id'],$settings,$l['id'],$l['revision']);
delivery_denied(function()use($pending,$raw,$id,$actor){HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'finish','ticket'=>$pending['ticket'],'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)],$actor);},'Changed publication accepted during generation');
delivery_assert(count(HIVE_Device_Delivery::history($id))===5,'Failed generation altered history');
$last=$rows[0];$writer=['writer'=>(int)$f['writer']];
foreach(['downloaded','installed','failed'] as $state)HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'receipt','export'=>$last['id'],'sha256'=>$last['sha256'],'state'=>$state],$writer);
$receipt=get_option('hive_usb_delivery_'.$id);delivery_assert($receipt['installed']['export']===$last['id'] && $receipt['last_state']==='failed','Failed report replaced verified USB state');
$plan=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'plan'],$actor);
$chunk=['device'=>$id,'operation'=>'chunk','ticket'=>$plan['ticket'],'offset'=>0,'data'=>base64_encode('test')];
delivery_denied(function()use($chunk){HIVE_Device_Delivery::operate($chunk,['writer'=>999999]);},'Wrong Writer accepted user ticket');
$h=HIVE_Device_Delivery::heartbeat(HPADS_Core::get($id,'device'),['delivery'=>['state'=>'current']]);delivery_assert($h['update_required']===true,'Missing installed version marked current');
wp_set_current_user(0);delivery_denied(function()use($id){HIVE_Device_Delivery::operate(['device'=>$id],['user'=>0]);},'Anonymous access accepted');wp_set_current_user(1);
file_put_contents('/wordpress/wp-content/delivery-tests.json',wp_json_encode(['passed'=>true,'device'=>$id,'retained'=>count($rows)]));
echo 'PASS device delivery: five versions, immutable retries, file pruning, Writer receipts, auth isolation, truthful heartbeat';
