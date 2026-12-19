<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/event-ledger.php';
require_once __DIR__.'/partner-accounts.php';
/** Anonymous reported render events; never a count of people. */
final class HPADS_Web_Metrics {
    static function table() { global $wpdb;return $wpdb->prefix.'hwads_web_events'; }
    static function init() {
        add_action('init',[__CLASS__,'install'],31);
        add_action('template_redirect',[__CLASS__,'click_route'],-2);
        add_action('wp_ajax_hwads_embed_code',[__CLASS__,'code_ajax']);
        add_action('rest_api_init',function(){register_rest_route('adpoc/v1','/embed-events',['methods'=>'POST','callback'=>[__CLASS__,'receive'],'permission_callback'=>'__return_true']);});
        add_action('hwads_analytics_cleanup',[__CLASS__,'cleanup']);
        add_action('hwads_web_cleanup_batch',[__CLASS__,'cleanup']);
    }
    static function cleanup() {
        global $wpdb;$removed=$wpdb->query($wpdb->prepare('DELETE FROM '.self::table().' WHERE received_at<%s LIMIT 5000',gmdate('Y-m-d H:i:s',time()-90*DAY_IN_SECONDS)));
        if($removed===5000 && !wp_next_scheduled('hwads_web_cleanup_batch'))wp_schedule_single_event(time()+60,'hwads_web_cleanup_batch');
    }
    static function install() {
        if (get_option('hwads_web_metrics_schema')==='5') { return; }
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE '.self::table().' (
 event_id varchar(36) NOT NULL,
 journey_id varchar(36) NOT NULL DEFAULT \'\',
 origin varchar(16) NOT NULL DEFAULT \'unknown\',
 placement_id bigint unsigned NOT NULL,
 variant_id bigint unsigned NOT NULL DEFAULT 0,
 playlist_id bigint unsigned NOT NULL,
 version_id bigint unsigned NOT NULL,
 revision bigint unsigned NOT NULL,
 source varchar(12) NOT NULL,
 event_kind varchar(12) NOT NULL DEFAULT \'impression\',
 partner varchar(64) NOT NULL DEFAULT \'\',
 received_at datetime NOT NULL,
 report_day date NOT NULL,
 PRIMARY KEY  (event_id),
 KEY received_at (received_at),
 KEY placement_day (placement_id,report_day),
 KEY playlist_day (playlist_id,report_day)
) '.$wpdb->get_charset_collate().';');
        dbDelta('CREATE TABLE '.$wpdb->prefix.'hwads_web_quota (
 bucket varchar(80) NOT NULL,
 hits bigint unsigned NOT NULL,
 PRIMARY KEY  (bucket)
) '.$wpdb->get_charset_collate().';');
        if (HPADS_Event_Ledger::unique_index(self::table()) && $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','journey_id'))==='journey_id' && $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','origin'))==='origin' && $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','event_kind'))==='event_kind' && $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','partner'))==='partner' && $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','variant_id'))==='variant_id' && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',self::table()))===self::table() && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->prefix.'hwads_web_quota'))===$wpdb->prefix.'hwads_web_quota') { update_option('hwads_web_metrics_schema','5',false); }
    }
    static function ready(){return get_option('hwads_web_metrics_schema')==='5';}
    static function token($type,$id,$stamp,$version,$source='',$partner='') { return hash_hmac('sha256',$type.':'.$id.':'.$stamp.':'.$version.($source!==''?'|embed-v1|'.$source.'|'.$partner:''),wp_salt('auth')); }
    static function valid_context($source,$partner=''){
        return in_array($source,['client','third_party','unknown'],true)&&is_string($partner)&&strlen($partner)<=64&&($partner===''||preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D',$partner))&&($source==='third_party'||$partner==='');
    }
    static function embed_query($type,$id,$source,$partner=''){
        if(!self::valid_context($source,$partner)||!in_array($source,['client','third_party'],true))return [];
        return ['embed_source'=>$source,'partner'=>$partner,'embed_sig'=>hash_hmac('sha256','embed-code:'.$type.':'.$id.':'.$source.':'.$partner,wp_salt('auth'))];
    }
    static function embed_context($type,$id,$query){
        if(!isset($query['embed_source']))return [];
        $source=$query['embed_source'];$partner=$query['partner']??'';
        if(!is_string($source)||!self::valid_context($source,$partner))return null;
        $expected=self::embed_query($type,$id,$source,$partner);
        if(!$expected||!is_string($query['embed_sig']??null)||!hash_equals($expected['embed_sig'],$query['embed_sig']))return null;
        return ['source'=>$source,'partner'=>$partner];
    }
    static function config($type,$id,$version,$context=[]) {
        $stamp=(int)(floor(time()/3600)*3600);$source=$context['source']??'';$partner=$context['partner']??'';
        $out=['endpoint'=>rest_url('adpoc/v1/embed-events'),'type'=>$type,'id'=>(int)$id,'stamp'=>$stamp,'version'=>$version,'token'=>self::token($type,$id,$stamp,$version,$source,$partner),'host'=>wp_parse_url(home_url('/'),PHP_URL_HOST)];
        if($source!==''){$out['embed_source']=$source;$out['partner']=$partner;}return $out;
    }
    static function click_token($id,$version,$source,$partner,$variant=0){
        return hash_hmac('sha256','embed-click:'.$id.':'.$version.':'.$source.':'.$partner.($variant?'|creative-v1|'.(int)$variant:''),wp_salt('auth'));
    }
    static function click_url($id,$version,$context=[],$variant=0){
        $source=$context['source']??'unknown';$partner=$context['partner']??'';
        return HIVE_URLs::query(['adpoc_embed_click'=>1,'placement'=>(int)$id,'publication'=>(int)$version,'embed_source'=>$source,'partner'=>$partner,'click_grant'=>self::click_token($id,$version,$source,$partner,$variant)]+($variant?['creative'=>(int)$variant]:[]),home_url('/'));
    }
    static function click_route(){
        if(!isset($_GET['adpoc_embed_click']))return;
        $id=absint($_GET['placement']??0);$version=absint($_GET['publication']??0);$source=$_GET['embed_source']??'';$partner=$_GET['partner']??'';$grant=$_GET['click_grant']??'';
        $variant=absint($_GET['creative']??0);
        if(!is_string($source)||!self::valid_context($source,$partner)||!is_string($grant)||!hash_equals(self::click_token($id,$version,$source,$partner,$variant),$grant))wp_die('This embedded ad link is unavailable.','HIVE',['response'=>404]);
        $item=HPADS_Visit_Metrics::item($id,$version);
        if ($variant) { $item=HPADS_Placement_Photos::variant($item,$variant); }
        if(!$item||(!empty($item['start_utc'])&&strtotime($item['start_utc'])>time())||(!empty($item['end_utc'])&&strtotime($item['end_utc'])<=time()))wp_die('This published ad is unavailable.','HIVE',['response'=>404]);
        nocache_headers();header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');
        $event_id=HPADS_Event_Ledger::request_id();$context=['source'=>$source,'partner'=>$partner,'origin'=>'embed','journey'=>HPADS_Event_Ledger::identity($event_id,'journey')];
        if(self::ready()&&!HPADS_Event_Ledger::skip_automated('click')&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&self::quota())HPADS_Event_Ledger::store('click',$item,$context,$event_id);
        $external=HPADS_Visit_Metrics::external_destination($item);
        if($external)wp_redirect($external,302,'HIVE');else wp_safe_redirect(HPADS_Visit_Metrics::landing_url($id,$version,$context,$variant),302);exit;
    }
    static function code_ajax(){
        check_ajax_referer('hwads_embed_code','nonce');$type=sanitize_key($_POST['type']??'');$id=absint($_POST['id']??0);$partner=wp_unslash($_POST['partner']??'');
        if(!in_array($type,['placement','playlist'],true)||!HPADS_Analytics::can_report($type,$id))wp_send_json_error(['message'=>'Choose an accessible placement or playlist.'],403);
        $account=wp_unslash($_POST['partner_account']??'');
        if($account!==''){$partner=HPADS_Partner_Accounts::code($account);if($partner==='')wp_send_json_error(['message'=>'Choose an accessible partner account.'],403);}
        if(!self::valid_context('third_party',$partner))wp_send_json_error(['message'=>'Choose an accessible ad and a partner identifier using up to 64 lowercase letters, numbers, hyphens or underscores.'],403);
        wp_send_json_success(['iframe'=>HPADS_Embeds::frame($type,$id,'16/9',['embed_source'=>'third_party','partner'=>$partner]),'shortcode'=>'[hive_'.$type.' id="'.$id.'" source="third_party"'.($partner!==''?' partner="'.$partner.'"':'').']']);
    }
    static function receive($request) {
        if(!self::ready())return HPADS_Core::error('Embed activity storage upgrade is incomplete.',503);
        if (strlen($request->get_body())>2048) { return HPADS_Core::error('Event too large.',413); }
        $b=$request->get_json_params();if (!is_array($b)) { return HPADS_Core::error('Invalid event.'); }
        $explicit=array_key_exists('embed_source',$b);$source=$explicit?($b['embed_source']??''):($b['source']??'');$partner=$explicit?($b['partner']??''):'';
        if($explicit&&(!is_string($source)||!self::valid_context($source,$partner)||($b['source']??null)!==$source))return HPADS_Core::error('Invalid embed source.',403);
        $version=$b['version'] ?? 0;$type=$b['type'] ?? '';$id=$b['id'] ?? 0;$stamp=$b['stamp'] ?? 0;
        if (!in_array($type,['playlist','placement'],true) || !is_int($id) || $id<1 || !is_int($version) || $version<1 || !is_int($stamp) || $stamp>time() || $stamp<time()-7200 || !is_string($b['token'] ?? null) || !hash_equals(self::token($type,$id,$stamp,$version,$explicit?$source:'',$partner),$b['token'])) { return HPADS_Core::error('Expired event grant.',403); }
        if (!is_string($b['event_id'] ?? null) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$b['event_id']) || !in_array($source,$explicit?['client','third_party','unknown']:['local','remote','unknown'],true) || !is_int($b['placement_id'] ?? null)) { return HPADS_Core::error('Invalid event.'); }
        $manifest=HPADS_Core::version($version);$found=false;
        if (!$manifest || ($type==='playlist' && (int)$manifest['playlist_id']!==$id) || ($type==='placement' && $id!==$b['placement_id'])) { return HPADS_Core::error('Invalid publication.',404); }
        foreach ($manifest['items'] ?? [] as $item) {
            if ((int)($item['placement_id'] ?? 0)===$b['placement_id'] && (int)($item['placement_revision'] ?? 0)===($b['revision'] ?? null) && (empty($item['start_utc']) || strtotime($item['start_utc'])<=time()) && (empty($item['end_utc']) || strtotime($item['end_utc'])>time())) { $found=true;break; }
        }
        $variant=$b['variant_id']??0;
        if (!is_int($variant) || $variant<0) { return HPADS_Core::error('Invalid creative.'); }
        if ($found && $variant) { $item=empty($item['gallery'])?HPADS_Placement_Photos::variant($item,$variant):null; }
        if (!$found || !$item) { return HPADS_Core::error('Published placement unavailable.',404); }
        if(HPADS_Event_Ledger::skip_automated('impression'))return new WP_REST_Response(['accepted'=>true]);
        if (!self::quota()) { return HPADS_Core::error('Event rate limit reached.',429); }
        $item['playlist_id']=(int)$manifest['playlist_id'];$item['version_id']=$version;
        $ok=HPADS_Event_Ledger::store('impression',$item,['source'=>$source,'partner'=>$partner,'origin'=>'embed','journey'=>''],$b['event_id']);
        return !$ok?HPADS_Core::error('Storage unavailable.',503):new WP_REST_Response(['accepted'=>true]);
    }
    static function quota() {
        global $wpdb;$table=$wpdb->prefix.'hwads_web_quota';$minute=(string)floor(time()/60);
        // Fixed windows bound both per-client traffic and total storage growth. Proxy headers are untrusted.
        $keys=['daily:'.gmdate('Y-m-d')=>25000,$minute.':all'=>2000,$minute.':'.substr(hash_hmac('sha256',$_SERVER['REMOTE_ADDR'] ?? '',wp_salt('auth')),0,40)=>120];
        foreach($keys as $key=>$limit) {
            if($wpdb->query($wpdb->prepare("INSERT INTO $table (bucket,hits) VALUES (%s,1) ON DUPLICATE KEY UPDATE hits=hits+1",$key))===false)return false;
            if((int)$wpdb->get_var($wpdb->prepare("SELECT hits FROM $table WHERE bucket=%s",$key))>$limit)return false;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE bucket LIKE 'daily:%%' AND bucket<%s LIMIT 100",'daily:'.gmdate('Y-m-d',time()-86400)));
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE bucket NOT LIKE 'daily:%%' AND bucket<%s LIMIT 100",(string)(floor(time()/60)-120).':'));
        return true;
    }
    static function totals($kind,$id,$from,$to,$partners=false) {
        if(!self::ready()||!HPADS_Analytics::can_report($kind,$id))return [];
        global $wpdb;$field=$kind==='playlist'?'playlist_id':'placement_id';
        return $wpdb->get_results($wpdb->prepare('SELECT source,event_kind,'.($partners?'partner,':'').'COUNT(*) event_count FROM '.self::table()." WHERE $field=%d AND report_day>=%s AND report_day<=%s".($partners?" AND source='third_party' AND partner<>''":'').' GROUP BY source,event_kind'.($partners?',partner':''),$id,$from,$to),ARRAY_A);
    }
    static function report($kind,$id,$from,$to) {
        if(!self::ready()){echo '<p>Embedded ad activity storage is not ready. Ask HIVE staff to check the plugin database upgrade.</p>';return;}
        $labels=['client'=>'Venue website','third_party'=>'Third-party websites','unknown'=>'Unknown / unclassified','local'=>'Legacy: HWADS-site referrer','remote'=>'Legacy: other-site referrer'];$counts=[];
        foreach(self::totals($kind,$id,$from,$to) as $r)$counts[$r['source']][$r['event_kind']]=(int)$r['event_count'];
        echo '<h3>Embedded ad activity</h3><table class="widefat striped"><thead><tr><th>Embed source</th><th>Impressions</th><th>Ad clicks</th></tr></thead><tbody>';
        foreach($labels as $source=>$label){if(in_array($source,['local','remote'],true)&&empty($counts[$source]))continue;echo '<tr><td>'.esc_html($label).'</td><td>'.number_format_i18n($counts[$source]['impression']??0).'</td><td>'.number_format_i18n($counts[$source]['click']??0).'</td></tr>';}
        echo '</tbody></table>';
        $partners=[];foreach(self::totals($kind,$id,$from,$to,true) as $r)$partners[$r['partner']][$r['event_kind']]=(int)$r['event_count'];
        if($partners){echo '<h4>Third-party partners</h4><table class="widefat striped"><thead><tr><th>Partner identifier</th><th>Impressions</th><th>Ad clicks</th></tr></thead><tbody>';foreach($partners as $partner=>$values)echo '<tr><td>'.esc_html($partner).'</td><td>'.number_format_i18n($values['impression']??0).'</td><td>'.number_format_i18n($values['click']??0).'</td></tr>';echo '</tbody></table>';}
        echo '<p>Venue website and third-party classifications come from the issued embed code, not the hosting location or browser referrer. A copied embed retains its classification. Legacy impressions keep their previous referrer-based labels. Impressions require a visible media render for at least one second; ad clicks are counted separately through the embedded ad link. These are anonymous events, not unique people or verified conversions. Records are retained for 90 days.</p>';
    }
}
