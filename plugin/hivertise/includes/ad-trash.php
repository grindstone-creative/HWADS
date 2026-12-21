<?php
if(!defined('ABSPATH'))exit;
/** Remove unused placements and retain ads with history. */
final class HPADS_Ad_Trash {
    static $trashing=[];
    static $discarding=false;
    private static $permanent_id=0;
    static function available($ad){return !HPADS_Storage::active()||get_post_status(HPADS_Storage::post_id($ad['id']))!=='trash';}
    static function init(){
        add_filter('pre_trash_post',[__CLASS__,'trash'],10,2);add_filter('pre_untrash_post',[__CLASS__,'restore'],10,2);
        add_filter('pre_delete_post',[__CLASS__,'delete'],10,3);add_filter('post_row_actions',[__CLASS__,'actions'],50,2);
        add_action('admin_head',[__CLASS__,'styles']);
        add_action('admin_menu',static function() {
            add_submenu_page(null,'Remove ad','Remove ad','hpads_access','hivertise-remove-ad',[self::class,'confirmation']);
        });
        add_action('admin_post_hivertise_remove_ad',[self::class,'submit']);
        add_action('admin_notices',[self::class,'notice']);
    }

    private static function editable_ad($post) {
        if (!$post || $post->post_type!=='hpads_placement' || HPADS_View_As::state()) { return null; }
        $ad=HPADS_Post_Types::record($post->ID);
        return $ad && !HPADS_Placements::is_template($ad) && HPADS_Workflow::can_ad($ad,true)?$ad:null;
    }

    private static function contains($items,$id) {
        foreach ($items as $item) {
            foreach (['creative_id','placement_id','pending_id'] as $key) {
                if ((int)($item[$key]??0)===$id) { return true; }
            }
        }
        return false;
    }

    private static function unreadable() {
        return HPADS_Core::error('Hivertise could not check this ad’s history. Try again.',503);
    }

    /** Scan immutable records in bounded pages. A read or parse failure prevents removal. */
    private static function scan($table,$field,$match) {
        global $wpdb;
        $after=0;
        do {
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id,$field FROM $table WHERE id>%d ORDER BY id LIMIT 250",$after),ARRAY_A);
            if (!is_array($rows) || $wpdb->last_error) { return self::unreadable(); }
            foreach ($rows as $row) {
                $after=(int)$row['id'];
                $data=json_decode($row[$field],true);
                if (!is_array($data)) { return self::unreadable(); }
                $matched=$match($data);
                if (is_wp_error($matched)) { return $matched; }
                if ($matched) { return true; }
            }
        } while (count($rows)===250);
        return false;
    }

    private static function bookings($id) {
        global $wpdb;
        $reserved=$wpdb->get_var($wpdb->prepare('SELECT r.id FROM '.HPADS_Ad_Slots::table().' r LEFT JOIN '.
            HPADS_Ad_Slots::table('approvals').' a ON a.id=r.approval_id WHERE a.ad_id=%d OR r.pending_ad_id=%d LIMIT 1',$id,$id));
        if ($wpdb->last_error) { return self::unreadable(); }
        if ($reserved) { return true; }
        $approvals=$wpdb->get_col($wpdb->prepare('SELECT id FROM '.HPADS_Ad_Slots::table('approvals').' WHERE ad_id=%d',$id));
        if (!is_array($approvals) || $wpdb->last_error) { return self::unreadable(); }
        $approved=array_fill_keys(array_map('intval',$approvals),true);
        return self::scan(HPADS_Ad_Slots::table('audit'),'detail',static function($detail)use($id,$approved) {
            return (int)($detail['ad_id']??0)===$id ||
                isset($approved[(int)($detail['approval_id']??0)]) || isset($approved[(int)($detail['previous_approval']??0)]) || isset($approved[(int)($detail['removed_approval_id']??0)]);
        });
    }

    /** A reason to archive, an empty string for unused, or an error if uncertain. */
    private static function history($ad) {
        global $wpdb;
        $id=(int)$ad['id'];
        if (!empty($ad['data']['had_playlist_assignment']) || !empty($ad['data']['rotation_id']) ||
            !empty($ad['data']['community_submission']) || !empty($ad['data']['former_community_submission'])) { return 'playlist history'; }
        $playlists=HPADS_Core::entity_ids('playlist');
        if ($wpdb->last_error) { return self::unreadable(); }
        foreach ($playlists as $pid) {
            $playlist=HPADS_Playlist_Limits::fresh($pid,'playlist');
            if (!$playlist || $wpdb->last_error) { return self::unreadable(); }
            if (self::contains($playlist['data']['items']??[],$id)) { return 'playlist history'; }
        }
        foreach ([HPADS_Analytics::table(),HPADS_Analytics::daily_table(),HPADS_Web_Metrics::table(),HPADS_Visit_Metrics::table()] as $table) {
            $event=$wpdb->get_var($wpdb->prepare("SELECT placement_id FROM $table WHERE placement_id=%d LIMIT 1",$id));
            if ($wpdb->last_error) { return self::unreadable(); }
            if ($event) { return 'tracking data'; }
        }
        $booking=self::bookings($id);
        if (is_wp_error($booking)) { return $booking; }
        if ($booking) { return 'booking history'; }
        $published=self::scan(HPADS_Core::table(true),'manifest',static function($manifest)use($id) {
            if (!is_array($manifest['items']??null) || !is_array($manifest['hidden_items']??[])) { return self::unreadable(); }
            return self::contains($manifest['items']??[],$id) || self::contains($manifest['hidden_items']??[],$id);
        });
        return is_wp_error($published)?$published:($published?'playlist history':'');
    }

