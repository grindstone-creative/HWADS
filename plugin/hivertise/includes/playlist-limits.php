<?php
if (!defined('ABSPATH')) { exit; }
/** Playlist membership cap and enabled placement policy; publications stay immutable. */
final class HPADS_Playlist_Limits {
    const TOTAL=100;
    const TYPES=['ads'=>'Ads','menus'=>'Menus','community'=>'Community Events','house'=>'House Ads','fallback'=>'Fallback','website'=>'Website'];
    const ACTIVE=['ads'=>15,'menus'=>5,'community'=>5,'house'=>15,'fallback'=>15,'website'=>100];
    private static $held=[];
    static function category($p) { return $p['data']['category'] ?? (($p['data']['purpose'] ?? '')==='house'?'house':'ads'); }
    static function cap($p) { return (int)($p['data']['active_limit'] ?? (self::ACTIVE[self::category($p)] ?? 15)); }
    static function fresh($id,$kind='') {
        if (HPADS_Storage::active()) { $pid=HPADS_Storage::post_id($id);if ($pid) { clean_post_cache($pid); } }
        return HPADS_Core::get($id,$kind);
    }
    static function rows($p,$replacement_id=0,$replacement=null) {
        $rows=[];
        foreach ($p['data']['items'] ?? [] as $item) {
            $id=(int)($item['creative_id'] ?? 0);$ad=self::fresh($id,'creative');
            $rows[]=($ad['data']['record_type'] ?? '')==='placement'?($id===$replacement_id?$replacement:$ad['data']):$item;
        }
        return $rows;
    }
    static function stats($rows) {
        return ['total'=>count($rows),'active'=>count(array_filter($rows,function($row){return !empty($row['active']);}))];
    }
    static function settings($input,$prior) {
        $category=sanitize_key($input['category'] ?? self::category(['data'=>$prior]));
        if (!isset(self::TYPES[$category])) { return HPADS_Core::error('Choose a valid playlist content type.'); }
        $limit=$input['active_limit'] ?? ($category===self::category(['data'=>$prior])?self::cap(['data'=>$prior]):self::ACTIVE[$category]);
        if (filter_var($limit,FILTER_VALIDATE_INT)===false || (int)$limit<1 || (int)$limit>self::TOTAL) { return HPADS_Core::error('Maximum active placements must be a whole number from 1 to 100.'); }
        $policy=HPADS_Play_Rules::input($input,array_intersect_key($prior,['video_play_percent'=>true]));if(is_wp_error($policy))return $policy;
        // null is deliberately retained by array_merge; it means inherit.
        return ['category'=>$category,'active_limit'=>(int)$limit,'video_play_percent'=>$policy['video_play_percent']??null];
    }
    static function validate($p,$rows=null) {
        if (!isset(self::TYPES[self::category($p)])) { return HPADS_Core::error('Choose a valid playlist content type.'); }
        $rows=$rows??self::rows($p);
        if (count($rows)>self::TOTAL) { return HPADS_Core::error('A playlist can contain at most 100 placements, including inactive and expired placements. Remove entries before saving.'); }
        $stats=self::stats($rows);if (is_wp_error($stats)) { return $stats; }
        $cap=self::cap($p);
        if ($cap<1 || $cap>self::TOTAL) { return HPADS_Core::error('Maximum active placements must be from 1 to 100.'); }
        if ($stats['active']>$cap) { return HPADS_Core::error(sprintf('Only %d placements can be active on this playlist. %d Active switches are on. Turn some off or change Maximum active placements in Playlist Settings. Schedules do not change this count.',$cap,$stats['active'])); }
        return true;
    }
    static function placement($id,$data) {
        $p=self::fresh($data['rotation_id'] ?? 0,'playlist');if (!$p || !$id) { return true; }
        return self::validate($p,self::rows($p,(int)$id,$data));
    }
    static function room($p) {
        return count($p['data']['items'] ?? [])<self::TOTAL?true:HPADS_Core::error('This playlist already contains 100 placements. Remove an entry and save the playlist before adding another.');
    }
    /** Validate ordered playlist composition. A source is a published playlist at this same location. */
    static function sources($playlist_id,$location_id,$sources,$allow_unpublished=false) {
        if(!is_array($sources)||count($sources)>20)return HPADS_Core::error('Choose no more than 20 included playlists.');
        $ids=[];foreach($sources as $source){$id=absint($source);if(!$id||isset($ids[$id]))continue;$ids[$id]=$id;}
        if(count($ids)!==count($sources))return HPADS_Core::error('Remove duplicate or invalid included playlists.');
        $visiting=[];$visited=[];
        $walk=function($id)use(&$walk,&$visiting,&$visited,$playlist_id,$location_id,$allow_unpublished){
            if($id===$playlist_id||isset($visiting[$id]))return HPADS_Core::error('This would create a playlist loop. Remove the source that leads back to this playlist.');
            if(isset($visited[$id]))return true;
            $source=HPADS_Core::get($id,'playlist');
            if(!$source||(int)$source['parent_id']!==(int)$location_id||!HPADS_Core::can($source))return HPADS_Core::error('Included playlists must belong to this location and be available to your account.');
            $manifest=!empty($source['data']['published_version'])?HPADS_Core::version((int)$source['data']['published_version']):null;
            if(!$manifest&&!$allow_unpublished)return HPADS_Core::error('Publish each included playlist before adding it here.');
            if($manifest&&((int)($manifest['playlist_id']??0)!==(int)$id||(int)($manifest['location_id']??0)!==(int)$location_id))return HPADS_Core::error('An included playlist has no valid published version.');
            $visiting[$id]=true;
            foreach($source['data']['sources']??[] as $child){$result=$walk((int)$child);if(is_wp_error($result))return $result;}
            unset($visiting[$id]);$visited[$id]=true;return true;
        };
        foreach($ids as $id){$result=$walk($id);if(is_wp_error($result))return $result;}
        return array_values($ids);
    }
    static function source_input($playlist,$input) {
        if(empty($input['hive_playlist_sources_present']))return array_values(array_map('intval',$playlist['data']['sources']??[]));
        $selected=$input['hive_playlist_sources']??[];$orders=$input['hive_playlist_source_order']??[];
        if(!is_array($selected)||!is_array($orders))return HPADS_Core::error('Check the included playlist selections.');
        $pairs=[];foreach($selected as $raw_id=>$value){$id=absint($raw_id);if(!$id||!$value)continue;$order=isset($orders[$raw_id])&&is_scalar($orders[$raw_id])?(int)$orders[$raw_id]:9999;$pairs[$id]=['id'=>$id,'order'=>max(1,$order)];}
        uasort($pairs,static function($a,$b){return $a['order']<=>$b['order'] ?: $a['id']<=>$b['id'];});
        return self::sources((int)($playlist['id']??0),(int)$playlist['parent_id'],array_column($pairs,'id'),self::category($playlist)==='website');
    }
    static function new_active($p) {
        $rows=self::rows($p);$rows[]=['active'=>true];return !is_wp_error(self::validate($p,$rows));
    }
    static function locked($id,$callback) {
        if (!$id || isset(self::$held[$id])) { return $callback(); }
        global $wpdb;$key='hwads_playlist_lock_'.(int)$id;$token=['id'=>wp_generate_uuid4(),'at'=>time()];
        if (!add_option($key,$token,'',false)) {
            $old=get_option($key);
            if (is_array($old) && (int)($old['at'] ?? 0)<time()-900) { $wpdb->delete($wpdb->options,['option_name'=>$key,'option_value'=>maybe_serialize($old)]);wp_cache_delete($key,'options'); }
            if (!add_option($key,$token,'',false)) { return HPADS_Core::error('Another editor is saving this playlist. Please try again.',409); }
        }
        self::$held[$id]=true;
        try { return $callback(); }
        finally { unset(self::$held[$id]);$wpdb->delete($wpdb->options,['option_name'=>$key,'option_value'=>maybe_serialize($token)]);wp_cache_delete($key,'options'); }
    }
}
