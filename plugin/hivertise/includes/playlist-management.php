<?php
if(!defined('ABSPATH'))exit;
/** Company defaults apply to new playlists; existing management is explicit. */
final class HPADS_Playlist_Management {
    static function default_mode($location){
        $l=HPADS_Core::get((int)$location,'location');$company=$l?HPADS_Core::get($l['parent_id'],'company'):null;
        return ($company['data']['vendor_playlist_default']??'manual')==='reserved'?'reserved':'manual';
    }
    static function company_fields($data){
        HPADS_Admin::select('New Vendor Ads playlists','vendor_playlist_default',['manual'=>'Manually managed (no credits or reservations)','reserved'=>'Reservation-based'],$data['vendor_playlist_default']??'manual');
        echo '<p class="description">Default for newly created Vendor Ads playlists at this company’s locations. Existing playlists keep their management setting.</p>';
    }
    static function company_input($in,$data){
        if(!array_key_exists('vendor_playlist_default',$in))return $data;
        if(!in_array($in['vendor_playlist_default'],['manual','reserved'],true))return HPADS_Core::error('Choose a valid Vendor Ads management default.');
        $data['vendor_playlist_default']=$in['vendor_playlist_default'];return $data;
    }
    static function fields($p){
        if(!$p||HPADS_Playlist_Limits::category($p)!=='ads'||!HPADS_Core::can($p,true)||HPADS_View_As::state()||!HPADS_Ad_Slots::enabled())return;
        $paid=HPADS_Ad_Slots::playlist($p);$next=$paid?'manual':'reserved';
        $url=wp_nonce_url(HIVE_URLs::query(['action'=>'hivertise_playlist_management','id'=>$p['id'],'revision'=>$p['revision'],'mode'=>$next],admin_url('admin-post.php')),'hivertise_playlist_management_'.$p['id']);
        echo '<p><strong>Management: '.($paid?'Reservation-based':'Manually managed').'</strong></p><p><a class="button" href="'.esc_url($url).'">Switch to '.($paid?'manual management':'reservations').'</a></p><p class="description">Save any edits first. Switching retains saved ads and publication history; publish/update to change delivery. Active or held reservations must be resolved before switching to manual management. Manual assignments are retained but do not become reservations.</p>';
    }
    static function change($id,$mode,$revision){
        if(!in_array($mode,['manual','reserved'],true))return HPADS_Core::error('Invalid playlist management mode.');
        return HPADS_Ad_Slots::locked(function()use($id,$mode,$revision){return HPADS_Playlist_Limits::locked($id,function()use($id,$mode,$revision){
            $p=HPADS_Playlist_Limits::fresh($id,'playlist');
            if(!$p||!HPADS_Core::can($p,true)||HPADS_View_As::state()||!HPADS_Ad_Slots::enabled()||HPADS_Playlist_Limits::category($p)!=='ads')return HPADS_Core::error('Vendor playlist management access required.',403);
            if((int)$p['revision']!==(int)$revision)return HPADS_Core::error('Playlist changed. Reload before switching management.',409);
            if($mode==='manual'){
                global $wpdb;$count=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.HPADS_Ad_Slots::table()." WHERE playlist_id=%d AND status IN ('active','held')",$id));
                if($count===null)return HPADS_Core::error('Could not check existing reservations.',503);
                if((int)$count)return HPADS_Core::error('Resolve active or held reservations before switching this playlist to manual management.');
            }
            $data=$p['data'];$data['ad_slots']=$mode==='reserved'?1:0;
            return HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$data,$p['id'],$p['revision']);
        });});
    }
    static function route(){
        $id=absint($_GET['id']??0);check_admin_referer('hivertise_playlist_management_'.$id);
        $result=self::change($id,sanitize_key($_GET['mode']??''),absint($_GET['revision']??0));
        if(is_wp_error($result))wp_die(esc_html($result->get_error_message()),'Hivertise',['response'=>400,'back_link'=>true]);
        wp_safe_redirect(HPADS_Admin::url('playlist',$result));exit;
    }
}
add_action('admin_post_hivertise_playlist_management',['HPADS_Playlist_Management','route']);
