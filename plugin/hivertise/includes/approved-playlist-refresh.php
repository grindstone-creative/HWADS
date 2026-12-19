<?php
if (!defined('ABSPATH')) { exit; }

/** Promote an approved revision within existing published playlist membership. */
final class HPADS_Approved_Playlist_Refresh {
    private const END_DATE_REPAIR = 'hivertise_published_end_date_repair';

    static function init() {
        add_action('hivertise_ad_approval_changed',[__CLASS__,'refresh']);
        add_action('hivertise_retry_playlist_refresh',[__CLASS__,'retry']);
        add_action('admin_init',[__CLASS__,'repair_saved_end_dates']);
    }

    /** Catch up published entries whose end dates were saved before automatic refresh. */
    static function repair_saved_end_dates() {
        if (get_option(self::END_DATE_REPAIR) || wp_doing_ajax() || !HPADS_Core::owner() || HPADS_View_As::state()) { return; }

        $placements=[];
        $checked=[];
        foreach (HPADS_Core::entity_ids('playlist') as $id) {
            $playlist=HPADS_Core::get($id,'playlist');
            $manifest=self::manifest($playlist);
            if (!$manifest) { continue; }
            $location=(int)$manifest['location_id'];
            foreach (self::positions($manifest) as $item) {
                $placement=(int)($item['placement_id']??0);
                if (!$placement || isset($placements[$placement])) { continue; }
                $key=$location.':'.$placement;
                if (!array_key_exists($key,$checked)) {
                    $ad=HPADS_Core::get($placement,'creative');
                    $checked[$key]=$ad ? HPADS_Approvals::approved_version($ad,$location) : null;
                }
                $approved=$checked[$key];
                $end=$approved['data']['end']??'';
                if ($end && (int)$approved['data']['content_revision']>(int)($item['placement_revision']??0) &&
                    strtotime($end.'Z')!==strtotime($item['end_utc']??'')) {
                    $placements[$placement]=$placement;
                }
            }
        }

        // Keep a large site's upgrade request bounded. Use the same deferred
        // refresh as a retried ad save for the remaining placements.
        $immediate=array_splice($placements,0,15);
        foreach ($placements as $index=>$placement) {
            $args=[$placement];
            if (!wp_next_scheduled('hivertise_retry_playlist_refresh',$args) &&
                !wp_schedule_single_event(time()+60+60*intdiv($index,15),'hivertise_retry_playlist_refresh',$args)) {
                return;
            }
        }
        foreach ($immediate as $placement) { self::refresh($placement); }
        update_option(self::END_DATE_REPAIR,'1',false);
    }

    static function saved($id,$previous,$data) {
        if ($previous && ($data['record_type']??'')==='placement' &&
            (int)($data['content_revision']??1)!==(int)($previous['data']['content_revision']??1)) {
            self::refresh($id);
        }
    }

    static function retry($id) { self::refresh($id,false); }

    static function refresh($id,$retry=true) {
        $ad=HPADS_Core::get($id,'creative');
        if (!$ad || !HPADS_Approvals::placement($ad) || !empty($ad['data']['archived']) || !HPADS_Ad_Trash::available($ad) || HPADS_View_As::state()) { return; }

        $approved=[];
        $submitted=HPADS_Approvals::submitted($ad);
        foreach (HPADS_Core::ids(array_merge($ad['data']['locations']??[],$submitted['data']['locations']??[])) as $location) {
            $candidate=HPADS_Approvals::approved_version($ad,$location);
            if ($candidate) { $approved[$location]=$candidate; }
        }
        if (!$approved) { return; }

        $error=HPADS_Ad_Slots::refresh_assigned_ad($ad,$approved);
        $visited=[];
        foreach (HPADS_Core::entity_ids('playlist') as $playlist) {
            $result=self::playlist((int)$playlist,$id,$approved,$visited);
            if (is_wp_error($result)) { $error=$result; }
        }
        if (is_wp_error($error)) {
            update_post_meta(HPADS_Storage::post_id($id),'_hivertise_playlist_refresh_error',$error->get_error_message());
            if ($retry && !wp_next_scheduled('hivertise_retry_playlist_refresh',[$id])) {
                wp_schedule_single_event(time()+60,'hivertise_retry_playlist_refresh',[$id]);
            }
        } else {
            delete_post_meta(HPADS_Storage::post_id($id),'_hivertise_playlist_refresh_error');
        }
    }

    /** Merge ads hidden by a prior approval back into their published positions. */
    static function positions($manifest) {
        $items=$manifest['items'];
        foreach ($manifest['hidden_items']??[] as $position=>$item) {
            array_splice($items,(int)$position,0,[$item]);
        }
        return $items;
    }

