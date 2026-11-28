<?php
require '/wordpress/wp-load.php';
wp_set_current_user(1);

function usb_qr_assert($condition,$message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function usb_qr_result($value) {
    usb_qr_assert(!is_wp_error($value), is_wp_error($value)?$value->get_error_message():'');
    return $value;
}
$fixture=get_option('quick_fixture_ids');
$sample=HPADS_Core::get($fixture[1],'creative');
$location=HPADS_Core::get($sample['data']['locations'][0],'location');
$playlist=usb_qr_result(HPADS_Core::put('playlist','USB QR release fixture',$location['id'],[
    'purpose'=>'primary','category'=>'ads','active_limit'=>5,'ad_slots'=>0,'items'=>[],
]));
$ads=[];
foreach (['Existing QR'=>true,'Add QR after assignment'=>false,'Deliberately disabled QR'=>false] as $title=>$enabled) {
    $ads[]=usb_qr_result(HPADS_Placements::save([
        'owner'=>'company:'.$location['parent_id'],'title'=>$title,'record_type'=>'placement',
        'attachment_id'=>$sample['data']['attachment_id'],'locations'=>[$location['id']],
        'active'=>true,'orientation'=>'horizontal','qr_enabled'=>$enabled,
    ]));
}
foreach ($ads as $index=>$id) {
    $ad=HPADS_Core::get($id,'creative');
    $p=HPADS_Core::get($playlist,'playlist');
    usb_qr_result(HPADS_Playlist_Manager::update($p,[
        'operation'=>'choose','reservation'=>$index+1,'token'=>$p['revision'],'ad'=>$id,
        'revision'=>$ad['data']['content_revision'],'record_revision'=>$ad['revision'],'orientation'=>'horizontal',
    ]));
}
$before=usb_qr_result(HPADS_Core::publish($playlist));
$tv=usb_qr_result(HPADS_Core::put('device','USB QR fixture TV',$location['id'],[
    'type'=>'mixed','orientation'=>'horizontal','primary_playlist'=>$playlist,'playback_mix_mode'=>'legacy','enabled'=>true,
]));
$writer=usb_qr_result(HPADS_Core::put('device','USB QR fixture writer',$location['id'],[
    'type'=>'usb_writer','usb_locations'=>[$location['id']],'key_hash'=>hash('sha256','local-test-only'),'enabled'=>true,
]));
$approvalVenue=usb_qr_result(HPADS_Core::put('company','Approval fixture venue',0,['active'=>true,'ad_approval_policy'=>['required'=>false]]));
$approvalLocation=usb_qr_result(HPADS_Core::put('location','Approval fixture room',$approvalVenue,['duration'=>10]));
$advertiser=usb_qr_result(HPADS_Core::put('advertiser','Approval fixture advertiser',0,[
    'venues'=>[$approvalVenue],'approved_placements'=>[$approvalLocation],
]));
$data=array_merge($sample['data'],[
    'owner_type'=>'advertiser','owner_id'=>$advertiser,'locations'=>[$approvalLocation],
    'rotation_id'=>0,'qr_enabled'=>false,'content_revision'=>1,
]);
unset($data['approval_override']);
$restrictedAd=usb_qr_result(HPADS_Core::put('creative','Approval-gated QR fixture',$advertiser,$data));
$restrictedPlaylist=usb_qr_result(HPADS_Core::put('playlist','Approval QR fixture playlist',$approvalLocation,[
    'purpose'=>'primary','category'=>'ads','active_limit'=>5,'ad_slots'=>0,'items'=>[],
]));
$p=HPADS_Core::get($restrictedPlaylist,'playlist');
$snapshot=usb_qr_result(HPADS_Playlist_Manager::snapshot(HPADS_Core::get($restrictedAd,'creative'),$p));
usb_qr_result(HPADS_Playlist_Manager::save($p,[['creative_id'=>$restrictedAd,'snapshot'=>$snapshot]]));
usb_qr_result(HPADS_Core::publish($restrictedPlaylist));
$venue=HPADS_Core::get($approvalVenue,'company');
$settings=$venue['data'];
$settings['ad_approval_policy']=['required'=>true,'mode'=>'any','reviewers'=>[]];
usb_qr_result(HPADS_Core::put('company',$venue['title'],0,$settings,$venue['id'],$venue['revision']));
$ad=HPADS_Core::get($restrictedAd,'creative');
$data['content_revision']=2;
$data['qr_enabled']=true;
usb_qr_result(HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$data,$ad['id'],$ad['revision']));
usb_qr_assert(!HPADS_Workflow::approved(HPADS_Core::get($restrictedAd,'creative'),$approvalLocation),'Fixture QR edit must require approval.');
$gated=usb_qr_result(HPADS_Core::publish($restrictedPlaylist));
usb_qr_assert(empty(HPADS_Core::version($gated)['items'][0]['qr_enabled']),'Unapproved QR leaked into a publication.');
$record=HPADS_Core::get($writer,'device');
$in=['enabled'=>true,'type'=>'usb_writer','usb_locations'=>[$location['id']]];
usb_qr_assert(is_wp_error(HPADS_USB_Writer::prepare($in+['remote_shell_url'=>'http://connect.example.test/shell'],$record,$location['id'])),'Non-HTTPS shell link accepted.');
usb_qr_assert(is_wp_error(HPADS_USB_Writer::prepare($in+['screen_share_url'=>'https://name:password@connect.example.test/screen'],$record,$location['id'])),'URL credentials accepted.');
wp_set_current_user(get_user_by('login','limited-quick')->ID);
usb_qr_assert(is_wp_error(HPADS_USB_Writer::prepare($in+['screen_share_url'=>'https://connect.example.test/screen'],$record,$location['id'])),'Out-of-scope writer save accepted.');
wp_set_current_user(1);
update_option('usb_writer_qr_fixture',[
    'tv'=>$tv,'writer'=>$writer,'writerPost'=>HPADS_Storage::post_id($writer),'playlist'=>$playlist,
    'playlistPost'=>HPADS_Storage::post_id($playlist),'ads'=>$ads,'before'=>$before,
]);
