<?php
if(!defined('ABSPATH'))exit;
/** Generated preview artwork is a normal WordPress featured-image attachment. */
final class HPADS_Featured_Image {
    static function decode($value){
        if(!is_string($value)||strlen($value)>6000000||!preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~D',$value,$m))return HPADS_Core::error('Invalid generated featured image.');
        $bytes=base64_decode($m[1],true);$size=$bytes!==false?@getimagesizefromstring($bytes):false;
        if(!$size||$size[2]!==IMAGETYPE_PNG||$size[0]>1920||$size[1]>1920||$size[0]*$size[1]>2073600)return HPADS_Core::error('Generated featured image must be a PNG of at most 1920 pixels per side.');
        return $bytes;
    }
    static function save($pid,$value){
        if(!current_user_can('edit_post',$pid)||!in_array(get_post_type($pid),['hpads_placement','hpads_template'],true))return HPADS_Core::error('Featured image access denied.',403);
        $bytes=self::decode($value);if(is_wp_error($bytes))return $bytes;
        $hash=hash('sha256',$bytes);if(get_post_meta($pid,'_hwads_featured_hash',true)===$hash&&get_post_thumbnail_id($pid))return true;
        $file=wp_upload_bits('ad-'.$pid.'-'.substr($hash,0,12).'.png',null,$bytes);if(!empty($file['error']))return HPADS_Core::error('Featured image upload failed.');
        $id=wp_insert_attachment(['post_title'=>get_the_title($pid).' — Ad preview','post_mime_type'=>'image/png','post_status'=>'inherit'],$file['file'],$pid,true);
        if(is_wp_error($id)){wp_delete_file($file['file']);return $id;}
        require_once ABSPATH.'wp-admin/includes/image.php';
        wp_update_attachment_metadata($id,wp_generate_attachment_metadata($id,$file['file']));
        if(!set_post_thumbnail($pid,$id))return HPADS_Core::error('Could not set the generated featured image.');
        update_post_meta($pid,'_hwads_featured_hash',$hash);return true;
    }
}
