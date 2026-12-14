<?php
if(!defined('ABSPATH'))exit;
/** Native list destinations; navigation never substitutes for record authorization. */
final class HPADS_Navigation {
    const ADS=['running'=>'Active / Running','inactive'=>'Inactive','approved'=>'Approved','pending'=>'Submitted / Pending','response'=>'Awaiting Action / Response','denied'=>'Denied','archived'=>'Archived','draft'=>'Drafts'];
    static function init(){add_action('admin_menu',[__CLASS__,'arrange'],99);add_filter('post_row_actions',[__CLASS__,'actions'],40,2);add_action('admin_post_hivertise_archive_ad',[__CLASS__,'archive']);}
    static function ad_url($view='all'){return HIVE_URLs::query('hivertise_status',$view,HPADS_Ad_Library::url());}
    static function matches($ad,$view){
        if($view==='all'||$view==='')return true;
        if(HPADS_Placements::is_template($ad))return false;
        $archived=!empty($ad['data']['archived']);if($view==='archived')return $archived;if($archived)return false;
        $live=HPADS_Placements::published_item($ad['id']);if($live&&((!empty($live['start_utc'])&&strtotime($live['start_utc'])>time())||(!empty($live['end_utc'])&&strtotime($live['end_utc'])<=time())))$live=null;if($view==='running')return (bool)$live;if($view==='inactive')return !$live;
        // Approval is location-specific: a multi-location ad can appear in more than one view.
        $states=[];foreach($ad['data']['locations']??[] as $lid)$states[]=HPADS_Approvals::context($ad,$lid)['status'];
        if($view==='response')return in_array('rejected',$states,true)||in_array('setup',$states,true);
        if($view==='draft')return !$states||in_array('draft',$states,true);
        return in_array($view,$states,true);
    }
    static function playback_label($ad) {
        if (!empty($ad['data']['archived'])) { return 'Archived'; }
        $schedule=HPADS_Placements::time_state($ad);
        if (self::matches($ad,'running')) {
            return $schedule==='past' ? 'Running · saved end date passed' : 'Active / Running';
        }
        return ['past'=>'Expired','scheduled'=>'Scheduled'][$schedule]??'Inactive';
    }
    static function arrange(){
        global $submenu;if(empty($submenu['hpads-dashboard']))return;
        $entries=$submenu['hpads-dashboard'];$out=[];
        $take=function($route)use(&$entries,&$out){foreach($entries as $i=>$e)if($e[2]===$route){$out[]=$e;unset($entries[$i]);return;}};
        $take('hpads-dashboard');$take('edit.php?post_type=hpads_venue');$take('edit.php?post_type=hpads_location');$take('edit.php?post_type=hpads_playlist');$take('hive-website-playlists');
        $take('edit.php?post_type=hpads_device');$take('edit.php?post_type=hpads_advertiser');$take('edit.php?post_type=hpads_placement');
        foreach(['hpads-shared','hpads-users','hpads-billing','hpads-settings','hpads-approvals','hwads-engagement','hwads-migration'] as $route)$take($route);
        $submenu['hpads-dashboard']=array_merge($out,array_values($entries));
    }
    static function actions($actions,$post){
        if($post->post_type==='hpads_playlist'){
            $playlist=HPADS_Post_Types::record($post->ID);
            if($playlist&&HPADS_Community_Sections::manage(HPADS_Community_Sections::playlist($playlist['id'])))
                $actions['hive_community_sections']='<a href="'.esc_url(HPADS_Community_Sections::manager_url($playlist['id'])).'">Manage Community sections</a>';
            return $actions;
        }
        if($post->post_type!=='hpads_placement')return $actions;$ad=HPADS_Post_Types::record($post->ID);
        if(!$ad||HPADS_View_As::state()||!HPADS_Workflow::can_ad($ad,true)||HPADS_Placements::published_item($ad['id']))return $actions;
        $url=wp_nonce_url(HIVE_URLs::query(['action'=>'hivertise_archive_ad','ad'=>$ad['id'],'revision'=>$ad['revision']],admin_url('admin-post.php')),'hivertise_archive_'.$ad['id']);
        $actions['hivertise_archive']='<a href="'.esc_url($url).'">'.(!empty($ad['data']['archived'])?'Restore ad':'Archive ad').'</a>';return $actions;
    }
    static function archive(){
        $id=absint($_GET['ad']??0);check_admin_referer('hivertise_archive_'.$id);$ad=HPADS_Core::get($id,'creative');
        if(!$ad||HPADS_View_As::state()||!HPADS_Workflow::can_ad($ad,true)||HPADS_Placements::is_template($ad))wp_die('Ad unavailable.','Hivertise',['response'=>403]);
        // Serialize with slot assignment; archiving never silently unassigns paid slots.
        $result=HPADS_Ad_Slots::locked(function()use($ad){global $wpdb;
            if(HPADS_Placements::published_item($ad['id']))return HPADS_Core::error('Remove this ad from its playlists before archiving.');
            if(HPADS_Ad_Slots::enabled()&&$wpdb->get_var($wpdb->prepare('SELECT r.id FROM '.HPADS_Ad_Slots::table().' r LEFT JOIN '.HPADS_Ad_Slots::table('approvals')." a ON a.id=r.approval_id WHERE r.status='active' AND (a.ad_id=%d OR r.pending_ad_id=%d) LIMIT 1",$ad['id'],$ad['id'])))return HPADS_Core::error('Remove current and pending Ad Slot assignments before archiving.');
            foreach(HPADS_Core::entity_ids('playlist') as $pid){$pl=HPADS_Core::get($pid,'playlist');foreach($pl['data']['items']??[] as $entry)if((int)($entry['creative_id']??0)===(int)$ad['id']||(int)($entry['pending_id']??0)===(int)$ad['id'])return HPADS_Core::error('Remove this ad from its playlist memberships before archiving.');}
            $d=$ad['data'];$d['archived']=empty($d['archived']);return HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$d,$ad['id'],absint($_GET['revision']??0));
        });if(is_wp_error($result))wp_die(esc_html($result->get_error_message()),'Hivertise',['back_link'=>true]);wp_safe_redirect(self::ad_url('all'));exit;
    }
}
