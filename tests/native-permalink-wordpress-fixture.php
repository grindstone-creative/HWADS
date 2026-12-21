<?php
require __DIR__.'/wp-load.php';
if(!current_user_can('manage_options')){http_response_code(403);exit;}
if(isset($_GET['rename'])&&get_post_type((int)$_GET['rename'])==='hpads_placement')wp_update_post(['ID'=>(int)$_GET['rename'],'post_name'=>sanitize_title($_GET['slug']??'')]);
if(isset($_GET['prepare_trash'])&&get_post_type((int)$_GET['prepare_trash'])==='hpads_placement'&&!wp_trash_post((int)$_GET['prepare_trash'])){http_response_code(409);exit;}
if(isset($_GET['theme'])&&wp_get_theme('hwads-base')->exists())switch_theme('hwads-base');
if(isset($_GET['structure'])){update_option('permalink_structure',$_GET['structure']);flush_rewrite_rules(false);}
if(isset($_GET['flush']))flush_rewrite_rules(false);
$out=['version'=>get_bloginfo('version'),'structure'=>get_option('permalink_structure'),'home'=>home_url('/'),'ads'=>[]];
foreach(HPADS_Core::all('creative') as $ad){if(HPADS_Placements::is_template($ad))continue;$pid=HPADS_Storage::post_id($ad['id']);$post=get_post($pid);$item=HPADS_Placements::published_item($ad['id']);$out['ads'][]=['id'=>$ad['id'],'pid'=>$pid,'title'=>$ad['title'],'revision'=>$ad['revision'],'content_revision'=>$ad['data']['content_revision']??1,'status'=>$post->post_status,'slug'=>$post->post_name,'url'=>HPADS_Placements::public_url($ad['id']),'signed_landing'=>$item?HPADS_Visit_Metrics::landing_url($ad['id'],$item['version_id']):'','preview'=>get_preview_post_link($pid),'public_title'=>$item['title']??'','published'=>(bool)$item,'body'=>$ad['data']['description']??'','text'=>$ad['data']['landing_text']??'','version'=>$item['version_id']??0];}
header('Content-Type: application/json');echo wp_json_encode($out);
