<?php
if (!defined('ABSPATH')) { exit; }

/** Close current assignments and retain the ad and its historical publications. */
final class HPADS_Placement_Archive {
    private const REPAIR = 'hivertise_archive_detachment_v1';
    private const BULK_ARCHIVE = 'hivertise_archive_ads';
    private const BULK_RESTORE = 'hivertise_restore_ads';

    static function init() {
        add_action('admin_init',[self::class,'repair'],45);
        add_filter('bulk_actions-edit-hpads_placement',[self::class,'bulk_actions'],50);
        add_filter('handle_bulk_actions-edit-hpads_placement',[self::class,'handle_bulk'],10,3);
        add_action('admin_notices',[self::class,'bulk_notice']);
    }

    static function bulk_actions($actions) {
        global $wp_query;
        if (HPADS_View_As::state() || HPADS_Ad_Library::tab()==='templates') { return []; }
        if (($_GET['post_status']??'')==='trash') {
            return isset($actions['untrash'])?['untrash'=>'Restore from Trash']:[];
        }
        $archive=($_GET['hivertise_status']??'')!=='archived';
        foreach ($wp_query->posts??[] as $post) {
            $ad=self::editable_placement($post);
            if ($ad && empty($ad['data']['archived'])===$archive && (!$archive || !isset(self::playing()[(int)$ad['id']]))) {
                return $archive?[self::BULK_ARCHIVE=>'Archive ads']:[self::BULK_RESTORE=>'Restore ads'];
            }
        }
        return [];
    }

    private static function editable_placement($post) {
        if (!$post || $post->post_type!=='hpads_placement' || $post->post_status==='trash') { return null; }
        $ad=HPADS_Post_Types::record($post->ID);
        return $ad && !HPADS_Placements::is_template($ad) && HPADS_Workflow::can_ad($ad,true)?$ad:null;
    }

    static function handle_bulk($redirect,$action,$post_ids) {
        if (!in_array($action,[self::BULK_ARCHIVE,self::BULK_RESTORE],true)) { return $redirect; }
        $archive=$action===self::BULK_ARCHIVE;
        $updated=0;$skipped=[];
        $read_only=HPADS_View_As::state();
        foreach (array_unique(array_map('absint',$post_ids)) as $pid) {
            $ad=$pid&&!$read_only?self::editable_placement(get_post($pid)):null;
            if (!$ad) { $skipped[]='One selected ad is unavailable.';continue; }
            if (empty($ad['data']['archived'])!==$archive) {
                $skipped[]=$ad['title'].' — '.($archive?'Already archived.':'Already restored.');
                continue;
            }
            $result=self::change((int)$ad['id'],(int)$ad['revision']);
            if (is_wp_error($result)) { $skipped[]=$ad['title'].' — '.$result->get_error_message(); }
            else { $updated++; }
        }
        $token=wp_generate_uuid4();
        set_transient('hivertise_bulk_archive_'.get_current_user_id().'_'.$token,compact('archive','updated','skipped'),120);
        return HIVE_URLs::query('hivertise_bulk_result',$token,$redirect);
    }

    static function bulk_notice() {
        $token=$_GET['hivertise_bulk_result']??'';
        if (($_GET['post_type']??'')!=='hpads_placement' || !is_string($token) || !wp_is_uuid($token,4)) { return; }
        $key='hivertise_bulk_archive_'.get_current_user_id().'_'.$token;
        $result=get_transient($key);
        if (!$result) { return; }
        delete_transient($key);
        $count=$result['updated'];$skipped=$result['skipped'];
        $message=number_format_i18n($count).($count===1?' ad ':' ads ').($result['archive']?'archived.':'restored.');
        echo '<div class="notice notice-'.($skipped?'warning':'success').'"><p>'.esc_html($message).'</p>';
        if ($skipped) {
            $skipped_count=count($skipped);
            echo '<details'.($skipped_count<=3?' open':'').'><summary>'.esc_html(number_format_i18n($skipped_count).' skipped').'</summary><ul>';
            foreach ($skipped as $reason) { echo '<li>'.esc_html($reason).'</li>'; }
            echo '</ul></details>';
        }
        echo '</div>';
    }

    static function playing() {
        static $placements=null;
        if ($placements!==null) { return $placements; }
        $placements=[];
        foreach (HPADS_Core::entity_ids('playlist') as $id) {
            $manifest=HPADS_Approved_Playlist_Refresh::manifest(HPADS_Core::get($id,'playlist'));
            foreach ($manifest['items']??[] as $item) {
                if (self::still_scheduled($item)) { $placements[self::placement($item)]=true; }
            }
        }
        return $placements;
    }

    private static function still_scheduled($item) {
        $end=!empty($item['end_utc'])?strtotime($item['end_utc']):false;
        return $end===false || $end>time();
    }

    private static function placement($item) {
        return (int)($item['placement_id']??$item['creative_id']??0);
    }

