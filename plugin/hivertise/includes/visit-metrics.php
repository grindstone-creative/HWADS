<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/event-ledger.php';
require_once __DIR__.'/landing-links.php';
require_once __DIR__.'/box-attribution.php';
/** Public arrival counts, distinct from embed renders and proof of play. No visitor identifiers. */
final class HPADS_Visit_Metrics {
    const FIXED_QR_HELP='The code stays the same for this placement and playlist. Save and publish destination changes in Hivertise to update where it opens. Export or print the fixed code once.';
    static function fixed_qr_field($name,$checked=false){
        echo '<p><label title="'.esc_attr(self::FIXED_QR_HELP).'"><input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked((bool)$checked,true,false).' aria-description="'.esc_attr(self::FIXED_QR_HELP).'"> Fixed code</label></p>';
    }
    private static function qr_channel($channel){return $channel==='qr'||$channel==='fixed_qr';}

    static function table(){global $wpdb;return $wpdb->prefix.'hwads_visit_events';}
    static function init(){add_action('template_redirect',['HPADS_Landing_Links','route'],-2);add_action('init',[__CLASS__,'install'],32);add_action('template_redirect',[__CLASS__,'route'],-1);add_action('hwads_analytics_cleanup',[__CLASS__,'cleanup']);add_action('hwads_visit_cleanup_batch',[__CLASS__,'cleanup']);}
    static function install(){if(get_option('hwads_visit_schema')==='6')return;global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';dbDelta('CREATE TABLE '.self::table().' (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 event_id varchar(36) DEFAULT NULL,
 device_id bigint unsigned NOT NULL DEFAULT 0,
 link_id varchar(48) NOT NULL DEFAULT \'\',
 journey_id varchar(36) NOT NULL DEFAULT \'\',
 origin varchar(16) NOT NULL DEFAULT \'unknown\',
 placement_id bigint unsigned NOT NULL,
 variant_id bigint unsigned NOT NULL DEFAULT 0,
 playlist_id bigint unsigned NOT NULL,
 version_id bigint unsigned NOT NULL,
 revision bigint unsigned NOT NULL,
 channel varchar(16) NOT NULL,
 source varchar(12) NOT NULL DEFAULT \'unknown\',
 partner varchar(64) NOT NULL DEFAULT \'\',
 received_at datetime NOT NULL,
 report_day date NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY event_id (event_id),
 KEY received_at (received_at),
 KEY placement_day (placement_id,report_day),
 KEY device_day (device_id,report_day),
 KEY playlist_day (playlist_id,report_day)
) '.$wpdb->get_charset_collate().';');if(HPADS_Event_Ledger::unique_index(self::table())&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','device_id'))==='device_id'&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','link_id'))==='link_id'&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','event_id'))==='event_id'&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','journey_id'))==='journey_id'&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','origin'))==='origin'&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','source'))==='source'&&$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','partner'))==='partner'&& $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM '.self::table().' LIKE %s','variant_id'))==='variant_id' &&$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',self::table()))===self::table())update_option('hwads_visit_schema','6',false);}
    static function ready(){return get_option('hwads_visit_schema')==='6';}
    static function valid_qr_context($source,$partner=''){
        return in_array($source,['box','client','third_party','unknown','screensaver'],true)&&is_string($partner)&&strlen($partner)<=64&&($partner===''||preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D',$partner))&&($source==='third_party'||$partner==='');
    }
    static function token($channel,$id,$version,$source='',$partner='',$origin='',$journey='',$box_ref='',$variant_id=0){
        $context=self::qr_channel($channel)&&$source!==''?'|qr-origin-v1|'.$source.'|'.$partner:'';
        if(!self::qr_channel($channel)&&$source!=='')$context='|visit-origin-v2|'.$source.'|'.$partner.'|'.$origin.'|'.$journey;
        if($box_ref!=='')$context.='|box-v1|'.$box_ref;
        if($variant_id)$context.='|creative-v1|'.(int)$variant_id;
        return hash_hmac('sha256','hwads-visit:'.$channel.':'.$id.':'.$version.$context,wp_salt('auth'));
    }
    static function valid_context($context) {
        return is_array($context)&&self::valid_box_context($context)&&self::valid_qr_context($context['source']??null,$context['partner']??'')&&in_array($context['origin']??'', ['qr','embed','direct','unknown'],true)&&(($context['journey']??'')===''||HPADS_Event_Ledger::uuid($context['journey']));
    }
    static function valid_box_context($context) {
        return !array_key_exists('box_ref',$context)||(($context['source']??'')==='box'&&HPADS_Box_Attribution::valid($context['box_ref']));
    }
    static function context_query($context) {
        return (isset($context['box_ref'])?['visit_box'=>$context['box_ref']]:[])+['visit_source'=>$context['source'],'visit_partner'=>$context['partner']??'','visit_origin'=>$context['origin'],'visit_journey'=>$context['journey']??''];
    }
    static function query_context($query) {
        $present=false;foreach(['visit_source','visit_partner','visit_origin','visit_journey','visit_box'] as $key)if(array_key_exists($key,$query))$present=true;
        if(!$present)return null;
        $context=['source'=>$query['visit_source']??null,'partner'=>$query['visit_partner']??'','origin'=>$query['visit_origin']??null,'journey'=>$query['visit_journey']??''];
        if(array_key_exists('visit_box',$query))$context['box_ref']=$query['visit_box'];
        return self::valid_context($context)?$context:false;
    }
    static function qr_url($item,$version,$playlist,$context=[]){
        $id=(int)($item['placement_id']??0);
        if(!$id||!$version)return '';
        $variant=(int)($item['variant_id']??0);
        if($playlist&&!empty($item['qr_enabled'])&&!empty($item['qr_fixed'])&&empty($item['legacy_photo']))return self::url('fixed_qr',$id,$playlist,$context,$variant);
        return self::url('qr',$id,$version,$context,$variant);
    }
    static function url($channel,$id,$version,$context=[],$variant=0){
        $source=$context['source']??'';$partner=$context['partner']??'';
        if($context&&(!self::valid_box_context($context)||(self::qr_channel($channel)?!self::valid_qr_context($source,$partner):!self::valid_context($context))))return '';
        $query=['adpoc_visit'=>$channel,'placement'=>(int)$id,($channel==='fixed_qr'?'playlist':'publication')=>(int)$version,'grant'=>self::token($channel,(int)$id,(int)$version,$source,$partner,$context['origin']??'',$context['journey']??'',$context['box_ref']??'',$variant)];
        if ($variant) { $query['creative']=(int)$variant; }
        if(self::qr_channel($channel)&&$source!==''){$query['qr_source']=$source;$query['qr_partner']=$partner;if(isset($context['box_ref']))$query['qr_box']=$context['box_ref'];}
        elseif($context)$query+=self::context_query($context);
        return HIVE_URLs::query($query,home_url('/'));
    }
    static function landing_url($id,$version,$context=[],$variant=0){
        if($context&&!self::valid_context($context))return '';
        $query=['pla'=>(int)$id,'pub'=>(int)$version,'lan'=>self::token('landing',(int)$id,(int)$version,$context['source']??'',$context['partner']??'',$context['origin']??'',$context['journey']??'',$context['box_ref']??'',$variant)];
        if ($variant) { $query['creative']=(int)$variant; }
        // Keep the signed publication on the placement's native permalink so
        // WordPress and Divi receive the same singular page context as “View Ad”.
        $base=class_exists('HPADS_Native_Landing')?HPADS_Native_Landing::url((int)$id):home_url('/');
        return HIVE_URLs::query($query+($context?self::context_query($context):[]),$base);
    }
    static function item($id,$version){$manifest=HPADS_Core::version($version);if(!$manifest)return null;foreach($manifest['items']??[] as $item)if((int)($item['placement_id']??0)===(int)$id){$item['version_id']=(int)$version;$item['playlist_id']=(int)$manifest['playlist_id'];return $item;}return null;}
    static function resolve($channel,$id,$version,$grant,$context=null,$variant=0){
        $source='';$partner='';$origin='';$journey='';$box_ref='';
        if($context===false)return null;
        if($context!==null){
            if(self::qr_channel($channel)){if(!is_array($context)||!self::valid_box_context($context)||!self::valid_qr_context($context['source']??null,$context['partner']??''))return null;}
            elseif(!self::valid_context($context))return null;
            $source=$context['source'];$partner=$context['partner']??'';$origin=$context['origin']??'';$journey=$context['journey']??'';$box_ref=$context['box_ref']??'';
        }
        if(!in_array($channel,['qr','fixed_qr','link','landing','landing_link'],true)||!$id||!$version||!is_string($grant)||!hash_equals(self::token($channel,$id,$version,$source,$partner,$origin,$journey,$box_ref,$variant),$grant))return null;
        $fixed=$channel==='fixed_qr';
        if($fixed){
            // The signed scope is the playlist, while the event belongs to its current publication.
            $playlist=HPADS_Core::get($version,'playlist');
            $current=(int)($playlist['data']['published_version']??0);
            $item=$current?self::item($id,$current):null;
            if(!$item||$item['playlist_id']!==$version||empty($item['qr_enabled'])||empty($item['qr_fixed']))return null;
            $channel='qr';
        }else{
            $item=self::item($id,$version);
            if(!$item||($channel==='qr'&&empty($item['qr_enabled'])))return null;
        }
        if ($variant) {
            $photo=HPADS_Placement_Photos::variant($item,$variant);
            if ($fixed && !empty($photo['legacy_photo'])) { $photo=null; }
            if ($photo) { $item=$photo; }
            elseif (!$fixed) { return null; }
        }
        $item['tracking_context']=['source'=>$source?:'unknown','partner'=>$partner,'origin'=>$channel==='qr'?'qr':($origin?:'unknown'),'journey'=>$journey];
        if($box_ref!=='')$item['tracking_context']['box_ref']=$box_ref;
        if($channel==='qr'){$item['qr_source']=$source?:'unknown';$item['qr_partner']=$partner;}return $item;
    }
    static function record($channel,$item,$event_id=null){
        if(!self::ready()||HPADS_Event_Ledger::skip_automated($channel)||($_SERVER['REQUEST_METHOD']??'GET')!=='GET')return false;
        if(!HPADS_Web_Metrics::quota())return false;
        $context=$item['tracking_context']??['source'=>$channel==='qr'?($item['qr_source']??'unknown'):'unknown','partner'=>$channel==='qr'?($item['qr_partner']??''):'','origin'=>$channel==='qr'?'qr':'unknown','journey'=>''];
        return HPADS_Event_Ledger::store($channel,$item,$context,$event_id);
    }
    static function external_destination($item){$url=$item['landing']['external_url']??'';$parts=wp_parse_url($url);return $parts&&!empty($parts['host'])&&in_array(strtolower($parts['scheme']??''),['http','https'],true)&&empty($parts['user'])&&empty($parts['pass'])?esc_url_raw($url,['http','https']):null;}
    static function qr_destination($item) {
        return empty($item['gallery'])?self::external_destination($item):'';
    }
    static function destination($channel,$item){
        if ($channel==='qr') return self::qr_destination($item)?:self::landing_url($item['placement_id'],$item['version_id'],$item['tracking_context']??[],(int)($item['variant_id']??0));
        return self::external_destination($item);
    }
    static function route(){
        if(!isset($_GET['adpoc_visit']))return;$channel=sanitize_key($_GET['adpoc_visit']);
        $context=self::qr_channel($channel)?((isset($_GET['qr_source'])||isset($_GET['qr_partner'])||isset($_GET['qr_box']))?(['source'=>$_GET['qr_source']??'','partner'=>$_GET['qr_partner']??'']+(array_key_exists('qr_box',$_GET)?['box_ref'=>$_GET['qr_box']]:[])):null):self::query_context($_GET);
        $item=self::resolve($channel,absint($_GET['placement']??0),absint($_GET[$channel==='fixed_qr'?'playlist':'publication']??0),$_GET['grant']??'',$context,absint($_GET['creative']??0));
        if($channel==='fixed_qr')$channel='qr';
        if($item)$item['tracking_context']=HPADS_Event_Ledger::journey($item,$channel==='qr'?'qr':'unknown');
        $url=$item&&in_array($channel,['qr','link','landing_link'],true)?self::destination($channel,$item):null;
        if(!$url)wp_die('This published link is unavailable.','HIVE',['response'=>404]);
        nocache_headers();header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');
        if($channel==='landing_link')$item['link_id']='website';
        self::record($channel,$item,HPADS_Event_Ledger::request_id());
        if($channel==='qr'&&!self::qr_destination($item))wp_safe_redirect($url,302);else wp_redirect($url,302,'HIVE');exit;
    }
    static function totals($kind,$id,$from,$to){if(!HPADS_Analytics::can_report($kind,$id))return [];global $wpdb;$field=$kind==='playlist'?'playlist_id':'placement_id';return $wpdb->get_results($wpdb->prepare('SELECT channel,COUNT(*) visits FROM '.self::table()." WHERE $field=%d AND report_day>=%s AND report_day<=%s GROUP BY channel",$id,$from,$to),ARRAY_A);}
    static function qr_totals($kind,$id,$from,$to,$partners=false){
        if(!self::ready()||!HPADS_Analytics::can_report($kind,$id))return [];
        global $wpdb;$field=$kind==='playlist'?'playlist_id':'placement_id';
        return $wpdb->get_results($wpdb->prepare('SELECT source,'.($partners?'partner,':'').'COUNT(*) scans FROM '.self::table()." WHERE $field=%d AND report_day>=%s AND report_day<=%s AND channel IN ('qr','qr_legacy')".($partners?" AND source='third_party' AND partner<>''":'').' GROUP BY source'.($partners?',partner':''),$id,$from,$to),ARRAY_A);
    }
    static function report($kind,$id,$from,$to){
        $counts=['qr'=>0,'qr_legacy'=>0,'landing'=>0,'landing_link'=>0,'landing_content'=>0,'link'=>0];foreach(self::totals($kind,$id,$from,$to) as $r)if(isset($counts[$r['channel']]))$counts[$r['channel']]=(int)$r['visits'];
        echo '<h3>QR and link activity</h3><table class="widefat striped"><thead><tr><th>QR code scans</th><th>Landing-page loads</th><th>Landing-page link clicks</th><th>Legacy outbound clicks</th></tr></thead><tbody><tr>';
        foreach([$counts['qr']+$counts['qr_legacy'],$counts['landing'],$counts['landing_link']+$counts['landing_content'],$counts['link']] as $n)echo '<td>'.number_format_i18n($n).'</td>';echo '</tr></tbody></table>';
        if(self::ready()){
            $sources=['box'=>0,'client'=>0,'third_party'=>0,'unknown'=>0];foreach(self::qr_totals($kind,$id,$from,$to) as $r)if(isset($sources[$r['source']]))$sources[$r['source']]=(int)$r['scans'];
            echo '<h4>QR scan source</h4><table class="widefat striped"><thead><tr><th>Hive device / TV</th><th>Venue website embed</th><th>Third-party embed</th><th>Unknown / legacy</th></tr></thead><tbody><tr>';foreach($sources as $n)echo '<td>'.number_format_i18n($n).'</td>';echo '</tr></tbody></table>';
            $partners=self::qr_totals($kind,$id,$from,$to,true);if($partners){echo '<h4>Third-party QR partners</h4><table class="widefat striped"><thead><tr><th>Partner identifier</th><th>QR code scans</th></tr></thead><tbody>';foreach($partners as $r)echo '<tr><td>'.esc_html($r['partner']).'</td><td>'.number_format_i18n($r['scans']).'</td></tr>';echo '</tbody></table>';}
        }else echo '<p>QR source storage is not ready. Ask HIVE staff to check the plugin database upgrade.</p>';
        if($counts['qr_legacy'])echo '<p>Includes '.number_format_i18n($counts['qr_legacy']).' older QR arrivals without publication attribution; these are included only in placement reports.</p>';
        echo '<p>QR counts are requests through issued QR links, not unique people or verified physical scans. Source identifies the issued code; a copied code retains its source. Older links and historical records remain Unknown / legacy. New Hive device attribution starts after the Hive device syncs the updated QR links. External QR destinations do not create HIVE landing loads. An internal QR destination may also load a HIVE landing page; do not add the columns together. Landing-page link clicks include the advertiser’s external URL and published content links, separately from embedded-ad clicks. Legacy outbound clicks retain older links whose origin cannot be reliably reclassified. Repeat requests and automated traffic can count; Published editor links are tracked separately in Landing-page link clicks. Records are retained for 90 days.</p>';
    }
    static function cleanup(){global $wpdb;$n=$wpdb->query($wpdb->prepare('DELETE FROM '.self::table().' WHERE received_at<%s LIMIT 5000',gmdate('Y-m-d H:i:s',time()-90*DAY_IN_SECONDS)));if($n===5000&&!wp_next_scheduled('hwads_visit_cleanup_batch'))wp_schedule_single_event(time()+60,'hwads_visit_cleanup_batch');}
}
