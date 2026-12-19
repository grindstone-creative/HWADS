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
if (isset($_GET['legacy_export'])) {
    global $wpdb;
    $table=HPADS_Core::table(true);
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$published['version_id']),ARRAY_A);
    $manifest=json_decode($row['manifest'],true);
    foreach ($manifest['items'][0]['photos'] as &$photo) { unset($photo['variant_id'],$photo['variant_title']); }
    unset($photo,$row['id']);
    $row['manifest']=wp_json_encode($manifest);
    if (!$wpdb->insert($table,$row)) { wp_die('Could not create older publication fixture.'); }
    $version=(int)$wpdb->insert_id;
    $location=HPADS_Core::get($device['parent_id'],'location');
    $group=HPADS_USB_Export::group($version,$device,$location,time(),HPADS_Box_Attribution::context($device),true);
    echo wp_json_encode(['version'=>$version,'codes'=>array_column($group['items'][0]['photos'],'qr_url')]);
    return;
}
if (isset($_GET['shuffle'])) {
    $cover=HPADS_Embeds::public_items([$item])[0];
    unset($cover['photos']);
    $cover['qr_enabled']=false;
    HPADS_Website_Playlists::document([
        'groups'=>[
            ['id'=>1,'weight'=>2,'items'=>[array_replace($cover,['id'=>1,'title'=>'Group A'])]],
            ['id'=>2,'weight'=>1,'items'=>[array_replace($cover,['id'=>2,'title'=>'Group B'])]],
        ],
        'display'=>['mode'=>'single','autoplay'=>true]+HPADS_Website_Playlists::DEFAULTS,
        'preview'=>isset($_GET['preview']),
    ]);
}
$path=wp_upload_dir()['basedir'].'/hpads-snapshots/'.basename($item['url']);
$image=imagecreatefromjpeg($path);
$pixels=[];
foreach (['left'=>[4,540],'inset'=>[100,540],'top'=>[960,4],'middle'=>[960,540]] as $key=>[$x,$y]) {
    $color=imagecolorat($image,$x,$y);
    $pixels[$key]=[($color>>16)&255,($color>>8)&255,$color&255];
}
$weighted=album_ok(HPADS_USB_Export::plan($device,false,60,time(),true));
$all=album_ok(HPADS_USB_Export::plan($device,false,60,time(),true,true));
if (isset($_GET['observe'])) {
    $location=HPADS_Core::get($device['parent_id'],'location');
    $grant=HPADS_Analytics::grant($device,$location,$published['version_id']);
    foreach ($item['photos'] as $photo) {
        $observation=album_ok(HPADS_Analytics::observation([
            'play_id'=>wp_generate_uuid4(),'placement_id'=>(int)$ad['id'],'version_id'=>(int)$published['version_id'],
            'started_at'=>time(),'seq'=>1,'elapsed_ms'=>2000,'outcome'=>'playing','engine'=>'browser',
            'grant'=>$grant,'variant_id'=>$photo['variant_id'],
        ],$device['id']));
        if (!album_ok(HPADS_Analytics::store($observation))) { wp_die('Could not store a creative play.'); }
    }
}
$report=album_ok(HPADS_Engagement::record_data('placement',$ad['id'],wp_date('Y-m-d'),wp_date('Y-m-d')));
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
    'weightedCoverage'=>$weighted['photo_coverage'],
    'allCoverage'=>$all['photo_coverage'],
    'variants'=>array_column($item['photos']??[],'variant_id'),
    'usbCodes'=>array_column($all['slides'],'qr_url'),
    'report'=>$report['variants'],
    'albumScans'=>$report['album_scans'],
]);
