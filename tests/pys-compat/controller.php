<?php
require '/wordpress/wp-load.php';if(!current_user_can('manage_options'))wp_die('Denied',403);
$f=get_option('hivertise_pys_fixture');$ctx=['source'=>'third_party','partner'=>'local-partner'];
$out=['fixture'=>$f,'baseline'=>get_permalink($f['page']),'urls'=>[],'version'=>PYS_FREE_VERSION];
foreach($f['ads'] as $kind=>$id){$out['urls'][$kind]=['landing'=>HPADS_Visit_Metrics::landing_url($id,$f['version']),'qr'=>HPADS_Visit_Metrics::url('qr',$id,$f['version'],$ctx),'embed'=>HPADS_Embeds::url('placement',$id)];}
global $wpdb;$out['visits']=$wpdb->get_results('SELECT event_id,placement_id,version_id,channel,source,partner,link_id FROM '.HPADS_Visit_Metrics::table().' ORDER BY received_at DESC LIMIT 30',ARRAY_A);$out['web']=$wpdb->get_results('SELECT event_id,placement_id,version_id,event_kind,source,partner FROM '.HPADS_Web_Metrics::table().' ORDER BY received_at DESC LIMIT 30',ARRAY_A);
$event=new \PixelYourSite\SingleEvent('hivertise_local_probe',\PixelYourSite\EventTypes::$STATIC,'hivertise');$event->addPayload(['name'=>'HivertiseLocalProbe','pixelIds'=>['123456789012345'],'eventID'=>'123e4567-e89b-42d3-a456-426614174000']);$event->addParams(['placement_id'=>$f['ads']['internal'],'publication_id'=>$f['version'],'hwads_source'=>'third_party','partner'=>'local-partner']);
try{$mapped=\PixelYourSite\ServerEventHelper::mapEventToServerEvent($event);$out['server_mapped']=$mapped?$mapped->normalize():null;if($mapped){$mapped->getCustomData()->setCustomProperties($event->params);$out['server_augmented']=$mapped->normalize();}}catch(Throwable $e){$out['server_mapping_error']=$e->getMessage();}
$out['blocked_hosts']=get_option('hivertise_pys_blocked',[]);header('Content-Type: application/json');echo wp_json_encode($out);
