<?php
$op=$_GET['op']??'state';
if($op==='disable_hive'){require_once ABSPATH.'wp-admin/includes/plugin.php';deactivate_plugins('hivertise/hpads.php');echo wp_json_encode(['disabled'=>true]);return;}
if($op==='enable_hive'){require_once ABSPATH.'wp-admin/includes/plugin.php';$r=activate_plugin('hivertise/hpads.php');if(is_wp_error($r))throw new Exception($r->get_error_message());echo wp_json_encode(['enabled'=>true]);return;}
if($op==='independent'){echo wp_json_encode(['independent'=>!class_exists('HPADS_Core')]);return;}
if($op==='placement'){
 $f=get_option('hpm_pages_hive_fixture');if(!$f){
  $venue=HPADS_Core::put('company','High Pockets page test',0,['active'=>true]);$location=HPADS_Core::put('location','Menu screen',$venue,['duration'=>17,'allow_house'=>true]);$asset=HPADS_Menu_Manager::ingest('high-pockets','landscape','company:'.$venue);if(is_wp_error($asset))throw new Exception($asset->get_error_message());
  $id=HPADS_Placements::save(['title'=>'Existing menu slide','owner'=>'company:'.$venue,'record_type'=>'placement','locations'=>[$location],'attachment_id'=>$asset['attachment_id'],'orientation'=>'horizontal','menu_id'=>'high-pockets','menu_output'=>'landscape','duration'=>17,'start'=>gmdate('Y-m-d\TH:i',time()-3600),'end'=>gmdate('Y-m-d\TH:i',time()+86400*30),'active'=>true,'link_url'=>'https://example.test/menu']);if(is_wp_error($id))throw new Exception($id->get_error_message());$f=['id'=>$id];update_option('hpm_pages_hive_fixture',$f,false);
 }echo wp_json_encode(HPADS_Core::get($f['id']));return;
}
if($op==='background'){
 $file=wp_upload_bits('local-menu-logo.png',null,file_get_contents(WP_PLUGIN_DIR.'/high-pockets-menu-manager/assets/high-pockets.png'));if($file['error'])throw new Exception($file['error']);$id=wp_insert_attachment(['post_title'=>'Local page background fixture','post_mime_type'=>'image/png','post_status'=>'inherit'],$file['file']);$size=getimagesize($file['file']);wp_update_attachment_metadata($id,['width'=>$size[0],'height'=>$size[1],'file'=>get_post_meta($id,'_wp_attached_file',true),'sizes'=>[]]);echo wp_json_encode(['id'=>$id,'url'=>wp_get_attachment_url($id)]);return;
}
if($op==='assets'){$state=maybe_unserialize(hpm_raw_state());$history=$state['history']['high-pockets']??[];$last=end($history);$pages=[];foreach($last['pages']??[] as $id=>$p)$pages[$id]=hpm_published_page_asset('high-pockets',$id);echo wp_json_encode(['revision'=>$last['id'],'pages'=>$pages,'legacy'=>hpm_published_tv_asset('high-pockets'),'history_count'=>count($history)]);return;}
if($op==='transfer'){
 $s=hpm_upgrade(maybe_unserialize(hpm_raw_state()));$m=array_column($s['menus'],null,'id')['high-pockets'];$package=hpm_make_package($m);$id=hpm_import_package(json_decode(wp_json_encode($package),true));$after=hpm_upgrade(maybe_unserialize(hpm_raw_state()));$copy=array_column($after['menus'],null,'id')[$id];echo wp_json_encode(['pages'=>$copy['pages'],'count'=>count($copy['pages'])]);return;
}
if($op==='tamper'){
 $b=json_decode(file_get_contents('php://input'),true);$r=new WP_REST_Request('POST');$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($b));$result=hpm_save($r);echo wp_json_encode(is_wp_error($result)?['code'=>$result->get_error_code(),'message'=>$result->get_error_message()]:['accepted'=>true]);return;
}
require_once ABSPATH.'wp-admin/includes/plugin.php';
echo wp_json_encode(['wordpress'=>$GLOBALS['wp_version'],'version'=>get_plugin_data(WP_PLUGIN_DIR.'/high-pockets-menu-manager/menu-manager.php')['Version'],'state'=>hpm_upgrade(maybe_unserialize(hpm_raw_state()))]);
