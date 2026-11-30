<?php
if(!defined('ABSPATH'))exit;
/** WordPress Trash/Restore for unused ads; history and shared media are retained. */
final class HPADS_Ad_Trash {
    static $trashing=[];
    static $discarding=false;
    static function available($ad){return !HPADS_Storage::active()||get_post_status(HPADS_Storage::post_id($ad['id']))!=='trash';}
    static function init(){
        add_filter('pre_trash_post',[__CLASS__,'trash'],10,2);add_filter('pre_untrash_post',[__CLASS__,'restore'],10,2);
        add_filter('pre_delete_post',[__CLASS__,'delete'],10,3);add_filter('post_row_actions',[__CLASS__,'actions'],50,2);
        add_action('admin_head',[__CLASS__,'styles']);
        add_filter('bulk_actions-edit-hpads_placement',[__CLASS__,'bulk']);
    }
    static function eligible($post){
        if(!$post||$post->post_type!=='hpads_placement'||HPADS_View_As::state())return false;
        $ad=HPADS_Post_Types::record($post->ID);if(!$ad||!HPADS_Workflow::can_ad($ad,true))return false;
        foreach(HPADS_Core::entity_ids('playlist') as $id){$p=HPADS_Core::get($id,'playlist');foreach($p['data']['items']??[] as $entry)if((int)($entry['creative_id']??0)===(int)$ad['id']||(int)($entry['pending_id']??0)===(int)$ad['id'])return false;}
        global $wpdb;
        if(HPADS_Ad_Slots::enabled()){
            $id=$wpdb->get_var($wpdb->prepare('SELECT r.id FROM '.HPADS_Ad_Slots::table().' r LEFT JOIN '.HPADS_Ad_Slots::table('approvals').' a ON a.id=r.approval_id WHERE a.ad_id=%d OR r.pending_ad_id=%d LIMIT 1',$ad['id'],$ad['id']));if($wpdb->last_error||$id)return false;
        }
        $streams=[];
        if(class_exists('HPADS_Analytics')){$streams[]=HPADS_Analytics::table();$streams[]=HPADS_Analytics::daily_table();}
        if(class_exists('HPADS_Web_Metrics'))$streams[]=HPADS_Web_Metrics::table();
        if(class_exists('HPADS_Visit_Metrics'))$streams[]=HPADS_Visit_Metrics::table();
        foreach($streams as $table){$event=$wpdb->get_var($wpdb->prepare('SELECT placement_id FROM '.$table.' WHERE placement_id=%d LIMIT 1',$ad['id']));if($wpdb->last_error||$event)return false;}
        // Every publication is inspected, including retired versions. Do not turn
        // a past advertisement into a missing identity in historical reports.
        $after=0;
        do{$rows=$wpdb->get_results($wpdb->prepare('SELECT id,manifest FROM '.HPADS_Core::table(true).' WHERE id>%d ORDER BY id LIMIT 250',$after),ARRAY_A);if(!is_array($rows)||$wpdb->last_error)return false;
            foreach($rows as $row){$after=(int)$row['id'];$m=json_decode($row['manifest'],true);if(!is_array($m))return false;foreach($m['items']??[] as $item)if((int)($item['placement_id']??0)===(int)$ad['id']||(int)($item['creative_id']??0)===(int)$ad['id'])return false;}
        }while(count($rows)===250);
        return true;
    }
    static function trash($value,$post){
        if($post->post_type!=='hpads_placement'||$value!==null)return $value;
        if(isset(self::$trashing[$post->ID]))return self::eligible($post)?null:false;
        $result=HPADS_Ad_Slots::locked(function()use($post){if(!self::eligible($post))return false;self::$trashing[$post->ID]=true;try{return wp_trash_post($post->ID);}finally{unset(self::$trashing[$post->ID]);}});
        return is_wp_error($result)?false:$result;
    }
    static function restore($value,$post){if($post->post_type!=='hpads_placement')return $value;$ad=HPADS_Post_Types::record($post->ID);return $ad&&!HPADS_View_As::state()&&HPADS_Workflow::can_ad($ad,true)?$value:false;}
    static function delete($value,$post,$force=false){if(self::$discarding)return $value;return in_array($post->post_type,['hpads_placement','hpads_template'],true)&&HPADS_Post_Types::record($post->ID)?false:$value;}
    static function actions($actions,$post){
        if($post->post_type!=='hpads_placement')return $actions;$ad=HPADS_Post_Types::record($post->ID);if(!$ad||HPADS_View_As::state()||!HPADS_Workflow::can_ad($ad,true))return $actions;
        if($post->post_status==='trash')return ['untrash'=>'<a href="'.esc_url(wp_nonce_url(HIVE_URLs::query(['action'=>'untrash','post'=>$post->ID],admin_url('post.php')),'untrash-post_'.$post->ID)).'">Restore</a>'];
        if(self::eligible($post))$actions['trash']='<a class="submitdelete" href="'.esc_url(get_delete_post_link($post->ID,'',false)).'">Trash</a>';
        return $actions;
    }
    static function styles(){$screen=get_current_screen();if($screen&&$screen->post_type==='hpads_placement'&&($_GET['post_status']??'')==='trash')echo '<style>.post-type-hpads_placement [name=delete_all]{display:none!important}</style>';}
    static function bulk($actions){unset($actions['delete']);return $actions;}
}
