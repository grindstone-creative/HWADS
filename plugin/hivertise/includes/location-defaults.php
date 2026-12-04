<?php
if (!defined('ABSPATH')) { exit; }
/** Idempotent scaffolding for newly created locations; never backfills or republishes existing locations. */
final class HIVE_Location_Defaults {
    static function create($location) {
        $key='hive_location_defaults_'.$location;
        if(get_option($key))return;
        if(!add_option($key.'_lock',time(),'','no'))return;
        update_option($key.'_error','Location saved, but standard playlist setup did not finish. Save the location again to retry.',false);
        try {
            $sources=[];
            foreach(['Vendor Ads'=>'ads','Menus & Promo'=>'menus','Community'=>'community'] as $title=>$category){
                $id=0;
                foreach(HPADS_Core::entity_ids('playlist') as $candidate){$p=HPADS_Core::get($candidate,'playlist');if($p && (int)$p['parent_id']===(int)$location && $p['title']===$title){$id=(int)$p['id'];break;}}
                if(!$id){$id=HPADS_Core::put('playlist',$title,$location,['purpose'=>'primary','category'=>$category,'active_limit'=>HPADS_Playlist_Limits::ACTIVE[$category],
                    'managed_editor'=>1,'ad_slots'=>$category==='ads' && HPADS_Playlist_Management::default_mode($location)==='reserved'?1:0,'items'=>[]]);}
                if(is_wp_error($id))throw new RuntimeException($id->get_error_message());$sources[]=(int)$id;
            }
            $website=0;
            foreach(HPADS_Core::entity_ids('playlist') as $candidate){$p=HPADS_Core::get($candidate,'playlist');if($p && (int)$p['parent_id']===(int)$location && $p['title']==='Website' && HPADS_Playlist_Limits::category($p)==='website'){$website=(int)$p['id'];break;}}
            if(!$website){$website=HPADS_Core::put('playlist','Website',$location,['purpose'=>'primary','category'=>'website','active_limit'=>HPADS_Playlist_Limits::ACTIVE['website'],
                'items'=>[],'sources'=>$sources,'website_display'=>HPADS_Website_Playlists::DEFAULTS,'managed_editor'=>1]);}
            if(is_wp_error($website))throw new RuntimeException($website->get_error_message());
            update_option($key,['screen'=>$sources,'website'=>(int)$website],false);delete_option($key.'_error');
        }catch(RuntimeException $error){
            update_option($key.'_error','Location saved, but standard playlist setup did not finish. Save the location again to retry.',false);
        }finally{delete_option($key.'_lock');}
    }
}

add_action('admin_notices',function(){if(empty($_GET['post']))return;$record=HPADS_Post_Types::record(absint($_GET['post']));if(!$record||$record['kind']!=='location'||!HPADS_Core::can($record,true))return;$error=get_option('hive_location_defaults_'.$record['id'].'_error');if($error)echo '<div class="notice notice-warning"><p>'.esc_html($error).'</p></div>';});
