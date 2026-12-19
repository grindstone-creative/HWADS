<?php
if (!defined('ABSPATH')) { exit; }

/** Device-owned immutable artifacts, shared by the website, Writer and Box. */
final class HIVE_Device_Delivery {
    const PAGE='hpads-device-exports';
    const CHUNK=262144;
    const KEEP=5;
    static function init() {
        add_action('admin_menu',function(){ add_submenu_page(null,'USB exports','USB exports','hpads_access',self::PAGE,[self::class,'page']); },40);
        add_action('add_meta_boxes_hpads_device',function($post){
            $device=HPADS_Native_Editor::record($post->ID);
            if ($device && HPADS_Core::can($device,true)) add_meta_box('hive-device-delivery','Playlist delivery',[self::class,'box'],'hpads_device','normal','default');
        });
        add_action('admin_enqueue_scripts',function(){
            if (($_GET['page']??'')!==self::PAGE) return;
            wp_enqueue_script('hpads-qr-library',plugins_url('assets/vendor/qrcodegen.js',HPADS_FILE),[],HPADS_VERSION,true);
            wp_enqueue_script('hwads-overlays',plugins_url('assets/overlays.js',HPADS_FILE),['hpads-qr-library'],HPADS_VERSION,true);
            wp_enqueue_script('hive-export-renderer',plugins_url('assets/export-renderer.js',HPADS_FILE),['hpads-qr-library','hwads-overlays'],HPADS_VERSION,true);
            wp_enqueue_script('hive-device-delivery',plugins_url('assets/device-delivery.js',HPADS_FILE),['hive-export-renderer'],HPADS_VERSION,true);
            wp_enqueue_style('hive-device-delivery',plugins_url('assets/device-delivery.css',HPADS_FILE),[],HPADS_VERSION);
            wp_localize_script('hive-device-delivery','HIVEDelivery',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hive_delivery')]);
        });
        add_action('wp_ajax_hive_delivery',[self::class,'ajax']);
        add_action('admin_post_hive_export_download',[self::class,'admin_download']);
        add_action('rest_api_init',function(){
            register_rest_route('adpoc/v1','/usb-writers/(?P<id>\d+)/locations/(?P<location>\d+)/delivery',[
                'methods'=>'POST','permission_callback'=>[HPADS_USB_Writer::class,'authenticate'],'callback'=>[self::class,'writer']]);
        });
        add_action('hive_delivery_cleanup',[self::class,'cleanup']);
        if (!wp_next_scheduled('hive_delivery_cleanup')) wp_schedule_event(time()+3600,'hourly','hive_delivery_cleanup');
    }
    static function url($device) { return HIVE_URLs::query(['page'=>self::PAGE,'device'=>(int)$device],admin_url('admin.php')); }
    static function box($post) {
        $device=HPADS_Native_Editor::record($post->ID);
        echo '<p><a class="button" href="'.esc_url(self::url($device['id'])).'">'.(HPADS_USB_Writer::is_writer($device)?'Location USB exports':'USB exports').'</a></p>';
        if (!HPADS_USB_Writer::is_writer($device)) {
            $state=self::device_state('hive_delivery_state_',$device);
            $usb=self::device_state('hive_usb_delivery_',$device);
            $current_id=substr(self::version($device),0,12);
            $rows=self::history($device['id']);$generated=$rows[0]['id']??'';$installed=$usb['installed']['export']??'';
            if($installed&&!in_array($installed,array_column($rows,'id'),true))$consistency='Installed version unavailable';
            elseif(!$rows)$consistency='Export required';
            else{try{$plan=self::export_plan($device);$consistency=($rows[0]['export_version']??'')!==$plan['export_version']?'Update available':(($usb['installed']['export']??'')===$generated?'Current':'Update available');}catch(RuntimeException $e){$consistency='Export required';}}
            if(!empty($usb['installed']))echo '<p>Last verified USB write: '.esc_html(HPADS_Core::display_datetime(strtotime($usb['installed']['at']),true)).' · Export <code>'.esc_html($usb['installed']['export']??'unknown').'</code> · Playlist version <code>'.esc_html(substr($usb['installed']['content_version']??'',0,12)).'</code> · '.(int)($usb['installed']['file_count']??0).' files verified</p>';
            if(($usb['last_state']??'')==='failed')echo '<p>The latest USB write attempt failed. The last verified write is retained.</p>';
            echo '<p>Current playlist ID: <code>'.esc_html($current_id?:'Unpublished').'</code></p><p>Latest generated export: <code>'.esc_html($generated?:'None').'</code></p><p>Installed export: <code>'.esc_html($installed?:'Unknown').'</code> · <strong>'.esc_html($consistency).'</strong></p><p>Hivertise Box delivery: '.esc_html($state['state']??'Not reported').'</p>';
        }
    }
    static function manifests($device) {
        $location=HPADS_Core::get($device['parent_id'],'location');
        $selected=HPADS_Core::selected($device);
        $mix=$location['data']['playback_mix']??[];
        $versions=[];
        foreach ($selected as $id) if ($id) $versions[(int)$id]=HPADS_Core::version($id);
        if (!empty($mix['enabled']) && HPADS_Playback_Mix::mode($device['data'])==='inherit') {
            foreach ($mix['groups']??[] as $group) {
                $list=HPADS_Core::get($group['playlist_id'],'playlist');$id=(int)($list['data']['published_version']??0);
                if ($id) $versions[$id]=HPADS_Core::version($id);
            }
            $list=HPADS_Core::get($mix['fallback_id']??0,'playlist');$id=(int)($list['data']['published_version']??0);
            if ($id) $versions[$id]=HPADS_Core::version($id);
        }
        return $versions;
    }
    static function published_playlist_versions($device) {
        $out=[];
        foreach(self::manifests($device) as $manifest){if(!is_array($manifest)||empty($manifest['playlist_id'])||empty($manifest['version_id']))continue;$placements=[];foreach($manifest['items']??[] as $item)if(!empty($item['placement_id']))$placements[(int)$item['placement_id']]=(int)$item['placement_id'];$out[]=['playlist_id'=>(int)$manifest['playlist_id'],'published_version_id'=>(int)$manifest['version_id'],'placement_ids'=>array_values($placements)];}
        return $out;
    }
    static function version($device) {
        $location=HPADS_Core::get($device['parent_id'],'location');
        $mix=$location['data']['playback_mix']??[];
        return hash('sha256',wp_json_encode(['schema'=>1,'device'=>(int)$device['id'],'location'=>(int)$device['parent_id'],
            'orientation'=>$device['data']['orientation']??'horizontal','selected'=>HPADS_Core::selected($device),'versions'=>self::manifests($device),
            'mix_mode'=>HPADS_Playback_Mix::mode($device['data']),'mix'=>$mix,
            'house'=>!empty($location['data']['house_rotation']),'secondary'=>$location['data']['secondary_mode']??'fallback']));
    }
    static function published_at($device) {
        $stamps=[];
        foreach (self::manifests($device) as $manifest) {
            $stamp=is_array($manifest)?strtotime($manifest['published_at']??''):false;
            if ($stamp!==false) $stamps[]=$stamp;
        }
        return $stamps?max($stamps):null;
    }
    static function device_state($prefix,$device) {
        $state=get_option($prefix.$device['id'],[]);
        return (int)($state['location_id']??0)===(int)$device['parent_id'] && (int)($state['company_id']??0)===HPADS_Core::company($device)?$state:[];
    }
    static function history($id) {
        $value=get_option('hive_exports_'.(int)$id,[]);$device=HPADS_Core::get($id,'device');
        return is_array($value)&&$device?array_values(array_filter($value,function($row)use($device){return (int)($row['location_id']??0)===(int)$device['parent_id'] && (int)($row['company_id']??0)===HPADS_Core::company($device);})):[];
    }
    static function folder($device) {
        $location=(int)$device['parent_id'];$directory=HPADS_USB_Batches::directory();
        $lock=fopen($directory.'/folder-location-'.$location.'.lock','c');
        if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);throw new RuntimeException('Drive labels are being assigned. Check exports again.');}
        try {
            $saved=get_option('hive_export_folder_'.$device['id'],[]);
            if(($saved['location']??0)===$location && preg_match('/^TV-(?:0[1-9]|[1-9][0-9])$/D',$saved['folder']??''))return $saved['folder'];
            $legacy=get_option(HPADS_USB_Batches::option($location),[]);$mapping=$legacy['devices']??[];
            $used=[];
            foreach(self::devices($location) as $d){if((int)$d['id']===(int)$device['id'])continue;$value=get_option('hive_export_folder_'.$d['id'],[]);$folder=($value['location']??0)===$location?$value['folder']:($mapping[$d['id']]??'');if($folder)$used[]=$folder;}
            $preferred=preg_match('/TV[- ]?0?([1-9])(?:\D|$)/i',$device['title'],$m)?sprintf('TV-%02d',$m[1]):'';
            if(preg_match('/^TV-(?:0[1-9]|[1-9][0-9])$/D',$mapping[$device['id']]??''))$preferred=$mapping[$device['id']];
            $choices=array_unique(array_merge($preferred?[$preferred]:[],array_map(function($n){return sprintf('TV-%02d',$n);},range(1,99))));
            foreach($choices as $folder)if(!in_array($folder,$used,true)){
                if(!update_option('hive_export_folder_'.$device['id'],['location'=>$location,'folder'=>$folder],false))throw new RuntimeException('Could not save the drive label.');
                return $folder;
            }
            throw new RuntimeException('This location already has 99 assigned USB drive labels.');
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    static function export_plan($device,$all_photos=null) {
        if ($all_photos===null) { $all_photos=!empty(self::history($device['id'])[0]['filters']['include_all_photos']); }
        $plan=HPADS_USB_Export::plan($device,false,HPADS_USB_Export::MAX_SLIDES,time(),true,$all_photos);
        if (is_wp_error($plan)) throw new RuntimeException($plan->get_error_message());
        $plan['folder']=self::folder($device);$plan['device_id']=(int)$device['id'];$plan['content_version']=self::version($device);
        $plan['published_playlist_fingerprint']=hash('sha256',wp_json_encode(['playlists'=>$plan['published_playlists'],'placement_ids'=>$plan['placement_ids']]));
        $plan['export_fingerprint']=hash('sha256',wp_json_encode(['renderer'=>2,'device'=>$plan['device_id'],'folder'=>$plan['folder'],'content_version'=>$plan['content_version'],'published_playlist_fingerprint'=>$plan['published_playlist_fingerprint'],'published_playlists'=>$plan['published_playlists'],'placement_ids'=>$plan['placement_ids'],'filters'=>$plan['filters'],'slides'=>$plan['slides']]));
        $plan['export_version']=$plan['export_fingerprint'];
        return $plan;
    }
    static function devices($location) {
        $out=[];
        foreach (HPADS_Core::entity_ids('device') as $id) {
            $device=HPADS_Core::get($id,'device');
            if ($device && (int)$device['parent_id']===$location && !HPADS_USB_Writer::is_writer($device) && !empty($device['data']['enabled']) &&
                (!HPADS_Storage::active() || get_post_status(HPADS_Storage::post_id($id))!=='trash')) $out[]=$device;
        }
        return $out;
    }
    static function scope($device,$actor) {
        if (!$device || HPADS_USB_Writer::is_writer($device) || empty($device['data']['enabled']) || (HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($device['id']))==='trash')) throw new RuntimeException('An enabled playback device is required.');
        if (isset($actor['writer'])) {
            $writer=HPADS_Core::get($actor['writer'],'device');
            if (!$writer || !in_array((int)$device['parent_id'],array_column(HPADS_USB_Writer::authorized_locations($writer),'id'),true)) throw new RuntimeException('This Writer is not authorized for that device.');
        } elseif (!HPADS_Core::can($device,true) || !HPADS_Core::can(HPADS_Core::get($device['parent_id'],'location'),true)) throw new RuntimeException('You cannot manage this device.');
    }
    static function record($id,$export) {
        if (!preg_match('/^[a-f0-9]{32}$/D',(string)$export)) throw new RuntimeException('Invalid export.');
        foreach (self::history($id) as $row) if ($row['id']===$export) return $row;
        throw new RuntimeException('This export is no longer retained.');
    }
    static function sign($data) { $value=base64_encode(wp_json_encode($data));return $value.'.'.hash_hmac('sha256',$value,wp_salt('auth')); }
    static function verify($token,$actor) {
        [$value,$sig]=array_pad(explode('.',(string)$token,2),2,'');
        if (strlen($value)>8192 || !hash_equals(hash_hmac('sha256',$value,wp_salt('auth')),$sig)) throw new RuntimeException('Invalid generation authorization.');
        $data=json_decode(base64_decode($value,true)?:'',true);
        if (!is_array($data) || ($data['expires']??0)<time() || ($data['actor']??null)!==$actor) throw new RuntimeException('Generation expired. Check exports again.');
        self::scope(HPADS_Core::get($data['device'],'device'),$actor);return $data;
    }
    static function operate($input,$actor) {
        $device=HPADS_Core::get(absint($input['device']??0),'device');self::scope($device,$actor);
        $action=$input['operation']??'catalog';$id=(int)$device['id'];
        $all_photos=array_key_exists('include_all_photos',$input)?!empty($input['include_all_photos']):null;
        if ($action==='catalog') {
            try {$plan=self::export_plan($device,$all_photos);$version=$plan['export_version'];$error='';}catch(RuntimeException $e){$version='';$error=$e->getMessage();}
            $rows=self::history($id);$present=$rows && is_file(HPADS_USB_Batches::directory().'/'.$rows[0]['file']);
            $usb=self::device_state('hive_usb_delivery_',$device);$installed=$usb['installed']??[];$known=array_column($rows,'id');
            $needs=!$present || !$version || ($rows[0]['export_version']??'')!==$version;
            $status=!empty($installed['export'])&&!in_array($installed['export'],$known,true)?'Installed version unavailable':(!$rows||!$present?'Export required':($needs?'Update available':(($installed['published_playlist_fingerprint']??'')===($plan['published_playlist_fingerprint']??'')?'Current':'Update available')));
            $current=self::published_playlist_versions($device);
            $catalog=['device'=>$id,'title'=>$device['title'],'content_version'=>self::version($device),'published_playlist_fingerprint'=>$plan['published_playlist_fingerprint']??'','published_playlists'=>$plan['published_playlists']??[],'current_published_playlists'=>$current,'placement_ids'=>$plan['placement_ids']??[],'filters'=>$plan['filters']??[],'latest_export_id'=>$rows[0]['id']??'','installed_export_id'=>$installed['export']??'','status'=>$status,'export_version'=>$version,
                'photo_coverage'=>$plan['photo_coverage']??null,'usb_delivery'=>$usb,'box_delivery'=>self::device_state('hive_delivery_state_',$device),'needs_generation'=>$needs,'error'=>$error,
                'history'=>array_map(function($row)use($id,$actor){unset($row['file']);if(isset($actor['user']))$row['download_nonce']=wp_create_nonce('hive_export_'.$id);return $row;},$rows)];
            if (isset($actor['user'])) {
                $ids=array_column($current,'playlist_id');
                foreach ($rows as $row) { $ids=array_merge($ids,array_column($row['published_playlists']??[],'playlist_id')); }
                foreach (HPADS_Core::ids($ids) as $playlist_id) {
                    $playlist=HPADS_Core::get($playlist_id,'playlist');
                    if (HPADS_Core::can($playlist)) { $catalog['playlist_names'][$playlist_id]=$playlist['title']; }
                }
            }
            return $catalog;
        }
        if ($action==='plan') {
            $plan=self::export_plan($device,$all_photos);
            $data=['actor'=>$actor,'device'=>$id,'export_version'=>$plan['export_version'],'content_version'=>$plan['content_version'],
                'published_playlist_fingerprint'=>$plan['published_playlist_fingerprint'],'published_playlists'=>$plan['published_playlists'],'placement_ids'=>$plan['placement_ids'],'filters'=>$plan['filters'],
                'folder'=>$plan['folder'],'count'=>count($plan['slides']),'created_at'=>gmdate('c'),'expires'=>time()+3600,'id'=>bin2hex(random_bytes(16))];
            $plan['created_at']=$data['created_at'];$plan['export_id']=$data['id'];
            return ['plan'=>$plan,'ticket'=>self::sign($data),'chunk_bytes'=>self::CHUNK];
        }
        if ($action==='receipt') {
            if(!isset($actor['writer']))throw new RuntimeException('Writer credentials are required for a USB write receipt.');
            $row=self::record($id,$input['export']??'');
            if(!in_array($input['state']??'', ['downloaded','installed','failed'],true) || !hash_equals($row['sha256'],(string)($input['sha256']??'')))throw new RuntimeException('Invalid export receipt.');
            $file_count=absint($input['file_count']??0);
            if(($input['state']==='installed'&&($file_count<1||$file_count>100))||($input['state']!=='installed'&&$file_count>100))throw new RuntimeException('Invalid verified file count.');
            if($input['state']==='installed'&&!empty($row['file_count'])&&$file_count!==(int)$row['file_count'])throw new RuntimeException('The verified file count does not match the selected export.');
            $directory=HPADS_USB_Batches::directory();$lock=fopen($directory.'/export-device-'.$id.'.lock','c');
            if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);throw new RuntimeException('A device delivery update is active. Retry the report.');}
            try {
                $key='hive_usb_delivery_'.$id;$state=self::device_state('hive_usb_delivery_',$device);
                $observed=['export'=>$row['id'],'content_version'=>$row['content_version'],'published_playlist_fingerprint'=>$row['published_playlist_fingerprint']??'','published_playlists'=>$row['published_playlists']??[],'placement_ids'=>$row['placement_ids']??[],'export_fingerprint'=>$row['export_fingerprint']??($row['export_version']??''),'writer'=>$actor['writer'],'at'=>gmdate('c')];
                if($input['state']==='installed')$observed['file_count']=$file_count;
                // Failed or downloaded updates never replace the last verified physical-write report.
                $state[$input['state']]=$observed;$state['last_state']=$input['state'];
                $state['location_id']=(int)$device['parent_id'];$state['company_id']=HPADS_Core::company($device);
                if(!update_option($key,$state,false) && get_option($key)!==$state)throw new RuntimeException('Could not save the delivery report.');
                return ['ok'=>true];
            }finally{flock($lock,LOCK_UN);fclose($lock);}
        }
        if ($action==='download') {
            $row=self::record($id,$input['export']??'');$path=HPADS_USB_Batches::directory().'/'.$row['file'];
            if (!is_file($path)) throw new RuntimeException('The saved export is unavailable. Generate it again.');
            return ['path'=>$path,'row'=>$row];
        }
        if (!in_array($action,['chunk','finish'],true)) throw new RuntimeException('Unknown delivery action.');
        $data=self::verify($input['ticket']??'',$actor);
        if ($data['device']!==$id) throw new RuntimeException('Wrong export device.');
        $directory=HPADS_USB_Batches::directory();$path=$directory.'/upload-'.$data['id'].'.part';
        $lock=fopen($directory.'/export-device-'.$id.'.lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) {if($lock)fclose($lock);throw new RuntimeException('Another transfer is active for this device. Try again.');}
        try {
            if ($action==='chunk') {
                $raw=base64_decode($input['data']??'',true);$offset=$input['offset']??null;
                if (!is_string($raw) || strlen($raw)<1 || strlen($raw)>self::CHUNK || !is_int($offset) || $offset<0 || $offset+strlen($raw)>HPADS_USB_Batches::LIMIT) throw new RuntimeException('Invalid export chunk.');
                $file=fopen($path,'c+b');if (!$file) throw new RuntimeException('Private upload storage is unavailable.');
                try {
                    chmod($path,0600);$size=fstat($file)['size'];
                    if ($size===$offset) {if(fseek($file,$offset)!==0 || fwrite($file,$raw)!==strlen($raw) || !fflush($file))throw new RuntimeException('Could not save the upload chunk.');}
                    elseif ($size===$offset+strlen($raw)) {fseek($file,$offset);if(fread($file,strlen($raw))!==$raw)throw new RuntimeException('Upload retry did not match.');}
                    else throw new RuntimeException('Upload position changed. Generate again.');
                    return ['received'=>$offset+strlen($raw)];
                } finally {fclose($file);}
            }
            // A repeated finish after a lost response returns the exact immutable artifact.
            foreach(self::history($id) as $row) if($row['id']===$data['id'])return $row;
            if (!is_file($path) || filesize($path)!==($input['bytes']??0) || !hash_equals(hash_file('sha256',$path),(string)($input['sha256']??''))) throw new RuntimeException('Export size or checksum did not match.');
            $current=self::export_plan($device,!empty($data['filters']['include_all_photos']));
            if ($current['export_version']!==$data['export_version']) throw new RuntimeException('Published content changed during generation. Generate the updated export.');
            HPADS_USB_Batches::validate_zip($path,[$data['folder']=>$data['count']]);
            $zip=new ZipArchive();$zip->open($path);$metadata=null;
            try {for($i=0;$i<$zip->numFiles;$i++) {$name=$zip->getNameIndex($i);$value=$zip->getFromIndex($i);if($name==='adpoc-export.json'){$metadata=json_decode($value,true);continue;}if(substr($value,0,2)!=="\xff\xd8" || substr($value,-2)!=="\xff\xd9")throw new RuntimeException('Export contains an invalid JPEG.');}}finally{$zip->close();}
            if(!is_array($metadata)||($metadata['schema']??0)!==1||($metadata['export_id']??'')!==$data['id']||($metadata['device_id']??0)!==$id||($metadata['content_version']??'')!==$data['content_version']||($metadata['created_at']??'')!==$data['created_at']||($metadata['export_fingerprint']??'')!==$data['export_version']||($metadata['published_playlist_fingerprint']??'')!==$data['published_playlist_fingerprint']||($metadata['published_playlists']??[])!==$data['published_playlists']||($metadata['playlist_ids']??[])!==array_values(array_unique(array_column($data['published_playlists'],'playlist_id')))||($metadata['published_version_ids']??[])!==array_values(array_unique(array_column($data['published_playlists'],'published_version_id')))||($metadata['placement_ids']??[])!==$data['placement_ids']||($metadata['filters']??[])!==$data['filters'])throw new RuntimeException('Export manifest does not match the published playlist version.');
            $rows=self::history($id);
            if ($rows && $rows[0]['export_version']===$data['export_version'] && is_file($directory.'/'.$rows[0]['file'])) {unlink($path);return $rows[0];}
            $name='device-'.$id.'-'.$data['id'].'.zip';
            if (!rename($path,$directory.'/'.$name)) throw new RuntimeException('Could not save the completed export.');
            $row=['id'=>$data['id'],'device_id'=>$id,'folder'=>$data['folder'],'content_version'=>$data['content_version'],'published_playlist_fingerprint'=>$data['published_playlist_fingerprint'],'published_playlists'=>$data['published_playlists'],'placement_ids'=>$data['placement_ids'],'filters'=>$data['filters'],'export_fingerprint'=>$data['export_version'],'export_version'=>$data['export_version'],'file_count'=>$data['count'],
                'location_id'=>(int)$device['parent_id'],'company_id'=>HPADS_Core::company($device),'created_at'=>$data['created_at'],'bytes'=>$input['bytes'],'sha256'=>$input['sha256'],'file'=>$name];
            array_unshift($rows,$row);
            if (!update_option('hive_exports_'.$id,$rows,false)) {unlink($directory.'/'.$name);throw new RuntimeException('Could not record the completed export.');}
            return $row;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    static function ajax() {
        check_ajax_referer('hive_delivery','nonce');
        try {
            $raw=wp_unslash($_POST['request']??'');if(!is_string($raw)||strlen($raw)>400000)throw new RuntimeException('Delivery request is too large.');
            $input=json_decode($raw,true);
            if(!is_array($input))throw new RuntimeException('Invalid delivery request.');
            if(($input['operation']??'')==='download')throw new RuntimeException('Use the saved export download link.');
            wp_send_json_success(self::operate($input,['user'=>get_current_user_id()]));
        }catch(RuntimeException $e){wp_send_json_error(['message'=>$e->getMessage()],400);}
    }
    static function writer($request) {
        try {
            if(strlen($request->get_body())>400000)throw new RuntimeException('Delivery request is too large.');
            $input=$request->get_json_params();if(!is_array($input))throw new RuntimeException('Invalid delivery request.');
            $writer=$request->get_param('_hpads_usb_writer');$location=absint($request->get_url_params()['location']);
            $device=HPADS_Core::get(absint($input['device']??0),'device');
            if(!$device || (int)$device['parent_id']!==$location)throw new RuntimeException('Wrong device location.');
            $result=self::operate($input,['writer'=>(int)$writer['id']]);
            if(($input['operation']??'')==='download')return self::stream($result['path'],$result['row']);
            return rest_ensure_response($result);
        }catch(RuntimeException $e){return HPADS_Core::error($e->getMessage(),400);}
    }
    static function stream($path,$row) {
        $file=@fopen($path,'rb');if(!$file)throw new RuntimeException('The saved export is no longer available. Choose a retained export.');
        header('Content-Type: application/zip');header('Content-Length: '.fstat($file)['size']);header('Cache-Control: private, no-store');
        $folder=preg_match('/^TV-[0-9]{2}$/iD',$row['folder'])?strtolower($row['folder']):'tv';
        $name=$folder.' - '.substr($row['id'],0,12).'.zip';
        header('Content-Disposition: attachment; filename="'.$name.'"');
        fpassthru($file);fclose($file);exit;
    }
    static function admin_download() {
        $id=absint($_GET['device']??0);check_admin_referer('hive_export_'.$id);
        try {$result=self::operate(['device'=>$id,'operation'=>'download','export'=>sanitize_text_field($_GET['export']??'')],['user'=>get_current_user_id()]);self::stream($result['path'],$result['row']);}
        catch(RuntimeException $e){wp_die(esc_html($e->getMessage()),'', ['response'=>403]);}
    }
    static function page() {
        $device=HPADS_Core::get(absint($_GET['device']??0),'device');
        if(!$device || !HPADS_Core::can($device,true))wp_die('You cannot manage this device.','',['response'=>403]);
        $writer=HPADS_USB_Writer::is_writer($device);
        $devices=$writer?array_values(array_filter(HPADS_USB_Export::devices(),function($d)use($device){return in_array((int)$d['parent_id'],array_column(HPADS_USB_Writer::authorized_locations($device),'id'),true);})):[$device];
        echo '<div class="wrap"><h1>'.esc_html($device['title']).'</h1><nav class="nav-tab-wrapper"><a class="nav-tab" href="'.esc_url(HPADS_Admin::url('device',$device['id'])).'">Device</a><a class="nav-tab nav-tab-active">USB exports</a></nav><div id="hive-delivery">';
        if($writer){echo '<p><label for="hive-location">Location</label><br><select id="hive-location">';$locations=HPADS_USB_Writer::authorized_locations($device);foreach($locations as $l)echo '<option value="'.(int)$l['id'].'">'.esc_html($l['venue_name'].' / '.$l['name']).'</option>';echo '</select></p>';}
        echo '<p><label for="hive-export-device">Device</label><br><select id="hive-export-device">';
        if($writer)echo '<option value="all">All devices at selected location</option>';
        foreach($devices as $d)echo '<option data-location="'.(int)$d['parent_id'].'" value="'.(int)$d['id'].'">'.esc_html($d['title']).'</option>';
        echo '</select></p><p><label><input type="checkbox" id="hive-include-all-photos"> Include every photo</label><br><span class="description">Adds slides when the weighted rotation would otherwise leave out photos from an album or ad rotation.</span></p><button type="button" class="button button-primary" id="hive-generate">Generate updated export</button><p id="hive-delivery-status" role="status"></p><div id="hive-export-history"></div></div></div>';
    }
    static function heartbeat($device,$body) {
        $state=['state'=>'not_reported','seen_at'=>time(),'location_id'=>(int)$device['parent_id'],'company_id'=>HPADS_Core::company($device)];
        $input=$body['delivery']??[];if(!is_array($input))$input=[];
        foreach(['downloaded_version','installed_version'] as $field)if(preg_match('/^[a-f0-9]{64}$/D',(string)($input[$field]??'')))$state[$field]=$input[$field];
        if(in_array($input['state']??'', ['current','downloaded','failed','pending'],true))$state['state']=$input['state'];
        if($state['state']==='current' && empty($state['installed_version']))$state['state']='pending';
        $state['error']=substr(sanitize_text_field($input['error']??''),0,160);
        $desired=self::version($device);
        if($state['state']==='current' && ($state['installed_version']??'')!==$desired)$state['state']='pending';
        update_option('hive_delivery_state_'.$device['id'],$state,false);
        return ['desired_version'=>$desired,'desired_playlist_versions'=>self::published_playlist_versions($device),'update_required'=>($state['installed_version']??'')!==$desired,'playlist_url'=>rest_url('adpoc/v1/devices/'.$device['id'].'/playlist')];
    }
    static function cleanup() {
        try {$dir=HPADS_USB_Batches::directory();foreach(glob($dir.'/upload-*.part')?:[] as $path)if(filemtime($path)<time()-7200)@unlink($path);}catch(RuntimeException $e){}
    }
}
