<?php
if (!defined('ABSPATH')) { exit; }

final class HPADS_USB_Writer {
    static function is_writer($device) {
        return ($device['data']['type'] ?? '') === 'usb_writer';
    }

    static function requested($input, $device) {
        return self::is_writer($device) || ($input['type'] ?? '') === 'usb_writer';
    }

    static function can_manage_scope($device) {
        if (HPADS_Workflow::global_admin()) { return true; }
        if (!empty($device['data']['usb_all_locations'])) { return false; }
        foreach ($device['data']['usb_locations'] ?? [] as $id) {
            $location = HPADS_Core::get($id, 'location');
            if ($location && !HPADS_Core::can($location, true)) { return false; }
        }
        return true;
    }

    static function fields($data) {
        echo '<div class="hpads-usb-writer-fields">';
        $choices = [];
        foreach (HPADS_Core::all('location') as $location) {
            if (!HPADS_Core::can($location, true)) { continue; }
            $venue = HPADS_Core::get($location['parent_id'],'company');
            $choices[(int)$location['id']] = ($venue['title'] ?? 'Venue').' / '.$location['title'];
        }
        HPADS_Admin::multi('Authorized USB locations','usb_locations',$choices,$data['usb_locations'] ?? []);
        if (HPADS_Workflow::global_admin()) {
            HPADS_Admin::check('Authorize all locations, including future locations','usb_all_locations',$data['usb_all_locations'] ?? false);
        }
        echo '<p class="description">The writer can choose among its authorized locations. Changing its home location does not change its authorization. An empty list grants no access.</p></div>';
    }

    static function prepare($input, $existing, $parent) {
        if ($existing && (!self::is_writer($existing) || ($input['type'] ?? '') !== 'usb_writer')) {
            return HPADS_Core::error('Create a separate Devices record to change between playback and USB writing.');
        }
        if (!HPADS_Admin::can_add('device') || ($existing && !self::can_manage_scope($existing)) ||
            !HPADS_Core::can(HPADS_Core::get($parent,'location'), true)) {
            return HPADS_Core::error('Choose a home location you can manage.',403);
        }
        $all = !empty($input['usb_all_locations']);
        if ($all && !HPADS_Workflow::global_admin()) {
            return HPADS_Core::error('Only a global administrator can authorize all locations.',403);
        }
        $locations = $input['usb_locations'] ?? [];
        if (!is_array($locations)) { return HPADS_Core::error('Choose valid USB locations.'); }
        $ids = [];
        foreach ($locations as $id) {
            if (!is_scalar($id) || !ctype_digit((string)$id) || (int)$id<1 ||
                !HPADS_Core::can(HPADS_Core::get((int)$id,'location'),true)) {
                return HPADS_Core::error('An authorized location is outside your management scope.',403);
            }
            $ids[(int)$id] = (int)$id;
        }
        $data = $existing['data'] ?? [];
        $data['enabled'] = !empty($input['enabled']);
        $data['type'] = 'usb_writer';
        $data['usb_all_locations'] = $all;
        $data['usb_locations'] = array_values($ids);
        return HPADS_Admin::remote_access_input($input, $data);
    }

    static function routes() {
        register_rest_route('adpoc/v1','/usb-writers/(?P<id>\d+)/heartbeat',[
            'methods'=>'POST',
            'permission_callback'=>[self::class,'authenticate'],
            'callback'=>[self::class,'heartbeat'],
        ]);
        register_rest_route('adpoc/v1','/usb-writers/(?P<id>\d+)/locations',[
            'methods'=>'GET',
            'permission_callback'=>[self::class,'authenticate'],
            'callback'=>[self::class,'locations'],
        ]);
        register_rest_route('adpoc/v1','/usb-writers/(?P<id>\d+)/locations/(?P<location>\d+)/devices',[
            'methods'=>'GET','permission_callback'=>[self::class,'authenticate'],'callback'=>[self::class,'devices'],
        ]);
        register_rest_route('adpoc/v1','/usb-writers/(?P<id>\d+)/locations/(?P<location>\d+)/screensaver(?:/(?P<playlist>\d+))?',[
            'methods'=>'GET',
            'permission_callback'=>[self::class,'authenticate'],
            'callback'=>[self::class,'screensaver'],
        ]);
    }

