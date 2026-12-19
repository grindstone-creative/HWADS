<?php
if (!defined('ABSPATH')) { exit; }

final class HPADS_USB_Export {
    const PAGE = 'hpads-usb-export';
    const MAX_TVS = 9;
    const MAX_SLIDES = 60;
    const MAX_DEVICE_SLIDES = 100;

    static function init() {
        add_action('wp_ajax_hpads_usb_plan', [self::class, 'request']);
        add_action('admin_enqueue_scripts', function () {
            if (($_GET['page'] ?? '') !== self::PAGE || !self::devices()) { return; }
            wp_enqueue_script('hpads-qr-library', plugins_url('assets/vendor/qrcodegen.js', HPADS_FILE), [], HPADS_VERSION, true);
            wp_enqueue_script('hwads-overlays',plugins_url('assets/overlays.js',HPADS_FILE),['hpads-qr-library'],HPADS_VERSION,true);
            wp_enqueue_script('hpads-usb-export', plugins_url('assets/usb-export.js', HPADS_FILE), ['hpads-qr-library','hwads-overlays'], HPADS_VERSION, true);
            wp_localize_script('hpads-usb-export', 'HPADSUSB', ['url'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('hpads_usb_plan')]);
        });
    }

    static function devices() {
        if (!current_user_can('hpads_access')) { return []; }
        return array_filter(HPADS_Core::all('device'), function ($device) {
            return !HPADS_USB_Writer::is_writer($device) && HPADS_Core::can($device, true) && HPADS_Core::can(HPADS_Core::get($device['parent_id'], 'location'), true);
        });
    }

    static function page() {
        $devices = self::devices();
        if (!$devices) { wp_die('No editable TV records are available.', '', ['response'=>403]); }
        $locations = [];
        foreach ($devices as $device) {
            $id = (int)$device['parent_id'];
            $locations[$id] = HPADS_Core::get($id, 'location');
        }
        ?>
        <div class="wrap">
        <h1>Export for USB</h1>
        <p>Choose a location to fill the TV slots. Use Skip to omit a TV or change the selections to match your drives.</p>
        <form id="hpads-usb-form">
        <p><label>Fill TV slots <select id="hpads-usb-fill">
        <option value="">Select a location</option>
        <?php foreach ($locations as $location) :
            $property = HPADS_Core::get($location['parent_id'], 'company'); ?>
        <option value="<?php echo (int)$location['id']; ?>" <?php selected(count($locations), 1); ?>><?php
            echo esc_html(($property['title'] ?? 'Property').' / '.$location['title']);
        ?></option>
        <?php endforeach; ?>
        </select></label></p>
        <?php for ($number = 1; $number <= self::MAX_TVS; $number++) : ?>
        <p><label>TV-<?php echo esc_html(sprintf('%02d', $number)); ?>
        <select name="tv[<?php echo (int)$number; ?>]"><option value="">Skip</option>
        <?php foreach ($devices as $device) : ?>
        <option value="<?php echo (int)$device['id']; ?>" data-location="<?php echo (int)$device['parent_id']; ?>"><?php
            $location = $locations[(int)$device['parent_id']];
        echo esc_html($location['title'].' / '.$device['title'].' (#'.$device['id'].')');
        ?></option>
        <?php endforeach; ?>
        </select></label></p>
        <?php endfor; ?>
        <p><label>Rotation <select name="mode"><option value="weighted">Use playlist weights</option><option value="once">One copy per eligible ad</option></select></label>
        <label>Slides per weighted loop <input name="limit" type="number" min="1" max="60" value="60" required></label>
        <label>TV seconds per slide <input name="seconds" type="number" min="1" max="120" value="10" required></label></p>
        <p><button class="button" type="submit">Preview export</button>
        <button class="button button-primary" type="button" id="hpads-usb-download" disabled>Download ZIP</button>
        <button class="button button-primary" type="button" id="hpads-usb-send" disabled>Send to USB writers</button></p>
        <p class="description">Select TVs at one location to send a batch. It replaces that location’s current batch for all writers authorized there.</p>
        </form>
        <?php HPADS_USB_Batches::admin_links(array_map(function($location) {
            return ['id'=>$location['id'], 'name'=>$location['title']];
        }, $locations)); ?>
        <p id="hpads-usb-status" role="status"></p>
        <ul id="hpads-usb-summary"></ul>
        <p>QR scans can be attributed to the selected TV record. Loop time is an estimate based on the interval you entered. USB playback does not report plays or screen time.</p>
        </div>
        <?php
    }

