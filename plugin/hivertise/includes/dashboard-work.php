<?php
if (!defined('ABSPATH')) { exit; }

/** Read-only summaries of the actual schedules, publications and inventory. */
final class HPADS_Dashboard_Work {
    private static function panel($title,$note,$rows,$empty,$more='',$more_label='') {
        echo '<section class="hive-dash-panel"><div class="hive-dash-heading"><h2>'.esc_html($title).'</h2>';
        if ($more) { echo '<a href="'.esc_url($more).'">'.esc_html($more_label).'</a>'; }
        echo '</div><p class="hive-dash-caption">'.esc_html($note).'</p>';
        if (!$rows) { echo '<p class="hive-dash-empty">'.esc_html($empty).'</p></section>'; return; }
        echo '<ul class="hive-dash-list">';
        foreach (array_slice($rows,0,5) as [$name,$detail,$url]) {
            echo '<li>';
            echo $url?'<a class="hive-dash-row" href="'.esc_url($url).'">':'<div class="hive-dash-row">';
            echo '<span><strong>'.esc_html($name).'</strong>';
            foreach ((array)$detail as $line) { echo '<small>'.esc_html($line).'</small>'; }
            echo '</span>';
            echo $url?'<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>':'</div>';
            echo '</li>';
        }
        echo '</ul>';
        if (count($rows)>5) { echo '<p class="hive-dash-caption">Showing 5 of '.esc_html(number_format_i18n(count($rows))).'</p>'; }
        echo '</section>';
    }

    static function playlist_url($record) {
        if (HPADS_Core::can($record,true) || HPADS_Ad_Slots::playlist($record)) {
            return HPADS_Native_Editor::url('hpads_playlist',$record['id']);
        }
        return HIVE_URLs::query('s',$record['title'],admin_url('edit.php?post_type=hpads_playlist'));
    }

    private static function publication($playlist) {
        $id=(int)($playlist['data']['published_version']??0);
        if (!$id) { return null; }
        $manifest=HPADS_Core::version($id);
        return (int)($manifest['playlist_id']??0)===(int)$playlist['id'] &&
            (int)($manifest['location_id']??0)===(int)$playlist['parent_id']?$manifest:null;
    }

    static function ads($owned=false) {
        return array_filter(HPADS_Core::all('creative'),static function($ad)use($owned) {
            if (!HPADS_Approvals::placement($ad) || !empty($ad['data']['archived'])) { return false; }
            return !$owned || HPADS_Workflow::owns_advertiser_content($ad);
        });
    }

