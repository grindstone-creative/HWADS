<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);
\PixelYourSite\PYS()->updateOptions(['do_not_track_user_roles'=>[],'block_robot_enabled'=>false,'debug_enabled'=>false,'server_event_use_ajax'=>true,'server_static_event_use_ajax'=>true]);
\PixelYourSite\Facebook()->updateOptions(['enabled'=>true,'pixel_id'=>['123456789012345'],'use_server_api'=>true,'meta_enabled_capi'=>false,'server_access_api_token'=>['LOCAL_COMPATIBILITY_DUMMY_TOKEN']]);
\PixelYourSite\GA()->updateOptions(['enabled'=>true,'tracking_id'=>['G-0000000000']]);
\PixelYourSite\OpenAI()->updateOptions(['enabled'=>false]);
$ids=get_option('quick_fixture_ids');$original=HPADS_Core::get($ids[0],'creative');$d=$original['data'];$location=(int)($d['locations'][0]??$d['location_id']??0);if(!$location)foreach(HPADS_Core::all('location') as $l){$location=(int)$l['id'];break;}
update_option('hwads_ad_slots_enabled','0');
$playlist=HPADS_Core::put('playlist','Analytics local fixtures',$location,['purpose'=>'primary','items'=>[],'active'=>true]);
if(is_wp_error($playlist))throw new Exception($playlist->get_error_message());
$ads=[];
foreach(['internal','external'] as $mode){$data=$d;$data['record_type']='placement';$data['rotation_id']=$playlist;$data['location_id']=$location;$data['locations']=[$location];$data['workflow']=false;$data['active']=true;$data['qr_enabled']=true;$data['link_url']=$mode==='external'?'https://destination.invalid/offer':'';$data['description']='<p>Analytics test landing</p><a href="https://destination.invalid/details">Read details</a>';$data['landing_text']=$data['description'];$data['overlays']=[];
 $id=HPADS_Core::put('creative','Analytics '.$mode,0,$data);if(is_wp_error($id))throw new Exception($id->get_error_message());$ads[$mode]=$id;
}
$p=HPADS_Core::get($playlist,'playlist');$pd=$p['data'];$pd['items']=array_map(fn($id)=>['creative_id'=>$id,'active'=>true,'duration'=>10],array_values($ads));$r=HPADS_Core::put('playlist',$p['title'],$location,$pd,$playlist,$p['revision']);if(is_wp_error($r))throw new Exception($r->get_error_message());
$version=HPADS_Core::publish($playlist);if(is_wp_error($version))throw new Exception($version->get_error_message());
$page=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Local analytics baseline','post_content'=>'<p>Public WordPress baseline.</p>']);
update_option('hivertise_pys_fixture',compact('ads','playlist','version','page'));
wp_set_password('LOCAL-ONLY-ADMIN-2026',1);
echo 'PASS PixelYourSite options configured with dummy IDs; actual Hivertise publications created locally';