    static function eligible($post) {
        $ad=self::editable_ad($post);
        return $ad && self::history($ad)==='';
    }
    static function trash($value,$post){
        if($post->post_type!=='hpads_placement'||$value!==null)return $value;
        if(isset(self::$trashing[$post->ID]))return self::eligible($post)?null:false;
        $result=HPADS_Ad_Slots::locked(function()use($post){if(!self::eligible($post))return false;self::$trashing[$post->ID]=true;try{return wp_trash_post($post->ID);}finally{unset(self::$trashing[$post->ID]);}});
        return is_wp_error($result)?false:$result;
    }
    static function restore($value,$post){if($post->post_type!=='hpads_placement')return $value;$ad=HPADS_Post_Types::record($post->ID);return $ad&&!HPADS_View_As::state()&&HPADS_Workflow::can_ad($ad,true)?$value:false;}
    static function delete($value,$post,$force=false) {
        if (self::$discarding || ($force && (int)$post->ID===self::$permanent_id)) { return $value; }
        return in_array($post->post_type,['hpads_placement','hpads_template'],true) && HPADS_Post_Types::record($post->ID)?false:$value;
    }

    static function actions($actions,$post) {
        if ($post->post_type!=='hpads_placement') { return $actions; }
        unset($actions['trash'],$actions['delete']);
        if (!self::editable_ad($post)) { return $actions; }
        if ($post->post_status==='trash') {
            $actions=['untrash'=>'<a href="'.esc_url(wp_nonce_url(HIVE_URLs::query(['action'=>'untrash','post'=>$post->ID],admin_url('post.php')),'untrash-post_'.$post->ID)).'">Restore</a>'];
        }
        $url=HIVE_URLs::query(['page'=>'hivertise-remove-ad','ad'=>$post->ID],admin_url('admin.php'));
        $actions['hivertise_delete']='<a href="'.esc_url($url).'">Delete…</a>';
        return $actions;
    }

    private static function error_page($error) {
        wp_die(esc_html($error->get_error_message()),'Hivertise',['response'=>$error->get_error_data()['status']??400,'back_link'=>true]);
    }

    static function confirmation() {
        $pid=absint($_GET['ad']??0);
        $post=$pid?get_post($pid):null;
        $ad=self::editable_ad($post);
        if (!$ad) { self::error_page(HPADS_Core::error('Ad unavailable.',403)); }
        $history=self::history($ad);
        if (is_wp_error($history)) { self::error_page($history); }
        $mode=$history?'archive':'delete';
        $live=$history && isset(HPADS_Placement_Archive::playing()[(int)$ad['id']]);
        $archived=$history && !empty($ad['data']['archived']) && !empty($ad['data']['archive_detached']) && $post->post_status!=='trash';
        $back=HPADS_Navigation::ad_url(empty($ad['data']['archived'])?'all':'archived');
        if ($post->post_status==='trash') { $back=HIVE_URLs::query('post_status','trash',$back); }
        echo '<div class="wrap"><h1>Remove ad</h1><p><strong>'.esc_html($ad['title']).'</strong></p>';
        if ($live) { echo '<p>This ad has current or scheduled playback. Update its published schedule or remove it from playback before archiving.</p>'; }
        elseif ($archived) { echo '<p>This ad is already archived to preserve its '.esc_html($history).'.</p>'; }
        else {
            echo $history?'<p>This ad has '.esc_html($history).'. Archive it to preserve its history.</p>':'<p>Permanently delete this ad and its revisions. Files in the Media Library will stay available.</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('hivertise_remove_'.$post->ID.'_'.$ad['revision'].'_'.$mode);
            echo '<input type="hidden" name="action" value="hivertise_remove_ad"><input type="hidden" name="ad" value="'.(int)$post->ID.'">';
            echo '<input type="hidden" name="revision" value="'.(int)$ad['revision'].'"><input type="hidden" name="mode" value="'.esc_attr($mode).'">';
            echo '<button class="button button-primary" type="submit">'.($history?'Archive ad':'Delete permanently').'</button> ';
        }
        echo '<a class="button" href="'.esc_url($back).'">'.($live||$archived?'Back to ads':'Cancel').'</a>';
        if (!$live && !$archived) { echo '</form>'; }
        echo '</div>';
    }