    static function schedule($ads,$playlists,$now,$future_starts,$owned=false) {
        $ads=array_column($ads,null,'id');
        $events=[];
        if ($owned && !$ads) { return []; }
        $until=(new DateTimeImmutable('@'.$now))->setTimezone(wp_timezone())->modify('+14 days')->getTimestamp();
        foreach ($playlists as $playlist) {
            if (HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($playlist['id']))==='trash') { continue; }
            $location=HPADS_Core::get($playlist['parent_id'],'location');
            if (!HPADS_Core::can($location)) { continue; }
            $read_playlist=HPADS_Core::can($playlist);
            foreach (self::publication($playlist)['items']??[] as $item) {
                $id=(int)($item['placement_id']??0);
                if (!$id || (isset($item['placement_active']) && !$item['placement_active'])) { continue; }
                $ad=$ads[$id]??null;
                if (!$ad && ($owned || !$read_playlist)) { continue; }
                // A venue can see the published title in its playlist even without access to the advertiser's draft.
                $record=$ad??HPADS_Core::get($id,'creative');
                if (!$record || !empty($record['data']['archived']) || !HPADS_Ad_Trash::available($record)) { continue; }
                $title=$item['title']??($ad['title']??'');
                if (!$title) { continue; }
                $start=strtotime($item['start_utc']??'')?:0;
                $end=strtotime($item['end_utc']??'')?:0;
                if ($end && ($end<=$now || $end<=$start)) { continue; }
                $vis=$read_playlist?(int)($item['source_playlist_id']??$playlist['id']):0;
                $where=$location['title'];
                $target=$playlist;
                if ($read_playlist) {
                    $source=$vis===(int)$playlist['id']?$playlist:HPADS_Core::get($vis,'playlist');
                    if (HPADS_Core::can($source)) { $target=$source; }
                    $where.=' · '.$target['title'];
                }
                foreach (['Starts'=>$future_starts?$start:0,'Ends'=>$end] as $status=>$stamp) {
                    if ($stamp<=$now || $stamp>$until || (!$future_starts && $start>$now)) { continue; }
                    $key=implode(':',[$location['id'],$vis,$id,$status,$stamp]);
                    $url=$read_playlist?self::playlist_url($target):(HPADS_Workflow::can_ad($ad,true)?HPADS_Admin::url('creative',$id):'');
                    $events[$key]=[$stamp,$title,$status.' '.HPADS_Core::display_datetime($stamp,true).' · '.$where,$url];
                }
            }
        }
        usort($events,static fn($a,$b)=>[$a[0],$a[1]]<=>[$b[0],$b[1]]);
        return array_map(static fn($event)=>array_slice($event,1),$events);
    }

    static function schedules($advertiser,$venue) {
        $playlists=$advertiser?array_filter(array_map(static fn($id)=>HPADS_Core::get($id,'playlist'),HPADS_Core::entity_ids('playlist'))):HPADS_Core::all('playlist');
        $rows=self::schedule(self::ads($advertiser),$playlists,time(),$venue,$advertiser);
        self::panel($venue?'Upcoming schedule':'Ending soon','Published playlist schedules in the next 14 days.', $rows,
            $venue?'No published starts or ends in this period.':'No active schedule entries end in this period.');
    }

    static function publications($playlists) {
        $rows=[];
        foreach ($playlists as $p) {
            $manifest=self::publication($p);
            $stamp=strtotime($manifest['published_at']??'')?:0;
            if (!$manifest) { continue; }
            $date=$stamp?HPADS_Core::display_datetime($stamp,true):'Date unavailable';
            $rows[]=[$stamp,$p['title'],'Version #'.(int)$manifest['version_id'].' · '.$date,self::playlist_url($p)];
        }
        usort($rows,static fn($a,$b)=>$b[0]<=>$a[0]);
        self::panel('Playlist publications','Latest published version of each playlist.',array_map(static fn($row)=>array_slice($row,1),$rows),
            'No published playlists in your workspace.',admin_url('edit.php?post_type=hpads_playlist'),'Open playlists');
    }

    static function usb($boxes) {
        $rows=[];
        foreach ($boxes as $box) {
            if (HPADS_USB_Writer::is_writer($box) || empty($box['data']['enabled']) || !HPADS_Core::can($box)) { continue; }
            $latest=HIVE_Device_Delivery::history($box['id'])[0]??[];
            $verified=HIVE_Device_Delivery::device_state('hive_usb_delivery_',$box)['installed']??[];
            if (!$latest && !$verified) { continue; }
            $export_id=$latest['id']??'';
            $write_id=$verified['export']??'';
            $write_time=strtotime($verified['at']??'')?:0;
            $details=[$export_id?'Latest export '.$export_id:'No retained export'];
            if ($write_id && $write_time) {
                $details[]='Last verified USB write '.HPADS_Core::display_datetime($write_time,true).($write_id===$export_id?'':' · '.$write_id);
            } else {
                $details[]='No verified USB write';
            }
            $url=HPADS_Core::can($box,true)?HIVE_Device_Delivery::url($box['id'])
                : HIVE_URLs::query(['post_type'=>'hpads_device','s'=>$box['title']],admin_url('edit.php'));
            $rows[]=[$write_time,$box['title'],$details,$url];
        }
        usort($rows,static fn($a,$b)=>$b[0]<=>$a[0]);
        self::panel('USB exports & writes','Latest exports and verified Writer activity for your Boxes.',array_map(static fn($row)=>array_slice($row,1),$rows),
            'No exports or verified USB writes for these Boxes.');
    }

    static function attention($playlists) {
        $rows=[];
        foreach ($playlists as $p) {
            $waiting=count(array_filter($p['data']['items']??[],static fn($item)=>!empty($item['pending_id'])));
            if (HPADS_Ad_Slots::playlist($p)) {
                foreach (HPADS_Credits::inventory($p['id'])??[] as $reservation) {
                    if (!empty($reservation['pending_ad_id']) && HPADS_Slot_Editor::can_manage($reservation)) { $waiting++; }
                }
            }
            $unpublished=empty($p['data']['published_version']) && (!empty($p['data']['items']) || !empty($p['data']['sources']));
            if (!$waiting && !$unpublished) { continue; }
            $detail=$waiting?sprintf(_n('%s pending ad replacement','%s pending ad replacements',$waiting),number_format_i18n($waiting)):'No publication yet';
            $rows[]=[$p['title'],$detail,self::playlist_url($p)];
        }
        self::panel('Playlists needing attention','First publications and queued ad replacements.', $rows,
            'No playlists matching these checks.',admin_url('edit.php?post_type=hpads_playlist'),'Open playlists');
    }

    static function recent_engagement() {
        $catalog=HPADS_Engagement::catalog();
        $catalog['placements']=array_filter($catalog['placements'],['HPADS_Workflow','owns_advertiser_content']);
        $filters=HPADS_Engagement::filters([],$catalog);
        $data=is_wp_error($filters)?$filters:HPADS_Engagement::data($filters,$catalog);
        $url=admin_url('admin.php?page=hwads-engagement&owned=1');
        echo '<section class="hive-dash-panel"><div class="hive-dash-heading"><h2>Recent ad engagement</h2><a href="'.esc_url($url).'">Open Engagement</a></div>';
        echo '<p class="hive-dash-caption">Your placements · Last 30 days</p>';
        if (is_wp_error($data)) {
            echo '<p class="hive-dash-empty">Engagement could not be loaded.</p>';
        } else {
            echo '<dl class="hive-dash-box-stats hive-dash-engagement-stats">';
            foreach (['qr'=>'QR arrivals','landing_clicks'=>'Landing-page link clicks'] as $metric=>$label) {
                echo '<div class="hive-dash-stat"><dt>'.esc_html($label).'</dt><dd>'.esc_html(HPADS_Engagement::metric($data['totals'][$metric],$data['visit_ready'])).'</dd></div>';
            }
            echo '</dl>';
        }
        echo '</section>';
    }

    static function paid($playlists,$availability) {
        $rows=[];$errors=false;$now=time();
        $today=wp_date('Y-m-d',$now);
        $period=HIVE_Credit_Pilot::period($today,30);
        $end=(new DateTimeImmutable('@'.$now))->setTimezone(wp_timezone())->modify('+30 days')->getTimestamp();
        foreach (array_filter($playlists,['HPADS_Ad_Slots','playlist']) as $p) {
            $inventory=HPADS_Credits::inventory($p['id']);
            if ($inventory===null) { $errors=true;continue; }
            if ($availability) {
                $price=HIVE_Credit_Pilot::pricing($p['parent_id']);
                if (!$price) { $errors=true; continue; }
                $free=count(HPADS_Credits::free_slots($inventory,$period,HPADS_Playlist_Limits::cap($p)));
                $free=self::duration_slots($inventory,$period,$free,(int)($price['capacity_seconds']??0));
                $rows[]=[$free,$p['title'],sprintf(_n('%s slot available','%s slots available',$free),number_format_i18n($free)),self::playlist_url($p)];
                continue;
            }
            foreach ($inventory as $booking) {
                if ($booking['status']!=='active' || (int)$booking['location_id']!==(int)$p['parent_id']) { continue; }
                $bounds=HPADS_Credits::bounds($booking);
                if (!$bounds || $bounds['end']<=$now || $bounds['end']>$end) { continue; }
                $advertiser=HPADS_Core::get($booking['advertiser_id'],'advertiser');
                if (!HPADS_Core::can($advertiser)) { continue; }
                $rows[]=[$bounds['end'],$advertiser['title'],$p['title'].' · '.HPADS_Core::display_datetime($bounds['end'],true).' · Slot '.(int)$booking['slot_no'],self::playlist_url($p)];
            }
        }
        usort($rows,static fn($a,$b)=>$availability?$b[0]<=>$a[0]:$a[0]<=>$b[0]);
        $rows=array_map(static fn($row)=>array_slice($row,1),$rows);
        $empty=$availability?'No paid playlists in your workspace.':'No active bookings end in the next 30 days.';
        $note=$availability?'10-second image ads · '.wp_date('M j',$period['start']).' through '.wp_date('M j',$period['end']-1):'Active bookings ending in the next 30 days.';
        self::panel($availability?'Available paid slots':'Booking expirations',$note.($errors?' Some inventory could not be read.':''),$rows,$errors?'Inventory unavailable.':$empty);
    }
    static function duration_slots($inventory,$period,$free,$limit) {
        if (!$limit) { return $free; }
        $allowed=0;
        while ($allowed<$free) {
            $test=intdiv($allowed+$free+1,2);
            if (HIVE_Credit_Pilot::duration_capacity($inventory,$period,10,$test,$limit)) {
                $allowed=$test;
            } else {
                $free=$test-1;
            }
        }
        return $allowed;
    }

}
