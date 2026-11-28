<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);
(function(){
$company=HPADS_Core::put('company','Hive fixture company',0,['active'=>true]);$location=HPADS_Core::put('location','Hive fixture room',$company,['duration'=>10]);
$device=HPADS_Core::put('device','Hive setup target',$location,['enabled'=>true,'type'=>'mixed','orientation'=>'horizontal','key_hash'=>hash('sha256',str_repeat('h',43))]);
$writer=HPADS_Core::put('device','Hive writer target',$location,['enabled'=>true,'type'=>'usb_writer']);
$other=HPADS_Core::put('device','Hive other target',$location,['enabled'=>true,'type'=>'mixed']);
$fix=HPADS_Core::get($device,'device');
$https=function($url){return preg_replace('~^http:~','https:',$url);};
add_filter('upload_dir',function($u){$u['baseurl']=preg_replace('~^http:~','https:',$u['baseurl']);return $u;});
$rid=HPADS_Player_Updates::import('/packages/hivertise-box-0.6.13.zip');if(is_wp_error($rid))throw new Exception($rid->get_error_message());
add_filter('site_url',$https);
$kit=HIVE_Device_Updates::setup($fix,$rid);if(is_wp_error($kit))throw new Exception($kit->get_error_message());
$zip=new ZipArchive();$zip->open($kit);$settings=json_decode($zip->getFromName('Hive Setup/setup.json'),true);if(isset($settings['device_key'])||$settings['device_id']!==$device)throw new Exception('Setup config leaked key or wrong device');if(!$zip->getFromName('Hive Setup/hive_setup.py'))throw new Exception('Setup missing launcher');$zip->close();unlink($kit);
if(!is_wp_error(HIVE_Device_Updates::perform($writer,'install',$rid)))throw new Exception('Writer accepted playback update');
$uid=wp_create_user('hive-limited',wp_generate_password(),'hive-limited@example.test');(new WP_User($uid))->set_role('hpads_venue_admin');wp_set_current_user($uid);
if(HIVE_Device_Updates::render($fix)!=='')throw new Exception('Private update panel leaked');if(!is_wp_error(HIVE_Device_Updates::perform($device,'install',$rid)))throw new Exception('Unprivileged install accepted');
wp_set_current_user(0);$_GET=['device_id'=>$device];$public=HPADS_Public_Device::shortcode();if(strpos($public,'name="release"')!==false||strpos($public,'device_key')!==false)throw new Exception('Public controls leaked');
wp_set_current_user(1);update_option('hwads_player_update_'.$device,['report'=>['ready'=>true,'updater_protocol'=>1,'installed_version'=>'0.6.11','startup_updates_v1'=>true,'staged_updates_v1'=>true],'seen_at'=>time()]);
$nonce=wp_create_nonce('hive_device_update_'.$device);if(wp_verify_nonce('invalid','hive_device_update_'.$device)!==false)throw new Exception('Invalid nonce accepted');
$req=HIVE_Device_Updates::perform($device,'install',$rid);if(is_wp_error($req))throw new Exception($req->get_error_message());$state=HPADS_Player_Updates::device($device);if($state['command']['release_id']!==$rid||HPADS_Player_Updates::device($other))throw new Exception('Wrong update target');
$wire=HPADS_Player_Updates::signed($fix,$state['command']);if(empty($wire['signature']))throw new Exception('Unsigned update');delete_option('hwads_player_update_'.$device);update_option('hwads_player_update_'.$device,['report'=>['ready'=>true,'updater_protocol'=>1,'installed_version'=>'0.6.11','startup_updates_v1'=>true,'staged_updates_v1'=>true],'seen_at'=>time()]);
foreach(['hive_device','hive_playlist','hive_placement','hive_ad_content'] as $tag){if(!shortcode_exists($tag))throw new Exception('Missing alias '.$tag);}
if(HPADS_Landing_Layout::editor_body('[hive_ad_content]',['landing_text'=>'Hive body'])!=='Hive body')throw new Exception('New landing alias did not preserve content');
$custom=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Hive custom device','post_content'=>'[hwads_device]']);
update_option('hive_device_fixture',compact('device','writer','other','rid','custom','uid'));
echo 'PASS Hive setup kit, no bundled credential, public/role boundaries, target scope and signed queue';
})();
