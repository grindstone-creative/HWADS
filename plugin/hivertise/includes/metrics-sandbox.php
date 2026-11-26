<?php
if (!defined('ABSPATH')) { exit; }

/** One-way reporting fixtures. The public event ledgers never use these tables. */
final class HPADS_Metrics_Sandbox {
    const PAGE = 'hpads-metrics-sandbox';
    const REPORT = 'hpads-snapshot-report';
    const OPTION = 'hpads_metrics_snapshot';
    const LIMIT = 20000;
    const MAX_BYTES = 12000000;
    const COLUMNS = [
        'plays'=>['placement_id','playlist_id','version_id','location_id','device_id','report_day','received_at','elapsed_ms','duration_ms','outcome'],
        'web'=>['placement_id','playlist_id','version_id','report_day','received_at','source','event_kind','partner'],
        'visits'=>['placement_id','playlist_id','version_id','device_id','report_day','received_at','source','channel','link_id','partner'],
        'versions'=>['id','manifest'],
    ];
    static $report = null;

    static function allowed() {
        return current_user_can('manage_options') && !HPADS_View_As::state();
    }

    static function sandbox() {
        return defined('HIVERTISE_METRICS_SANDBOX') && HIVERTISE_METRICS_SANDBOX === true &&
            in_array(wp_get_environment_type(), ['local','development','staging'], true);
    }

    static function init() {
        add_action('admin_menu', function () {
            if (!self::allowed()) { return; }
            add_submenu_page('hpads-dashboard','Metrics Sandbox','Metrics Sandbox','manage_options',self::PAGE,[self::class,'page']);
            if (self::sandbox()) {
                add_submenu_page('hpads-dashboard','Snapshot Engagement','Snapshot Engagement','manage_options',self::REPORT,[self::class,'report']);
            }
        }, 30);
        add_action('admin_post_hpads_metrics_snapshot', [self::class,'handle']);
    }

    static function page() {
        if (!self::allowed()) { wp_die('Access denied.', '', ['response'=>403]); }
        echo '<div class="wrap"><h1>Metrics Sandbox</h1>';
        if (self::sandbox()) {
            echo '<p>Import a reporting snapshot. A successful import replaces the snapshot in Snapshot Engagement. Test activity on this site stays in its native Engagement report.</p>';
            $inbox=HPADS_Sandbox_Mail::inbox();
            echo '<p><strong>Sandbox email</strong> '.($inbox?'Routed to '.esc_html($inbox).'.':'Blocked until a test inbox is configured.').'</p>';
            echo '<p><a href="'.esc_url(admin_url('admin.php?page='.self::REPORT)).'">Open Snapshot Engagement</a></p>';
        } else {
            echo '<p>Download up to seven site-local days of reporting data, including today. Record names and partner identifiers are replaced with aliases. Credentials, visitor identifiers, media and destination URLs are omitted.</p>';
        }
        if (isset($_GET['snapshot_loaded']) && self::sandbox()) {
            echo '<div class="notice notice-success"><p>Snapshot imported.</p></div>';
        }
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hpads_metrics_snapshot">';
        wp_nonce_field('hpads_metrics_snapshot');
        if (self::sandbox()) {
            echo '<label>Snapshot JSON <input type="file" name="snapshot" accept=".json,application/json" required></label>';
        } else {
            echo '<label>Days to include <input name="days" type="number" min="1" max="7" value="7" required></label>';
        }
        submit_button(self::sandbox() ? 'Import snapshot' : 'Download snapshot');
        echo '</form></div>';
    }