    static function change($id,$revision,$repair=false,$archive_only=false) {
        return HPADS_Ad_Slots::locked(function()use($id,$revision,$repair,$archive_only) {
            $ad=HPADS_Playlist_Limits::fresh($id,'creative');
            if (!$ad || HPADS_View_As::state() || !HPADS_Workflow::can_ad($ad,true) || HPADS_Placements::is_template($ad)) {
                return HPADS_Core::error('Ad unavailable.',403);
            }
            if ((int)$ad['revision']!==$revision) {
                return HPADS_Core::error('Ad changed. Reload the Ads list before trying again.',409);
            }
            $archived=!empty($ad['data']['archived']);
            if ($archived && !empty($ad['data']['archive_detached'])) {
                if ($repair || $archive_only) { return true; }
                $data=$ad['data'];
                unset($data['archived'],$data['archive_detached']);
                $result=HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$data,$id,$revision);
                return is_wp_error($result)?$result:false;
            }

            $slots=self::bookings($id);
            if (is_wp_error($slots)) { return $slots; }
            $ids=array_filter(array_map('intval',array_column($slots,'playlist_id')));
            $ids[]=(int)($ad['data']['rotation_id']??0);
            foreach (HPADS_Core::entity_ids('playlist') as $pid) {
                $playlist=HPADS_Core::get($pid,'playlist');
                [$data,$manifest]=self::detach_from_playlist($playlist,$id);
                if ($data!==null || $manifest!==null) { $ids[]=(int)$pid; }
            }
            $ids=array_values(array_unique(array_filter($ids)));
            sort($ids,SORT_NUMERIC);
            return self::lock_playlists($ids,function()use($ad,$ids,$slots,$archived,$repair,$archive_only) {
                return self::detach($ad,$ids,$slots,!$archived||$repair||$archive_only);
            });
        });
    }

    static function lock_playlists($ids,$run) {
        if (!$ids) { return $run(); }
        $id=array_shift($ids);
        return HPADS_Playlist_Limits::locked($id,static function()use($ids,$run) {
            return self::lock_playlists($ids,$run);
        });
    }

    private static function bookings($id) {
        global $wpdb;
        // Paid bookings can outlive a switch to manual playlists.
        HPADS_Ad_Slots::install();
        $rows=$wpdb->get_results($wpdb->prepare('SELECT r.*, a.ad_id AS assigned_ad FROM '.HPADS_Ad_Slots::table().' r LEFT JOIN '.
            HPADS_Ad_Slots::table('approvals')." a ON a.id=r.approval_id WHERE r.status IN ('active','held') AND (a.ad_id=%d OR r.pending_ad_id=%d)",$id,$id),ARRAY_A);
        return is_array($rows)&&!$wpdb->last_error?$rows:HPADS_Core::error('Could not check paid Ad Slot assignments. Try again.',503);
    }

    private static function detach_from_playlist($playlist,$id) {
        if (!$playlist) { return [null,null]; }
        $data=$playlist['data'];
        $managed=HPADS_Playlist_Manager::applies($playlist)||!empty($data['managed_editor']);
        $entries=$data['items']??[];
        $updated=[];$modified=false;
        foreach ($entries as $entry) {
            if ((int)($entry['creative_id']??0)===$id) {
                $entry=array_intersect_key($entry,array_flip(['pending_id','pending_revision','pending_by']));
                $modified=true;
            }
            if ((int)($entry['pending_id']??0)===$id) {
                unset($entry['pending_id'],$entry['pending_revision'],$entry['pending_by']);
                $modified=true;
            }
            if ($managed || $entry) { $updated[]=$entry; }
        }
        if (!$modified) { $data=null; }
        else { $data['items']=$updated; }

        $before=HPADS_Approved_Playlist_Refresh::manifest($playlist,true);
        $manifest=$before;
        if ($manifest) {
            $manifest['items']=[];$manifest['hidden_items']=[];
            $changed=false;
            foreach (HPADS_Approved_Playlist_Refresh::positions($before) as $index=>$item) {
                if (self::placement($item)===$id) { $changed=true;continue; }
                unset($item['qr_url']);
                if (isset($before['hidden_items'][$index])) {
                    $manifest['hidden_items'][count($manifest['items'])+count($manifest['hidden_items'])]=$item;
                } else { $manifest['items'][]=$item; }
            }
            if (!$changed) { $manifest=null; }
        }
        return [$data,$manifest];
    }

    private static function detach($ad,$ids,$slots,$archive) {
        global $wpdb;
        $id=(int)$ad['id'];
        if ($wpdb->query('START TRANSACTION')===false) {
            return HPADS_Core::error('Could not start the archive update. Try again.',503);
        }
        $committed=false;
        try {
            $fresh=HPADS_Playlist_Limits::fresh($id,'creative');
            if (!$fresh || $fresh['revision']!==$ad['revision']) {
                return HPADS_Core::error('Ad changed. Reload the Ads list before trying again.',409);
            }
            $processed=[];
            foreach (HPADS_Core::entity_ids('playlist') as $pid) {
                $pid=(int)$pid;
                $playlist=HPADS_Playlist_Limits::fresh($pid,'playlist');
                $current=HPADS_Approved_Playlist_Refresh::manifest($playlist);
                foreach ($current['items']??[] as $item) {
                    if (self::placement($item)===$id && self::still_scheduled($item)) {
                        return HPADS_Core::error('This ad has current or scheduled playback. Update its published schedule or remove it from playback before archiving.');
                    }
                }
                [$data,$manifest]=self::detach_from_playlist($playlist,$id);
                if (!$data && !$manifest) { continue; }
                if (!in_array($pid,$ids,true)) {
                    return HPADS_Core::error('A playlist changed. Reload the Ads list and try again.',409);
                }
                $processed[]=[$playlist,$data??$playlist['data'],$manifest];
            }
            foreach ($processed as [$playlist,$data,$manifest]) {
                $result=$manifest?HPADS_Approved_Playlist_Refresh::write_version($playlist,$data,$manifest):
                    HPADS_Core::put('playlist',$playlist['title'],$playlist['parent_id'],$data,$playlist['id'],$playlist['revision']);
                if (is_wp_error($result)) { return $result; }
            }
            foreach ($slots as $slot) {
                if (!self::clear_booking($id,$slot)) {
                    return HPADS_Core::error('An Ad Slot changed. Reload the Ads list and try again.',409);
                }
            }
            $data=$ad['data'];
            if ($processed || !empty($data['rotation_id'])) { $data['had_playlist_assignment']=true; }
            if (!empty($data['community_submission'])) {
                $flyer=(int)$data['community_submission'];
                $record=HPADS_Community_Sections::info($flyer);
                if ($record && (int)($record['item']['placement_id']??0)===$id && ($record['status']??'')==='approved') {
                    $record['status']='removed';
                    unset($record['id'],$record['title'],$record['playlist'],$record['author']);
                    if (!update_post_meta($flyer,HPADS_Community_Sections::META,wp_slash($record))) {
                        return HPADS_Core::error('Could not remove the Community flyer from rotation. Try again.',503);
                    }
                }
                $data['former_community_submission']=$flyer;
                unset($data['community_submission']);
            }
            $data['rotation_id']=0;
            unset($data['archived'],$data['archive_detached']);
            if ($archive) { $data['archived']=true;$data['archive_detached']=true; }
            $saved=HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$data,$id,$ad['revision']);
            if (is_wp_error($saved)) { return $saved; }
            if ($wpdb->query('COMMIT')===false) { return HPADS_Core::error('Could not finish the archive update. Try again.',503); }
            $committed=true;
            return $archive;
        } finally {
            if (!$committed) {
                $wpdb->query('ROLLBACK');
                foreach (array_merge([$id],$ids) as $affected) {
                    $post=HPADS_Storage::post_id($affected);
                    if ($post) { clean_post_cache($post); }
                }
                if (!empty($ad['data']['community_submission'])) { clean_post_cache((int)$ad['data']['community_submission']); }
            }
        }
    }

    private static function clear_booking($id,$slot) {
        global $wpdb;
        $changes=[];
        if ((int)($slot['assigned_ad']??0)===$id) { $changes=['approval_id'=>0,'assignment_id'=>'']; }
        if ((int)$slot['pending_ad_id']===$id) { $changes+=['pending_ad_id'=>0,'pending_revision'=>0,'pending_by'=>0,'pending_token'=>'']; }
        return $wpdb->update(HPADS_Ad_Slots::table(),$changes,array_intersect_key($slot,array_flip(['id','status','approval_id','assignment_id','pending_ad_id','pending_token'])))===1 &&
            HPADS_Ad_Slots::audit($slot['id'],'ad_archived',[
                'ad_id'=>$id,'removed_approval_id'=>isset($changes['approval_id'])?(int)$slot['approval_id']:0,
                'removed_assignment_id'=>isset($changes['assignment_id'])?$slot['assignment_id']:'',
                'removed_pending_revision'=>isset($changes['pending_ad_id'])?(int)$slot['pending_revision']:0,
            ]);
    }

    /** Complete detachment for archives made by the previous release. */
    static function repair() {
        global $pagenow;
        if ($pagenow!=='edit.php' || ($_GET['post_type']??'')!=='hpads_placement' ||
            !HPADS_Core::owner() || HPADS_View_As::state() || get_option(self::REPAIR)) { return; }
        $remaining=false;
        $attempted=0;
        foreach (HPADS_Core::entity_ids('creative') as $id) {
            $ad=HPADS_Core::get($id,'creative');
            if (empty($ad['data']['archived']) || !empty($ad['data']['archive_detached'])) { continue; }
            if ($attempted++>=10) { $remaining=true;break; }
            if (is_wp_error(self::change((int)$id,(int)$ad['revision'],true))) { $remaining=true; }
        }
        if (!$remaining) { update_option(self::REPAIR,1,false); }
    }
}
