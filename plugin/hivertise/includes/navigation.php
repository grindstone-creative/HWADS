<?php
if(!defined('ABSPATH'))exit;
/** Native list destinations; navigation never substitutes for record authorization. */
final class HPADS_Navigation {
    const ADS=['running'=>'Active / Running','inactive'=>'Inactive','approved'=>'Approved','pending'=>'Submitted / Pending','response'=>'Awaiting Action / Response','denied'=>'Denied','archived'=>'Archived','draft'=>'Drafts'];
    static function init(){add_action('admin_menu',[__CLASS__,'arrange'],99);add_filter('post_row_actions',[__CLASS__,'actions'],40,2);add_action('admin_post_hivertise_archive_ad',[__CLASS__,'archive']);}
    static function ad_url($view='all'){return HIVE_URLs::query('hivertise_status',$view,HPADS_Ad_Library::url());}
    static function matches($ad,$view){
        if($view==='all'||$view==='')return empty($ad['data']['archived']);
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
        if(!$ad||HPADS_View_As::state()||!HPADS_Workflow::can_ad($ad,true))return $actions;
        if(empty($ad['data']['archived'])&&isset(HPADS_Placement_Archive::playing()[(int)$ad['id']]))return $actions;
        $url=wp_nonce_url(HIVE_URLs::query(['action'=>'hivertise_archive_ad','ad'=>$ad['id'],'revision'=>$ad['revision']],admin_url('admin-post.php')),'hivertise_archive_'.$ad['id']);
        $actions['hivertise_archive']='<a href="'.esc_url($url).'">'.(!empty($ad['data']['archived'])?'Restore ad':'Archive ad').'</a>';return $actions;
    }
    static function archive() {
        $id=absint($_GET['ad']??0);
        check_admin_referer('hivertise_archive_'.$id);
        $result=HPADS_Placement_Archive::change($id,absint($_GET['revision']??0));
        if (is_wp_error($result)) {
            wp_die(esc_html($result->get_error_message()),'Hivertise',['back_link'=>true,'response'=>$result->get_error_data()['status']??400]);
        }
        wp_safe_redirect(self::ad_url($result?'archived':'all'));
        exit;
    }
}
