<?php
if(!defined('ABSPATH'))exit;
/** Advertiser-owned credits and atomic date-range reservations. WooCommerce sells credits only. */
final class HPADS_Credits {
    const SCHEMA='1';
    static function table($name='accounts'){global $wpdb;return $wpdb->prefix.'hivertise_credit_'.$name;}
    static function init(){add_action('init',[__CLASS__,'install'],36);add_action('admin_post_hivertise_redeem',[__CLASS__,'redeem_route']);}
    static function install(){
        if(get_option('hivertise_credit_schema')===self::SCHEMA)return;global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();
        dbDelta('CREATE TABLE '.self::table()." (
 advertiser_id bigint unsigned NOT NULL,
 balance bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY (advertiser_id)
) ENGINE=InnoDB $c;");
        dbDelta('CREATE TABLE '.self::table('ledger')." (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 advertiser_id bigint unsigned NOT NULL,
 delta bigint NOT NULL,
 balance_after bigint unsigned NOT NULL,
 event_key varchar(191) NOT NULL,
 actor_id bigint unsigned NOT NULL DEFAULT 0,
 order_id bigint unsigned NOT NULL DEFAULT 0,
 reason varchar(32) NOT NULL,
 details longtext NOT NULL,
 created_at datetime NOT NULL,
 PRIMARY KEY (id),
 UNIQUE KEY event_key (event_key),
 KEY advertiser_id (advertiser_id)
) ENGINE=InnoDB $c;");
        foreach(['accounts','ledger'] as $name)if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',self::table($name)))!==self::table($name))return;
        update_option('hivertise_credit_schema',self::SCHEMA,false);
    }
    static function ready(){return get_option('hivertise_credit_schema')===self::SCHEMA;}
    static function balance($advertiser){global $wpdb;$n=$wpdb->get_var($wpdb->prepare('SELECT balance FROM '.self::table().' WHERE advertiser_id=%d',$advertiser));return $wpdb->last_error?HPADS_Core::error('Credit balance unavailable.',503):(int)$n;}
    static function transaction($fn){global $wpdb;if($wpdb->query('START TRANSACTION')===false)return HPADS_Core::error('Credit storage unavailable.',503);try{if($wpdb->query('INSERT IGNORE INTO '.self::table().' (advertiser_id,balance) VALUES (0,0)')===false){$wpdb->query('ROLLBACK');return HPADS_Core::error('Credit transaction lock unavailable.',503);}$lock=$wpdb->get_var('SELECT advertiser_id FROM '.self::table().' WHERE advertiser_id=0 FOR UPDATE');if($wpdb->last_error||(string)$lock!=='0'){$wpdb->query('ROLLBACK');return HPADS_Core::error('Credit transaction lock unavailable.',503);}$result=$fn();if(is_wp_error($result)){$wpdb->query('ROLLBACK');return $result;}if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return HPADS_Core::error('Could not confirm the credit transaction. Retry the same request.',503);}return $result;}catch(Throwable $e){$wpdb->query('ROLLBACK');error_log('Hivertise credit transaction failed: '.get_class($e));return HPADS_Core::error('The credit transaction could not be completed.',503);}}
    static function event($key){global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('ledger').' WHERE event_key=%s',$key),ARRAY_A);}
    /** Internal only: caller holds the global inventory lock and an SQL transaction. */
    static function append($advertiser,$delta,$key,$reason,$details=[],$order=0,$actor=null){
        global $wpdb;if(!is_int($delta)||!$delta||abs($delta)>1000000)return HPADS_Core::error('Invalid credit amount.');
        if($wpdb->query($wpdb->prepare('INSERT IGNORE INTO '.self::table().' (advertiser_id,balance) VALUES (%d,0)',$advertiser))===false)return HPADS_Core::error('Credit account unavailable.',503);
        $balance=self::balance($advertiser);if(is_wp_error($balance))return $balance;$next=$balance+$delta;if($next<0)return HPADS_Core::error('Not enough credits in this advertiser account.',409);if($next>1000000000)return HPADS_Core::error('Credit balance limit exceeded.');
        if($wpdb->update(self::table(),['balance'=>$next],['advertiser_id'=>$advertiser,'balance'=>$balance])!==1)return HPADS_Core::error('Credit balance changed. Retry this request.',409);
        $row=['advertiser_id'=>$advertiser,'delta'=>$delta,'balance_after'=>$next,'event_key'=>$key,'actor_id'=>$actor??get_current_user_id(),'order_id'=>$order,'reason'=>$reason,'details'=>wp_json_encode($details),'created_at'=>gmdate('Y-m-d H:i:s')];
        if(!$wpdb->insert(self::table('ledger'),$row))return HPADS_Core::error('Credit transaction already exists or could not be recorded.',409);return $next;
    }
    static function grant($advertiser,$amount,$key,$reason,$details=[],$order=0,$actor=null){
        return HPADS_Ad_Slots::locked(function()use($advertiser,$amount,$key,$reason,$details,$order,$actor){return self::transaction(function()use($advertiser,$amount,$key,$reason,$details,$order,$actor){global $wpdb;$prior=self::event($key);if($wpdb->last_error)return HPADS_Core::error('Credit ledger unavailable.',503);if($prior)return (int)$prior['advertiser_id']===(int)$advertiser&&(int)$prior['delta']===(int)$amount?true:HPADS_Core::error('Credit transaction identity mismatch.',409);if(!HPADS_Core::get($advertiser,'advertiser')||!is_int($amount)||$amount<1)return HPADS_Core::error('Invalid credit account or amount.');return self::append($advertiser,$amount,$key,$reason,$details,$order,$actor);});});
    }
    static function parse_date($date){if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return null;try{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,wp_timezone());return $d&&$d->format('Y-m-d')===$date?$d:null;}catch(Exception $e){return null;}}
    static function period($date){$d=self::parse_date($date);if(!$d)return null;$next=$d->modify('first day of next month');$end=$next->setDate((int)$next->format('Y'),(int)$next->format('m'),min((int)$d->format('d'),(int)$next->format('t')));return ['start'=>$d->getTimestamp(),'end'=>$end->getTimestamp(),'start_date'=>$date,'end_date'=>$end->format('Y-m-d')];}
    static function day($value){if(is_string($value)&&strlen($value)===7)$value.='-01';$d=self::parse_date($value);return $d?['start'=>$d->getTimestamp(),'end'=>$d->modify('+1 day')->getTimestamp()]:null;}
    static function bounds($r){if(!empty($r['starts_at'])&&!empty($r['ends_at']))return ['start'=>(int)$r['starts_at'],'end'=>(int)$r['ends_at']];return HPADS_Ad_Slots::month($r['month_key']??'');}
    static function overlaps($a,$b){return $a['start']<$b['end']&&$b['start']<$a['end'];}
    static function free_slots($rows,$period,$capacity){$blocked=[];foreach($rows as $r){if($r['status']==='held'&&(int)$r['hold_until']<=time())continue;$bounds=self::bounds($r);if($bounds&&self::overlaps($bounds,$period))$blocked[(int)$r['slot_no']]=true;}return array_values(array_filter(range(1,$capacity),fn($n)=>!isset($blocked[$n])));}
    static function inventory($playlist){global $wpdb;return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.HPADS_Ad_Slots::table()." WHERE playlist_id=%d AND status IN ('active','held')",$playlist),ARRAY_A);}
    static function redeem($playlist,$advertiser,$date,$quantity,$request){
        $period=self::period($date);$n=filter_var($quantity,FILTER_VALIDATE_INT);$today=self::parse_date(wp_date('Y-m-d'));$p=HPADS_Core::get((int)$playlist,'playlist');
        if(!$period||!$n||$n<1||$n>100||!is_string($request)||!preg_match('/^[a-f0-9-]{36}$/Di',$request))return HPADS_Core::error('Choose a valid start date, quantity and reservation request.');
        if(HPADS_View_As::state()||!HPADS_Ad_Slots::playlist($p)||!HPADS_Core::can($p)||!HPADS_Ad_Slots::may_manage_advertiser($advertiser)||!HPADS_Ad_Slots::location_allowed($advertiser,$p['parent_id']))return HPADS_Core::error('You cannot redeem credits for this advertiser and location.',403);
        if($period['start']<$today->getTimestamp()||$period['start']>$today->modify('+24 months')->getTimestamp())return HPADS_Core::error('Choose a start date from today through the next 24 months.');
        $key='reserve:'.$advertiser.':'.strtolower($request);$intent=['playlist_id'=>(int)$playlist,'advertiser_id'=>(int)$advertiser,'start'=>$period['start'],'end'=>$period['end'],'quantity'=>(int)$n];
        return HPADS_Ad_Slots::locked(function()use($p,$period,$n,$key,$intent,$advertiser){return self::transaction(function()use($p,$period,$n,$key,$intent,$advertiser){global $wpdb;$prior=self::event($key);if($wpdb->last_error)return HPADS_Core::error('Credit ledger unavailable.',503);if($prior){$details=json_decode($prior['details'],true);return ($details['intent']??[])===$intent?$details['reservations']:HPADS_Core::error('This reservation request was already used with different choices.',409);}
            $rows=self::inventory($p['id']);if($rows===null||$wpdb->last_error)return HPADS_Core::error('Ad Slot availability could not be checked.',503);$free=self::free_slots($rows,$period,HPADS_Playlist_Limits::cap($p));if(count($free)<$n)return HPADS_Core::error('Not enough Ad Slots are available for the entire selected month.',409);
            $balance=self::balance($advertiser);if(is_wp_error($balance))return $balance;if($balance<$n)return HPADS_Core::error('Not enough credits in this advertiser account.',409);$ids=[];
            foreach(array_slice($free,0,$n) as $slot){$ok=$wpdb->insert(HPADS_Ad_Slots::table(),['playlist_id'=>$p['id'],'location_id'=>$p['parent_id'],'advertiser_id'=>$advertiser,'month_key'=>wp_date('Y-m',$period['start']),'slot_no'=>$slot,'status'=>'active','order_id'=>0,'hold_until'=>0,'starts_at'=>$period['start'],'ends_at'=>$period['end'],'created_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$wpdb->insert_id;if(!$ok||!HPADS_Ad_Slots::audit($id,'credit_reservation',['starts_at'=>$period['start'],'ends_at'=>$period['end']]))return HPADS_Core::error('Reservation could not be saved.',503);$ids[]=$id;}
            $debit=self::append($advertiser,-$n,$key,'reservation',['intent'=>$intent,'reservations'=>$ids]);return is_wp_error($debit)?$debit:$ids;
        });});
    }
    static function redeem_route(){
        check_admin_referer('hivertise_redeem');$pid=absint($_POST['playlist']??0);$date=sanitize_text_field(wp_unslash($_POST['start_date']??''));$result=self::redeem($pid,absint($_POST['advertiser']??0),$date,$_POST['quantity']??null,sanitize_text_field(wp_unslash($_POST['request_id']??'')));
        if(is_wp_error($result))wp_die(esc_html($result->get_error_message()),'Hivertise',['back_link'=>true,'response'=>400]);
        set_transient('hivertise_credit_notice_'.get_current_user_id(),'Ad Slot reservation created. Credits redeemed: '.count($result).'. Assign an approved ad or submit a draft from the reserved slot.',120);
        wp_safe_redirect(add_query_arg('hivertise_date',$date,HPADS_Native_Editor::url('hpads_playlist',$pid)));exit;
    }
    static function owners(){return array_values(array_filter(HPADS_Core::all('advertiser'),fn($a)=>HPADS_Ad_Slots::may_manage_advertiser($a['id'])));}
    static function reservation_form($p){
        $owners=array_values(array_filter(self::owners(),fn($a)=>HPADS_Ad_Slots::location_allowed($a['id'],$p['parent_id'])));if(!$owners)return;
        echo '<details><summary>Reserve Ad Slots with credits</summary><p>One credit reserves one Ad Slot for one month from your chosen start date. Credits never expire and are non-refundable. Redeemed credits are not returned. Removing an ad leaves its reservation in place.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hivertise_redeem"><input type="hidden" name="playlist" value="'.(int)$p['id'].'"><input type="hidden" name="request_id" value="'.esc_attr(wp_generate_uuid4()).'">';wp_nonce_field('hivertise_redeem');echo '<p><label>Advertiser <select name="advertiser">';foreach($owners as $a){$b=self::balance($a['id']);echo '<option value="'.(int)$a['id'].'">'.esc_html($a['title'].' — '.(is_wp_error($b)?'Balance unavailable':$b.' credits')).'</option>';}echo '</select></label></p><p><label>Start date <input required type="date" name="start_date" min="'.esc_attr(wp_date('Y-m-d')).'" value="'.esc_attr(wp_date('Y-m-d')).'"></label> <label>Ad Slots / credits <input required type="number" name="quantity" min="1" max="'.HPADS_Playlist_Limits::cap($p).'" value="1"></label></p><p>The reservation ends at the start of the corresponding date next month. If that date does not exist, the last day of that month is used. Dates use '.esc_html(wp_timezone_string()).'. Availability is checked for the whole period.</p>';submit_button('Redeem credits and reserve','primary','submit',false);echo '</form><p><a href="'.esc_url(HPADS_Admin::url('billing')).'">Buy credits / View balance and history</a></p></details>';
    }
}
