<?php
if (!defined('ABSPATH')) { exit; }
/** Role-specific work summaries and device status, scoped to the current actor. */
require_once __DIR__.'/dashboard-work.php';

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
        $submitted=HPADS_Approvals::submitted($ad)??$ad;
        $states=[];foreach($submitted['data']['locations']??[] as $lid)$states[]=HPADS_Approvals::context($submitted,$lid)['status'];
        foreach(['denied','rejected','pending'] as $state)if(in_array($state,$states,true))return $state;
        $live=HPADS_Placements::published_item($ad['id']);
        return $live&&(int)($live['placement_revision']??0)===(int)($ad['data']['content_revision']??1)?'approved':'draft';
    }
    private static function reviews($mine=false) {
        return array_filter(HPADS_Approvals::rows($mine),static function($row) {
            return $row['context']['status']==='pending';
        });
    }

    static function work_totals($mine=null,$pending=null) {
        $sets=['denied'=>[],'pending'=>[],'rejected'=>[],'draft'=>[],'approved'=>[],'mine'=>[],'templates'=>[]];
        foreach (HPADS_Core::all('creative') as $ad) {
            if (!empty($ad['data']['archived'])) { continue; }
            if (HPADS_Workflow::advertiser_member() && !HPADS_Placements::is_template($ad) &&
                !HPADS_Workflow::owns_advertiser_content($ad)) { continue; }
            if (HPADS_Placements::is_template($ad)) { $sets['templates'][$ad['id']]=true; continue; }
            if (HPADS_Approvals::placement($ad)) { $sets[self::placement_status($ad)][$ad['id']]=true; }
        }
        if (HPADS_Admin::can_section('approvals')) {
            foreach ($mine??self::reviews(true) as $row) { $sets['mine'][$row['ad']['id']]=true; }
            foreach ($pending??self::reviews() as $row) { $sets['pending'][$row['ad']['id']]=true; }
        }
        return array_map('count',$sets);
    }

    static function work_url($status) {
        if (HPADS_Admin::can_section('creative')) {
            return HIVE_URLs::query(['work_status'=>$status]+(HPADS_Workflow::advertiser_member()?['my_ads'=>1]:[]),HPADS_Ad_Library::url('placements'));
        }
        return HPADS_Admin::can_section('approvals')
            ? HIVE_URLs::query(['view'=>'all','status'=>$status],HPADS_Admin::url('approvals')) : '';
    }

    private static function work_rows($rows) {
        echo '<ul class="hive-dash-list hive-dash-work">';
        foreach ($rows as [$label,$count,$description,$url]) {
            echo '<li>';
            if ($url) { echo '<a class="hive-dash-row" href="'.esc_url($url).'">'; }
            else { echo '<div class="hive-dash-row">'; }
            echo '<span class="hive-dash-count'.($count?' has-work':'').'">'.esc_html(number_format_i18n($count)).'</span>';
            echo '<span><strong>'.esc_html($label).'</strong><small>'.esc_html($description).'</small></span>';
            if ($url) { echo '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>'; }
            else { echo '</div>'; }
            echo '</li>';
        }
        echo '</ul>';
    }

    private static function approval_queue($rows) {
        $queue=[];
        foreach ($rows as $row) {
            $id=$row['ad']['id'];
            $queue[$id]['ad']=$row['ad'];
            $queue[$id]['locations'][$row['location']['id']]=$row['location'];
        }
        $url=HIVE_URLs::query('view','mine',HPADS_Admin::url('approvals'));
        echo '<div class="hive-dash-heading"><h2>Needs your review</h2><a href="'.esc_url($url).'">My approvals</a></div>';
        if (!$queue) {
            echo '<p class="hive-dash-empty">No ads need your review right now.</p>';
            return;
        }
        $count=count($queue);
        echo '<p class="hive-dash-caption">'.esc_html(sprintf(_n('%s ad awaiting your decision','%s ads awaiting your decision',$count),number_format_i18n($count))).'</p>';
        echo '<ul class="hive-dash-list hive-dash-approvals">';
        foreach (array_slice($queue,0,3) as $entry) {
            $ad=$entry['ad'];
            $locations=$entry['locations'];
            $location=reset($locations);
            $venue=HPADS_Core::get($location['parent_id'],'company');
            $caption=count($locations)>1 ? sprintf('%s locations',number_format_i18n(count($locations)))
                : implode(' / ',array_filter([$venue['title']??'', $location['title']]));
            $thumbnail=wp_get_attachment_image((int)($ad['data']['attachment_id']??0),'thumbnail',false,['alt'=>'','loading'=>'lazy']);
            echo '<li><a class="hive-dash-row" href="'.esc_url(HPADS_Approvals::url($ad)).'">';
            echo '<span class="hive-dash-thumbnail" aria-hidden="true">'.($thumbnail?:'<span class="dashicons dashicons-format-image"></span>').'</span>';
            echo '<span><strong>'.esc_html($ad['title']).'</strong><small>'.esc_html($caption).'</small></span>';
            echo '<span class="hive-dash-review" aria-hidden="true">Review <span class="dashicons dashicons-arrow-right-alt2"></span></span>';
            echo '<span class="screen-reader-text">Review ad</span></a></li>';
        }
        echo '</ul>';
    }

    private static function device_status($record,$row,$cutoff) {
        if (empty($record['data']['enabled'])) { return 'Disabled'; }
        if (empty($row['last_seen'])) { return 'Never connected'; }
        return (int)$row['last_seen']<$cutoff?'Offline / stale':'Online';
    }

    private static function playback($records) {
        $boxes=array_values(array_filter($records,static function($record) {
            return !HPADS_USB_Writer::is_writer($record);
        }));
        $health=self::health_rows($boxes);
        $now=time();
        $totals=self::device_totals($boxes,$health,$now);
        $devices_url=admin_url('edit.php?post_type=hpads_device');
        echo '<section class="hive-dash-panel hive-dash-playback"><div class="hive-dash-heading">';
        echo '<h2>Hivertise Boxes</h2><a href="'.esc_url($devices_url).'">Open devices</a></div>';
        if (!$boxes) {
            echo '<p class="hive-dash-empty">No Hivertise Boxes in your workspace.</p></section>';
            return;
        }
        echo '<dl class="hive-dash-box-stats">';
        foreach (['Online'=>'Checking in','Offline / stale'=>'Check-in overdue','Never connected'=>'No check-in yet'] as $status=>$label) {
            $tone=$status==='Online'?'good':($totals[$status]?'warn':'quiet');
            echo '<div class="hive-dash-stat" data-tone="'.esc_attr($tone).'"><dt>'.esc_html($label).'</dt><dd>'.esc_html(number_format_i18n($totals[$status])).'</dd></div>';
        }
        echo '</dl>';
        $attention=[];
        $cutoff=$now-HPADS_Core::interval()*3-60;
        foreach ($boxes as $box) {
            $last_seen=(int)($health[$box['id']]['last_seen']??0);
            $status=self::device_status($box,$health[$box['id']]??null,$cutoff);
            if (in_array($status,['Offline / stale','Never connected'],true)) {
                $attention[]=['box'=>$box,'last_seen'=>$last_seen];
            }
        }
        usort($attention,static fn($a,$b)=>[$a['last_seen']===0,$a['last_seen']]<=>[$b['last_seen']===0,$b['last_seen']]);
        if ($attention) {
            echo '<ul class="hive-dash-list hive-dash-device-list" aria-label="Boxes to check">';
            foreach (array_slice($attention,0,3) as ['box'=>$box,'last_seen'=>$last_seen]) {
                $location=HPADS_Core::get($box['parent_id'],'location');
                $caption=$last_seen?sprintf('Last check-in %s ago',human_time_diff($last_seen,$now)):'No check-in recorded';
                if (HPADS_Core::can($location)) {
                    $venue=HPADS_Core::get($location['parent_id'],'company');
                    $place=HPADS_Core::can($venue)?$venue['title'].' / '.$location['title']:$location['title'];
                    $caption=$place.' · '.$caption;
                }
                $url=HPADS_Core::can($box,true)?HPADS_Admin::url('device',$box['id'])
                    : HIVE_URLs::query('s',$box['title'],$devices_url);
                echo '<li><a class="hive-dash-row" href="'.esc_url($url).'"><span><strong>'.esc_html($box['title']).'</strong><small>'.esc_html($caption).'</small></span><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></li>';
            }
            echo '</ul>';
        } elseif ($totals['Online']) {
            echo '<p class="hive-dash-empty">All enabled Boxes have checked in recently.</p>';
        }
        if ($totals['Disabled']) {
            echo '<p class="hive-dash-caption">'.esc_html(sprintf(_n('%s Box disabled','%s Boxes disabled',$totals['Disabled']),number_format_i18n($totals['Disabled']))).'</p>';
        }
        echo '</section>';
    }

    private static function updates($records) {
        $queues=['scheduled'=>0,'progress'=>0,'attention'=>0];
        $failures=[];
        foreach ($records as $device) {
            $update=HPADS_Player_Updates::device($device['id']);
            $status=$update['status']??'';
            if ($status==='scheduled') { $queues['scheduled']++; }
            elseif (in_array($status,['queued','downloading','validating','installing','awaiting_health','cancel_requested'],true)) { $queues['progress']++; }
            elseif (in_array($status,['failed','rolled_back','expired'],true)) {
                $queues['attention']++;
                $failures[]=[$device['title'],HPADS_Player_Updates::status_label($status)];
            }
        }
        echo '<section class="hive-dash-panel hive-dash-updates"><div class="hive-dash-heading"><h2>Box software updates</h2>';
        echo '<a href="'.esc_url(HPADS_Admin::url('updates')).'">Open updates</a></div><p class="hive-dash-caption">';
        if (array_sum($queues)) {
            $attention=sprintf(_n('%s needs attention','%s need attention',$queues['attention']),number_format_i18n($queues['attention']));
            $summary=sprintf('%s scheduled · %s in progress · %s',number_format_i18n($queues['scheduled']),
                number_format_i18n($queues['progress']),$attention);
        } else {
            $summary='No pending software updates.';
        }
        echo esc_html($summary).'</p>';
        if ($failures) {
            echo '<ul class="hive-dash-list">';
            foreach (array_slice($failures,0,3) as [$device,$status]) {
                echo '<li><div class="hive-dash-row"><span><strong>'.esc_html($device).'</strong><small>'.esc_html($status).'</small></span></div></li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }

    private static function destinations($profile,$can_create,$primary=false) {
        $links=$primary?[
            'creative'=>['Ads','dashicons-format-image',HPADS_Ad_Library::url()],
            'playlist'=>['Playlists','dashicons-playlist-video',admin_url('edit.php?post_type=hpads_playlist')],
            'engagement'=>['Engagement','dashicons-chart-bar',admin_url('admin.php?page=hwads-engagement')],
        ]:[
            'company'=>['Companies','dashicons-location-alt',admin_url('edit.php?post_type=hpads_venue')],
            'advertiser'=>['Advertisers','dashicons-businessperson',admin_url('edit.php?post_type=hpads_advertiser')],
            'shared'=>['Shared with me','dashicons-share',HPADS_Admin::url('shared')],
            'users'=>['Team access','dashicons-groups',HPADS_Admin::url('users')],
        ];
        if ($primary && $profile==='Designer') {
            $links=['templates'=>['Ad templates','dashicons-layout',HPADS_Ad_Library::url('templates')]]+$links;
        }
        $links=array_filter($links,static fn($section)=>HPADS_Admin::can_section($section),ARRAY_FILTER_USE_KEY);
        if (!$primary && $can_create && $profile!=='Designer' && current_user_can('create_hpads_template')) {
            $links['new-template']=['Create template','dashicons-plus-alt2',HPADS_Native_Editor::url('hpads_template',0)];
        }
        if (!$links) { return; }
        echo $primary?'<nav class="hive-dash-shortcuts hive-dash-primary" aria-label="Main Hivertise tools"><ul>'
            :'<nav class="hive-dash-shortcuts" aria-labelledby="hive-dash-shortcuts-title"><h2 id="hive-dash-shortcuts-title">Quick links</h2><ul>';
        foreach ($links as [$label,$icon,$url]) {
            echo '<li><a href="'.esc_url($url).'"><span class="dashicons '.esc_attr($icon).'" aria-hidden="true"></span>'.esc_html($label).'</a></li>';
        }
        echo '</ul></nav>';
    }

    private static function ad_work($profile,$work,$pending,$oversight) {
        $rows=[];
        if (in_array($profile,['Designer','Producer'],true)) {
            $rows[]=['Ad templates',$work['templates'],'Open reusable designs',HPADS_Admin::can_section('creative')?HPADS_Ad_Library::url('templates'):HPADS_Admin::url('shared')];
        }
        $rows[]=['Changes requested',$work['rejected'],'Review feedback on submitted ads',self::work_url('rejected')];
        if ($oversight && HPADS_Admin::can_section('approvals')) {
            $count=count(array_unique(array_column(array_column($pending,'ad'),'id')));
            $rows[]=['In review',$count,'Follow venue approval progress',HIVE_URLs::query(['view'=>'all','status'=>'pending'],HPADS_Admin::url('approvals'))];
        } elseif ($profile!=='Designer') {
            $rows[]=['In review',$work['pending'],'Open ads awaiting a decision',self::work_url('pending')];
        }
        if (HPADS_Admin::can_section('creative')) {
            $rows[]=['Drafts',$work['draft'],'Continue working on saved ads',self::work_url('draft')];
            if (HPADS_Workflow::advertiser_member()) {
                $rows[]=['Published revisions',$work['approved'],'View ads whose saved revision is published',self::work_url('approved')];
                $rows[]=['Denied',$work['denied'],'View ads declined in review',self::work_url('denied')];
            }
        }
        echo '<section class="hive-dash-panel"><div class="hive-dash-heading"><h2>'.(HPADS_Workflow::advertiser_member()?'My ads by status':'Ad work').'</h2></div>';
        $rows=array_filter($rows,static fn($row)=>$row[1]||$row[3]);
        if ($rows) { self::work_rows($rows); }
        else { echo '<p class="hive-dash-empty">No ads in your workspace yet.</p>'; }
        echo '</section>';
    }

    private static function sales() {
        $advertisers=HPADS_Core::all('advertiser');
        $missing=array_filter($advertisers,static fn($record)=>!HPADS_Core::ids($record['data']['venues']??[]));
        echo '<section class="hive-dash-panel"><div class="hive-dash-heading"><h2>Advertiser accounts</h2></div>';
        self::work_rows([['Advertisers without venues',count($missing),'Connect advertiser accounts to venues',HPADS_Admin::can_section('advertiser')?admin_url('edit.php?post_type=hpads_advertiser'):'']]);
        if ($missing) {
            echo '<ul class="hive-dash-list">';
            foreach (array_slice($missing,0,3) as $record) {
                if (!HPADS_Core::can($record,true)) { continue; }
                echo '<li><a class="hive-dash-row" href="'.esc_url(HPADS_Admin::url('advertiser',$record['id'])).'"><strong>'.esc_html($record['title']).'</strong></a></li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }

    static function main() {
        $profile=self::profile();
        $advertiser=HPADS_Workflow::advertiser_member();
        $venue=HPADS_Workflow::venue_member();
        $oversight=in_array($profile,['SuperAdmin','HIVE Admin','Account Manager','Venue Admin'],true);
        $can_review=HPADS_Admin::can_section('approvals');
        $mine=$can_review?self::reviews(true):[];
        $pending=$can_review?self::reviews():[];
        $can_create=!HPADS_View_As::state() && HPADS_Admin::can_add('creative');
        $create_type=$profile==='Designer'?'hpads_template':'hpads_placement';
        $widgets=[];
        if ($can_review && ($oversight || $mine)) {
            $widgets['approvals']=['Needs your review',static function()use($mine) {
                echo '<section class="hive-dash-panel hive-dash-queue">';
                self::approval_queue($mine);
                echo '</section>';
            },0];
        }
        if ($profile==='Sales') {
            $widgets['sales']=['Advertiser accounts',[self::class,'sales'],0];
        } else {
            $widgets['ad_work']=[$advertiser?'My ads by status':'Ad work',
                static fn()=>self::ad_work($profile,self::work_totals($mine,$pending),$pending,$oversight),0];
        }
        if (HPADS_Admin::can_section('creative') && ($oversight || $venue || $advertiser)) {
            $widgets['schedule']=[$venue?'Upcoming schedule':'Ending soon',static fn()=>HPADS_Dashboard_Work::schedules($advertiser,$venue),0];
        }
        if ($advertiser && HPADS_Admin::can_section('engagement')) {
            $widgets['ad_engagement']=['Recent ad engagement',[HPADS_Dashboard_Work::class,'recent_engagement'],1];
        }
        if (HPADS_Admin::can_section('device')) {
            $boxes=HPADS_Core::all('device');
            $widgets['boxes']=['Hivertise Boxes',static fn()=>self::playback($boxes),1];
            if ($oversight || $venue) { $widgets['usb']=['USB exports & writes',static fn()=>HPADS_Dashboard_Work::usb($boxes),1]; }
        }
        if (HPADS_Admin::can_section('updates')) {
            $widgets['updates']=['Box software updates',static fn()=>self::updates($boxes??HPADS_Core::all('device')),1];
        }
        if (HPADS_Admin::can_section('playlist')) {
            if ($oversight || $venue) {
                $widgets['playlists']=['Playlist publications',static fn()=>HPADS_Dashboard_Work::publications(HPADS_Core::all('playlist')),1];
            }
            if (in_array($profile,['Designer','Producer'],true)) {
                $widgets['attention']=['Playlists needing attention',static fn()=>HPADS_Dashboard_Work::attention(HPADS_Core::all('playlist')),0];
            }
            if (HPADS_Ad_Slots::enabled() && in_array($profile,['Sales','SuperAdmin','HIVE Admin','Account Manager'],true)) {
                $widgets['bookings']=['Booking expirations',static fn()=>HPADS_Dashboard_Work::paid(HPADS_Core::all('playlist'),false),0];
                $widgets['availability']=['Available paid slots',static fn()=>HPADS_Dashboard_Work::paid(HPADS_Core::all('playlist'),true),1];
            }
        }
        $settings=HPADS_Dashboard_Layout::settings('dashboard');
        $visible=HPADS_Dashboard_Layout::visible($widgets,$settings);
        $main=array_filter($visible,static fn($widget)=>$widget[2]===0);
        $side=array_filter($visible,static fn($widget)=>$widget[2]===1);
        echo '<div class="hwads-role-dashboard" data-dashboard-role="'.esc_attr($profile).'" data-dashboard-layout="'.($profile==='SuperAdmin'?'approvals-first':'action-focused').'">';
        echo '<header class="hive-dash-header"><div><h1>Hivertise Dashboard</h1><p>'.esc_html($profile).'</p></div>';
        if ($can_create && current_user_can('create_'.$create_type)) {
            echo '<a class="button button-primary hive-dash-create" href="'.esc_url(HPADS_Native_Editor::url($create_type,0)).'"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>'.($profile==='Designer'?'Create template':'Create ad').'</a>';
        }
        echo '</header>';
        self::destinations($profile,$can_create,true);
        HPADS_Dashboard_Layout::controls('dashboard',$widgets,$settings,admin_url('admin.php?page=hpads-dashboard'));
        echo '<div class="hive-dash-columns'.($main&&$side?' has-sidebar':'').'">';
        foreach ([$main,$side] as $column) {
            if (!$column) { continue; }
            echo '<div class="hive-dash-stack">';
            foreach ($column as $id=>[$name,$render]) {
                echo '<div data-hive-widget="'.esc_attr($id).'">';
                $render();
                echo '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
        if (!$visible) { echo '<p class="hive-dash-empty">Use Customize widgets to choose what appears here.</p>'; }
        self::destinations($profile,$can_create);
        echo '</div>';
    }
    static function health_rows($records) {
        global $wpdb;$ids=array_column($records,'id');if (!$ids) { return []; }
        $rows=$wpdb->get_results($wpdb->prepare('SELECT device_id,last_seen,payload FROM '.$wpdb->prefix.'hpads_status WHERE device_id IN ('.implode(',',array_fill(0,count($ids),'%d')).')',...$ids),ARRAY_A);$out=[];foreach ($rows as $row) { $out[(int)$row['device_id']]=$row; }return $out;
    }
    static function device_totals($records,$health,$now=null) {
        $cutoff=($now??time())-HPADS_Core::interval()*3-60;
        $values=['Total devices'=>count($records),'Online'=>0,'Offline / stale'=>0,'Disabled'=>0,'Never connected'=>0];
        foreach ($records as $r) {
            $values[self::device_status($r,$health[$r['id']]??null,$cutoff)]++;
        }
        return $values;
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
            $version=substr(HIVE_Device_Delivery::version($r),0,12);
            $id='<span title="Playlist ID used by the USB Writer"><code>'.esc_html($version?:'Unpublished').'</code></span>';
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