    static function devices($request) {
        $location=absint($request->get_url_params()['location']??0);
        $writer=$request->get_param('_hpads_usb_writer');
        if (!in_array($location,array_column(self::authorized_locations($writer),'id'),true)) {
            return HPADS_Core::error('This writer is not authorized for that location.',403);
        }
        $batch=get_option(HPADS_USB_Batches::option($location),[]);
        $mapping=is_array($batch['devices']??null)?$batch['devices']:[];
        $devices=[];
        foreach (HPADS_Core::entity_ids('device') as $device_id) {
            $device=HPADS_Core::get($device_id,'device');
            if (!$device) { continue; }
            if ((int)$device['parent_id']!==$location || self::is_writer($device) || empty($device['data']['enabled'])) { continue; }
            if (HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($device['id']))==='trash') { continue; }
            $assigned=get_option('hive_export_folder_'.$device['id'],[]);
            $folder=(($assigned['location']??0)===$location?$assigned['folder']:null)??($mapping[$device['id']]??null);
            $devices[]=['id'=>(int)$device['id'],'name'=>$device['title'],
                'folder'=>is_string($folder)&&preg_match('/^TV-(?:0[1-9]|[1-9][0-9])$/D',$folder)?$folder:null];
        }
        usort($devices,function($a,$b){return strnatcasecmp($a['name'],$b['name']);});
        $response=new WP_REST_Response(['devices'=>$devices]);
        $response->header('Cache-Control','private, no-store');
        return $response;
    }

    static function screensaver($request) {
        $params = $request->get_url_params();
        $location = absint($params['location'] ?? 0);
        $writer = $request->get_param('_hpads_usb_writer');
        if (!in_array($location, array_column(self::authorized_locations($writer), 'id'), true)) {
            return HPADS_Core::error('This writer is not authorized for that location.', 403);
        }
        $selected = absint($params['playlist'] ?? 0);
        $choices = [];
        foreach (HPADS_Core::all('playlist') as $playlist) {
            if ((int)$playlist['parent_id'] !== $location ||
                empty($playlist['data']['published_version']) ||
                ($selected && (int)$playlist['id'] !== $selected)) {
                continue;
            }
            if (!$selected) {
                $choices[] = ['id'=>(int)$playlist['id'], 'name'=>$playlist['title']];
                continue;
            }
            $publication = HPADS_Core::version($playlist['data']['published_version']);
            if (!$publication || (int)$publication['playlist_id'] !== $selected) {
                break;
            }
            unset($publication['analytics_grant']);
            foreach ($publication['items'] as &$item) {
                $placement = (int)($item['placement_id'] ?? 0);
                // Use the destination directly, without a Hive device or venue tracking reference.
                $item['qr_url'] = !empty($item['qr_enabled']) && $placement
                    ? (!empty($item['qr_fixed'])
                        ? HPADS_Visit_Metrics::qr_url($item,$publication['version_id'],$selected,['source'=>'screensaver'])
                        : (HPADS_Visit_Metrics::qr_destination($item) ?:
                            HPADS_Visit_Metrics::landing_url($placement,$publication['version_id'],
                                ['source'=>'screensaver','origin'=>'qr']))) : '';
                foreach ($item['photos']??[] as $index=>$photo) {
                    if (empty($photo['variant_id'])) { continue; }
                    $item['photos'][$index]['qr_url']=!empty($item['qr_enabled'])
                        ? HPADS_Visit_Metrics::qr_url(array_replace($item,$photo),$publication['version_id'],$selected,['source'=>'screensaver'])
                        : '';
                }
            }
            unset($item);
            $manifest = HPADS_API::player_manifest($publication);
            foreach ($manifest['items'] as $i=>&$item) {
                foreach ($item['overlays'] as $j=>&$overlay) {
                    $font = $publication['items'][$i]['overlays'][$j]['font_asset'] ?? null;
                    if ($font) {
                        $overlay['font_asset'] = array_intersect_key($font, array_flip(['url','sha256','bytes','mime']));
                    }
                }
                unset($overlay);
            }
            unset($item);
            return rest_ensure_response($manifest);
        }
        return $selected ? HPADS_Core::error('Published playlist unavailable.', 404)
                         : rest_ensure_response(['playlists'=>$choices]);
    }

    static function authenticate($request) {
        $id=absint($request->get_url_params()['id'] ?? 0);
        $device=HPADS_API::authenticate_device($request,$id);
        if (is_wp_error($device)) { return $device; }
        if (!self::is_writer($device) ||
            (HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($id))==='trash')) {
            return HPADS_Core::error('USB Writer credentials required.',403);
        }
        $request->set_param('_hpads_usb_writer',$device);
        return true;
    }

    static function heartbeat($request) {
        if (strlen($request->get_body())>256) { return HPADS_Core::error('Heartbeat exceeds limit.',413); }
        $body=$request->get_json_params();
        $version=is_array($body)?($body['version']??null):null;
        if (!is_string($version)||!preg_match('/^[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}$/D',$version)) {
            return HPADS_Core::error('A Writer software version is required.');
        }
        $writer=$request->get_param('_hpads_usb_writer');
        $key='hive_writer_status_'.$writer['id'];
        $status=['seen_at'=>time(),'version'=>$version];
        if (!update_option($key,$status,false) && get_option($key)!==$status) {
            return HPADS_Core::error('Writer heartbeat could not be saved.',503);
        }
        $response=new WP_REST_Response(['ok'=>true]);
        $response->header('Cache-Control','private, no-store');
        return $response;
    }

    static function status($device) {
        $status=get_option('hive_writer_status_'.$device['id'],[]);
        $last=(int)($status['seen_at']??0);
        $contact=$last?'Last check-in '.HPADS_Core::display_datetime($last,true):'No Writer check-in yet';
        $label=$last?(time()-$last<=180?'Online · ':'Offline · ').$contact:$contact;
        return ['version'=>$status['version']??'Not reported','label'=>empty($device['data']['enabled'])?$contact:$label];
    }

    static function locations($request) {
        $device=$request->get_param('_hpads_usb_writer');
        $response=new WP_REST_Response(['schema'=>1,'writer_id'=>(int)$device['id'],
            'home_location_id'=>(int)$device['parent_id'],'locations'=>self::authorized_locations($device)]);
        $response->header('Cache-Control','private, no-store');
        return $response;
    }

    static function authorized_locations($device) {
        $ids=!empty($device['data']['usb_all_locations']) ? HPADS_Core::entity_ids('location') : ($device['data']['usb_locations'] ?? []);
        $locations=[];
        foreach ($ids as $id) {
            $location=HPADS_Core::get((int)$id,'location');
            $venue=$location ? HPADS_Core::get($location['parent_id'],'company') : null;
            if (!$venue || (array_key_exists('active',$venue['data']) && !$venue['data']['active'])) { continue; }
            if (HPADS_Storage::active() && (get_post_status(HPADS_Storage::post_id($location['id']))==='trash' ||
                get_post_status(HPADS_Storage::post_id($venue['id']))==='trash')) { continue; }
            $locations[]=['id'=>(int)$location['id'],'name'=>$location['title'],
                'venue_id'=>(int)$venue['id'],'venue_name'=>$venue['title']];
        }
        usort($locations,function($a,$b) {
            return strcasecmp($a['venue_name'],$b['venue_name']) ?: strcasecmp($a['name'],$b['name']);
        });
        return $locations;
    }
}
