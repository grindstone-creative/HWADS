<?php
if (!defined('ABSPATH')) { exit; }
/** One event envelope/write path over the existing optimized web and visit ledgers. */
final class HPADS_Event_Ledger {
    static function unique_index($table) {
        global $wpdb;$rows=$wpdb->get_results('SHOW INDEX FROM '.$table,ARRAY_A);
        if (!is_array($rows))return false;
        $indexes=[];
        foreach($rows as $row){
            if((int)$row['Non_unique']!==0)continue;
            $indexes[$row['Key_name']][]=$row;
        }
        foreach($indexes as $columns)if(count($columns)===1&&$columns[0]['Column_name']==='event_id'&&empty($columns[0]['Sub_part']))return true;
        return false;
    }
    static function uuid($id) { return is_string($id)&&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$id); }
    static function request_id() {
        $id=$_GET['adpoc_event_id']??null;return self::uuid($id)?$id:wp_generate_uuid4();
    }
    static function prefetch() {
        foreach(['HTTP_SEC_PURPOSE','HTTP_PURPOSE','HTTP_X_PURPOSE'] as $name)if(stripos((string)($_SERVER[$name]??''),'prefetch')!==false)return true;return false;
    }
    /** Conservative, self-declared automation signals; never a human verification. */
    static function automation_reason(){
        if(($_SERVER['REQUEST_METHOD']??'GET')==='HEAD')return 'head';
        if(self::prefetch())return 'prefetch';
        $ua=substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,2048);
        if(preg_match('~(?:^|[\s;(])(?:facebookexternalhit|Slackbot-LinkExpanding|Slack-ImgProxy|Twitterbot|LinkedInBot|Discordbot|TelegramBot)(?:[/\s;)]|$)~i',$ua))return 'social_preview';
        if(preg_match('~(?:^|[\s;(])(?:Googlebot(?:-Image|-Video|-News)?|AdsBot-Google(?:-Mobile)?|bingbot|DuckDuckBot|Baiduspider|YandexBot|Applebot|meta-externalagent|meta-externalfetcher|meta-webindexer|meta-externalads)(?:[/\s;)]|$)~i',$ua))return 'crawler';
        if(preg_match('~(?:^|[\s;(])(?:curl|Wget|python-requests|Go-http-client|libwww-perl|node-fetch)/~i',$ua))return 'automated_client';
        return '';
    }
    static function skip_automated($kind){
        $reason=self::automation_reason();if(!$reason)return false;
        static $seen=[];$key=$reason.':'.$kind;
        if(!isset($seen[$key])&&in_array($kind,['impression','click','qr','qr_legacy','landing','landing_link','landing_content','link'],true)&&class_exists('HPADS_Web_Metrics')&&HPADS_Web_Metrics::ready()){
            $seen[$key]=true;global $wpdb;$table=$wpdb->prefix.'hwads_web_quota';$bucket='filtered:'.gmdate('Y-m-d').':'.$key;
            // Reuse atomic quota counters, with no IP, raw user agent, URL or visitor identity.
            $wpdb->query($wpdb->prepare("INSERT INTO $table (bucket,hits) VALUES (%s,1) ON DUPLICATE KEY UPDATE hits=hits+1",$bucket));
            static $cleaned=false;if(!$cleaned){$cleaned=true;$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE bucket LIKE 'filtered:%%' AND bucket<%s LIMIT 100",'filtered:'.gmdate('Y-m-d',time()-6*86400)));}
        }return true;
    }
    static function filter_diagnostics(){
        if(!current_user_can('hpads_owner')||(class_exists('HPADS_View_As')&&HPADS_View_As::state()))return null;
        if(!class_exists('HPADS_Web_Metrics')||!HPADS_Web_Metrics::ready())return null;
        global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT bucket,hits FROM '.$wpdb->prefix."hwads_web_quota WHERE bucket LIKE 'filtered:%%' AND bucket>=%s AND bucket<%s ORDER BY bucket DESC LIMIT 300",'filtered:'.gmdate('Y-m-d',time()-6*86400),'filtered:'.gmdate('Y-m-d',time()+86400)),ARRAY_A);return $rows===null||$wpdb->last_error?null:$rows;
    }
    static function filter_diagnostics_panel(){
        if(!current_user_can('hpads_owner')||(class_exists('HPADS_View_As')&&HPADS_View_As::state()))return;
        $rows=self::filter_diagnostics();echo '<details><summary>Automated engagement request diagnostics</summary><p>Excluded event attempts during the last seven UTC days. These counters describe filtering decisions, not unique visitors or confirmed human activity. Destination access is unchanged.</p><table class="widefat striped"><thead><tr><th>UTC date</th><th>Reason</th><th>Event</th><th>Attempts</th></tr></thead><tbody>';
        if($rows===null)echo '<tr><td colspan="4">Diagnostics are unavailable.</td></tr>';elseif(!$rows)echo '<tr><td colspan="4">No excluded attempts recorded.</td></tr>';
        foreach($rows?:[] as $row){$parts=explode(':',$row['bucket']);if(count($parts)!==4)continue;echo '<tr><td>'.esc_html($parts[1]).'</td><td>'.esc_html(['head'=>'HEAD request','prefetch'=>'Declared prefetch','social_preview'=>'Known social preview user agent','crawler'=>'Known crawler user agent','automated_client'=>'Known automated HTTP client'][$parts[2]]??$parts[2]).'</td><td>'.esc_html(['impression'=>'Website ad display','click'=>'Website ad click','qr'=>'QR arrival','qr_legacy'=>'Legacy QR arrival','landing'=>'Landing-page load','landing_link'=>'Landing-page link click','landing_content'=>'Landing-page link click','link'=>'Legacy outbound link'][$parts[3]]??$parts[3]).'</td><td>'.number_format_i18n($row['hits']).'</td></tr>';}echo '</tbody></table><p>Unknown or disguised automation can still count. Classification uses request headers only and does not establish physical presence or unique people.</p></details>';
    }
    static function identity($id,$kind) {
        // Namespace IDs by action: one journey/action token can never collapse a QR and its landing load.
        $h=hash_hmac('sha256','hwads-event:'.$kind.':'.$id,wp_salt('auth'));
        return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
    }
    static function store($kind,$item,$context=[],$id=null) {
        $web=in_array($kind,['impression','click'],true);$visit=in_array($kind,['qr','qr_legacy','landing','landing_link','landing_content','link'],true);
        if(!$web&&!$visit)return false;
        $source=$context['source']??'unknown';$partner=$context['partner']??'';$origin=$context['origin']??($web?'embed':'unknown');$journey=$context['journey']??'';
        if ($source==='screensaver') { return false; }
        $valid_source=$web?(HPADS_Web_Metrics::valid_context($source,$partner)||(in_array($source,['local','remote'],true)&&$partner==='')):HPADS_Visit_Metrics::valid_qr_context($source,$partner);
        if(!$valid_source||!in_array($origin,['qr','embed','direct','unknown'],true)||($journey!==''&&!self::uuid($journey)))return false;
        if($web&&$source==='box')return false;
        $id=$id??wp_generate_uuid4();if(!self::uuid($id))return false;
        // Impression UUIDs are already issued by the visible-render client; preserve historical retry identity.
        $event=$kind==='impression'?$id:self::identity($id,$kind);
        $kind_key=$web?'event_kind':'channel';
        $row=['event_id'=>$event,'placement_id'=>(int)($item['placement_id']??0),'playlist_id'=>(int)($item['playlist_id']??0),'version_id'=>(int)($item['version_id']??0),'revision'=>(int)($item['placement_revision']??0),'source'=>$source,$kind_key=>$kind,'partner'=>$partner,'origin'=>$origin,'journey_id'=>$journey,'received_at'=>gmdate('Y-m-d H:i:s'),'report_day'=>wp_date('Y-m-d')];
        if (!empty($item['variant_id'])) { $row['variant_id']=(int)$item['variant_id']; }
        if(!$web)$row['device_id']=HPADS_Box_Attribution::device($context);
        if(!$web)$row['link_id']=$item['link_id']??($kind==='landing_link'?'website':'');
        if($row['placement_id']<1)return false;
        if(self::skip_automated($kind))return true; // Acknowledge excluded writes; never make clients retry them.
        global $wpdb;$table=$web?HPADS_Web_Metrics::table():HPADS_Visit_Metrics::table();$formats=[];foreach($row as $key=>$value)$formats[]=in_array($key,['placement_id','playlist_id','version_id','revision','device_id','variant_id'],true)?'%d':'%s';
        $ok=$wpdb->query($wpdb->prepare('INSERT IGNORE INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',$formats).')',array_values($row)));
        if($ok===false){
            error_log('HIVE engagement event could not be stored ('.$kind.'). Navigation continues.');
            // Best effort only: a database outage may also prevent saving this health marker.
            update_option('hwads_engagement_last_write_failure',['at'=>time(),'stream'=>$web?'Embed':'QR and landing'],false);
            return false;
        }
        return true; // A duplicate is acknowledged, so a transport retry never increments the counters.
    }
    static function journey($item,$origin='unknown') {
        $context=$item['tracking_context']??['source'=>$item['qr_source']??'unknown','partner'=>$item['qr_partner']??'','origin'=>$origin,'journey'=>''];
        if(empty($context['journey']))$context['journey']=wp_generate_uuid4();
        return $context;
    }
}
