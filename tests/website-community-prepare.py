"""Prepare a local WordPress install for the Website Playlists and Community browser test."""
import json
from pathlib import Path
import sys

root = Path(__file__).resolve().parent
blueprint = json.loads((root / 'featured-wordpress-blueprint.json').read_text())
blueprint['steps'].append({'step':'runPHP','code':"""<?php
require '/wordpress/wp-load.php';
wp_set_current_user(1);
(function(){
try {
function fixture_ok($value){if(is_wp_error($value))throw new RuntimeException($value->get_error_message());return $value;}
$quick=get_option('quick_fixture_ids');
$old=HPADS_Core::get($quick[1],'creative');
$location=(int)$old['data']['locations'][0];
$company=HPADS_Core::get($location,'location')['parent_id'];
$other=fixture_ok(HPADS_Core::put('location','Other location',$company,[]));
$fixture=['location'=>$location,'media'=>wp_get_attachment_url($old['data']['attachment_id'])];
$defaults=get_option('hive_location_defaults_'.$location);$fixture['website']=$defaults['website']??0;$fixture['website_post']=HPADS_Storage::post_id($fixture['website']);
$website=HPADS_Core::get($fixture['website'],'playlist');$website_data=$website['data'];$website_data['sources']=[];HPADS_Core::put('playlist',$website['title'],$website['parent_id'],$website_data,$website['id'],$website['revision']);
foreach (['vendor'=>['Vendor Ads','ads',['Vendor one','Vendor two','Vendor three']],
    'community'=>['Community','community',[]],
    'menu'=>['Menus','menus',['Menu item']], 'outside'=>['Other playlist','ads',[]]] as $key=>[$name,$category,$titles]) {
    $id=fixture_ok(HPADS_Core::put('playlist',$name,$key==='outside'?$other:$location,[
        'purpose'=>'primary','category'=>$category,'active_limit'=>10,'items'=>[],'sources'=>[],'ad_slots'=>0,
    ]));
    $entries=[];
    $p=HPADS_Core::get($id,'playlist');
    foreach ($titles as $title) {
        $ad=fixture_ok(HPADS_Placements::save([
            'owner'=>'company:'.$company,'title'=>$title,'record_type'=>'placement',
            'attachment_id'=>$old['data']['attachment_id'],'locations'=>[$location],
            'active'=>true,'orientation'=>'horizontal','qr_enabled'=>true,
        ]));
        $entries[]=['creative_id'=>$ad,'snapshot'=>fixture_ok(HPADS_Playlist_Manager::snapshot(HPADS_Core::get($ad,'creative'),$p))];
    }
    fixture_ok(HPADS_Playlist_Manager::save($p,$entries));
    $published=HPADS_Core::publish($id);
    if(is_wp_error($published))throw new RuntimeException($key.': '.$published->get_error_message().' '.wp_json_encode(['id'=>$id,'record'=>HPADS_Core::get($id),'fresh'=>HPADS_Playlist_Limits::fresh($id,'playlist'),'user'=>get_current_user_id(),'slots'=>HPADS_Ad_Slots::enabled()]));
    $fixture[$key]=$id;
}
$location_record=HPADS_Core::get($location,'location');$location_data=$location_record['data'];
$location_data['playback_mix']=['enabled'=>true,'groups'=>[
    ['playlist_id'=>(int)$fixture['vendor'],'weight'=>70],
    ['playlist_id'=>(int)$fixture['community'],'weight'=>30],
], 'fallback_id'=>0];
$saved_location=HPADS_Core::put('location',$location_record['title'],$location_record['parent_id'],$location_data,$location_record['id'],$location_record['revision']);
if(is_wp_error($saved_location))throw new RuntimeException($saved_location->get_error_message());
$community_device=fixture_ok(HPADS_Core::put('device','Community playlist export test',$location,[
    'type'=>'mixed','orientation'=>'horizontal','primary_playlist'=>$fixture['community'],'playback_mix_mode'=>'legacy','enabled'=>true,
]));
$fixture['community_device']=$community_device;
foreach(['flyer-author','flyer-stranger'] as $login){
    $user=fixture_ok(wp_create_user($login,'local-fixture-only-15'));
    (new WP_User($user))->set_role('subscriber');
}
file_put_contents('/wordpress/wp-content/website-community-fixture.json',wp_json_encode($fixture));
} catch (Throwable $e) { echo $e->getMessage().' at '.$e->getFile().':'.$e->getLine(); throw $e; }
})();
"""})
blueprint['steps'].append({'step':'writeFile','path':'/wordpress/website-community-state.php','data':"""<?php
require '/wordpress/wp-load.php';
if(!current_user_can('manage_options')){status_header(403);exit;}
header('Content-Type: application/json');
$f=json_decode(file_get_contents('/wordpress/wp-content/website-community-fixture.json'),true);
$id=(int)$f['community'];
$p=HPADS_Core::get($id,'playlist');
$f['current']=HPADS_Core::version($p['data']['published_version']);
$f['sections']=HPADS_Community_Sections::sections($id);
$f['records']=array_map(fn($post)=>HPADS_Community_Sections::info($post->ID,$id),HPADS_Community_Sections::records($id));
$f['impressions']=$wpdb->get_results("SELECT placement_id,playlist_id,source FROM ".HPADS_Web_Metrics::table()." WHERE event_kind='impression' ORDER BY received_at",ARRAY_A);
echo wp_json_encode($f);
"""})
blueprint['steps'].append({'step':'writeFile','path':'/wordpress/community-device-plan.php','data':"""<?php
require '/wordpress/wp-load.php';if(!current_user_can('manage_options')){status_header(403);exit;}
$f=json_decode(file_get_contents('/wordpress/wp-content/website-community-fixture.json'),true);
$plan=HIVE_Device_Delivery::export_plan(HPADS_Core::get($f['community_device'],'device'));
header('Content-Type: application/json');echo wp_json_encode($plan);
"""})
blueprint['steps'].append({'step':'writeFile','path':'/wordpress/website-community-login.php','data':"""<?php
require '/wordpress/wp-load.php';
$login=$_POST['login']??'';
if(!in_array($login,['flyer-author','flyer-stranger'],true)){status_header(403);exit;}
$user=wp_signon(['user_login'=>$login,'user_password'=>$_POST['password']??''],false);
if(is_wp_error($user)){status_header(403);echo $user->get_error_message();exit;}
echo 'Signed in';
"""})
blueprint['steps'].append({'step':'writeFile',
    'path':'/wordpress/wp-content/mu-plugins/000-website-frame-fixture.php',
    'data':"""<?php
// Playground auto-login must stay out of the anonymous embed and impression receiver.
$route=$_GET['rest_route']??'';
if (isset($_GET['hive_website_playlist']) || $route==='/adpoc/v1/embed-events' ||
    strpos($_SERVER['REQUEST_URI']??'','/wp-json/adpoc/v1/embed-events')!==false) {
    $_COOKIE['playground_auto_login_already_happened']='1';
}
"""})
Path(sys.argv[1]).write_text(json.dumps(blueprint))
