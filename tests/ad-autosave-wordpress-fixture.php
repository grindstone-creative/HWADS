<?php
require __DIR__.'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/post.php';
if(!current_user_can('manage_options'))wp_die('Local fixture requires an administrator.',null,['response'=>403]);
header('Content-Type: application/json');

$pid=absint($_GET['id']??0);
if($pid){
    if(get_post_type($pid)!=='hpads_placement')wp_die('Fixture ad is unavailable.');
    if(isset($_GET['autosave'])){
        $result=wp_autosave([
            'post_id'=>$pid,'post_type'=>'hpads_placement','post_title'=>'Test ad','content'=>'<p>Text from this editor tab</p>',
            '_wpnonce'=>wp_create_nonce('update-post_'.$pid),
        ]);
        if(is_wp_error($result))wp_die($result);
    }
    if(isset($_GET['another_edit'])){
        $result=wp_update_post(['ID'=>$pid,'post_content'=>'<p>Text from an explicit Divi-side edit</p>'],true);
        if(is_wp_error($result))wp_die($result);
    }
    $record=HPADS_Post_Types::record($pid);
    echo wp_json_encode([
        'native_content'=>get_post($pid)->post_content,'body'=>$record['data']['description'],
        'attachment'=>$record['data']['attachment_id'],'revision'=>$record['revision'],
        'content_revision'=>$record['data']['content_revision'],
        'submission_revision'=>$record['data']['submission_revision'],
        'autosave_result'=>$result??null,
    ]);
    exit;
}

update_option('hpads_settings',['approval_mode'=>'automatic']);
$owner=HPADS_Core::put('company','Autosave test venue',0,[]);
$location=HPADS_Core::put('location','Autosave test location',$owner,[]);
$attachments=[];
foreach([50,80] as $tone){
    $image=imagecreatetruecolor(1920,1080);
    imagefill($image,0,0,imagecolorallocate($image,$tone,110,140));
    ob_start();imagejpeg($image);$data=ob_get_clean();imagedestroy($image);
    $upload=wp_upload_bits('autosave-'.$tone.'.jpg',null,$data);
    $aid=wp_insert_attachment(['post_title'=>'Test image '.$tone,'post_mime_type'=>'image/jpeg','post_status'=>'inherit'],$upload['file'],0,true);
    if(is_wp_error($aid))wp_die($aid);
    wp_update_attachment_metadata($aid,['width'=>1920,'height'=>1080,'file'=>_wp_relative_upload_path($upload['file'])]);
    $attachments[]=$aid;
}
$id=HPADS_Core::put('creative','Test ad',0,[
    'record_type'=>'placement','owner_type'=>'company','owner_id'=>$owner,'slot_library'=>1,'locations'=>[$location],
    'attachment_id'=>$attachments[0],'description'=>'<p>Original saved text</p>','content_revision'=>1,
    'submission_revision'=>1,'state'=>'account_review',
]);
if(is_wp_error($id))wp_die($id);
$pid=HPADS_Storage::post_id($id);
echo wp_json_encode(['pid'=>$pid,'owner'=>$owner,'location'=>$location,'attachments'=>$attachments]);
