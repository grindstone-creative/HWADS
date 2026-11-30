<?php
if (!defined('ABSPATH')) { exit; }
/** Copy setup, never connectivity, credentials or delivery history. */
final class HPADS_Device_Duplicate {
    const SETTINGS=['type','orientation','custom_type','primary_playlist','secondary_playlist','house_playlist','secondary_mode','playback_mix_mode','branding_attachment_id','branding_attachment_id_mode','startup_branding_attachment_id','startup_branding_attachment_id_mode'];
    static function allowed($record) {
        return $record && $record['kind']==='device' && !HPADS_USB_Writer::is_writer($record) && !HPADS_View_As::state() && HPADS_Core::can($record,true) && (HPADS_Workflow::global_admin() || current_user_can('hpads_admin') || current_user_can('hpads_account_manager')) && HPADS_Core::can(HPADS_Core::get($record['parent_id'],'location'),true);
    }
    static function url($record) {
        return wp_nonce_url(HIVE_URLs::query(['action'=>'hwads_duplicate_device','id'=>$record['id']],admin_url('admin-post.php')),'hwads_duplicate_device_'.$record['id']);
    }
    static function copy($id) {
        $record=HPADS_Core::get($id,'device');
        if (!self::allowed($record)) { return HPADS_Core::error('You cannot duplicate this device.',403); }
        $data=array_intersect_key($record['data'],array_flip(self::SETTINGS));
        // Enabled preserves USB export eligibility. No usable connection key is issued.
        $data['enabled']=!empty($record['data']['enabled']);
        $data['key_hash']=hash('sha256',random_bytes(32));
        return HPADS_Core::put('device',mb_strcut($record['title'],0,190,'UTF-8').' (copy)',(int)$record['parent_id'],$data);
    }
    static function handle() {
        $id=absint($_GET['id']??0);
        check_admin_referer('hwads_duplicate_device_'.$id);
        $result=self::copy($id);
        if(is_wp_error($result)){wp_die(esc_html($result->get_error_message()),'', ['response'=>403]);}
        wp_safe_redirect(HPADS_Admin::url('device',$result));exit;
    }
}
add_action('admin_post_hwads_duplicate_device',['HPADS_Device_Duplicate','handle']);