    static function request() {
        check_ajax_referer('hpads_usb_plan', 'nonce');
        $devices = array_column(self::devices(), null, 'id');
        $selection = $_POST['tv'] ?? [];
        $limit = max(1, min(self::MAX_SLIDES, absint($_POST['limit'] ?? self::MAX_SLIDES)));
        $once = ($_POST['mode'] ?? '') === 'once';
        if (!is_array($selection) || !$selection || count($selection) > self::MAX_TVS) {
            wp_send_json_error(['message'=>'Select up to nine TVs.'], 400);
        }
        $result = [];
        $used = [];
        $locations = [];
        $folders = [];
        foreach ($selection as $number=>$id) {
            if (!ctype_digit((string)$number) || (int)$number < 1 || (int)$number > self::MAX_TVS ||
                !is_scalar($id) || !ctype_digit((string)$id) || !isset($devices[(int)$id]) || isset($used[(int)$id])) {
                wp_send_json_error(['message'=>'Select a different accessible device for each TV.'], 403);
            }
            $device = $devices[(int)$id];
            $tv = sprintf('TV-%02d', $number);
            $used[(int)$id] = $tv;
            $plan = self::plan($device, $once, $limit, time());
            if (is_wp_error($plan)) {
                wp_send_json_error(['message'=>$tv.': '.$plan->get_error_message()], 400);
            }
            $result[$tv] = $plan;
            $locations[(int)$device['parent_id']]=true;
            $folders[$tv]=count($plan['slides']);
        }
        $ticket=count($locations)===1 ? HPADS_USB_Batches::ticket(array_key_first($locations),$folders,$used) : '';
        wp_send_json_success(['tvs'=>$result,'ticket'=>$ticket]);
    }

    static function group($version, $device, $location, $now, $context, $authorized=false) {
        $manifest = HPADS_Core::version($version);
        $playlist = $manifest ? HPADS_Core::get($manifest['playlist_id'], 'playlist') : null;
        if (!$playlist || (!$authorized && !HPADS_Core::can($playlist)) || (int)$playlist['parent_id'] !== (int)$location['id'] ||
            (int)$manifest['location_id'] !== (int)$location['id']) { return []; }
        $items = [];
        foreach ($manifest['items'] as $item) {
            $start = empty($item['start_utc']) ? null : strtotime($item['start_utc']);
            $end = empty($item['end_utc']) ? null : strtotime($item['end_utc']);
            if (($item['orientation'] ?? '') !== ($device['data']['orientation'] ?? 'horizontal') ||
                !in_array($item['mime'] ?? '', ['image/jpeg','image/png','image/webp'], true) ||
                ($start !== null && ($start === false || $start > $now)) ||
                ($end !== null && ($end === false || $end <= $now))) { continue; }
            $items[] = $item;
        }
        $origins=[];foreach($items as $item){$placement=(int)($item['placement_id']??0);if($placement)$origins[$placement]=['source_playlist_id'=>(int)($item['source_playlist_id']??$manifest['playlist_id']),'source_version_id'=>(int)($item['source_version_id']??$manifest['version_id'])];}
        $manifest['items'] = $items;
        $items=HPADS_API::player_manifest($manifest, $context)['items'];
        foreach($items as &$item){$origin=$origins[(int)($item['placement_id']??0)]??['source_playlist_id'=>(int)$manifest['playlist_id'],'source_version_id'=>(int)$manifest['version_id']];$item+=$origin;$item['export_playlist_id']=(int)$manifest['playlist_id'];$item['export_version_id']=(int)$manifest['version_id'];}unset($item);
        return ['title'=>$playlist['title'],'playlist_id'=>(int)$manifest['playlist_id'],'published_version_id'=>(int)$manifest['version_id'],'items'=>$items];
    }

