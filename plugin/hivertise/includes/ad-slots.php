<?php
if(!defined('ABSPATH'))exit;
/** Paid space is separate from creative ownership, approval and post-level metrics. */
final class HPADS_Ad_Slots {
    const SCHEMA='4';
    static function enabled(){return get_option('hwads_ad_slots_enabled')==='1';}
    static function table($name='reservations'){global $wpdb;return $wpdb->prefix.'hwads_slot_'.$name;}
    static function init(){
        add_action('init',[__CLASS__,'install'],35);
        add_action('admin_menu',function(){if(self::enabled()&&current_user_can('hpads_access'))add_submenu_page(null,'Ad Slot Reservations','Ad Slot Reservations','hpads_access','hwads-ad-slots',[__CLASS__,'page']);},31);
        add_action('admin_post_hwads_slot_action',[__CLASS__,'route']);
        add_action('hwads_slot_refresh',[__CLASS__,'refresh']);
    }
    static function install(){
        if(get_option('hwads_ad_slots_schema')===self::SCHEMA)return;
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();
        dbDelta('CREATE TABLE '.self::table()." (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 playlist_id bigint unsigned NOT NULL,
 location_id bigint unsigned NOT NULL,
 advertiser_id bigint unsigned NOT NULL,
 month_key varchar(7) NOT NULL,
 slot_no int unsigned NOT NULL,
 status varchar(16) NOT NULL,
 order_id bigint unsigned NOT NULL DEFAULT 0,
 hold_until bigint unsigned NOT NULL DEFAULT 0,
 approval_id bigint unsigned NOT NULL DEFAULT 0,
 assignment_id varchar(36) NOT NULL DEFAULT '',
 pending_ad_id bigint unsigned NOT NULL DEFAULT 0,
 pending_revision bigint unsigned NOT NULL DEFAULT 0,
 pending_by bigint unsigned NOT NULL DEFAULT 0,
 pending_token varchar(36) NOT NULL DEFAULT '',
 sort_order int unsigned NOT NULL DEFAULT 0,
 starts_at bigint unsigned NOT NULL DEFAULT 0,
 ends_at bigint unsigned NOT NULL DEFAULT 0,
 credit_terms longtext NULL,
 created_at datetime NOT NULL,
 PRIMARY KEY (id),
 KEY playlist_month (playlist_id,month_key),
 KEY advertiser (advertiser_id),
 KEY order_id (order_id)
) ENGINE=InnoDB $c;");
        dbDelta('CREATE TABLE '.self::table('inventory')." (
 playlist_id bigint unsigned NOT NULL,
 month_key varchar(7) NOT NULL,
 slot_no int unsigned NOT NULL,
 reservation_id bigint unsigned NOT NULL,
 PRIMARY KEY (playlist_id,month_key,slot_no),
 UNIQUE KEY reservation_id (reservation_id)
) ENGINE=InnoDB $c;");
        dbDelta('CREATE TABLE '.self::table('approvals')." (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 ad_id bigint unsigned NOT NULL,
 revision bigint unsigned NOT NULL,
 location_id bigint unsigned NOT NULL,
 manifest longtext NOT NULL,
 approved_at datetime NOT NULL,
 approved_by bigint unsigned NOT NULL,
 PRIMARY KEY (id),
 UNIQUE KEY ad_revision_location (ad_id,revision,location_id)
) ENGINE=InnoDB $c;");
        dbDelta('CREATE TABLE '.self::table('audit')." (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 reservation_id bigint unsigned NOT NULL,
 actor_id bigint unsigned NOT NULL,
 action varchar(32) NOT NULL,
 detail longtext NOT NULL,
 created_at datetime NOT NULL,
 PRIMARY KEY (id),
 KEY reservation_id (reservation_id)
) ENGINE=InnoDB $c;");
        foreach(['reservations','inventory','approvals','audit'] as $t)if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',self::table($t)))!==self::table($t))return;
        if($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','credit_terms'))!=='credit_terms')return;
        update_option('hwads_ad_slots_schema',self::SCHEMA,false);
        if(!wp_next_scheduled('hwads_slot_refresh'))wp_schedule_event(time()+60,'hourly','hwads_slot_refresh');
    }
    static function library($ad){return self::enabled()&&!empty($ad['data']['slot_library']);}
    static function playlist($p){return self::enabled()&&!empty($p['data']['ad_slots']);}
    static function staff(){return HPADS_Workflow::global_admin()||current_user_can('hpads_account_manager')||current_user_can('hpads_admin')||HPADS_Workflow::venue_admin();}
    static function location_allowed($advertiser,$lid){
        $a=HPADS_Core::get((int)$advertiser,'advertiser');$l=HPADS_Core::get((int)$lid,'location');
        return $a&&$l&&in_array((int)$l['parent_id'],HPADS_Core::ids($a['data']['venues']??[]),true)&&in_array((int)$lid,HPADS_Core::ids($a['data']['approved_placements']??[]),true);
    }
    static function owner_location_allowed($type,$owner,$lid){$l=HPADS_Core::get((int)$lid,'location');return $type==='advertiser'?self::location_allowed($owner,$lid):$type==='company'&&$l&&(int)$l['parent_id']===(int)$owner;}
    static function may_manage_advertiser($id){return HPADS_Workflow::team_owns('advertiser',(int)$id);}
    static function month($key){
        if(!is_string($key)||!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$key))return null;
        try{$a=new DateTimeImmutable($key.'-01 00:00:00',wp_timezone());$b=$a->modify('+1 month');return ['start'=>$a->getTimestamp(),'end'=>$b->getTimestamp(),'key'=>$key];}catch(Exception $e){return null;}
    }
    static function locked($fn){return HPADS_Playlist_Limits::locked(-9001,$fn);}
    static function audit($id,$action,$detail=[]){global $wpdb;return $wpdb->insert(self::table('audit'),['reservation_id'=>$id,'actor_id'=>get_current_user_id(),'action'=>$action,'detail'=>wp_json_encode($detail),'created_at'=>gmdate('Y-m-d H:i:s')])!==false;}
    static function get($id){global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d',$id),ARRAY_A);}
    static function release_expired(){
        global $wpdb;$rows=$wpdb->get_results('SELECT * FROM '.self::table()." WHERE status IN ('held','active')",ARRAY_A);
        if($rows===null)return HPADS_Core::error('Ad Slot inventory unavailable.',503);
        foreach($rows as $r){$m=HPADS_Credits::bounds($r);if(!$m||$m['end']<=time()||$r['status']==='held'&&(int)$r['hold_until']<=time()){
            $wpdb->update(self::table(),['status'=>'expired'],['id'=>$r['id']]);$wpdb->delete(self::table('inventory'),['reservation_id'=>$r['id']]);self::audit($r['id'],'expired');
        }}return true;
    }
    static function reserve($playlist,$advertiser,$month,$quantity=1,$order=0,$demo=false){
        return self::locked(function()use($playlist,$advertiser,$month,$quantity,$order,$demo){
            global $wpdb;$p=HPADS_Core::get((int)$playlist,'playlist');$m=self::month($month);$n=filter_var($quantity,FILTER_VALIDATE_INT);
            if(!self::playlist($p)||!$m||$m['end']<=time()||$m['start']>(new DateTimeImmutable('+24 months',wp_timezone()))->getTimestamp()||!$n||$n<1||$n>100||!self::location_allowed($advertiser,$p['parent_id']))return HPADS_Core::error('Choose authorized Ad Slots and a valid month.');
            $clean=self::release_expired();if(is_wp_error($clean))return $clean;
            $used=$wpdb->get_col($wpdb->prepare('SELECT slot_no FROM '.self::table('inventory').' WHERE playlist_id=%d AND month_key=%s',$playlist,$month));if($used===null||$wpdb->last_error)return HPADS_Core::error('Ad Slot inventory unavailable.',503);
            $free=array_values(array_diff(range(1,HPADS_Playlist_Limits::cap($p)),array_map('intval',$used)));if(count($free)<$n)return HPADS_Core::error('Not enough Ad Slots remain for this month.',409);
            $wpdb->query('START TRANSACTION');$ids=[];
            foreach(array_slice($free,0,$n) as $slot){
                $ok=$wpdb->insert(self::table(),['playlist_id'=>$playlist,'location_id'=>$p['parent_id'],'advertiser_id'=>$advertiser,'month_key'=>$month,'slot_no'=>$slot,'status'=>$demo?'active':'held','order_id'=>$order,'hold_until'=>$demo?0:time()+30*MINUTE_IN_SECONDS,'created_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$wpdb->insert_id;
                if(!$ok||!$wpdb->insert(self::table('inventory'),['playlist_id'=>$playlist,'month_key'=>$month,'slot_no'=>$slot,'reservation_id'=>$id])||!self::audit($id,$demo?'demo_reservation':'payment_hold',['order_id'=>$order])){$wpdb->query('ROLLBACK');return HPADS_Core::error('Could not reserve Ad Slots.',503);}$ids[]=$id;
            }$wpdb->query('COMMIT');return $ids;
        });
    }
    static function capture($ad,$lid){
        if(!self::library($ad)||!HPADS_Workflow::approved($ad,$lid))return HPADS_Core::error('This saved revision is not approved for that location.',403);
        [$type,$owner]=HPADS_Workflow::owner_ref($ad);if($type==='advertiser'&&!self::location_allowed($owner,$lid))return HPADS_Core::error('Advertiser is not authorized for this location.',403);
        global $wpdb;$rev=(int)$ad['data']['content_revision'];$existing=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table('approvals').' WHERE ad_id=%d AND revision=%d AND location_id=%d',$ad['id'],$rev,$lid));if($existing)return (int)$existing;
        $l=HPADS_Core::get($lid,'location');$p=['id'=>0,'parent_id'=>$lid,'data'=>[]];$d=$ad['data'];
        $item=HPADS_Core::publication_item($ad,['duration'=>$d['duration']??null,'start'=>$d['start']??'','end'=>$d['end']??''],$p,$l);if(is_wp_error($item))return $item;
        $item['placement_active']=!isset($d['active'])||!empty($d['active']);
        $item['landing']['links']=HPADS_Landing_Links::snapshot($item);$item['approved_owner_type']=$type;$item['approved_owner_id']=(int)$owner;
        $ok=$wpdb->query($wpdb->prepare('INSERT IGNORE INTO '.self::table('approvals').' (ad_id,revision,location_id,manifest,approved_at,approved_by) VALUES (%d,%d,%d,%s,%s,%d)',$ad['id'],$rev,$lid,wp_json_encode($item),gmdate('Y-m-d H:i:s'),get_current_user_id()));
        if($ok===false)return HPADS_Core::error('Could not preserve the approved creative.',503);
        return (int)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table('approvals').' WHERE ad_id=%d AND revision=%d AND location_id=%d',$ad['id'],$rev,$lid));
    }
    static function capture_approved($ad){
        $submitted=HPADS_Approvals::submitted($ad);
        $locations=array_unique(array_merge($ad['data']['locations']??[],$submitted['data']['locations']??[]));
        foreach($locations as $lid){
            $approved=HPADS_Approvals::approved_version($ad,(int)$lid);
            if(!$approved)continue;
            $ok=self::capture($approved,(int)$lid);if(is_wp_error($ok))return $ok;
        }
        if(class_exists('HPADS_Slot_Editor'))HPADS_Slot_Editor::activate_pending($ad['id']);
        if(class_exists('HPADS_Playlist_Manager'))HPADS_Playlist_Manager::activate_pending($ad['id']);
        return true;
    }
    static function approval($id){global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('approvals').' WHERE id=%d',$id),ARRAY_A);}

    /** Refresh only the approved creative already assigned to each reservation. */
    static function refresh_assigned_ad($ad,$approved) {
        if (!self::library($ad)) { return true; }
        return self::locked(function()use($ad,$approved) {
            global $wpdb;
            $rows=$wpdb->get_results($wpdb->prepare('SELECT s.*, a.revision AS installed_revision FROM '.self::table().' s JOIN '.self::table('approvals')." a ON s.approval_id=a.id WHERE a.ad_id=%d AND s.status='active' AND s.pending_ad_id=0",$ad['id']),ARRAY_A);
            if ($rows===null) { return HPADS_Core::error('Could not check the assigned Ad Slots.',503); }
            $error=true;$changes=[];
            $current=HPADS_Playlist_Limits::fresh($ad['id'],'creative');
            if (!$current) { return true; }
            foreach ($rows as $row) {
                $location=(int)$row['location_id'];
                $candidate=isset($approved[$location])?HPADS_Approvals::approved_version($current,$location):null;
                if (!$candidate || (int)$candidate['data']['content_revision']<=(int)$row['installed_revision']) { continue; }
                $playlist=HPADS_Core::get($row['playlist_id'],'playlist');
                $period=HPADS_Credits::bounds($row);
                if (!self::playlist($playlist) || empty($playlist['data']['published_version']) || !$period ||
                    $period['end']<=time() || !self::location_allowed($row['advertiser_id'],$location)) { continue; }
                $prior=self::approval((int)$row['approval_id']);
                $old=$prior?json_decode($prior['manifest'],true):null;
                if (!$old || ($old['orientation']??'')!==($candidate['data']['orientation']??'')) { continue; }
                $approval=self::capture($candidate,$location);
                if (is_wp_error($approval)) { $error=$approval;continue; }
                if (!$approval) { continue; }
                $new=self::approval($approval);
                if (!$new || (class_exists('HIVE_Credit_Pilot') && !HIVE_Credit_Pilot::creative_allowed($row,json_decode($new['manifest'],true)?:[]))) { continue; }
                $expected=['id'=>$row['id'],'status'=>'active','approval_id'=>$row['approval_id'],'assignment_id'=>$row['assignment_id'],'pending_ad_id'=>0];
                $changes[(int)$row['playlist_id']][(int)$row['id']]=['approval_id'=>$approval,'expected'=>$expected];
            }
            foreach ($changes as $playlist=>$updates) {
                $version=self::publish($playlist,$updates);
                if (is_wp_error($version)) { $error=$version;continue; }
                foreach ($updates as $reservation=>$update) {
                    self::audit($reservation,'approved_revision_published',[
                        'previous_approval'=>(int)$update['expected']['approval_id'],
                        'approval_id'=>$update['approval_id'],'publication'=>$version,
                    ]);
                }
            }
            return $error;
        });
    }
    static function assign($reservation,$approval,$actor=true,$expected=null){
        return self::locked(function()use($reservation,$approval,$actor,$expected){
            global $wpdb;$r=self::get((int)$reservation);$m=$r?HPADS_Credits::bounds($r):null;
            if($r&&$expected!==null&&!hash_equals(HPADS_Slot_Editor::token($r),(string)$expected))return HPADS_Core::error('The Ad Slot changed. Reload and choose again.',409);
            if(!$r||$r['status']!=='active'||!$m||$m['end']<=time()||HPADS_View_As::state()||!HPADS_Slot_Editor::can_manage($r)||!self::location_allowed($r['advertiser_id'],$r['location_id']))return HPADS_Core::error('This Ad Slot cannot be managed by your account.',403);
            if($approval){$a=self::approval((int)$approval);$ad=$a?HPADS_Playlist_Limits::fresh((int)$a['ad_id'],'creative'):null;[$type,$oid]=$ad?HPADS_Workflow::owner_ref($ad):['',0];
                if(!$a||!$ad||!self::library($ad)||!HPADS_Slot_Editor::can_use($ad,$r)||(int)$a['location_id']!==(int)$r['location_id'])return HPADS_Core::error('Choose an accessible ad approved for this location.',403);
            }
            if($approval&&class_exists('HIVE_Credit_Pilot')&&!HIVE_Credit_Pilot::creative_allowed($r,json_decode($a['manifest'],true)?:[]))return HPADS_Core::error('This ad exceeds the reserved media type or duration allowance.',409);
            $assignment=$approval?wp_generate_uuid4():'';
            $pending=['pending_ad_id'=>0,'pending_revision'=>0,'pending_by'=>0,'pending_token'=>''];
            if((int)$r['approval_id']===(int)$approval&&!array_filter(array_intersect_key($r,$pending)))return true;
            if($wpdb->update(self::table(),array_merge($pending,['approval_id'=>(int)$approval,'assignment_id'=>$assignment]),['id'=>$r['id'],'approval_id'=>$r['approval_id'],'assignment_id'=>$r['assignment_id']])!==1)return HPADS_Core::error('The Ad Slot changed. Reload and try again.',409);
            $published=self::publish((int)$r['playlist_id']);
            if(is_wp_error($published)){$wpdb->update(self::table(),array_merge(array_intersect_key($r,$pending),['approval_id'=>$r['approval_id'],'assignment_id'=>$r['assignment_id']]),['id'=>$r['id'],'assignment_id'=>$assignment]);return $published;}
            self::audit($r['id'],$approval?'assigned':'emptied',['previous_approval'=>(int)$r['approval_id'],'approval_id'=>(int)$approval,'assignment_id'=>$assignment,'publication'=>$published]);return true;
        });
    }
    static function publish($playlist,$updates=[]){
        return HPADS_Playlist_Limits::locked($playlist,function()use($playlist,$updates){
            global $wpdb;$p=HPADS_Playlist_Limits::fresh($playlist,'playlist');if(!self::playlist($p))return HPADS_Core::error('Ad Slot playlist unavailable.');$l=HPADS_Core::get($p['parent_id'],'location');
            $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::table()." WHERE playlist_id=%d AND status='active' AND approval_id>0 ORDER BY month_key,CASE WHEN sort_order=0 THEN slot_no ELSE sort_order END,slot_no",$playlist),ARRAY_A);if($rows===null)return HPADS_Core::error('Ad Slot assignments unavailable.',503);
            $items=[];foreach($rows as $r){$m=HPADS_Credits::bounds($r);if(!$m||$m['end']<=time()||!self::location_allowed($r['advertiser_id'],$l['id']))continue;$a=self::approval((int)($updates[$r['id']]['approval_id']??$r['approval_id']));if(!$a||(int)$a['location_id']!==(int)$l['id'])continue;$item=json_decode($a['manifest'],true);if(!is_array($item))return HPADS_Core::error('Approved creative is unreadable.',503);
                $ad=HPADS_Core::get((int)$a['ad_id'],'creative');
                if (!$ad || !empty($ad['data']['archived'])) { continue; }
                if(isset($item['placement_active'])&&!$item['placement_active'])continue;
                if(class_exists('HIVE_Credit_Pilot')&&!HIVE_Credit_Pilot::creative_allowed($r,$item))return HPADS_Core::error('Assigned ad exceeds its reserved duration allowance.',409);
                [$type,$owner]=HPADS_Workflow::owner_ref($ad);if(isset($item['approved_owner_id'])&&($type!==$item['approved_owner_type']||(int)$owner!==(int)$item['approved_owner_id']))continue;if($type==='advertiser'&&!self::location_allowed($owner,$l['id'])||$type==='company'&&(int)$owner!==(int)$l['parent_id'])continue;
                $item['start_utc']=gmdate('Y-m-d\TH:i:s\Z',max($m['start'],!empty($item['start_utc'])?strtotime($item['start_utc']):0));$item['end_utc']=gmdate('Y-m-d\TH:i:s\Z',min($m['end'],!empty($item['end_utc'])?strtotime($item['end_utc']):PHP_INT_MAX));
                if(strtotime($item['end_utc'])<=strtotime($item['start_utc']))continue;
                $item['slot_reservation_id']=(int)$r['id'];$item['slot_assignment_id']=$r['assignment_id'];$item['slot_no']=(int)$r['slot_no'];$item['play_rule']=HPADS_Play_Rules::resolve($ad,$p,$l);$items[]=$item;
            }
            $manifest=['schema'=>1,'playlist_id'=>(int)$p['id'],'location_id'=>(int)$l['id'],'purpose'=>$p['data']['purpose'],'published_at'=>gmdate('c'),'timezone'=>'UTC','site_timezone'=>wp_timezone_string(),'items'=>$items];
            $wpdb->query('START TRANSACTION');
            foreach ($updates as $update) {
                if ($wpdb->update(self::table(),['approval_id'=>$update['approval_id']],$update['expected'])!==1) {
                    $wpdb->query('ROLLBACK');
                    return HPADS_Core::error('An assigned Ad Slot changed during publication.',409);
                }
            }
            if(!$wpdb->insert(HPADS_Core::table(true),['playlist_id'=>$playlist,'manifest'=>wp_json_encode($manifest),'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>get_current_user_id()])){$wpdb->query('ROLLBACK');return HPADS_Core::error('Could not publish Ad Slot assignments.',503);}$version=(int)$wpdb->insert_id;$d=$p['data'];$d['published_version']=$version;$d['published_revision']=$p['revision'];$ok=HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$d,$p['id'],$p['revision']);if(is_wp_error($ok)){$wpdb->query('ROLLBACK');return $ok;}$wpdb->query('COMMIT');$writing=HPADS_Native_Editor::$writing;HPADS_Native_Editor::$writing=true;try{HPADS_Storage::mark_published($p['id']);}finally{HPADS_Native_Editor::$writing=$writing;}return $version;
        });
    }
    static function cancel($id){return self::locked(function()use($id){global $wpdb;$r=self::get($id);$p=$r?HPADS_Core::get($r['playlist_id'],'playlist'):null;if(!$r||!self::staff()||!HPADS_Core::can($p,true)||HPADS_View_As::state())return HPADS_Core::error('Staff access for this location is required.',403);$old=$r['status'];$wpdb->update(self::table(),['status'=>'cancelled'],['id'=>$id]);$result=self::publish((int)$r['playlist_id']);if(is_wp_error($result)){$wpdb->update(self::table(),['status'=>$old],['id'=>$id]);return $result;}$wpdb->delete(self::table('inventory'),['reservation_id'=>$id]);self::audit($id,'cancelled');return true;});}
    static function refresh(){if(!self::enabled())return;HPADS_Slot_Editor::activate_pending();self::locked(function(){self::release_expired();foreach(HPADS_Core::entity_ids('playlist') as $id){$p=HPADS_Core::get($id,'playlist');if(self::playlist($p)){/* Expiry is also enforced by each frozen item's UTC end time. */}}});}
    static function form_start($op){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hwads_slot_action"><input type="hidden" name="operation" value="'.esc_attr($op).'">';wp_nonce_field('hwads_slot_action');}
    static function page(){if(!current_user_can('hpads_access'))wp_die('Access denied.','Hivertise',['response'=>403]);HPADS_Slot_Commerce::billing();}
    static function route(){
        check_admin_referer('hwads_slot_action');if(!self::enabled()||!current_user_can('hpads_access')||HPADS_View_As::state())wp_die('Access denied.','HIVE',['response'=>403]);
        $op=sanitize_key($_POST['operation']??'');$id=absint($_POST['reservation']??0);
        if($op==='assign')$result=self::assign($id,absint($_POST['approval']??0));elseif($op==='cancel'&&!empty($_POST['confirm']))$result=self::cancel($id);elseif($op==='buy'){HPADS_Slot_Commerce::checkout();return;}else$result=HPADS_Core::error('Choose a valid action.');
        set_transient('hwads_slot_notice_'.get_current_user_id(),is_wp_error($result)?$result->get_error_message():'Ad Slot updated. Online Hive devices receive the publication on their next sync.',120);wp_safe_redirect(admin_url('admin.php?page=hwads-ad-slots'));exit;
    }
}
