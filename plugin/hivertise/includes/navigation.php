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
        if(!$ad||HPADS_View_As::state()||!HPADS_Workflow::can_ad($ad,true))return $actions;
        if(empty($ad['data']['archived'])&&isset(self::published_for_playback()[(int)$ad['id']]))return $actions;
        $url=wp_nonce_url(HIVE_URLs::query(['action'=>'hivertise_archive_ad','ad'=>$ad['id'],'revision'=>$ad['revision']],admin_url('admin-post.php')),'hivertise_archive_'.$ad['id']);
        $actions['hivertise_archive']='<a href="'.esc_url($url).'">'.(!empty($ad['data']['archived'])?'Restore ad':'Archive ad').'</a>';return $actions;
    }
    private static function published_for_playback() {
        static $placements=null;
        if ($placements!==null) { return $placements; }
        $placements=[];
        $now=time();
        foreach (HPADS_Core::entity_ids('playlist') as $id) {
            $playlist=HPADS_Core::get($id,'playlist');
            if (empty($playlist['data']['published_version'])) { continue; }
            $manifest=HPADS_Core::version((int)$playlist['data']['published_version']);
            if ((int)($manifest['playlist_id']??0)!==(int)$id ||
                (int)($manifest['location_id']??0)!==(int)$playlist['parent_id']) { continue; }
            foreach ($manifest['items']??[] as $item) {
                $placement=(int)($item['placement_id']??$item['creative_id']??0);
                $end=!empty($item['end_utc'])?strtotime($item['end_utc']):false;
                if ($placement && ($end===false || $end>$now)) { $placements[$placement]=true; }
            }
        }
        return $placements;
    }

    private static function archive_blocker($ad) {
        $id=(int)$ad['id'];
        $expired=HPADS_Placements::time_state($ad)==='past';
        if (isset(self::published_for_playback()[$id])) {
            return HPADS_Core::error('This ad has current or scheduled playback. Update its published schedule or remove it from playback before archiving.');
        }

        if ($expired) { return null; }

        if (HPADS_Ad_Slots::enabled()) {
            global $wpdb;
            $assignment=$wpdb->get_var($wpdb->prepare('SELECT r.id FROM '.HPADS_Ad_Slots::table().' r LEFT JOIN '.
                HPADS_Ad_Slots::table('approvals')." a ON a.id=r.approval_id WHERE r.status='active' AND (a.ad_id=%d OR r.pending_ad_id=%d) LIMIT 1",$id,$id));
            if ($wpdb->last_error) { return HPADS_Core::error('Could not check paid Ad Slot assignments. Try again.',503); }
            if ($assignment) { return HPADS_Core::error('Remove current and pending Ad Slot assignments before archiving.'); }
        }

        foreach (HPADS_Core::entity_ids('playlist') as $pid) {
            $playlist=HPADS_Core::get($pid,'playlist');
            foreach ($playlist['data']['items']??[] as $entry) {
                if ((int)($entry['creative_id']??0)===$id || (int)($entry['pending_id']??0)===$id) {
                    return HPADS_Core::error('Remove this ad from its playlist memberships before archiving.');
                }
            }
        }
        return null;
    }

    static function archive() {
        $id=absint($_GET['ad']??0);
        check_admin_referer('hivertise_archive_'.$id);
        $revision=absint($_GET['revision']??0);
        $result=HPADS_Ad_Slots::locked(function()use($id,$revision) {
            $ad=HPADS_Playlist_Limits::fresh($id,'creative');
            if (!$ad || HPADS_View_As::state() || !HPADS_Workflow::can_ad($ad,true) || HPADS_Placements::is_template($ad)) {
                return HPADS_Core::error('Ad unavailable.',403);
            }
            if ($revision!==(int)$ad['revision']) {
                return HPADS_Core::error('Ad changed. Reload the Ads list before trying again.',409);
            }
            $data=$ad['data'];
            if (empty($data['archived'])) {
                $blocker=self::archive_blocker($ad);
                if ($blocker) { return $blocker; }
            }
            // Keep membership and publication history. An expired ad is already
            // ineligible for playback, and publishers skip archived ads.
            $data['archived']=empty($data['archived']);
            return HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$data,$id,$revision);
        });
        if (is_wp_error($result)) {
            wp_die(esc_html($result->get_error_message()),'Hivertise',['back_link'=>true,'response'=>$result->get_error_data()['status']??400]);
        }
        wp_safe_redirect(self::ad_url('all'));
        exit;
    }
}
