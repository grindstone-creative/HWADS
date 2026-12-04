<?php
$_COOKIE['playground_auto_login_already_happened']='1';require '/wordpress/wp-load.php';wp_set_current_user(1);try{
$checks=0;function composition_ok($value,$label){global $checks;if(!$value)throw new Exception('FAIL: '.$label);$checks++;echo "PASS: $label\n";}
$f=json_decode(file_get_contents('/wordpress/wp-content/website-community-fixture.json'),true);
$vendor=HPADS_Core::get($f['vendor'],'playlist');$location=(int)$vendor['parent_id'];
$nested=HPADS_Core::put('playlist','Nested source',$location,['purpose'=>'primary','category'=>'menus','active_limit'=>100,'items'=>[],'sources'=>[]]);
if(is_wp_error($nested))throw new Exception($nested->get_error_message());
$version=HPADS_Core::publish($nested);composition_ok(!is_wp_error($version),'empty source playlist can publish');
$website=HPADS_Core::put('playlist','Composition website',$location,['purpose'=>'primary','category'=>'website','active_limit'=>100,'items'=>[],'sources'=>[$f['vendor']], 'website_display'=>HPADS_Website_Playlists::DEFAULTS]);
if(is_wp_error($website))throw new Exception($website->get_error_message());
$website_version=HPADS_Core::publish($website);composition_ok(!is_wp_error($website_version),'Website playlist publishes from selected source');
$website_manifest=HPADS_Core::version($website_version);$vendor_manifest=HPADS_Core::version($vendor['data']['published_version']);
composition_ok(count($website_manifest['items'])===count($vendor_manifest['items']),'Website publication snapshots source ads in order (Website '.count($website_manifest['items']).', source '.count($vendor_manifest['items']).', configured '.wp_json_encode(HPADS_Core::get($website,'playlist')['data']['sources']??[]).')');
composition_ok((int)$website_manifest['items'][0]['source_playlist_id']===(int)$f['vendor'],'flattened item records its source playlist');
$parent=HPADS_Core::put('playlist','Nested parent',$location,['purpose'=>'primary','category'=>'ads','active_limit'=>100,'items'=>[],'sources'=>[$website]]);
if(is_wp_error($parent))throw new Exception($parent->get_error_message());
$parent_version=HPADS_Core::publish($parent);composition_ok(!is_wp_error($parent_version),'ordinary playlist can include a published Website playlist');
composition_ok(count(HPADS_Core::version($parent_version)['items'])===count($vendor_manifest['items']),'nested playlist composition is flattened into playback order');
$p=HPADS_Core::get($website,'playlist');$data=$p['data'];$data['sources'][]=$parent;
$saved=HPADS_Core::put('playlist',$p['title'],$location,$data,$p['id'],$p['revision']);if(is_wp_error($saved))throw new Exception($saved->get_error_message());
$cycle=HPADS_Core::publish($website);composition_ok(is_wp_error($cycle)&&str_contains($cycle->get_error_message(),'loop'),'circular playlist reference is rejected');
composition_ok(HPADS_Core::get($website,'playlist')['data']['published_version']===$website_version,'failed circular update preserves prior published version');
$other=HPADS_Core::put('location','Composition other location',HPADS_Core::get($location,'location')['parent_id'],[]);
if(is_wp_error($other))throw new Exception($other->get_error_message());
$foreign=HPADS_Core::put('playlist','Foreign source',$other,['purpose'=>'primary','category'=>'ads','active_limit'=>15,'items'=>[]]);
if(is_wp_error($foreign))throw new Exception($foreign->get_error_message());
$invalid=HPADS_Playlist_Limits::sources($parent,$location,[$foreign]);composition_ok(is_wp_error($invalid),'playlists cannot include sources from another location');
$unpublished=HPADS_Core::put('playlist','Unpublished source',$location,['purpose'=>'primary','category'=>'menus','active_limit'=>5,'items'=>[]]);
if(is_wp_error($unpublished))throw new Exception($unpublished->get_error_message());
composition_ok(is_wp_error(HPADS_Playlist_Limits::sources($parent,$location,[$unpublished])),'unpublished source cannot be included in a published playlist');
composition_ok(is_wp_error(HPADS_Playlist_Limits::sources($parent,$location,[99999999])),'missing source cannot be included');
echo "PLAYLIST COMPOSITION TOTAL: $checks checks passed\n";
}catch(Throwable $e){echo 'PLAYLIST COMPOSITION ERROR: '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine()."\n";throw $e;}