    static function submit() {
        $pid=absint($_POST['ad']??0);$revision=absint($_POST['revision']??0);$mode=$_POST['mode']??'';
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !$pid || !in_array($mode,['archive','delete'],true)) { self::error_page(HPADS_Core::error('Review the ad before removing it.')); }
        check_admin_referer('hivertise_remove_'.$pid.'_'.$revision.'_'.$mode);
        $result=self::remove($pid,$revision,$mode);
        if (is_wp_error($result)) { self::error_page($result); }
        $url=HPADS_Navigation::ad_url($result==='archived'?'archived':'all');
        wp_safe_redirect(HIVE_URLs::query('hivertise_removed_ad',$result,$url));
        exit;
    }

    static function notice() {
        if (($_GET['post_type']??'')!=='hpads_placement') { return; }
        $result=$_GET['hivertise_removed_ad']??'';
        if ($result==='deleted') { echo '<div class="notice notice-success is-dismissible"><p>Ad permanently deleted.</p></div>'; }
        elseif ($result==='archived') { echo '<div class="notice notice-success is-dismissible"><p>Ad archived. Its history is preserved.</p></div>'; }
    }

    static function remove($pid,$revision,$mode) {
        return HPADS_Ad_Slots::locked(static function()use($pid,$revision,$mode) {
            clean_post_cache($pid);
            $ad=self::editable_ad(get_post($pid));
            if (!$ad) { return HPADS_Core::error('Ad unavailable.',403); }
            if ((int)$ad['revision']!==$revision) { return HPADS_Core::error('This ad changed. Open Delete again to review it.',409); }
            $id=(int)$ad['id'];
            $history=self::history($ad);
            if (is_wp_error($history)) { return $history; }
            if ($history || $mode==='archive') { return self::archive($id,$pid,$revision); }

            // Serialize permanent deletion with paid assignments and playlist updates.
            global $wpdb;
            $playlists=array_map('intval',HPADS_Core::entity_ids('playlist'));
            if ($wpdb->last_error) { return self::unreadable(); }
            sort($playlists,SORT_NUMERIC);
            return HPADS_Placement_Archive::lock_playlists($playlists,static function()use($id,$pid,$revision,$playlists) {
                global $wpdb;
                $current=array_map('intval',HPADS_Core::entity_ids('playlist'));
                sort($current,SORT_NUMERIC);
                if ($wpdb->last_error || $current!==$playlists) { return HPADS_Core::error('Playlists changed. Open Delete again to review the ad.',409); }
                $ad=HPADS_Playlist_Limits::fresh($id,'creative');
                if (!$ad || !HPADS_Workflow::can_ad($ad,true) || (int)$ad['revision']!==$revision) { return HPADS_Core::error('This ad changed. Open Delete again to review it.',409); }
                $history=self::history($ad);
                if (is_wp_error($history)) { return $history; }
                return $history?self::archive($id,$pid,$revision):self::delete_unused($id,$pid,$revision);
            });
        });
    }

    private static function archive($id,$pid,$revision) {
        $result=HPADS_Placement_Archive::change($id,$revision,false,true);
        if (is_wp_error($result)) { return $result; }
        if (get_post_status($pid)==='trash' && !wp_untrash_post($pid)) {
            return HPADS_Core::error('The ad’s history was preserved, but it could not be moved out of Trash. Try again.',503);
        }
        return 'archived';
    }

    private static function delete_unused($id,$pid,$revision) {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION')===false) { return HPADS_Core::error('Could not start deletion. Try again.',503); }
        $committed=false;
        try {
            $record=$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key='_hpads_record' FOR UPDATE",$pid));
            $current=json_decode((string)$record,true);
            if ($wpdb->last_error || (int)($current['id']??0)!==$id || (int)($current['revision']??0)!==$revision) {
                return HPADS_Core::error('This ad changed. Open Delete again to review it.',409);
            }
            // These approval snapshots were never used in a booking.
            if ($wpdb->delete(HPADS_Ad_Slots::table('approvals'),['ad_id'=>$id])===false) { return HPADS_Core::error('Could not remove unused ad revisions. Try again.',503); }
            self::$permanent_id=$pid;
            try { $deleted=wp_delete_post($pid,true); } finally { self::$permanent_id=0; }
            if (!$deleted || $wpdb->last_error || $wpdb->query('COMMIT')===false) { return HPADS_Core::error('Could not complete deletion. Try again.',503); }
            $committed=true;
            return 'deleted';
        } finally {
            if (!$committed) { $wpdb->query('ROLLBACK');clean_post_cache($pid); }
        }
    }
    static function styles(){$screen=get_current_screen();if($screen&&$screen->post_type==='hpads_placement'&&($_GET['post_status']??'')==='trash')echo '<style>.post-type-hpads_placement [name=delete_all]{display:none!important}</style>';}
}