    static function plan($device, $once, $limit, $now, $authorized=false, $include_all_photos=false) {
        $location = HPADS_Core::get($device['parent_id'], 'location');
        $mix = $location['data']['playback_mix'] ?? [];
        $mixed = !empty($mix['enabled']) && HPADS_Playback_Mix::mode($device['data']) === 'inherit';
        $versions = HPADS_Core::selected($device);
        $candidates = [];
        $fallback = 0;
        if ($mixed) {
            foreach ($mix['groups'] ?? [] as $group) {
                $playlist = HPADS_Core::get($group['playlist_id'], 'playlist');
                $version = (int)($playlist['data']['published_version'] ?? 0);
                if ($version && (int)$group['weight'] > 0) { $candidates[$version] = (int)$group['weight']; }
            }
            $playlist = HPADS_Core::get($mix['fallback_id'] ?? 0, 'playlist');
            $fallback = (int)($playlist['data']['published_version'] ?? 0);
        } else {
            foreach (['primary','secondary'] as $slot) {
                if (!empty($versions[$slot])) { $candidates[$versions[$slot]] = 1; }
            }
            $fallback = $versions['house'] ?? 0;
        }
        $context = HPADS_Box_Attribution::context($device);
        if (empty($context['box_ref'])) { return new WP_Error('usb_tv', 'Could not create this TV’s attribution reference.'); }
        $groups = [];
        foreach ($candidates as $version=>$weight) {
            $group = self::group($version, $device, $location, $now, $context, $authorized);
            if (!empty($group['items'])) { $groups[] = $group + ['weight'=>$weight]; }
        }
        if (!$groups && $fallback) {
            $group = self::group($fallback, $device, $location, $now, $context, $authorized);
            if (!empty($group['items'])) { $groups[] = $group + ['weight'=>1]; }
        }
        $has_album=false;
        $minimums=[];$photo_totals=[];
        foreach ($groups as $group_index=>$group) {
            $slots=[];
            foreach ($group['items'] as $index=>$item) {
                $photos=count($item['photos']??[]);
                $has_album=$has_album||$photos>1;
                if ($photos>1) { $photo_totals[$group_index.':'.$index]=$photos; }
                $slots[$index]=$include_all_photos?max(1,$photos):1;
            }
            $order=[];
            for ($round=0,$last=max($slots);$round<$last;$round++) {
                foreach ($slots as $index=>$count) {
                    if ($round<$count) { $order[]=$index; }
                }
            }
            $minimums[]=$order;
        }
        $include_all_photos=$include_all_photos&&$has_album;
        $counts=array_map('count',$minimums);
        $minimum = array_sum($counts);
        if (!$minimum) { return new WP_Error('usb_empty', 'No currently scheduled, published still ads match this TV.'); }
        $maximum=$include_all_photos?self::MAX_DEVICE_SLIDES:($once?self::MAX_SLIDES:$limit);
        if ($minimum > $maximum) {
            $message=$include_all_photos?'Including every photo would require %1$d slides. This export supports up to %2$d slides.':'%1$d eligible ads exceed the %2$d-slide limit.';
            return new WP_Error('usb_limit',sprintf($message,$minimum,$maximum));
        }
        $slots = $once || count($groups) === 1 ? $minimum : max($minimum,$limit);
        $weight_sum = array_sum(array_column($groups, 'weight'));
        // Give every eligible ad a slot before allocating repeats by weight.
        for ($i = $minimum; $i < $slots; $i++) {
            $best = null;
            foreach ($groups as $k=>$group) {
                $deficit = $slots * $group['weight'] / $weight_sum - $counts[$k];
                if ($best === null || $deficit > $best[0]) { $best = [$deficit, $k]; }
            }
            $counts[$best[1]]++;
        }
        $used = array_fill(0, count($groups), 0);
        $sequence = $mix_summary = $photo_turns = [];
        for ($i = 0; $i < $slots; $i++) {
            $best = null;
            foreach ($groups as $k=>$group) {
                if ($used[$k] >= $counts[$k]) { continue; }
                $deficit = ($i+1) * $counts[$k] - $used[$k] * $slots;
                if ($best === null || $deficit > $best[0]) { $best = [$deficit, $k]; }
            }
            $k = $best[1];
            $turn=$used[$k]++;
            $items=$groups[$k]['items'];
            $position=$minimums[$k][$turn]??(($turn-count($minimums[$k]))%count($items));
            $item=$items[$position];
            if (!empty($item['photos'])) {
                $key=$k.':'.$position;
                $turns=$photo_turns[$key]??0;
                $photo=$turns%count($item['photos']);
                $item=array_replace($item,$item['photos'][$photo]);
                $photo_turns[$key]=$turns+1;
                unset($item['photos']);
            }
            if (!empty($item['qr_enabled']) && empty($item['qr_url'])) {
                return new WP_Error('usb_qr', 'A signed QR link could not be generated.');
            }
            $sequence[] = $item;
        }
        foreach ($groups as $k=>$group) { $mix_summary[] = ['title'=>$group['title'], 'slides'=>$counts[$k]]; }
        $published=[];$placements=[];
        foreach($sequence as $item){$playlist_id=(int)($item['export_playlist_id']??$item['source_playlist_id']??0);$version_id=(int)($item['export_version_id']??$item['published_version_id']??0);$placement_id=(int)($item['placement_id']??0);if(!$playlist_id||!$version_id||!$placement_id)continue;$key=(string)$playlist_id;if(!isset($published[$key]))$published[$key]=['playlist_id'=>$playlist_id,'published_version_id'=>$version_id,'placement_ids'=>[]];$published[$key]['placement_ids'][$placement_id]=$placement_id;$placements[$placement_id]=$placement_id;}
        foreach($published as &$source)$source['placement_ids']=array_values($source['placement_ids']);unset($source);
        $filters=['orientation'=>$device['data']['orientation']??'horizontal'];
        if ($include_all_photos) { $filters['include_all_photos']=true; }
        $included=0;
        foreach ($photo_totals as $key=>$total) { $included+=min($total,$photo_turns[$key]??0); }
        $photo_coverage=['included'=>$included,'total'=>array_sum($photo_totals)];
        return ['title'=>$device['title'],'slides'=>$sequence,'mix'=>$mix_summary,'published_playlists'=>array_values($published),'placement_ids'=>array_values($placements),'filters'=>$filters,'photo_coverage'=>$photo_coverage];
    }
}
