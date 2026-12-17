<?php
require __DIR__.'/wp-load.php';
if (!current_user_can('manage_options')) { wp_die('Local fixture only.',null,['response'=>403]); }
header('Content-Type: application/json');

function album_ok($value) {
    if (is_wp_error($value)) { wp_die($value->get_error_message()); }
    return $value;
}

if (!isset($_GET['ad'])) {
    $_GET=['mode'=>'managed','native_published'=>'1','attachment_links'=>'1'];
    ob_start();
    require __DIR__.'/ad-save-fixture.php';
    $fixture=json_decode(ob_get_clean(),true);
    $photos=[];
    foreach ([['First photo',1800,1200,[228,20,24]],['Third photo',810,1440,[25,180,45]]] as [$name,$width,$height,$rgb]) {
        $image=imagecreatetruecolor($width,$height);
        imagefill($image,0,0,imagecolorallocate($image,...$rgb));
        ob_start();imagejpeg($image,null,100);$bytes=ob_get_clean();
        $upload=wp_upload_bits(sanitize_title($name).'.jpg',null,$bytes);
        $id=album_ok(wp_insert_attachment(['post_title'=>$name,'post_mime_type'=>'image/jpeg','post_status'=>'inherit'],$upload['file'],0,true));
        wp_update_attachment_metadata($id,['width'=>$width,'height'=>$height,'file'=>_wp_relative_upload_path($upload['file'])]);
        $photos[]=$id;
    }
    $playlist=HPADS_Core::get($fixture['playlist'],'playlist');
    $device=album_ok(HPADS_Core::put('device','Album TV',(int)$playlist['parent_id'],[
        'type'=>'mixed','enabled'=>true,'orientation'=>'horizontal','primary_playlist'=>$playlist['id'],'playback_mix_mode'=>'legacy',
    ]));
    echo wp_json_encode($fixture+compact('photos','device'));
    return;
}

$ad=HPADS_Core::get(absint($_GET['ad']),'creative');
$playlist=HPADS_Core::get(absint($_GET['playlist']),'playlist');
$device=HPADS_Core::get(absint($_GET['device']),'device');
$published=HPADS_Core::version($playlist['data']['published_version']);
$item=$published['items'][0];
$path=wp_upload_dir()['basedir'].'/hpads-snapshots/'.basename($item['url']);
$image=imagecreatefromjpeg($path);
$pixels=[];
foreach (['left'=>[4,540],'inset'=>[100,540],'top'=>[960,4],'middle'=>[960,540]] as $key=>[$x,$y]) {
    $color=imagecolorat($image,$x,$y);
    $pixels[$key]=[($color>>16)&255,($color>>8)&255,$color&255];
}
$weighted=album_ok(HPADS_USB_Export::plan($device,false,60,time(),true));
$all=album_ok(HPADS_USB_Export::plan($device,false,60,time(),true,true));
echo wp_json_encode([
    'ids'=>$ad['data']['photo_ids']??[],
    'sizing'=>$ad['data']['image_sizing']??'',
    'width'=>$item['width'],
    'height'=>$item['height'],
    'pixels'=>$pixels,
    'publication'=>$published['version_id'],
    'effectiveVersion'=>$all['published_playlists'][0]['published_version_id'],
    'qr'=>$item['qr_url'],
    'urls'=>array_column($item['photos']??[],'url'),
    'weighted'=>array_column($weighted['slides'],'url'),
    'all'=>array_column($all['slides'],'url'),
    'albumFormat'=>!empty($all['filters']['include_all_photos']),
]);
