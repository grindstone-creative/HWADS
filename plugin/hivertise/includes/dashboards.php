<?php
if (!defined('ABSPATH')) { exit; }
/** Role-specific work summaries and device status, scoped to the current actor. */
final class HPADS_Dashboards {
    static function init() {
        add_action('all_admin_notices',[__CLASS__,'devices'],20);
        add_filter('manage_hpads_device_posts_columns',[__CLASS__,'device_columns'],40);
        add_action('manage_hpads_device_posts_custom_column',[__CLASS__,'device_column'],40,2);
    }
    static function cards($values,$label) {
        echo '<section class="hwads-dashboard-cards" aria-label="'.esc_attr($label).'">';foreach ($values as $name=>$value) { echo '<div class="hwads-dashboard-card"><span>'.esc_html($name).'</span><strong>'.esc_html(number_format_i18n($value)).'</strong></div>'; }echo '</section>';
    }
    static function profile() {
        foreach(['hpads_owner'=>'SuperAdmin','hpads_team_admin'=>'HIVE Admin','hpads_designer'=>'Designer','hpads_producer'=>'Producer','hpads_sales'=>'Sales','hpads_account_manager'=>'Account Manager','hpads_admin'=>'Account Manager','hpads_venue_admin'=>'Venue Admin','hpads_venue'=>'Venue Admin','hpads_venue_user'=>'Venue User','hpads_advertiser_admin'=>'Advertiser Admin','hpads_advertiser_user'=>'Advertiser User','hpads_advertiser'=>'Advertiser User'] as $cap=>$label)if(current_user_can($cap))return $label;
        return HPADS_Core::owner()?'SuperAdmin':'My work';
    }
    static function placement_status($ad) {
        $states=[];foreach($ad['data']['locations']??[] as $lid)$states[]=HPADS_Approvals::context($ad,$lid)['status'];
        foreach(['denied','rejected','pending'] as $state)if(in_array($state,$states,true))return $state;
        $live=HPADS_Placements::published_item($ad['id']);
        return $live&&(int)($live['placement_revision']??0)===(int)($ad['data']['content_revision']??1)?'approved':'draft';
    }
    static function work_totals() {
        $sets=['denied'=>[],'pending'=>[],'rejected'=>[],'draft'=>[],'approved'=>[],'mine'=>[]];
        foreach(HPADS_Core::all('creative') as $ad){if(!HPADS_Approvals::placement($ad))continue;$sets[self::placement_status($ad)][$ad['id']]=true;
            foreach($ad['data']['locations']??[] as $lid)if(HPADS_Admin::can_section('approvals')&&HPADS_Approvals::needs_me($ad,$lid))$sets['mine'][$ad['id']]=true;
        }
        $totals=[];foreach($sets as $status=>$ids)$totals[$status]=count($ids);return $totals;
    }
    static function work_url($status){if(HPADS_Admin::can_section('creative'))return HIVE_URLs::query('work_status',$status,HPADS_Ad_Library::url('placements'));return HPADS_Admin::can_section('approvals')?HIVE_URLs::query(['view'=>'all','status'=>$status],HPADS_Admin::url('approvals')):'';}
    static function panel($title,$count,$description,$label,$url,$primary=false){echo '<section class="hwads-work-panel"><h2>'.esc_html($title).'</h2><strong class="hwads-work-count">'.number_format_i18n($count).'</strong><p>'.esc_html($description).'</p>';if($url)echo '<a class="button'.($primary?' button-primary':'').'" href="'.esc_url($url).'">'.esc_html($label).'</a>';echo '</section>';}
    static function main() {
        $profile=self::profile();$t=self::work_totals();$oversight=in_array($profile,['SuperAdmin','HIVE Admin','Account Manager','Venue Admin'],true);$sales=$profile==='Sales';
        echo '<div class="hwads-role-dashboard" data-dashboard-role="'.esc_attr($profile).'" data-dashboard-layout="'.($profile==='SuperAdmin'?'approvals-first':'action-focused').'"><p>'.esc_html($profile).' · Your accessible records only. Published content stays live while changes are reviewed.</p>';
        if(HPADS_View_As::state())echo '<p>Role preview: assigned review actions remain read-only.</p>';
        if($profile==='Designer'){
            $templates=0;foreach(HPADS_Core::all('creative') as $r)if(HPADS_Placements::is_template($r))$templates++;
            self::panel('Design work',$templates,'Reusable templates you can access, including shared designs.',HPADS_Admin::can_section('creative')?'Open templates':'Shared with me',HPADS_Admin::can_section('creative')?HPADS_Ad_Library::url('templates'):HPADS_Admin::url('shared'),true);
            echo '<div class="hwads-work-grid">';self::panel('Changes requested',$t['rejected'],'Revise accessible placement artwork and landing content.','Open requested changes',self::work_url('rejected'));self::panel('Draft placements',$t['draft'],'Continue saved content; approval and publication remain separate.','Continue drafts',self::work_url('draft'));echo '</div>';
        }elseif($oversight){
            if($profile==='SuperAdmin')echo '<h2>Approval work</h2><p>Review your assigned decisions or follow progress across venues.</p>';
            if(HPADS_Admin::can_section('approvals'))self::panel('Needs your review',$t['mine'],'Saved placement revisions awaiting your decision.','Review my approvals',HIVE_URLs::query('view','mine',HPADS_Admin::url('approvals')),true);
            echo '<div class="hwads-work-grid">';self::panel('Awaiting venue review',max(0,$t['pending']-$t['mine']),'Other placements waiting for venue decisions.','View approval progress',HPADS_Admin::can_section('approvals')?HIVE_URLs::query(['view'=>'all','status'=>'pending'],HPADS_Admin::url('approvals')):self::work_url('pending'));
            self::panel('Changes requested',$t['rejected'],'Authors need to revise these placements.','View requested changes',self::work_url('rejected'));echo '</div>';
        }elseif($sales){$advertisers=HPADS_Core::all('advertiser');$missing=count(array_filter($advertisers,function($r){return !HPADS_Core::ids($r['data']['venues']??[]);}));self::panel('Advertisers without venues',$missing,'Complete venue connections for these advertiser accounts.','Open advertisers',HPADS_Admin::url('advertiser'),true);self::cards(['Advertisers'=>count($advertisers),'Venues'=>count(HPADS_Core::all('company'))],'Relationship overview');}
        else{echo '<div class="hwads-work-grid">';self::panel('Changes requested',$t['rejected'],'Read feedback and revise your accessible placements.','Fix requested changes',self::work_url('rejected'),true);self::panel('Draft work',$t['draft'],'Saved placements with unpublished changes; review or publication may still be needed.','Continue drafts',self::work_url('draft'));self::panel('Awaiting venue review',$t['pending'],'Submitted content waiting for a venue decision.','View submitted placements',self::work_url('pending'));echo '</div>';if(HPADS_Admin::can_section('approvals')&&$t['mine'])self::panel('Assigned reviews',$t['mine'],'You are a selected venue reviewer.','Review assigned placements',HIVE_URLs::query('view','mine',HPADS_Admin::url('approvals')),true);}
        if(HPADS_Admin::can_section('device')){$records=HPADS_Core::all('device');$health=self::device_totals($records,self::health_rows($records));$attention=$health['Offline / stale']+$health['Never connected'];echo '<details class="hwads-work-panel"'.($profile==='SuperAdmin'?'':' open').'><summary>Device attention · '.(int)$attention.' to check</summary>';self::cards($health,'Accessible device status');echo '<p><a class="button" href="'.esc_url(HPADS_Admin::url('device')).'">Open devices</a></p></details>';}
        if(HPADS_Admin::can_section('updates')){$updates=['Scheduled'=>0,'In progress'=>0,'Needs attention'=>0];foreach(HPADS_Core::all('device') as $device){$u=HPADS_Player_Updates::device($device['id']);$status=$u['status']??'';if($status==='scheduled')$updates['Scheduled']++;elseif(in_array($status,['queued','downloading','validating','installing','awaiting_health','cancel_requested'],true))$updates['In progress']++;elseif(in_array($status,['failed','rolled_back','expired'],true))$updates['Needs attention']++;}echo '<details class="hwads-work-panel"><summary>Player updates · '.(int)$updates['Scheduled'].' scheduled</summary>';self::cards($updates,'Player update summary');echo '<p><a class="button" href="'.esc_url(HPADS_Admin::url('updates')).'">Open updates</a></p></details>';}
        echo '<section class="hwads-work-panel"><h2>Quick actions</h2><p class="hwads-work-actions">';
        if(HPADS_Admin::can_add('creative')){foreach(['hpads_placement'=>'Create placement','hpads_template'=>'Create template'] as $type=>$label)echo '<a class="button" href="'.esc_url(HPADS_Native_Editor::url($type,0)).'">'.esc_html($label).'</a> ';}
        if(HPADS_Admin::can_section('creative'))echo '<a class="button" href="'.esc_url(HPADS_Ad_Library::url()).'">Open Ads library</a> ';
        foreach(['company'=>'Open venues','advertiser'=>'Open advertisers','shared'=>'Shared with me','users'=>'Team access'] as $section=>$label)if(HPADS_Admin::can_section($section))echo '<a class="button" href="'.esc_url(HPADS_Admin::url($section)).'">'.esc_html($label).'</a> ';
        if(HPADS_Admin::can_section('engagement'))echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=hwads-engagement')).'">Engagement</a> ';
        echo '</p></section></div>';
    }
    static function health_rows($records) {
        global $wpdb;$ids=array_column($records,'id');if (!$ids) { return []; }
        $rows=$wpdb->get_results($wpdb->prepare('SELECT device_id,last_seen,payload FROM '.$wpdb->prefix.'hpads_status WHERE device_id IN ('.implode(',',array_fill(0,count($ids),'%d')).')',...$ids),ARRAY_A);$out=[];foreach ($rows as $row) { $out[(int)$row['device_id']]=$row; }return $out;
    }
    static function device_totals($records,$health,$now=null) {
        $now=$now ?? time();$values=['Total devices'=>count($records),'Online'=>0,'Offline / stale'=>0,'Disabled'=>0,'Never connected'=>0];
        foreach ($records as $r) {
            if (empty($r['data']['enabled'])) { $values['Disabled']++;continue; }
            $row=$health[$r['id']] ?? null;
            if (!$row || empty($row['last_seen'])) { $values['Never connected']++;continue; }
            $values[$now-(int)$row['last_seen']>HPADS_Core::interval()*3+60?'Offline / stale':'Online']++;
        }return $values;
    }
    static function devices() {
        global $pagenow;if ($pagenow!=='edit.php' || ($_GET['post_type'] ?? '')!=='hpads_device' || !HPADS_Admin::can_section('device')) { return; }
        $records=array_values(array_filter(HPADS_Core::all('device'),['HPADS_Venue_Workspace','matches_context']));$v=HPADS_Venue_Workspace::context_venue();$l=HPADS_Venue_Workspace::context_location();
        echo '<div class="wrap hwads-devices-dashboard"><h1>Devices Dashboard</h1>';if ($v) { echo '<p><a href="'.esc_url($l?HPADS_Venue_Workspace::url($l['id']):HPADS_Venue_Workspace::venue_url($v['id'])).'">'.esc_html($v['title']).' · Venue Dashboard</a></p>'; }
        echo '<p>Latest check-ins from devices you can access. Totals cover the selected venue and location, across all list pages and searches.</p>';
        self::cards(self::device_totals($records,self::health_rows($records)),'Device status overview');
        HPADS_Venue_Workspace::selectors(true,'devices',$v,$l);
        echo '</div>';
    }
    static function device_columns($columns) {
        $columns['hpads_parent']='Venue / Location';
        $date=$columns['date'] ?? 'Date';
        unset($columns['date'],$columns['hwads_player_software']);
        $columns['hive_latest_playlist_id']='Latest playlist ID';
        $columns['hwads_device_uptime']='Device uptime';
        $columns['date']=$date;
        return $columns;
    }
    static function device_column($column,$pid) {
        if (!in_array($column,['hive_latest_playlist_id','hwads_device_uptime'],true)) { return; }
        $r=HPADS_Post_Types::record($pid);
        if (!$r || !HPADS_Core::can($r)) { return; }
        if ($column==='hive_latest_playlist_id') {
            if (HPADS_USB_Writer::is_writer($r)) { echo '—'; return; }
            if (!HPADS_Core::selected($r,true)) { echo 'Unpublished'; return; }
            $version=substr(HIVE_Device_Delivery::version($r),0,12);$published=HIVE_Device_Delivery::published_playlist_versions($r);$labels=[];foreach($published as $source)$labels[]='P'.$source['playlist_id'].' · V'.$source['published_version_id'];
            $id='<span title="Published playlist and version IDs">'.esc_html($labels?implode(' / ',$labels):'Unpublished').'</span><br><small title="Device playlist fingerprint"><code>'.esc_html($version).'</code></small>';
            if (HPADS_Core::can($r,true)) {
                echo '<a href="'.esc_url(HIVE_Device_Delivery::url($r['id'])).'">'.$id.'</a>';
            } else {
                echo $id;
            }
            $published_at=HIVE_Device_Delivery::published_at($r);
            if ($published_at) { echo '<br><small class="description" title="Newest selected playlist publication">'.esc_html(HPADS_Core::display_datetime($published_at,true)).'</small>'; }
            return;
        }
        $rows=self::health_rows([$r]);$p=json_decode($rows[$r['id']]['payload'] ?? '{}',true);$health=HPADS_Device_Health::telemetry($p['system_health'] ?? []);echo '<span title="Time since the last device restart, as of the latest check-in">'.esc_html(HPADS_Device_Health::uptime($health['uptime_seconds'] ?? null)).'</span>';
    }
}
