<?php
require __DIR__.'/wp-load.php';
if (!current_user_can('manage_options')) { wp_die('Local fixture only.',null,['response'=>403]); }
header('Content-Type: application/json');

if (isset($_GET['ad'],$_GET['playlist'])) {
    $ad=HPADS_Core::get(absint($_GET['ad']),'creative');
    $playlist=HPADS_Core::get(absint($_GET['playlist']),'playlist');
    $current=HPADS_Core::version($playlist['data']['published_version']);
    $prior=HPADS_Core::version(absint($_GET['prior']??0));
    $pid=HPADS_Storage::post_id($ad['id']);
    echo wp_json_encode([
        'layout'=>$ad['data']['qr_layout'],'menu'=>$ad['data']['menu_binding']??null,
        'version'=>$current['version_id'],'live'=>$current['items'][0]['qr_layout'],
        'prior'=>$prior['items'][0]['qr_layout']??null,
        'landing'=>HPADS_Visit_Metrics::landing_url($ad['id'],$current['version_id']),
        'prior_landing'=>HPADS_Visit_Metrics::landing_url($ad['id'],$prior['version_id']),
        'thumbnail'=>(int)get_post_thumbnail_id($pid),
        'thumbnail_url'=>wp_get_attachment_url(get_post_thumbnail_id($pid)),
        'featured_stamp'=>get_post_meta($pid,'_hivertise_featured_qr',true),
        'revision'=>$ad['data']['content_revision'],
        'body'=>$ad['data']['description'],
        'show_title'=>$ad['data']['show_page_title']??true,
        'show_media'=>$ad['data']['show_ad_on_page']??true,
    ]);
    exit;
}

function fixture_ok($value) {
    if (is_wp_error($value)) { wp_die($value->get_error_message()); }
    return $value;
}

if (!empty($_GET['attachment_links'])) {
    update_option('permalink_structure','/%postname%/');
}
$managed=($_GET['mode']??'')==='managed';
update_option('hwads_ad_slots_enabled',$managed?'1':'0');
$venue=fixture_ok(HPADS_Core::put('company','QR test venue',0,[]));
$location=fixture_ok(HPADS_Core::put('location','QR test location',$venue,[]));
$playlist=fixture_ok(HPADS_Core::put('playlist','Vendor Ads',$location,['purpose'=>'primary','items'=>[]]));
$owner=HPADS_Core::get($location,'location');
$location_data=$owner['data'];$location_data['primary_playlist']=$playlist;
fixture_ok(HPADS_Core::put('location',$owner['title'],$venue,$location_data,$location,$owner['revision']));

$image=imagecreatetruecolor(1920,1080);
imagefill($image,0,0,imagecolorallocate($image,35,76,121));
ob_start();imagejpeg($image);$bytes=ob_get_clean();imagedestroy($image);
$upload=wp_upload_bits('placement-qr.jpg',null,$bytes);
$attachment=fixture_ok(wp_insert_attachment(['post_title'=>'Placement image','post_mime_type'=>'image/jpeg','post_status'=>'inherit'],$upload['file'],0,true));
wp_update_attachment_metadata($attachment,['width'=>1920,'height'=>1080,'file'=>_wp_relative_upload_path($upload['file'])]);

$layout=HPADS_Visuals::qr(['x'=>76,'y'=>49,'size'=>16]);
$id=fixture_ok(HPADS_Core::put('creative','Ad with a movable QR',0,[
    'record_type'=>'placement','workflow'=>2,'owner_type'=>'company','owner_id'=>$venue,
    'locations'=>[$location],'rotation_id'=>$managed?0:$playlist,'slot_library'=>$managed?1:0,
    'attachment_id'=>$attachment,'orientation'=>'horizontal','width'=>1920,'height'=>1080,
    'description'=>'<p>QR placement landing page</p>','content_revision'=>1,'active'=>true,'state'=>'draft',
    'qr_enabled'=>$managed,'qr_layout'=>$layout,'show_ad_on_page'=>true,
    'menu_binding'=>['menu_id'=>'old-menu','output'=>'landscape','revision'=>'old','by'=>get_current_user_id()],
]));
// A valid existing Menu Manager binding remains eligible after an ordinary save.
$record=HPADS_Core::get($id,'creative');
$source=['menu_id'=>'old-menu','output'=>'landscape','revision'=>'old','owner'=>'company:'.$venue];
update_post_meta($attachment,'_hivertise_menu_source',$source);
$keep=HPADS_Menu_Manager::prepare([],$record,$record['data']);
delete_post_meta($attachment,'_hivertise_menu_source');
if (($keep['menu_binding']??null)!==$record['data']['menu_binding']) {
    wp_die('A valid existing menu binding was removed.');
}

$p=HPADS_Core::get($playlist,'playlist');
$entry=['creative_id'=>$id];
if ($managed) { $entry['snapshot']=fixture_ok(HPADS_Playlist_Manager::snapshot(HPADS_Core::get($id,'creative'),$p)); }
$data=$p['data'];$data['items']=[$entry];
fixture_ok(HPADS_Core::put('playlist',$p['title'],$location,$data,$playlist,$p['revision']));
$version=fixture_ok(HPADS_Core::publish($playlist));
$website=(int)(get_option('hive_location_defaults_'.$location)['website']??0);
$frame=HPADS_Website_Playlists::frame($website,['source'=>'client']);
if (!empty($_GET['native_published'])) { fixture_ok(wp_update_post(['ID'=>HPADS_Storage::post_id($id),'post_status'=>'publish'],true)); }
$divi=[];
if (!empty($_GET['divi_builder'])) {
    update_post_meta(HPADS_Storage::post_id($id),'_et_pb_use_builder','on');
    $divi['divi_nonce']=wp_create_nonce('et_fb_save_nonce');
}
echo wp_json_encode(compact('layout','version','playlist','frame','attachment')+['ad'=>$id,'pid'=>HPADS_Storage::post_id($id)]+$divi);
