<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/engagement-widgets.php';
/** Read-only, permission-scoped engagement dashboard. No public telemetry grants enter HTML. */
final class HPADS_Engagement {
    const TABS=['overview'=>'Overview','playback'=>'Playback','web'=>'Website embeds','visits'=>'QR & landing'];
    const METRICS=['plays','elapsed_ms','observations','assessed','client','client_clicks','third_party','third_party_clicks','unknown','unknown_clicks','local','local_clicks','remote','remote_clicks','qr','qr_box','qr_client','qr_third_party','qr_unknown','qr_legacy','landing','landing_link','landing_content','landing_clicks','link','landing_box','landing_client','landing_third_party','landing_unknown','landing_link_box','landing_link_client','landing_link_third_party','landing_link_unknown'];
    static function init() {
        add_action('admin_enqueue_scripts',function(){if(!in_array($_GET['page']??'',['hwads-engagement','hpads-dashboard','hpads-snapshot-report'],true))return;wp_enqueue_script('hwads-video-thumbnails',plugins_url('assets/video-thumbnails.js',HPADS_FILE),[],HPADS_VERSION,true);wp_enqueue_style('hwads-engagement',plugins_url('assets/engagement.css',HPADS_FILE),[],HPADS_VERSION);wp_enqueue_script('hwads-engagement',plugins_url('assets/engagement.js',HPADS_FILE),[],HPADS_VERSION,true);});
    }
    static function blank() { return array_fill_keys(self::METRICS,0); }
    static function snapshot() {
        return class_exists('HPADS_Metrics_Sandbox') ? HPADS_Metrics_Sandbox::$report : null;
    }
    static function report_table($kind, $live) {
        $snapshot=self::snapshot();
        return $snapshot ? HPADS_Metrics_Sandbox::table($kind,$snapshot['generation']) : $live;
    }
    static function report_page() {
        return self::snapshot() ? HPADS_Metrics_Sandbox::REPORT : 'hwads-engagement';
    }
    static function catalog() {
        if ($snapshot=self::snapshot()) { return $snapshot['catalog']; }
        $out=['placements'=>[],'playlists'=>[],'locations'=>[],'venues'=>[],'boxes'=>[],'memberships'=>[],'playlist_locations'=>[]];
        foreach(['creative'=>'placements','playlist'=>'playlists','location'=>'locations','company'=>'venues','device'=>'boxes'] as $kind=>$key)foreach(HPADS_Core::all($kind) as $r){if(($kind==='creative'&&HPADS_Placements::is_template($r))||($kind==='device'&&($r['data']['type']??'')==='usb_writer'))continue;$out[$key][(int)$r['id']]=$r;}
        $relate=function($placement,$playlist,$location)use(&$out){
            if(!isset($out['placements'][$placement],$out['playlists'][$playlist],$out['locations'][$location]))return;
            $out['memberships'][$placement][$playlist][$location]=true;$out['playlist_locations'][$playlist][$location]=true;
        };
        foreach($out['playlists'] as $pid=>$playlist){$lid=(int)$playlist['parent_id'];if(isset($out['locations'][$lid]))$out['playlist_locations'][$pid][$lid]=true;foreach($playlist['data']['items']??[] as $item)$relate((int)($item['creative_id']??0),$pid,$lid);}
        foreach($out['playlists'] as $pid=>$playlist){$vid=(int)($playlist['data']['published_version']??0);$m=$vid?HPADS_Core::version($vid):null;if(!$m||(int)($m['playlist_id']??0)!==(int)$pid||(int)($m['location_id']??0)!==(int)$playlist['parent_id'])continue;foreach($m['items']??[] as $item)$relate((int)($item['placement_id']??0),$pid,(int)$playlist['parent_id']);}
        foreach($out['placements'] as $id=>$placement){$pid=(int)($placement['data']['rotation_id']??0);if(isset($out['playlists'][$pid]))$relate($id,$pid,(int)$out['playlists'][$pid]['parent_id']);}
        // Use retained events to discover historical membership, even after an entry is removed or moved.
        // No event-to-membership join is used for aggregation, so multi-playlist membership cannot multiply counts.
        if($out['placements']&&$out['playlists']&&$out['locations']){
            global $wpdb;$cutoff=(new DateTimeImmutable('today',wp_timezone()))->modify('-89 days')->format('Y-m-d');$streams=[];
            if(get_option('hwads_analytics_schema')===HPADS_Analytics::SCHEMA)$streams[]=self::report_table('plays',HPADS_Analytics::table());
            if(HPADS_Web_Metrics::ready())$streams[]=self::report_table('web',HPADS_Web_Metrics::table());if(HPADS_Visit_Metrics::ready())$streams[]=self::report_table('visits',HPADS_Visit_Metrics::table());
            foreach(array_chunk(array_keys($out['placements']),250) as $ids){
                $queries=[];foreach($streams as $table)$queries[]=$wpdb->prepare('SELECT DISTINCT version_id FROM '.$table.' WHERE placement_id IN ('.implode(',',array_map('intval',$ids)).') AND report_day>=%s',$cutoff);
                if(!$queries)continue;
                $rows=$wpdb->get_results(implode(' UNION ',$queries),ARRAY_A);if(!is_array($rows)||$wpdb->last_error){$out['history_error']=true;break;}
                $versions=self::versions(array_column($rows,'version_id'));if(is_wp_error($versions)){$out['history_error']=true;break;}
                foreach($versions as $v)foreach($v['items'] as $id=>$item)$relate($id,$v['playlist_id'],$v['location_id']);
            }
        }
        return $out;
    }
    static function location_matches($location,$f,$catalog) {
        return isset($catalog['locations'][$location])&&(!$f['location']||$f['location']===$location)&&(!$f['venue']||(int)$catalog['locations'][$location]['parent_id']===$f['venue']);
    }
    static function playlist_matches($playlist,$f,$catalog) {
        foreach($catalog['playlist_locations'][$playlist]??[] as $location=>$present)if(self::location_matches((int)$location,$f,$catalog))return true;return false;
    }
    static function placement_matches($placement,$f,$catalog) {
        if(!$f['venue']&&!$f['location']&&!$f['playlist'])return true;
        foreach($catalog['memberships'][$placement]??[] as $playlist=>$locations){if($f['playlist']&&$f['playlist']!==(int)$playlist)continue;foreach($locations as $location=>$present)if(self::location_matches((int)$location,$f,$catalog))return true;}return false;
    }
    static function placement_select($catalog,$f) {
        echo '<label class="hwads-filter-placement">Placement<select name="placement"><option value="0">All Placements</option>';$shown=[];
        foreach($catalog['playlists'] as $pid=>$playlist){if($f['playlist']&&$f['playlist']!==$pid)continue;$options=[];
            foreach($catalog['placements'] as $id=>$placement){$rel=$catalog['memberships'][$id][$pid]??[];$eligible=false;foreach($rel as $lid=>$yes)if(self::location_matches((int)$lid,$f,$catalog))$eligible=true;if($eligible){$options[$id]=$placement;$shown[$id]=true;}}
            if(!$options)continue;echo '<optgroup label="'.esc_attr($playlist['title']).'">';foreach($options as $id=>$placement)echo '<option value="'.$id.'" '.selected($f['placement'],$id,false).'>'.esc_html($placement['title'].' (#'.$id.')').'</option>';echo '</optgroup>';
        }
        if(!$f['playlist']&&!$f['venue']&&!$f['location']){foreach($catalog['placements'] as $id=>$placement)if(!isset($shown[$id])){echo '<option value="'.$id.'" '.selected($f['placement'],$id,false).'>'.esc_html($placement['title'].' (#'.$id.')').'</option>';}}
        echo '</select></label>';
    }
    static function filters($in,$catalog) {
        if(!empty($catalog['history_error']))return HPADS_Core::error('Historical report relationships could not be read. Retry or ask HIVE staff to check storage.',503);
        $today=new DateTimeImmutable('today',wp_timezone());$from=$today->modify('-29 days')->format('Y-m-d');$to=$today->format('Y-m-d');
        foreach(['from','to'] as $key)if(isset($in[$key])){if(!is_string($in[$key]))return HPADS_Core::error('Choose a valid date range.');${$key}=sanitize_text_field($in[$key]);}
        if(!HPADS_Analytics::dates($from,$to)||$from<$today->modify('-89 days')->format('Y-m-d')||$to>$today->format('Y-m-d'))return HPADS_Core::error('Choose dates within the last 90 days, ending today or earlier.');
        $f=['from'=>$from,'to'=>$to,'venue'=>0,'location'=>0,'playlist'=>0,'placement'=>0,'box'=>0];
        foreach(['venue'=>'venues','location'=>'locations','playlist'=>'playlists','placement'=>'placements','box'=>'boxes'] as $key=>$bucket){$v=$in[$key]??0;if(!is_scalar($v)||!preg_match('/^\d+$/D',(string)$v))return HPADS_Core::error('Invalid report selection.',403);$f[$key]=(int)$v;if($f[$key]&&!isset($catalog[$bucket][$f[$key]]))return HPADS_Core::error('This report is outside your access.',403);}
        if(!empty($in['record'])){if(!is_string($in['record'])||!preg_match('/^(placement|playlist):(\d+)$/D',$in['record'],$m))return HPADS_Core::error('Invalid report selection.',403);$key=$m[1];$bucket=$key==='placement'?'placements':'playlists';if(!isset($catalog[$bucket][(int)$m[2]]))return HPADS_Core::error('This report is outside your access.',403);$f[$key]=(int)$m[2];}
        elseif(!empty($in['id'])){$key=($in['kind']??'')==='playlist'?'playlist':'placement';$bucket=$key==='placement'?'placements':'playlists';if(!is_scalar($in['id'])||!isset($catalog[$bucket][(int)$in['id']]))return HPADS_Core::error('This report is outside your access.',403);$f[$key]=(int)$in['id'];}
        if($f['location']&&$f['venue']&&(int)$catalog['locations'][$f['location']]['parent_id']!==$f['venue'])return HPADS_Core::error('The selected location does not belong to this venue.',403);
        if($f['playlist']&&!self::playlist_matches($f['playlist'],$f,$catalog))return HPADS_Core::error('The selected playlist does not match these venue/location filters.',403);
        if($f['placement']&&!self::placement_matches($f['placement'],$f,$catalog))return HPADS_Core::error('The selected placement does not match these parent filters.',403);
        if(isset($in['compare'])&&!is_scalar($in['compare']))return HPADS_Core::error('Invalid comparison selection.');
        $f['compare']=!empty($in['compare'])?1:0;$f['compare_mode']=($in['compare_mode']??'previous')==='custom'?'custom':'previous';$f['compare_from']='';$f['compare_to']='';
        if($f['compare']){
            $first=new DateTimeImmutable($from,wp_timezone());$last=new DateTimeImmutable($to,wp_timezone());$days=(int)$first->diff($last)->days+1;
            $cf=$first->modify('-'.$days.' days')->format('Y-m-d');$ct=$first->modify('-1 day')->format('Y-m-d');
            if($f['compare_mode']==='custom'){if(!is_string($in['compare_from']??null)||!is_string($in['compare_to']??null))return HPADS_Core::error('Choose valid comparison dates.');$cf=$in['compare_from'];$ct=$in['compare_to'];}
            if(!HPADS_Analytics::dates($cf,$ct)||$cf<$today->modify('-89 days')->format('Y-m-d')||$ct>$today->format('Y-m-d'))return HPADS_Core::error('Comparison dates must be within the last 90 days, ending today or earlier.');
            $f['compare_from']=$cf;$f['compare_to']=$ct;
        }
        $requested=$in['tab']??'';
        $f['tab']=is_string($requested)&&isset(self::TABS[$requested])?$requested:($f['placement']?'playback':'overview');
        $f['rank']=is_string($in['rank']??null)&&isset(HPADS_Engagement_Widgets::RANKS[$in['rank']])?$in['rank']:'plays';
        if (($in['owned']??'')==='1' && !self::snapshot() && HPADS_Workflow::advertiser_member()) { $f['owned']=1; }
        return $f;
    }
    static function ids($values) { return implode(',',array_map('intval',array_keys($values)))?:'0'; }
    static function location_ids($f,$catalog) {
        return array_filter($catalog['locations'],function($r)use($f){return (!$f['location']||(int)$r['id']===$f['location'])&&(!$f['venue']||(int)$r['parent_id']===$f['venue']);});
    }
    static function row_key($row) { return implode(':',array_map('intval',[$row['placement_id'],$row['playlist_id'],$row['version_id'],$row['location_id']])); }
    static function versions($ids) {
        global $wpdb;$out=[];
        foreach(array_chunk(array_values(array_unique(array_filter(array_map('intval',$ids)))),100) as $chunk){
            $rows=$wpdb->get_results('SELECT id,manifest FROM '.self::report_table('versions',HPADS_Core::table(true)).' WHERE id IN ('.implode(',',$chunk).')',ARRAY_A);
            if($rows===null||$wpdb->last_error)return HPADS_Core::error('Published reporting context is unavailable.',503);
            foreach($rows as $r){$m=json_decode($r['manifest'],true);if(!is_array($m))continue;$items=[];
                foreach($m['items']??[] as $item)if(!empty($item['placement_id'])){
                    $visible=array_intersect_key($item,array_flip(['placement_id','mime','play_rule','media_duration_seconds','landing']));
                    $visible['album']=!empty($item['gallery']);
                    foreach (HPADS_Placement_Photos::published_photos($item) as $photo) {
                        if (!empty($photo['variant_id'])) {
                            $visible['variants'][(int)$photo['variant_id']]=['title'=>$photo['variant_title']??'','url'=>$photo['url']??''];
                        }
                        if (!empty($photo['legacy_photo'])) { $visible['legacy_album']=true; }
                    }
                    $items[(int)$item['placement_id']]=$visible;
                }$out[(int)$r['id']]=['location_id'=>(int)($m['location_id']??0),'playlist_id'=>(int)($m['playlist_id']??0),'published_at'=>$m['published_at']??'','items'=>$items];}
        }
        return $out;
    }
    static function spec($item) {
        if(!is_array($item)||!isset($item['mime']))return null;
        if(strpos($item['mime'],'image/')===0)return ['kind'=>'image'];
        $rule=$item['play_rule']??[];if(strpos($item['mime'],'video/')!==0||($rule['schema']??0)!==1||!HPADS_Play_Rules::valid($rule['video_percent']??null))return null;
        $seconds=$item['media_duration_seconds']??0;$duration=is_numeric($seconds)&&is_finite((float)$seconds)&&$seconds>0&&$seconds<=86400?(int)round($seconds*1000):0;
        return ['kind'=>'video','percent'=>(int)$rule['video_percent'],'duration_ms'=>$duration];
    }
    static function local_hour_sql($column,$from,$to) {
        if(!in_array($column,['received_at','started_at'],true))throw new InvalidArgumentException('Invalid timestamp field');
        global $wpdb;$bounds=HPADS_Analytics::dates($from,$to);$utc=new DateTimeZone('UTC');$start=new DateTimeImmutable($bounds[0],$utc);$end=new DateTimeImmutable($bounds[1],$utc);$zone=wp_timezone();$offset=$zone->getOffset($start);$cases=[];
        // Explicit offsets avoid depending on the host's MySQL timezone tables, including DST and half-hour zones.
        $transitions=$zone->getTransitions($start->getTimestamp(),$end->getTimestamp());
        foreach(array_slice($transitions?:[],1) as $transition){$cases[]=$wpdb->prepare('WHEN '.$column.'<%s THEN '.(int)$offset,gmdate('Y-m-d H:i:s',$transition['ts']));$offset=(int)$transition['offset'];}
        $expression=$cases?'CASE '.implode(' ',$cases).' ELSE '.(int)$offset.' END':(string)(int)$offset;
        return 'HOUR(DATE_ADD('.$column.', INTERVAL ('.$expression.') SECOND))';
    }
    static function series_blank($f) {
        $daily=[];$date=new DateTimeImmutable($f['from'],wp_timezone());$end=new DateTimeImmutable($f['to'],wp_timezone());
        while($date<=$end){$daily[$date->format('Y-m-d')]=self::blank();$date=$date->modify('+1 day');}return $daily;
    }
    static function data($f,$catalog) {
        global $wpdb;$result=['totals'=>self::blank(),'rows'=>[],'rules'=>[],'partners'=>[],'boxes'=>[],'links'=>[],'screen_ready'=>self::snapshot() || get_option('hwads_analytics_schema')===HPADS_Analytics::SCHEMA,'web_ready'=>self::snapshot() || HPADS_Web_Metrics::ready(),'visit_ready'=>self::snapshot() || HPADS_Visit_Metrics::ready(),'last_received'=>'','daily'=>self::series_blank($f),'hourly'=>array_fill(0,24,self::blank())];
        $creative_field=$f['placement']&&!self::snapshot()?',variant_id':'';
        $result['variants']=[];
        $result['album_scans']=[];
        $result['has_album']=false;
        $placements=$f['placement']?array_intersect_key($catalog['placements'],[$f['placement']=>true]):$catalog['placements'];$locations=self::location_ids($f,$catalog);
        if(!$placements||!$locations)return $result;
        $where=$wpdb->prepare('placement_id IN ('.self::ids($placements).') AND report_day>=%s AND report_day<=%s',$f['from'],$f['to']);
        if($f['playlist'])$where.=$wpdb->prepare(' AND playlist_id=%d',$f['playlist']);
        $screen_where=$where.' AND location_id IN ('.self::ids($locations).')';
        if($f['box'])$screen_where.=$wpdb->prepare(' AND device_id=%d',$f['box']);
        $screen=$result['screen_ready']?$wpdb->get_results('SELECT report_day,placement_id,playlist_id,version_id,location_id'.$creative_field.',COUNT(*) observations,SUM(elapsed_ms) elapsed_ms,MAX(received_at) last_received FROM '.self::report_table('plays',HPADS_Analytics::table()).' WHERE '.$screen_where.' GROUP BY report_day,placement_id,playlist_id,version_id,location_id'.$creative_field,ARRAY_A):[];
        $read_failed=$screen===null||!empty($wpdb->last_error);
        $hour=self::local_hour_sql('received_at',$f['from'],$f['to']);
        $web=$result['web_ready']&&!$f['box']?$wpdb->get_results('SELECT report_day,'.$hour.' event_hour,placement_id,playlist_id,version_id,source,event_kind,partner'.$creative_field.',COUNT(*) n FROM '.self::report_table('web',HPADS_Web_Metrics::table()).' WHERE '.$where.' GROUP BY report_day,event_hour,placement_id,playlist_id,version_id,source,event_kind,partner'.$creative_field,ARRAY_A):[];
        $read_failed=$read_failed||$web===null||!empty($wpdb->last_error);
        $visit_where=$where.($f['box']?$wpdb->prepare(' AND device_id=%d',$f['box']):'');
        $visits=$result['visit_ready']?$wpdb->get_results('SELECT report_day,'.$hour.' event_hour,placement_id,playlist_id,version_id,channel,source,partner,link_id,device_id'.$creative_field.',COUNT(*) n FROM '.self::report_table('visits',HPADS_Visit_Metrics::table()).' WHERE '.$visit_where.' GROUP BY report_day,event_hour,placement_id,playlist_id,version_id,channel,source,partner,link_id,device_id'.$creative_field,ARRAY_A):[];
        if($read_failed||$visits===null||$wpdb->last_error)return HPADS_Core::error('Engagement storage could not be read. Ask HIVE staff to check the database upgrade.',503);
        $current_versions=[];
        if ($creative_field) {
            foreach ($catalog['memberships'][$f['placement']]??[] as $playlist=>$memberships) {
                if ((!$f['playlist'] || $f['playlist']===(int)$playlist) && array_intersect_key($locations,$memberships)) {
                    $current_versions[]=(int)($catalog['playlists'][$playlist]['data']['published_version']??0);
                }
            }
        }
        $event_versions=array_column(array_merge($screen,$web,$visits),'version_id');
        $versions=self::versions(array_merge($event_versions,$current_versions));if(is_wp_error($versions))return $versions;
        $ensure=function($id)use(&$result,$placements){if(!isset($result['rows'][$id]))$result['rows'][$id]=['id'=>$id,'title'=>$placements[$id]['title'],'record'=>$placements[$id]]+self::blank();};
        $add=function($id,$key,$n,$day=null,$hour=null)use(&$result,$ensure){$ensure($id);$result['rows'][$id][$key]+=(int)$n;$result['totals'][$key]+=(int)$n;if($day!==null&&isset($result['daily'][$day]))$result['daily'][$day][$key]+=(int)$n;if($hour!==null&&isset($result['hourly'][(int)$hour]))$result['hourly'][(int)$hour][$key]+=(int)$n;};
        $creative=function($row,$counter,$n)use(&$result,$versions) {
            $id=(int)($row['variant_id']??0);
            $item=$versions[(int)$row['version_id']]['items'][(int)$row['placement_id']]??[];
            $labels=$item['variants']??[];
            if (!empty($item['album'])) { $result['has_album']=true; }
            if (!$id || !array_key_exists($id,$labels)) { return; }
            if (!empty($item['album'])) {
                if ($counter==='qr') {
                    $key=!empty($item['legacy_album'])?$row['version_id'].':'.$id:$id;
                    $label=$labels[$id]['title']?:'Photo '.$id;
                    if (!empty($item['legacy_album'])) { $label.=' (version #'.$row['version_id'].')'; }
                    $result['album_scans'][$key]??=['title'=>$label,'url'=>$labels[$id]['url'],'qr'=>0];
                    $result['album_scans'][$key]['qr']+=(int)$n;
                }
                return;
            }
            if (!isset($result['variants'][$id])) {
                $result['variants'][$id]=['title'=>$labels[$id]['title']?:'Creative '.$id,'plays'=>0,'impressions'=>0,'clicks'=>0,'qr'=>0];
            }
            $result['variants'][$id][$counter]+=(int)$n;
        };
        // Include unscanned photos and creatives from published content in scope.
        foreach (array_unique($current_versions) as $version) {
            $publication=$versions[$version]??[];
            $item=$publication['items'][$f['placement']]??[];
            $published=strtotime($publication['published_at']??'');
            if (!$item || !isset($locations[$publication['location_id']]) || !$published || wp_date('Y-m-d',$published)>$f['to']) { continue; }
            foreach (array_keys($item['variants']??[]) as $variant) {
                $creative(['version_id'=>$version,'placement_id'=>$f['placement'],'variant_id'=>$variant],'qr',0);
            }
        }
        $specs=[];
        foreach($screen as $r){$id=(int)$r['placement_id'];$add($id,'elapsed_ms',$r['elapsed_ms'],$r['report_day']);$add($id,'observations',$r['observations'],$r['report_day']);if($r['last_received']>$result['last_received'])$result['last_received']=$r['last_received'];$v=$versions[(int)$r['version_id']]??[];$spec=self::spec($v['items'][$id]??null);if(!$spec)continue;
            if($spec['kind']==='image'){$creative($r,'plays',$r['observations']);$add($id,'plays',$r['observations'],$r['report_day']);$add($id,'assessed',$r['observations'],$r['report_day']);}
            else {$pair=(int)$r['version_id'].':'.$id;$specs[$pair]=['version'=>(int)$r['version_id'],'placement'=>$id]+$spec;$result['rules'][$spec['percent']]=true;}
        }
        // At most one query per 100 publication/placement pairs, never one per play or ad.
        foreach(array_chunk($specs,100,true) as $chunk){$qualified=[];$assessed=[];$pairs=[];
            foreach($chunk as $spec){$match='version_id='.$spec['version'].' AND placement_id='.$spec['placement'];$duration=$spec['duration_ms']?(string)$spec['duration_ms']:'duration_ms';$known='('.$duration.">0 OR outcome='completed')";$passed=$spec['duration_ms']?'elapsed_ms>='.((int)ceil($spec['duration_ms']*$spec['percent']/100)):'(duration_ms>0 AND elapsed_ms>=CEIL(duration_ms*'.$spec['percent']."/100)) OR (duration_ms=0 AND outcome='completed')";
                $qualified[]='WHEN '.$match.' THEN ('.$passed.')';$assessed[]='WHEN '.$match.' THEN '.$known;$pairs[]='('.$match.')';}
            $rows=$wpdb->get_results('SELECT report_day,placement_id,SUM(CASE '.implode(' ',$qualified).' ELSE 0 END) plays,SUM(CASE '.implode(' ',$assessed).' ELSE 0 END) assessed FROM '.self::report_table('plays',HPADS_Analytics::table()).' WHERE '.$screen_where.' AND ('.implode(' OR ',$pairs).') GROUP BY report_day,placement_id',ARRAY_A);
            if($rows===null||$wpdb->last_error)return HPADS_Core::error('Play qualification could not be calculated.',503);
            foreach($rows as $r){$add((int)$r['placement_id'],'plays',$r['plays'],$r['report_day']);$add((int)$r['placement_id'],'assessed',$r['assessed'],$r['report_day']);}
        }
        // Web location means the immutable publication's location, never the visitor's location.
        foreach(['web'=>$web,'visits'=>$visits] as $type=>$rows)foreach($rows as $r){$id=(int)$r['placement_id'];$v=$versions[(int)$r['version_id']]??null;
            if(!$v||!isset($locations[$v['location_id']])||$v['playlist_id']!==(int)$r['playlist_id']||!isset($v['items'][$id]))continue;
            if ($type==='web' && in_array($r['event_kind'],['impression','click'],true)) {
                $creative($r,$r['event_kind']==='impression'?'impressions':'clicks',$r['n']);
            }
            if ($type==='visits' && $r['channel']==='qr') { $creative($r,'qr',$r['n']); }
            $key=null;if($type==='web'&&in_array($r['source'],['client','third_party','unknown','local','remote'],true)&&in_array($r['event_kind'],['impression','click'],true))$key=$r['source'].($r['event_kind']==='click'?'_clicks':'');
            if($type==='visits'){$channel=$r['channel'];if(in_array($channel,['qr','qr_legacy','landing','landing_link','landing_content','link'],true)){$key=$channel;if(in_array($channel,['qr','qr_legacy'],true)){$add($id,'qr',$r['n'],$r['report_day'],$r['event_hour']);$source=in_array($r['source'],['box','client','third_party'],true)?$r['source']:'unknown';$add($id,'qr_'.$source,$r['n'],$r['report_day'],$r['event_hour']);if($channel==='qr')$key=null;}}}
            if($key!==null)$add($id,$key,$r['n'],$r['report_day'],$r['event_hour']);
            if($type==='visits'&&in_array($r['channel'],['landing_link','landing_content'],true)){
                $add($id,'landing_clicks',$r['n'],$r['report_day'],$r['event_hour']);
                $link_id=$r['link_id']??'';$historical=$link_id==='';
                $link_catalog=$historical?[]:HPADS_Landing_Links::catalog($v['items'][$id]);$entry=$link_catalog[$link_id]??null;
                // Older events did not identify individual links. Do not infer their labels or destinations.
                $identity=$historical?'legacy':($r['version_id'].':'.$link_id);
                if(!isset($result['links'][$id][$identity]))$result['links'][$id][$identity]=['label'=>$entry['label']??'Unknown / historical link','url'=>$entry['url']??'','type'=>$entry['type']??'unknown','version'=>$historical?0:(int)$r['version_id'],'count'=>0,'sources'=>[],'partners'=>[]];
                $detail=&$result['links'][$id][$identity];$detail['count']+=(int)$r['n'];$source=in_array($r['source'],['box','client','third_party'],true)?$r['source']:'unknown';
                $detail['sources'][$source]=($detail['sources'][$source]??0)+(int)$r['n'];
                if($source==='third_party'&&$r['partner']!=='')$detail['partners'][$r['partner']]=($detail['partners'][$r['partner']]??0)+(int)$r['n'];unset($detail);
            }

            if($type==='visits'&&in_array($r['channel'],['landing','landing_link'],true)){$visit_source=in_array($r['source'],['box','client','third_party'],true)?$r['source']:'unknown';$add($id,$r['channel'].'_'.$visit_source,$r['n'],$r['report_day'],$r['event_hour']);}
            if($type==='visits'&&$r['source']==='box'&&in_array($r['channel'],['qr','qr_legacy'],true)){
                $box=(int)($r['device_id']??0);if($box&&!isset($catalog['boxes'][$box]))$box=0;
                if(!isset($result['boxes'][$box]))$result['boxes'][$box]=['title'=>$box?$catalog['boxes'][$box]['title']:'Unassigned / unavailable Hivertise Box identity','qr'=>0];
                $result['boxes'][$box]['qr']+=(int)$r['n'];
            }
            if($r['source']==='third_party'&&$r['partner']!==''){$partner=$r['partner'];if(!isset($result['partners'][$partner]))$result['partners'][$partner]=['impressions'=>0,'clicks'=>0,'qr'=>0,'landing'=>0,'landing_link'=>0];$pk=$type==='web'?($r['event_kind']==='click'?'clicks':'impressions'):(in_array($r['channel'],['qr','qr_legacy'],true)?'qr':(in_array($r['channel'],['landing','landing_link'],true)?$r['channel']:null));if($pk)$result['partners'][$partner][$pk]+=(int)$r['n'];}
        }
        // Legacy QR links without a publication are only meaningful in an explicit placement report.
        if(!$f['box']&&$f['placement']&&!$f['venue']&&!$f['location']&&!$f['playlist']&&$result['visit_ready']){
            $legacy=$wpdb->get_results($wpdb->prepare('SELECT report_day,'.$hour.' event_hour,COUNT(*) n FROM '.self::report_table('visits',HPADS_Visit_Metrics::table())." WHERE placement_id=%d AND version_id=0 AND channel='qr_legacy' AND report_day>=%s AND report_day<=%s GROUP BY report_day,event_hour",$f['placement'],$f['from'],$f['to']),ARRAY_A);
            if($wpdb->last_error)return HPADS_Core::error('Legacy QR records could not be read.',503);foreach($legacy??[] as $r)foreach(['qr_legacy','qr','qr_unknown'] as $key)$add($f['placement'],$key,$r['n'],$r['report_day'],$r['event_hour']);
        }
        uasort($result['rows'],function($a,$b){return strcasecmp($a['title'],$b['title']);});ksort($result['partners']);return $result;
    }
    static function url($f,$extra=[]) { return HIVE_URLs::query(array_merge(['page'=>self::report_page()],$f,$extra),admin_url('admin.php')); }
    static function record_data($kind,$id,$from,$to) {
        $catalog=self::catalog();$f=self::filters(['record'=>$kind.':'.$id,'from'=>$from,'to'=>$to],$catalog);return is_wp_error($f)?$f:self::data($f,$catalog);
    }
    private static function album_report($data,$comparison) {
        $rows=$data['album_scans'];
        $rotation=array_sum(array_column($data['variants'],'qr'));
        $shared=$data['totals']['qr']-array_sum(array_column($rows,'qr'))-$rotation;
        if ($rotation>0) { $rows[]=['title'=>'Ad rotation codes','qr'=>$rotation]; }
        if ($shared>0) { $rows[]=['title'=>'Shared or older codes','qr'=>$shared]; }
        echo '<section class="hwads-album-engagement" aria-labelledby="hwads-album-engagement-title">';
        echo HPADS_Engagement_Widgets::kpi('Total QR arrivals','qr',$data,$comparison);
        echo '<h3 id="hwads-album-engagement-title">Scans by photo</h3>';
        if (!$rows) { echo '<p class="description">No photo scans recorded for these filters.</p>'; }
        else { self::creative_table('Photo or code','hwads-album-engagement-title',$rows,['qr'=>['QR arrivals',$data['visit_ready']]]); }
        if ($shared>0) { echo '<p class="description">Shared or older codes identify the placement only.</p>'; }
        if ($comparison) { echo '<p class="description">Photo counts show the current date range.</p>'; }
        echo '</section>';
    }
    private static function rotation_report($data,$f) {
        if (!$data['variants']) { return; }
        echo '<section class="hwads-rotation-engagement" aria-labelledby="hwads-rotation-engagement-title"><h3 id="hwads-rotation-engagement-title">Compare creatives</h3>';
        self::creative_table('Creative','hwads-rotation-engagement-title',$data['variants'],[
            'plays'=>['Hivertise Box plays',$data['screen_ready']],
            'impressions'=>['Website impressions',$data['web_ready']&&!$f['box']],
            'clicks'=>['Website clicks',$data['web_ready']&&!$f['box']],
            'qr'=>['QR arrivals',$data['visit_ready']],
        ]);
        echo '<p class="description">Counts show activity attributed to each creative'.($f['compare']?' in the current date range':'').'.</p></section>';
    }
    private static function creative_table($row_label,$label_id,$rows,$metrics) {
        echo '<table role="table" aria-labelledby="'.esc_attr($label_id).'" class="widefat striped hwads-creative-breakdown"><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">'.esc_html($row_label).'</th>';
        foreach ($metrics as [$label]) {
            echo '<th scope="col" role="columnheader">'.esc_html($label).'</th>';
        }
        echo '</tr></thead><tbody role="rowgroup">';
        foreach ($rows as $row) {
            echo '<tr role="row"><th scope="row" role="rowheader">';
            if (!empty($row['url'])) {
                echo '<img class="hwads-album-scan-photo" src="'.esc_url($row['url']).'" alt="" width="64" height="36" loading="lazy">';
            }
            echo esc_html($row['title']).'</th>';
            foreach ($metrics as $metric=>[$label,$ready]) {
                echo '<td role="cell">';
                if (count($metrics)>1) { echo '<span class="hive-report-mobile-label" aria-hidden="true">'.esc_html($label).'</span>'; }
                echo '<strong>'.esc_html(self::metric($row[$metric],$ready)).'</strong></td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    static function metric($n,$ready=true,$decimals=0) { return $ready?number_format_i18n($n,$decimals):'—'; }
    static function select($label,$name,$records,$selected,$all) { echo '<label class="hwads-filter-'.esc_attr($name).'">'.esc_html($label).'<select name="'.esc_attr($name).'"><option value="0">'.esc_html($all).'</option>';foreach($records as $r)echo '<option value="'.(int)$r['id'].'" '.selected($selected,$r['id'],false).'>'.esc_html($r['title']).'</option>';echo '</select></label>'; }
    static function page() {
        if(!self::snapshot()&&(!current_user_can('hpads_access')||!HPADS_Admin::can_section('engagement')))wp_die('Engagement unavailable.','HIVE',['response'=>403]);
        $catalog=self::catalog();
        if (($_GET['owned']??'')==='1' && !self::snapshot() && HPADS_Workflow::advertiser_member()) {
            $catalog['placements']=array_filter($catalog['placements'],['HPADS_Workflow','owns_advertiser_content']);
            $catalog['memberships']=array_intersect_key($catalog['memberships'],$catalog['placements']);
        }
        $f=self::filters(wp_unslash($_GET),$catalog);
        echo '<div class="wrap hwads-engagement"><header class="hive-report-header"><h1>'.(self::snapshot()?'Snapshot Engagement':'Engagement').'</h1></header><hr class="wp-header-end">';
        if ($snapshot=self::snapshot()) echo '<p>Imported observations for '.esc_html($snapshot['from'].' through '.$snapshot['to']).' · '.number_format_i18n($snapshot['count']).' rows. This report uses the imported snapshot.</p>';
        if ($snapshot && !is_wp_error($f)) {
            $outside = $f['from'] < $snapshot['from'] || $f['to'] > $snapshot['to'] ||
                ($f['compare'] && ($f['compare_from'] < $snapshot['from'] || $f['compare_to'] > $snapshot['to']));
            if ($outside) echo '<div class="notice notice-warning inline"><p>Part of the selected period is outside this snapshot. Dates outside the snapshot have no imported observations.</p></div>';
        }
        if(is_wp_error($f)){echo '<div class="notice notice-error"><p>'.esc_html($f->get_error_message()).'</p></div></div>';return;}
        $title=$f['placement']?$catalog['placements'][$f['placement']]['title']:'';
        if ($title) {
            echo '<nav class="hive-report-breadcrumb" aria-label="Placement"><a href="'.esc_url(self::url($f,['placement'=>0,'record'=>'','id'=>0])).'">All placements</a><span aria-hidden="true">›</span><strong>'.esc_html($title).'</strong></nav>';
        }
        if (!empty($f['owned'])) {
            echo '<p class="hive-report-breadcrumb"><strong>My placements</strong><a href="'.esc_url(self::url($f,['owned'=>0,'placement'=>0])).'">View all accessible placements</a></p>';
        }
        echo '<form method="get" class="hwads-engagement-filters hive-report-filters"><input type="hidden" name="page" value="'.esc_attr(self::report_page()).'"><input type="hidden" name="tab" value="'.esc_attr($f['tab']).'">';
        echo '<input type="hidden" name="rank" value="'.esc_attr($f['rank']).'">';
        if (!empty($f['owned'])) { echo '<input type="hidden" name="owned" value="1">'; }
        echo '<div class="hive-report-date-grid">';
        echo '<label class="hwads-filter-preset">Date range<select data-engagement-preset><option value="1">Today</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="month">This month</option><option value="custom" selected>Custom range</option></select></label>';
        $today=new DateTimeImmutable('today',wp_timezone());
        $min=$today->modify('-89 days')->format('Y-m-d');$max=$today->format('Y-m-d');
        foreach (['from'=>'From','to'=>'Through'] as $key=>$label) {
            echo '<label class="hwads-filter-'.$key.'">'.esc_html($label).'<input required type="date" name="'.$key.'" value="'.esc_attr($f[$key]).'" min="'.$min.'" max="'.$max.'"></label>';
        }
        echo '<div class="hwads-filter-apply">';submit_button('Apply filters','primary','submit',false);echo '</div></div>';
        echo '<div class="hive-report-filter-extras">';
        $scope=[];
        foreach (['venue'=>'venues','location'=>'locations','playlist'=>'playlists','placement'=>'placements','box'=>'boxes'] as $key=>$bucket) {
            if ($f[$key]) { $scope[]=$catalog[$bucket][$f[$key]]['title']; }
        }
        echo '<details class="hive-report-scope"><summary>Report scope <span>'.esc_html($scope?implode(' · ',$scope):'All accessible placements').'</span></summary><div class="hwads-engagement-filter-grid">';
        self::select('Venue','venue',$catalog['venues'],$f['venue'],'All accessible venues');
        $locations=array_filter($catalog['locations'],static fn($r)=>!$f['venue']||(int)$r['parent_id']===$f['venue']);
        self::select('Location','location',$locations,$f['location'],'All accessible locations');
        $playlists=array_filter($catalog['playlists'],static fn($r)=>self::playlist_matches((int)$r['id'],$f,$catalog));
        self::select('Playlist','playlist',$playlists,$f['playlist'],'All accessible playlists');
        self::placement_select($catalog,$f);
        self::select('Hivertise Box','box',$catalog['boxes'],$f['box'],'All accessible Boxes');
        echo '</div></details>';
        echo '<details class="hive-report-compare" '.($f['compare']?'open':'').'><summary>Date comparison</summary>';
        echo '<label class="hwads-engagement-compare-toggle"><input type="checkbox" name="compare" value="1" '.($f['compare']?'checked':'').'> Compare dates</label>';
        echo '<div class="hwads-engagement-comparison-grid" data-comparison-controls '.(!$f['compare']?'hidden':'').'><label class="hwads-filter-compare-mode">Compare with<select name="compare_mode"><option value="previous" '.selected($f['compare_mode'],'previous',false).'>Previous period</option><option value="custom" '.selected($f['compare_mode'],'custom',false).'>Custom dates</option></select></label>';
        foreach (['compare_from'=>'Comparison from','compare_to'=>'Comparison through'] as $key=>$label) {
            echo '<label data-comparison-date>'.esc_html($label).'<input type="date" name="'.$key.'" value="'.esc_attr($f[$key]).'" min="'.$min.'" max="'.$max.'"></label>';
        }
        echo '</div></details></div>';
        $choices=['venues'=>[],'locations'=>[],'playlists'=>[],'placements'=>[],'memberships'=>$catalog['memberships'],'playlist_locations'=>$catalog['playlist_locations']];
        foreach(['venues','locations','playlists','placements'] as $bucket)foreach($catalog[$bucket] as $id=>$r)$choices[$bucket][]=['id'=>$id,'title'=>$r['title'],'parent_id'=>(int)($r['parent_id']??0)];
        echo '<script type="application/json" id="hwads-engagement-filter-options">'.wp_json_encode($choices,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) .'</script></form>';
        $data=self::data($f,$catalog);if($f['box'])echo '<p class="description">The selected Hivertise Box filters playback and QR or landing activity attributed to that Box.</p>';if(is_wp_error($data)){echo '<div class="notice notice-error"><p>'.esc_html($data->get_error_message()).'</p></div></div>';return;}
        $comparison=null;if($f['compare']){$cf=$f;$cf['from']=$f['compare_from'];$cf['to']=$f['compare_to'];$comparison=self::data($cf,$catalog);if(is_wp_error($comparison)){echo '<div class="notice notice-error"><p>'.esc_html($comparison->get_error_message()).'</p></div></div>';return;}}
        $link_details=is_scalar($_GET['link_details']??null)?absint($_GET['link_details']):0;
        if ($comparison) { HPADS_Engagement_Widgets::periods($f); }
        self::table($data,$f,$comparison,$link_details);
        self::report_notes($data,$comparison);
        echo '</div>';
    }
    static function panel($title,$content,$note) { echo '<section class="postbox hwads-engagement-panel"><h2 class="hndle">'.esc_html($title).'</h2><div class="inside">'.$content.'<p class="description">'.esc_html($note).'</p></div></section>'; }
    static function stat($label,$value,$large=false) { return '<div class="hwads-engagement-stat"><div class="'.($large?'hwads-engagement-value':'hwads-engagement-number').'">'.esc_html($value).'</div><span>'.esc_html($label).'</span></div>'; }
    static function report_notes($data,$comparison=null) {
        $t=$data['totals'];
        echo '<details class="hwads-engagement-quality"><summary>Measurement coverage & limitations</summary><p>Totals include recorded activity only. A displayed zero means no matching records were found; it does not prove that no activity occurred. Collection completeness is not verified by this report.</p><ul><li>QR arrivals and embedded-ad clicks record requests to HIVE. They do not confirm that an external destination loaded, a purchase occurred, or a person physically scanned a code.</li><li>Landing loads record page requests, not confirmation that every element rendered. Embed impressions require visible media; blocked requests and interrupted connections can leave gaps.</li><li>Unknown means attribution was absent or unavailable. Partner attribution is shown only when supplied. Missing historical attribution cannot be reconstructed reliably.</li><li>Offline Hive device uploads can arrive later. Missing uploads and undetectable collection failures cannot be interpreted as zero playback.</li><li>Counts are events, not unique people. QR arrivals, landing loads and link clicks may describe steps in the same visit and must remain separate. Embed impressions require one second of visible media. Landing-page link clicks include links in published content and the advertiser’s external URL.</li></ul></details>';
        foreach(['screen_ready'=>'Playback','web_ready'=>'Embed','visit_ready'=>'QR and landing'] as $key=>$label)if(!$data[$key])echo '<div class="notice notice-warning inline"><p>'.esc_html($label).' storage is not ready. These metrics are unavailable, not zero.</p></div>';
        $failure=get_option('hwads_engagement_last_write_failure',[]);
        if(is_array($failure)&&is_numeric($failure['at']??null)&&(int)$failure['at']>=time()-DAY_IN_SECONDS&&in_array($failure['stream']??'', ['Embed','QR and landing'],true))echo '<div class="notice notice-warning inline"><p>'.esc_html($failure['stream']).' collection reported a storage failure within the last 24 hours. This is a site-wide warning; whether the selected report was affected is unknown. Some events may be missing. This warning cannot detect every collection failure.</p></div>';
        $unassessed=max(0,$t['observations']-$t['assessed']);if($unassessed)echo '<div class="notice notice-warning inline"><p>'.number_format_i18n($unassessed).' playback records cannot be classified as qualifying plays. The play count is partial because the historical publication lacks a video rule or usable duration. Their actual screen time is included. Republish playlists to freeze the new rules; historical counts are not rewritten.</p></div>';
        if($comparison){$missing=max(0,$comparison['totals']['observations']-$comparison['totals']['assessed']);if($missing)echo '<div class="notice notice-warning inline"><p>The comparison period includes '.number_format_i18n($missing).' playback records without enough qualification data. Its play count is partial; actual screen time is included. Do not interpret the play-count change as a complete comparison.</p></div>';}
        $rules=array_keys($data['rules']);sort($rules);echo '<p class="description">Global default for new publications: '.HPADS_Play_Rules::global_percent().'%. '.($rules?'Video thresholds in this report: '.esc_html(implode('%, ',$rules)).'%. ':'').'Images count once visible. '.($data['last_received']?'Last playback upload: '.esc_html(HPADS_Core::display_datetime($data['last_received'],true)).'.':'No playback observations received for these filters.').'</p>';
        if($comparison){$prior_rules=array_keys($comparison['rules']);sort($prior_rules);if($prior_rules)echo '<p class="description">Comparison video thresholds: '.esc_html(implode('%, ',$prior_rules)).'%.</p>';if($rules&&$prior_rules&&$rules!==$prior_rules)echo '<p class="description">Video counting rules differ between periods; changes in qualifying plays may reflect those policy differences as well as playback activity.</p>';}
    }
    static function table($data,$f,$comparison=null,$open_details=0) {
        $defs=[
            'playback'=>['Plays'=>'plays','Screen-minutes'=>'elapsed_ms'],
            'web'=>['Venue website impressions'=>'client','Venue website ad clicks'=>'client_clicks','Third-party impressions'=>'third_party','Third-party clicks'=>'third_party_clicks'],
            'visits'=>['QR arrivals'=>'qr','Landing-page loads'=>'landing','Landing-page link clicks'=>'landing_clicks'],
        ];
        echo '<nav class="hwads-engagement-tabs" aria-label="Engagement reports">';
        foreach (self::TABS as $key=>$label) {
            echo '<a id="hwads-engagement-tab-'.$key.'" class="nav-tab '.($f['tab']===$key?'nav-tab-active':'').'" href="'.esc_url(self::url($f,['tab'=>$key])).'" data-engagement-tab="'.$key.'">'.esc_html($label).'</a>';
        }
        echo '</nav>';
        $rows=$data['rows'];
        if ($comparison) {
            foreach ($comparison['rows'] as $id=>$prior) {
                if (!isset($rows[$id])) { $rows[$id]=array_merge($prior,self::blank()); }
            }
        }
        uasort($rows,static fn($a,$b)=>strcasecmp($a['title'],$b['title']));
        $thumbnails=[];
        foreach ($rows as $id=>$row) {
            $preview=self::snapshot()?'':HPADS_Post_Types::preview($row['record']);
            $thumbnails[$id]=preg_replace('~^<a[^>]*>(.*)</a>$~s','$1',$preview);
        }
        foreach (self::TABS as $key=>$label) {
            echo '<section class="hive-report-tab-panel" id="hwads-engagement-panel-'.$key.'" data-engagement-panel="'.$key.'" '.($f['tab']!==$key?'hidden':'').'>';
            if ($key==='overview') {
                HPADS_Engagement_Widgets::render($data,$f,$comparison);
            } elseif ($key==='web' && $f['box']) {
                echo '<p class="hive-report-empty">Website activity is unavailable while a Hivertise Box is selected. Clear the Box filter to see website activity.</p>';
            } elseif ($key==='visits' && $f['placement'] && !empty($data['has_album'])) {
                $link=self::link_accordion($f['placement'],$data,$comparison,$open_details===$f['placement']);
                echo '<div class="hwads-album-landing-totals">';
                echo HPADS_Engagement_Widgets::kpi('Landing-page loads','landing',$data,$comparison);
                echo HPADS_Engagement_Widgets::kpi('Landing-page link clicks','landing_clicks',$data,$comparison,0,$link);
                echo '</div>';
                self::album_report($data,$comparison);
            } else {
                self::placements($key,$defs[$key],$rows,$thumbnails,$data,$f,$comparison,$open_details);
            }
            if ($key==='web' && !$f['box']) {
                echo '<div class="hive-report-breakdowns">';
                echo HPADS_Engagement_Widgets::embed_table($data,$comparison);
                echo HPADS_Engagement_Widgets::ring('Embed impressions by source',$data,$comparison,'impressions');
                echo HPADS_Engagement_Widgets::ring('Embedded-ad clicks by source',$data,$comparison,'clicks');
                echo '</div>';
            }
            if ($key==='visits') {
                echo HPADS_Engagement_Widgets::ring('QR arrivals by source',$data,$comparison,'qr');
                self::sources($data);
            }
            echo '</section>';
        }
        if ($f['placement']) { self::rotation_report($data,$f); }
    }

    private static function placements($key,$columns,$rows,$thumbnails,$data,$f,$comparison,$open_details) {
        $count=count($rows);
        echo '<div class="hive-report-placements"><div class="hive-report-section-heading"><h2>'.($f['placement']?'Placement activity':'Engagement by placement').'</h2>';
        if (!$f['placement']) { echo '<span>'.number_format_i18n($count).($count===1?' placement':' placements').'</span>'; }
        echo '</div>';
        if (!$rows) {
            echo '<p class="hive-report-empty">No observations reported for these filters.</p></div>';
            return;
        }
        $stream=['playback'=>'screen_ready','web'=>'web_ready','visits'=>'visit_ready'][$key];
        $ready=$data[$stream];
        echo '<div class="hwads-engagement-tablewrap"><table role="table" class="widefat hive-report-placement-table">';
        echo '<caption class="screen-reader-text">'.esc_html(self::TABS[$key]).' metrics by placement</caption><thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Placement</th>';
        foreach ($columns as $label=>$metric) {
            echo '<th role="columnheader" scope="col" class="hwads-engagement-numeric">'.esc_html($label).'</th>';
        }
        echo '</tr></thead><tbody role="rowgroup">';
        foreach ($rows as $row) {
            $id=(int)$row['id'];
            $url=self::url($f,['placement'=>$id,'record'=>'','id'=>0,'tab'=>$key]);
            $id_label='hive-report-id-'.$key.'-'.$id;
            echo '<tr role="row"><th role="rowheader" scope="row"><a class="hive-report-placement-link" href="'.esc_url($url).'" aria-label="'.esc_attr($row['title']).'" aria-describedby="'.$id_label.'">';
            if ($thumbnails[$id]) { echo '<span class="hive-report-preview" aria-hidden="true">'.$thumbnails[$id].'</span>'; }
            echo '<span><strong>'.esc_html($row['title']).'</strong><small class="description" id="'.$id_label.'" aria-hidden="true">#'.$id.'</small></span></a></th>';
            foreach ($columns as $label=>$metric) {
                $decimals=$metric==='elapsed_ms'?1:0;
                $value=$decimals?$row[$metric]/60000:$row[$metric];
                $cell_class=$metric==='landing_clicks'?' hive-report-landing-clicks':'';
                echo '<td role="cell" class="hwads-engagement-numeric'.$cell_class.'"><span class="hive-report-mobile-label" aria-hidden="true">'.esc_html($label).'</span>';
                echo '<strong>'.esc_html(self::metric($value,$ready,$decimals)).'</strong>';
                if ($metric==='qr' && $ready && ($value || !empty($comparison['rows'][$id]['qr']))) {
                    self::qr_sources($row,$comparison['rows'][$id]??null,$comparison['visit_ready']??false);
                }
                if ($comparison) {
                    $before=$comparison['rows'][$id][$metric]??0;
                    if ($decimals) { $before/=60000; }
                    $delta=$ready&&$comparison[$stream]?HPADS_Engagement_Widgets::delta($value,$before,$decimals):'Unavailable';
                    echo '<small class="hwads-widget-comparison">'.esc_html($delta).' vs comparison</small>';
                }
                if ($metric==='landing_clicks') {
                    echo self::link_accordion($id,$data,$comparison,$open_details===$id);
                }
                echo '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div></div>';
    }

    private static function qr_sources($row,$prior,$prior_ready) {
        echo '<details class="hive-report-qr-sources"><summary>Sources</summary><dl>';
        foreach (['qr_box'=>'Hivertise Box','qr_client'=>'Venue website','qr_third_party'=>'Third-party website','qr_unknown'=>'Unknown'] as $metric=>$label) {
            echo '<div><dt>'.esc_html($label).'</dt><dd>'.esc_html(self::metric($row[$metric]));
            if ($prior_ready) {
                echo '<small class="hwads-widget-comparison">'.esc_html(HPADS_Engagement_Widgets::delta($row[$metric],$prior[$metric]??0)).' vs comparison</small>';
            }
            echo '</dd></div>';
        }
        echo '</dl></details>';
    }
    private static function link_accordion($id,$data,$comparison,$open) {
        $links=$data['links'][$id]??[];
        $prior=$comparison['links'][$id]??[];
        foreach ($prior as $key=>$link) {
            if (!isset($links[$key])) {
                $links[$key]=array_replace($link,['count'=>0,'sources'=>[],'partners'=>[]]);
            }
        }
        if (!$links) { return ''; }
        uasort($links,static function($a,$b) {
            return $b['count']<=>$a['count'] ?: strcasecmp($a['label'],$b['label']);
        });
        $labels=[];
        foreach ($links as $link) {
            $label=$link['label'].'|'.$link['url'];
            $labels[$label]=($labels[$label]??0)+1;
        }
        $ready=$data['visit_ready'];
        $html='<details id="hwads-links-'.(int)$id.'" class="hive-report-link-accordion"'.($open?' open':'').'><summary>View links</summary><ul class="hive-report-link-list" aria-label="Landing-page links">';
        foreach ($links as $key=>$link) {
            $count=self::metric($link['count'],$ready);
            $html.='<li><div class="hive-report-link-item"><div><strong>'.esc_html($link['label']).'</strong>';
            if ($link['url']!=='') {
                $html.='<small class="hwads-link-destination">'.esc_html($link['url']).'</small>';
            }
            if ($link['version'] && $labels[$link['label'].'|'.$link['url']]>1) {
                $html.='<small class="hwads-link-destination">Publication #'.(int)$link['version'].'</small>';
            }
            $html.='</div><span class="hive-report-link-count">'.esc_html($count).($ready?($link['count']===1?' click':' clicks'):'').'</span></div>';
            if ($comparison) {
                $delta=$ready&&$comparison['visit_ready']?HPADS_Engagement_Widgets::delta($link['count'],$prior[$key]['count']??0):'Unavailable';
                $html.='<small class="hwads-widget-comparison">'.esc_html($delta).' vs comparison</small>';
            }
            if ($link['sources']) {
                $html.='<details class="hwads-link-sources"><summary>Sources</summary><dl>';
                foreach (['client'=>'Venue website','third_party'=>'Third-party website','box'=>'Hivertise Box / TV','unknown'=>'Unknown'] as $source=>$label) {
                    if (empty($link['sources'][$source])) { continue; }
                    $html.='<div><dt>'.esc_html($label).'</dt><dd>'.number_format_i18n($link['sources'][$source]).'</dd></div>';
                }
                $html.='</dl>';
                if ($link['partners']) {
                    $html.='<p>Third-party partners (subset)</p><dl>';
                    foreach ($link['partners'] as $partner=>$n) {
                        $html.='<div><dt>'.esc_html($partner).'</dt><dd>'.number_format_i18n($n).'</dd></div>';
                    }
                    $html.='</dl>';
                }
                if ($link['version']) { $html.='<small class="hwads-link-destination">Publication #'.(int)$link['version'].'</small>'; }
                $html.='</details>';
            }
            $html.='</li>';
        }
        return $html.'</ul></details>';
    }
    static function sources($data) {
        $t=$data['totals'];echo '<details class="hwads-engagement-sources"><summary>Attribution details and legacy activity</summary><div class="hwads-engagement-tablewrap"><table class="widefat striped"><thead><tr><th>Source</th><th>Impressions</th><th>Embedded-ad clicks</th><th>QR arrivals</th><th>Landing loads</th></tr></thead><tbody>';
        foreach(['box'=>'Hivertise Box / TV','client'=>'Venue website','third_party'=>'Third-party websites','unknown'=>'Unknown / unclassified','local'=>'Legacy: HWADS-site referrer','remote'=>'Legacy: other-site referrer'] as $key=>$label){
            echo '<tr><td>'.esc_html($label).'</td>';
            foreach(['impressions','clicks','qr','landing'] as $kind){
                if(in_array($kind,['impressions','clicks'],true)){$value=$key==='box'?null:($t[$key.($kind==='clicks'?'_clicks':'')]??0);$ready=$data['web_ready'];}
                else {$value=in_array($key,['local','remote'],true)?null:($t[$kind.'_'.$key]??0);$ready=$data['visit_ready'];}
                echo '<td>'.($value===null?'—':esc_html(self::metric($value,$ready))).'</td>';
            }echo '</tr>';
        }
        echo '</tbody></table></div><p class="description">Legacy outbound clicks: '.esc_html(self::metric($t['link'],$data['visit_ready'])).'. Older QR arrivals without a publication appear only in a single-placement report without venue, location or playlist filters. Historical referrers and landing actions without signed attribution remain unclassified.</p>';
        if($data['boxes']){echo '<h3>Hivertise Box QR arrivals</h3><table class="widefat striped"><thead><tr><th>Hivertise Box</th><th>QR arrivals</th></tr></thead><tbody>';foreach($data['boxes'] as $box=>$m)echo '<tr><td>'.esc_html($m['title']).($box?' #'.(int)$box:'').'</td><td>'.number_format_i18n($m['qr']).'</td></tr>';echo '</tbody></table><p class="description">Hivertise Box identity follows the issued QR link, including copied links. Historical records are not assigned retrospectively. Unavailable Hivertise Box identities remain grouped without exposing their names.</p>';}
        if($data['partners']){echo '<h3>Third-party partners</h3><div class="hwads-engagement-tablewrap"><table class="widefat striped"><thead><tr><th>Partner identifier</th><th>Impressions</th><th>Embedded-ad clicks</th><th>QR arrivals</th><th>Landing loads</th></tr></thead><tbody>';foreach($data['partners'] as $partner=>$m){echo '<tr><td>'.esc_html(!self::snapshot()&&class_exists('HPADS_Partner_Accounts')?HPADS_Partner_Accounts::label($partner):$partner).'</td>';foreach(['impressions','clicks','qr','landing'] as $key)echo '<td>'.number_format_i18n($m[$key]??0).'</td>';echo '</tr>';}echo '</tbody></table></div>';}
        echo '</details>';
    }
}
