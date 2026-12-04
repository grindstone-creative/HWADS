<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);$_SERVER['DOCUMENT_ROOT']='/wordpress';
$f=get_option('usb_writer_qr_fixture');$device=HPADS_Core::get($f['tv'],'device');$id=HPADS_Core::put('device','History test device',$device['parent_id'],$device['data']);$actor=['user'=>1];
function delivery_assert($value,$message){if(!$value)throw new RuntimeException($message);}
function delivery_denied($callback,$message){try{$callback();}catch(RuntimeException $e){return;}throw new RuntimeException($message);}
$same=HIVE_Device_Delivery::export_plan($device);$twin=HPADS_Core::put('device','Matching published playlist test TV',$device['parent_id'],$device['data']);$same_twin=HIVE_Device_Delivery::export_plan(HPADS_Core::get($twin,'device'));
delivery_assert($same['published_playlists']===$same_twin['published_playlists'],'TVs assigned to the same playlist do not resolve to the same published content version');
delivery_assert($same['filters']===['orientation'=>'horizontal'],'Device orientation filter was not recorded in the export plan');
$versions=HIVE_Device_Delivery::published_playlist_versions($device);delivery_assert($versions && $versions[0]['published_version_id']>0,'Current published playlist version is missing');
$previous=[];
for($n=0;$n<7;$n++){
 $d=HPADS_Core::get($id,'device');$data=$d['data'];$data['orientation']='horizontal';
 HPADS_Core::put('device','Device delivery fixture',$d['parent_id'],$data,$id,$d['revision']);
 $l=HPADS_Core::get($d['parent_id'],'location');$settings=$l['data'];$settings['secondary_mode']=$n%2?'interleave':'fallback';
 HPADS_Core::put('location',$l['title'],$l['parent_id'],$settings,$l['id'],$l['revision']);
 $plan=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'plan'],$actor);$info=$plan['plan'];
 $path=tempnam(sys_get_temp_dir(),'delivery-test');$zip=new ZipArchive();$zip->open($path,ZipArchive::OVERWRITE);
 foreach($info['slides'] as $i=>$slide){$name=$info['folder'].'/'.sprintf('%03d.jpg',$i+1);$zip->addFromString($name,"\xff\xd8test".$n."\xff\xd9");$zip->setCompressionName($name,ZipArchive::CM_STORE);}
 $metadata=['schema'=>1,'export_id'=>$info['export_id'],'device_id'=>$info['device_id'],'created_at'=>$info['created_at'],'content_version'=>$info['content_version'],'export_fingerprint'=>$info['export_fingerprint'],'published_playlist_fingerprint'=>$info['published_playlist_fingerprint'],'published_playlists'=>$info['published_playlists'],'playlist_ids'=>array_values(array_unique(array_column($info['published_playlists'],'playlist_id'))),'published_version_ids'=>array_values(array_unique(array_column($info['published_playlists'],'published_version_id'))),'placement_ids'=>$info['placement_ids'],'filters'=>$info['filters']];
 $zip->addFromString('adpoc-export.json',wp_json_encode($metadata));$zip->setCompressionName('adpoc-export.json',ZipArchive::CM_STORE);$zip->close();$raw=file_get_contents($path);unlink($path);
 $chunk=['device'=>$id,'operation'=>'chunk','ticket'=>$plan['ticket'],'offset'=>0,'data'=>base64_encode($raw)];
 HIVE_Device_Delivery::operate($chunk,$actor);HIVE_Device_Delivery::operate($chunk,$actor);
 delivery_denied(function()use($chunk,$actor){$chunk['data']=base64_encode('bad');HIVE_Device_Delivery::operate($chunk,$actor);},'Changed retry accepted');
 $finish=['device'=>$id,'operation'=>'finish','ticket'=>$plan['ticket'],'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
 $row=HIVE_Device_Delivery::operate($finish,$actor);delivery_assert(HIVE_Device_Delivery::operate($finish,$actor)===$row,'Finish retry changed identity');
 $previous[]=$row;
}
$rows=HIVE_Device_Delivery::history($id);delivery_assert(count($rows)===7,'All historical exports must remain retained');
delivery_assert(file_exists(HPADS_USB_Batches::directory().'/'.$previous[0]['file']),'Historical ZIP was removed');
delivery_assert(HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'download','export'=>$previous[0]['id']],$actor)['row']['id']===$previous[0]['id'],'Historical ZIP unavailable');
delivery_assert($rows[0]['published_playlists'] && $rows[0]['placement_ids'] && $rows[0]['export_fingerprint'],'Export version metadata missing');
$renamed=HPADS_Core::get($id,'device');HPADS_Core::put('device','Renamed device',$renamed['parent_id'],$renamed['data'],$id,$renamed['revision']);
$catalog=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'catalog'],$actor);delivery_assert(!$catalog['needs_generation'],'Device rename requires unnecessary rendering');
$pending=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'plan'],$actor);
HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'chunk','ticket'=>$pending['ticket'],'offset'=>0,'data'=>base64_encode($raw)],$actor);
$l=HPADS_Core::get($device['parent_id'],'location');$settings=$l['data'];$settings['secondary_mode']='interleave';HPADS_Core::put('location',$l['title'],$l['parent_id'],$settings,$l['id'],$l['revision']);
delivery_denied(function()use($pending,$raw,$id,$actor){HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'finish','ticket'=>$pending['ticket'],'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)],$actor);},'Changed publication accepted during generation');
delivery_assert(count(HIVE_Device_Delivery::history($id))===7,'Failed generation altered history');
$last=$rows[0];$writer=['writer'=>(int)$f['writer']];
foreach(['downloaded','installed','failed'] as $state)HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'receipt','export'=>$last['id'],'sha256'=>$last['sha256'],'state'=>$state,'file_count'=>$state==='installed'?3:0],$writer);
$receipt=get_option('hive_usb_delivery_'.$id);delivery_assert($receipt['installed']['export']===$last['id'] && $receipt['installed']['file_count']===3 && $receipt['last_state']==='failed','Failed report replaced verified USB state or verified file count');
$plan=HIVE_Device_Delivery::operate(['device'=>$id,'operation'=>'plan'],$actor);
$chunk=['device'=>$id,'operation'=>'chunk','ticket'=>$plan['ticket'],'offset'=>0,'data'=>base64_encode('test')];
delivery_denied(function()use($chunk){HIVE_Device_Delivery::operate($chunk,['writer'=>999999]);},'Wrong Writer accepted user ticket');
$h=HIVE_Device_Delivery::heartbeat(HPADS_Core::get($id,'device'),['delivery'=>['state'=>'current']]);delivery_assert($h['update_required']===true,'Missing installed version marked current');delivery_assert(!empty($h['desired_playlist_versions']),'Heartbeat omitted the published playlist versions');
wp_set_current_user(0);delivery_denied(function()use($id){HIVE_Device_Delivery::operate(['device'=>$id],['user'=>0]);},'Anonymous access accepted');wp_set_current_user(1);
file_put_contents('/wordpress/wp-content/delivery-tests.json',wp_json_encode(['passed'=>true,'device'=>$id,'retained'=>count($rows)]));
echo 'PASS device delivery: five versions, immutable retries, file pruning, Writer receipts, auth isolation, truthful heartbeat';
