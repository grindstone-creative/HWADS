<?php
require __DIR__.'/wp-load.php';
if(!current_user_can('manage_options'))wp_die('Local fixture only.',null,['response'=>403]);
header('Content-Type: application/json');

function review_fixture_check($value){
    if(is_wp_error($value))wp_die($value->get_error_message());
    return $value;
}
function fixture_user($role,$field,$ids){
    $name='test_'.wp_generate_password(9,false,false);
    $id=review_fixture_check(wp_create_user($name,wp_generate_password(22,false,false)));
    (new WP_User($id))->set_role($role);
    update_user_meta($id,$field,$ids);
    $expires=time()+3600;
    $token=WP_Session_Tokens::get_instance($id)->create($expires);
    return ['id'=>$id,'cookies'=>[
        AUTH_COOKIE=>wp_generate_auth_cookie($id,$expires,'auth',$token),
        LOGGED_IN_COOKIE=>wp_generate_auth_cookie($id,$expires,'logged_in',$token),
    ]];
}
function current_version($playlist){
    $p=HPADS_Core::get($playlist,'playlist');
    $version=(int)($p['data']['published_version']??0);
    return $version?HPADS_Core::version($version):null;
}

$playlist=absint($_GET['playlist']??0);
if($playlist){
    $id=absint($_GET['ad']??0);
    $ad=HPADS_Core::get($id,'creative');
    if(!$ad||$ad['title']!=='Draft workflow ad')wp_die('Fixture ad unavailable.');
    if(isset($_GET['publish']))review_fixture_check(HPADS_Core::publish($playlist));
    $submitted=HPADS_Approvals::submitted($ad);
    echo wp_json_encode(['draft'=>$ad['data']['description'],'submitted'=>$submitted['data']['description']??null,
        'revision'=>$ad['data']['content_revision'],'version'=>current_version($playlist)]);
    exit;
}

update_option('hpads_settings',['approval_mode'=>'manual']);
$mode=($_GET['mode']??'')==='managed'?'managed':'legacy';
update_option('hwads_ad_slots_enabled',$mode==='managed'?'1':'0');
$venue=review_fixture_check(HPADS_Core::put('company','Draft workflow venue',0,['active'=>true]));
$location=review_fixture_check(HPADS_Core::put('location','Draft workflow location',$venue,['duration'=>10,'active'=>true]));
$owner=review_fixture_check(HPADS_Core::put('advertiser','Draft workflow advertiser',0,['venues'=>[$venue],'approved_placements'=>[$location]]));
$author=fixture_user('hpads_advertiser_admin','hpads_advertisers',[$owner]);
$reviewer=fixture_user('hpads_venue_user','hpads_companies',[$venue]);
$outsider=fixture_user('hpads_venue_user','hpads_companies',[]);
$record=HPADS_Core::get($venue,'company');
$details=$record['data'];
$details['ad_approval_policy']=['required'=>true,'mode'=>'any','reviewers'=>[$reviewer['id']]];
review_fixture_check(HPADS_Core::put('company',$record['title'],0,$details,$venue,$record['revision']));

$image=imagecreatetruecolor(1920,1080);
imagefill($image,0,0,imagecolorallocate($image,15,80,145));
ob_start();imagejpeg($image);$bytes=ob_get_clean();imagedestroy($image);
$upload=wp_upload_bits('review-draft.jpg',null,$bytes);
$attachment=review_fixture_check(wp_insert_attachment(['post_title'=>'Review draft image','post_mime_type'=>'image/jpeg','post_status'=>'inherit'],$upload['file'],0,true));
wp_update_attachment_metadata($attachment,['width'=>1920,'height'=>1080,'file'=>_wp_relative_upload_path($upload['file'])]);

$playlist=review_fixture_check(HPADS_Core::put('playlist','Draft workflow playlist',$location,['purpose'=>'primary','items'=>[]]));
$id=review_fixture_check(HPADS_Core::put('creative','Draft workflow ad',$owner,[
    'record_type'=>'placement','workflow'=>2,'owner_type'=>'advertiser','owner_id'=>$owner,
    'rotation_id'=>$mode==='legacy'?$playlist:0,'slot_library'=>$mode==='managed'?1:0,
    'locations'=>[$location],'attachment_id'=>$attachment,'orientation'=>'horizontal','width'=>1920,'height'=>1080,
    'description'=>'<p>First public landing</p>','state'=>'draft','active'=>true,'content_revision'=>1,
    'approval_override'=>['revision'=>1,'by'=>get_current_user_id()], 'show_page_title'=>true
]));
$p=HPADS_Core::get($playlist,'playlist');$ad=HPADS_Core::get($id,'creative');$data=$p['data'];
$entry=['creative_id'=>$id];
if($mode==='managed')$entry['snapshot']=review_fixture_check(HPADS_Playlist_Manager::snapshot($ad,$p));
$data['items']=[$entry];
review_fixture_check(HPADS_Core::put('playlist',$p['title'],$location,$data,$playlist,$p['revision']));
review_fixture_check(HPADS_Core::publish($playlist));
echo wp_json_encode(compact('id','author','reviewer','outsider','owner','location','playlist','attachment')+['pid'=>HPADS_Storage::post_id($id)]);
