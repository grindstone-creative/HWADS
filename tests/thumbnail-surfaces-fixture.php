<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);
foreach(HPADS_Core::all('creative') as $r){if($r['title']==='Thumbnail test video'){$video=$r;break;}}
$d=$video['data'];$d['thumbnail_time']=.8;HPADS_Core::put('creative',$video['title'],$video['parent_id'],$d,$video['id'],$video['revision']);$video=HPADS_Core::get($video['id']);$template=HPADS_Placements::copy($video,'template');if(is_wp_error($template))throw new Exception($template->get_error_message());
$p=HPADS_Core::get($video['data']['rotation_id'],'playlist');$l=HPADS_Core::get($p['parent_id'],'location');
file_put_contents('/wordpress/wp-content/thumbnail-surfaces.json',wp_json_encode(['playlist_pid'=>HPADS_Storage::post_id($p['id']),'video'=>$video['id'],'template'=>$template,'dashboard'=>HPADS_Venue_Editor_Dashboard::url($l['parent_id'],'playlists',$l['id'])]));