    static function handle() {
        if (!self::allowed()) { wp_die('Access denied.', '', ['response'=>403]); }
        check_admin_referer('hpads_metrics_snapshot');
        try {
            if (self::sandbox()) {
                $file = $_FILES['snapshot'] ?? [];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
                    filesize($file['tmp_name']) > self::MAX_BYTES) {
                    throw new RuntimeException('Choose a valid snapshot JSON file within the upload limit.');
                }
                $snapshot = json_decode(file_get_contents($file['tmp_name']), true, 32, JSON_THROW_ON_ERROR);
                self::import($snapshot);
                wp_safe_redirect(admin_url('admin.php?page='.self::PAGE.'&snapshot_loaded=1'));
            } else {
                $days = $_POST['days'] ?? '7';
                if (!is_scalar($days) || !preg_match('/^[1-7]$/D',(string)$days)) { throw new RuntimeException('Choose one to seven days.'); }
                $json = wp_json_encode(self::export((int)$days));
                if (!$json || strlen($json) > self::MAX_BYTES) { throw new RuntimeException('Snapshot exceeds the export size limit.'); }
                nocache_headers();
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="hivertise-metrics-snapshot.json"');
                echo $json;
            }
            exit;
        } catch (RuntimeException | JsonException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response'=>400,'back_link'=>true]);
        }
    }

    static function source_tables() {
        return ['plays'=>HPADS_Analytics::table(),'web'=>HPADS_Web_Metrics::table(),
            'visits'=>HPADS_Visit_Metrics::table(),'versions'=>HPADS_Core::table(true)];
    }

    static function export($days=7) {
        global $wpdb;
        $today = new DateTimeImmutable('today', wp_timezone());
        $from = $today->modify('-'.($days-1).' days')->format('Y-m-d');
        $to = $today->format('Y-m-d');
        $tables = self::source_tables();
        $rows = [];
        $version_ids = [];
        $ids = [];
        $total = 0;
        foreach (['plays','web','visits'] as $type) {
            $columns = implode(',',self::COLUMNS[$type]);
            $batch = $wpdb->get_results($wpdb->prepare(
                "SELECT $columns FROM {$tables[$type]} WHERE report_day BETWEEN %s AND %s LIMIT %d",
                $from,$to,self::LIMIT+1
            ), ARRAY_A);
            if (!is_array($batch) || $wpdb->last_error) { throw new RuntimeException('A reporting table could not be read.'); }
            $total += count($batch);
            if ($total > self::LIMIT) { throw new RuntimeException('This window exceeds 20,000 observations. Choose fewer days.'); }
            foreach ($batch as &$row) {
                foreach ($row as $key=>$id) {
                    if (in_array($key,['placement_id','playlist_id','location_id','device_id'],true) && (int)$id>0) { $ids[$key][(int)$id]=true; }
                }
                if ((int)$row['version_id'] > 0) { $version_ids[(int)$row['version_id']]=true; }
                if (!empty($row['partner'])) { $row['partner']='partner-'.substr(hash_hmac('sha256',$row['partner'],wp_salt('auth')),0,16); }
                if (!empty($row['link_id'])) { $row['link_id']='link-'.substr(hash_hmac('sha256',$row['link_id'],wp_salt('auth')),0,16); }
            }
            unset($row);
            $rows[$type]=$batch;
        }
        $rows['versions']=[];
        foreach (array_chunk(array_keys($version_ids),100) as $chunk) {
            $batch = $wpdb->get_results("SELECT id,manifest FROM {$tables['versions']} WHERE id IN (".implode(',',$chunk).')',ARRAY_A);
            if (!is_array($batch) || $wpdb->last_error) { throw new RuntimeException('Published reporting context could not be read.'); }
            foreach ($batch as $row) {
                $manifest = json_decode($row['manifest'],true);
                $location = (int)($manifest['location_id']??0);
                $playlist = (int)($manifest['playlist_id']??0);
                if (!$location || !$playlist) { continue; }
                $ids['location_id'][$location]=true;
                $ids['playlist_id'][$playlist]=true;
                $items=[];
                foreach ($manifest['items']??[] as $item) {
                    $id=(int)($item['placement_id']??0);
                    if (!$id || empty($ids['placement_id'][$id])) { continue; }
                    $items[]=self::item($item);
                }
                $rows['versions'][]=['id'=>(int)$row['id'],'manifest'=>['location_id'=>$location,'playlist_id'=>$playlist,'items'=>$items]];
            }
        }
        $catalog = ['placements'=>[],'playlists'=>[],'locations'=>[],'venues'=>[],'boxes'=>[],'memberships'=>[],'playlist_locations'=>[]];
        foreach (['playlist_id'=>'playlists','location_id'=>'locations','device_id'=>'boxes','placement_id'=>'placements'] as $key=>$bucket) {
            [$kind,$label]=['playlists'=>['playlist','Playlist'],'locations'=>['location','Location'],'boxes'=>['device','TV'],'placements'=>['creative','Placement']][$bucket];
            foreach (array_keys($ids[$key]??[]) as $id) {
                $record=HPADS_Core::get($id,$kind);
                $parent=$bucket==='placements'?0:(int)($record['parent_id']??0);
                $catalog[$bucket][$id]=['id'=>$id,'title'=>$label.' '.$id,'parent_id'=>$parent,'data'=>[]];
                if ($bucket==='locations' && $parent) {
                    $catalog['venues'][$parent]=['id'=>$parent,'title'=>'Venue '.$parent,'parent_id'=>0,'data'=>[]];
                }
            }
        }
        return ['schema'=>1,'from'=>$from,'to'=>$to,'timezone'=>wp_timezone_string(),'catalog'=>$catalog,'rows'=>$rows];
    }

    static function item($item) {
        if (!is_array($item) || !is_scalar($item['placement_id']??null)) { throw new RuntimeException('Invalid snapshot placement context.'); }
        $rule = $item['play_rule'] ?? [];
        return ['placement_id'=>max(0,(int)$item['placement_id']),
            'mime'=>preg_match('~^(image|video)/[a-z0-9.+-]{1,32}$~D',(string)($item['mime']??'')) ? $item['mime'] : '',
            'media_duration_seconds'=>max(0,(float)($item['media_duration_seconds']??0)),
            'play_rule'=>['schema'=>(int)($rule['schema']??0),'video_percent'=>(int)($rule['video_percent']??0)]];
    }

    static function table($kind, $generation) {
        global $wpdb;
        if (!isset(self::COLUMNS[$kind]) || !preg_match('/^[a-f0-9]{12}$/D',$generation)) {
            throw new RuntimeException('Invalid snapshot table.');
        }
        return $wpdb->prefix.'hpads_sample_'.$kind.'_'.$generation;
    }

    static function clean_catalog($catalog) {
        $result=['placements'=>[],'playlists'=>[],'locations'=>[],'venues'=>[],'boxes'=>[],'memberships'=>[],'playlist_locations'=>[]];
        foreach (['placements'=>'Placement','playlists'=>'Playlist','locations'=>'Location','venues'=>'Venue','boxes'=>'TV'] as $bucket=>$label) {
            if (!is_array($catalog[$bucket]??null) || count($catalog[$bucket]) > self::LIMIT) {
                throw new RuntimeException('Invalid snapshot catalog.');
            }
            foreach ($catalog[$bucket] as $record) {
                $id=(int)($record['id']??0);
                if ($id<=0 || isset($result[$bucket][$id])) { throw new RuntimeException('Invalid or duplicate record ID.'); }
                $result[$bucket][$id]=['id'=>$id,'title'=>$label.' '.$id,'parent_id'=>max(0,(int)($record['parent_id']??0)),'data'=>[]];
            }
        }
        return $result;
    }

    static function clean_row($kind,$row,$from,$to) {
        if (!is_array($row)) { throw new RuntimeException('Invalid snapshot row.'); }
        $result=[];
        foreach (self::COLUMNS[$kind] as $key) {
            $value=$row[$key]??null;
            if ($key==='manifest') {
                if (!is_array($value) || !is_array($value['items']??null)) { throw new RuntimeException('Invalid publication context.'); }
                $result[$key]=wp_json_encode(['location_id'=>(int)($value['location_id']??0),
                    'playlist_id'=>(int)($value['playlist_id']??0),'items'=>array_map([self::class,'item'],$value['items'])]);
            } elseif ($key==='id' || substr($key,-3)==='_id' && $key!=='link_id' || substr($key,-3)==='_ms') {
                if (!is_scalar($value) || !preg_match('/^\d{1,18}$/D',(string)$value)) { throw new RuntimeException('Invalid numeric observation field.'); }
                $result[$key]=(int)$value;
            } elseif ($key==='report_day' || $key==='received_at') {
                $pattern=$key==='report_day'?'/^\d{4}-\d{2}-\d{2}$/D':'/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D';
                if (!is_string($value) || !preg_match($pattern,$value) ||
                    ($key==='report_day' && ($value<$from || $value>$to))) { throw new RuntimeException('Invalid observation date.'); }
                $result[$key]=$value;
            } else {
                $alias=$key==='partner'?'partner-':($key==='link_id'?'link-':'');
                $pattern=$alias?'/^(?:'.$alias.'[a-f0-9]{16})?$/D':'/^[a-z_]{1,20}$/D';
                if (!is_string($value) || !preg_match($pattern,$value)) { throw new RuntimeException('Invalid observation label.'); }
                $result[$key]=$value;
            }
        }
        return $result;
    }

    static function import($snapshot) {
        global $wpdb;
        if (!self::sandbox() || !self::allowed()) { throw new RuntimeException('Import is restricted to an explicitly configured sandbox.'); }
        if (($snapshot['schema']??0)!==1 || !is_array($snapshot['rows']??null) ||
            !is_array($snapshot['catalog']??null) || ($snapshot['timezone']??null)!==wp_timezone_string()) {
            throw new RuntimeException('Invalid snapshot or timezone mismatch. Set the sandbox to the source site timezone.');
        }
        $from=$snapshot['from']??'';
        $to=$snapshot['to']??'';
        if (!is_string($from) || !is_string($to) || !HPADS_Analytics::dates($from,$to) ||
            (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>6) {
            throw new RuntimeException('Expected a snapshot covering one to seven days.');
        }
        $catalog=self::clean_catalog($snapshot['catalog']);
        $rows=[];
        $count=0;
        foreach (self::COLUMNS as $kind=>$columns) {
            $batch=$snapshot['rows'][$kind]??null;
            if (!is_array($batch) || count($batch)>self::LIMIT) { throw new RuntimeException('Invalid snapshot data size.'); }
            if ($kind!=='versions') { $count+=count($batch); }
            $rows[$kind]=[];
            foreach ($batch as $row) { $rows[$kind][]=self::clean_row($kind,$row,$from,$to); }
        }
        if ($count>self::LIMIT) { throw new RuntimeException('Snapshot exceeds the observation limit.'); }
        foreach ($rows['versions'] as $version) {
            $manifest=json_decode($version['manifest'],true);
            $p=$manifest['playlist_id'];
            $l=$manifest['location_id'];
            if (!isset($catalog['playlists'][$p],$catalog['locations'][$l])) { continue; }
            $catalog['playlist_locations'][$p][$l]=true;
            foreach ($manifest['items'] as $item) {
                $ad=$item['placement_id'];
                if (isset($catalog['placements'][$ad])) { $catalog['memberships'][$ad][$p][$l]=true; }
            }
        }
        if (!add_option(self::OPTION.'_lock',time(),'','no')) {
            throw new RuntimeException('A snapshot import is already in progress.');
        }
        $generation=bin2hex(random_bytes(6));
        $created=[];
        try {
            foreach (self::COLUMNS as $kind=>$columns) {
                $table=self::table($kind,$generation);
                $definitions=[];
                foreach ($columns as $column) {
                    $type=is_int($rows[$kind][0][$column]??null) || $column==='id' ||
                        (substr($column,-3)==='_id' && $column!=='link_id') || substr($column,-3)==='_ms'
                        ? 'BIGINT' : ($column==='manifest'?'LONGTEXT':'VARCHAR(64)');
                    $definitions[]=$column.' '.$type.' NOT NULL';
                }
                if ($wpdb->query('CREATE TABLE '.$table.' ('.implode(',',$definitions).') '.$wpdb->get_charset_collate())===false) {
                    throw new RuntimeException('Could not create isolated snapshot storage.');
                }
                $created[]=$table;
                foreach (array_chunk($rows[$kind],100) as $batch) {
                    $values=[];
                    $groups=[];
                    foreach ($batch as $row) {
                        $groups[]='('.implode(',',array_map(function($value){return is_int($value)?'%d':'%s';},$row)).')';
                        array_push($values,...array_values($row));
                    }
                    if ($wpdb->query($wpdb->prepare('INSERT INTO '.$table.' ('.implode(',',$columns).') VALUES '.implode(',',$groups),$values))===false) {
                        throw new RuntimeException('Could not write snapshot data.');
                    }
                }
            }
            $previous=get_option(self::OPTION,[]);
            $record=['generation'=>$generation,'previous'=>$previous['generation']??'','catalog'=>$catalog,'from'=>$from,'to'=>$to,'count'=>$count];
            if (!update_option(self::OPTION,$record,false)) { throw new RuntimeException('Could not activate the imported snapshot.'); }
            $created=[];
            if (preg_match('/^[a-f0-9]{12}$/D',$previous['previous']??'')) {
                foreach (array_keys(self::COLUMNS) as $kind) { $wpdb->query('DROP TABLE IF EXISTS '.self::table($kind,$previous['previous'])); }
            }
        } finally {
            foreach ($created as $table) { $wpdb->query('DROP TABLE IF EXISTS '.$table); }
            delete_option(self::OPTION.'_lock');
        }
    }

    static function report() {
        if (!self::sandbox() || !self::allowed()) { wp_die('Access denied.', '', ['response'=>403]); }
        $snapshot=get_option(self::OPTION,[]);
        if (empty($snapshot['generation'])) {
            echo '<div class="wrap"><h1>Snapshot Engagement</h1><p>Import a snapshot from Metrics Sandbox first.</p></div>';
            return;
        }
        self::$report=$snapshot;
        if (!isset($_GET['from'],$_GET['to'])) {
            $_GET['from']=$snapshot['from'];
            $_GET['to']=$snapshot['to'];
        }
        try { HPADS_Engagement::page(); }
        finally { self::$report=null; }
    }
}