    static function manifest($playlist,$include_trash=false) {
        if (!$playlist || empty($playlist['data']['published_version']) ||
            (!$include_trash && HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($playlist['id']))==='trash')) { return null; }
        $manifest=HPADS_Core::version((int)$playlist['data']['published_version']);
        return $manifest && (int)$manifest['playlist_id']===(int)$playlist['id'] &&
            (int)$manifest['location_id']===(int)$playlist['parent_id']?$manifest:null;
    }

    private static function playlist($id,$ad_id,$approved,&$visited) {
        if (isset($visited[$id])) { return $visited[$id]; }
        $visited[$id]=true;
        $playlist=HPADS_Core::get($id,'playlist');
        $ad=$approved[$playlist['parent_id']??0]??null;
        if (!$ad || HPADS_Ad_Slots::playlist($playlist) || !($manifest=self::manifest($playlist))) { return true; }
        $contains_ad=false;
        foreach (self::positions($manifest) as $item) {
            if ((int)($item['placement_id']??0)!==(int)$ad_id ||
                (int)($item['placement_revision']??0)>=(int)$ad['data']['content_revision']) { continue; }
            $contains_ad=true;
            if (!empty($item['source_playlist_id'])) {
                $source=self::playlist((int)$item['source_playlist_id'],$ad_id,$approved,$visited);
                if (is_wp_error($source)) { return $visited[$id]=$source; }
            }
        }
        if (!$contains_ad) { return true; }

        return $visited[$id]=HPADS_Playlist_Limits::locked($id,function()use($id,$ad_id,$approved) {
            $playlist=HPADS_Playlist_Limits::fresh($id,'playlist');
            if (!($manifest=self::manifest($playlist))) { return true; }
            $location=(int)$playlist['parent_id'];
            // Approval or ownership may have changed while waiting for the playlist lock.
            $record=HPADS_Playlist_Limits::fresh($ad_id,'creative');
            $ad=$record && isset($approved[$location])?HPADS_Approvals::approved_version($record,$location):null;
            if (!$ad) { return true; }
            [$owner_type,$owner_id]=HPADS_Workflow::owner_ref($ad);
            $data=$playlist['data'];
            $items=[];$hidden=[];$changed=false;
            foreach (self::positions($manifest) as $index=>$item) {
                $is_hidden=isset($manifest['hidden_items'][$index]);
                if ((int)($item['placement_id']??0)===(int)$ad_id &&
                    ($item['owner_type']??$owner_type)===$owner_type && (int)($item['owner_id']??$owner_id)===$owner_id &&
                    (int)($item['placement_revision']??0)<(int)$ad['data']['content_revision']) {
                    if (!empty($item['source_playlist_id'])) {
                        $included=self::included($item,$location);
                        if ($included) { [$item,$is_hidden]=$included;$changed=true; }
                    } elseif (empty($item['orientation']) || $item['orientation']===($ad['data']['orientation']??'')) {
                        $replacement=HPADS_Playlist_Manager::snapshot($ad,$playlist);
                        if (is_wp_error($replacement)) { return $replacement; }
                        $item=$replacement;$is_hidden=isset($ad['data']['active'])&&!$ad['data']['active'];$changed=true;
                        foreach ($data['items']??[] as $key=>$entry) {
                            if ((int)($entry['creative_id']??0)===(int)$ad_id && isset($entry['snapshot'])) {
                                $data['items'][$key]['snapshot']=$replacement;
                                $data['items'][$key]['inactive']=$is_hidden;
                            }
                        }
                    }
                }
                unset($item['qr_url']);
                if ($is_hidden) { $hidden[$index]=$item; } else { $items[]=$item; }
            }
            if (!$changed) { return true; }
            if (count($items)>max(count($manifest['items']),HPADS_Playlist_Limits::cap($playlist))) {
                return HPADS_Core::error('This playlist has no room to reactivate the approved ad.',409);
            }
            $manifest['items']=$items;
            $manifest['hidden_items']=$hidden;
            return self::store($playlist,$data,$manifest);
        });
    }

    private static function included($previous,$location) {
        $source=HPADS_Core::get($previous['source_playlist_id'],'playlist');
        $manifest=self::manifest($source);
        if (!$manifest || (int)$manifest['location_id']!==$location) { return null; }
        foreach (self::positions($manifest) as $index=>$item) {
            if ((int)($item['placement_id']??0)!==(int)$previous['placement_id'] ||
                (int)($item['placement_revision']??0)<=(int)$previous['placement_revision']) { continue; }
            $item['source_playlist_id']=(int)$source['id'];
            $item['source_playlist_title']=$previous['source_playlist_title']??$source['title'];
            $item['source_version_id']=$manifest['version_id'];
            return [$item,isset($manifest['hidden_items'][$index])];
        }
        return null;
    }

    private static function store($playlist,$data,$manifest) {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        $saved=self::write_version($playlist,$data,$manifest);
        $wpdb->query(is_wp_error($saved)?'ROLLBACK':'COMMIT');
        if (!is_wp_error($saved)) { HPADS_Website_Playlists::warm_images($manifest['items']); }
        return $saved;
    }

    /** Write a filtered publication inside the caller's transaction. */
    static function write_version($playlist,$data,$manifest) {
        global $wpdb;
        unset($manifest['version_id']);
        $manifest['published_at']=gmdate('c');
        if (!$wpdb->insert(HPADS_Core::table(true),[
            'playlist_id'=>$playlist['id'],'manifest'=>wp_json_encode($manifest),
            'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>get_current_user_id(),
        ])) {
            return HPADS_Core::error('Could not save the new playlist publication.',503);
        }
        $data['published_version']=(int)$wpdb->insert_id;
        return HPADS_Core::put('playlist',$playlist['title'],$playlist['parent_id'],$data,$playlist['id'],$playlist['revision']);
    }
}
