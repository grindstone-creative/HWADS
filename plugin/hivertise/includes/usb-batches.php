<?php
if (!defined('ABSPATH')) { exit; }

/** Private, replaceable USB batches. One published export per location. */
final class HPADS_USB_Batches {
    const LIMIT = 262144000;

    static function init() {
        add_action('wp_ajax_hpads_usb_send', [self::class,'upload']);
        add_action('admin_post_hpads_usb_latest', [self::class,'admin_download']);
        add_action('rest_api_init', function () {
            register_rest_route('adpoc/v1','/usb-writers/(?P<id>\d+)/locations/(?P<location>\d+)/batch',[
                'methods'=>'GET',
                'permission_callback'=>[HPADS_USB_Writer::class,'authenticate'],
                'callback'=>[self::class,'download'],
            ]);
        });
    }

    static function under($path,$directory) {
        $directory=rtrim($directory,DIRECTORY_SEPARATOR);
        return $path===$directory || strpos($path,$directory.DIRECTORY_SEPARATOR)===0;
    }

    static function directory() {
        $document=empty($_SERVER['DOCUMENT_ROOT']) ? false : realpath($_SERVER['DOCUMENT_ROOT']);
        $base=realpath(defined('HIVERTISE_USB_BATCH_DIR') ? HIVERTISE_USB_BATCH_DIR : sys_get_temp_dir());
        if (!$document || !$base || self::under($base,$document) || self::under($base,realpath(ABSPATH) ?: ABSPATH) ||
            self::under($base,realpath(WP_CONTENT_DIR) ?: WP_CONTENT_DIR)) {
            throw new RuntimeException('Configure HIVERTISE_USB_BATCH_DIR as an existing writable directory outside the website folders.');
        }
        // Use a deterministic private directory per WordPress installation.
        $site_key=(string)get_option('home')."\n".(string)get_current_blog_id();
        $directory=$base.'/hivertise-usb-'.substr(hash_hmac('sha256',$site_key,wp_salt('auth')),0,32);
        if ((!is_dir($directory) && !@mkdir($directory,0700) && !is_dir($directory)) ||
            is_link($directory) || !is_writable($directory) || (fileperms($directory)&0077)) {
            throw new RuntimeException('Private USB batch storage is unavailable.');
        }
        return $directory;
    }

    static function ticket($location,$folders,$devices=[]) {
        $value=wp_json_encode(['id'=>$location,'folders'=>$folders,'devices'=>$devices,'user'=>get_current_user_id(),'expires'=>time()+1800]);
        return base64_encode($value).'.'.hash_hmac('sha256',$value,wp_salt('auth'));
    }

    static function verify_ticket($ticket) {
        if (!is_string($ticket) || strlen($ticket)>4096) { return null; }
        [$encoded,$signature]=array_pad(explode('.',$ticket,2),2,'');
        $json=base64_decode($encoded,true);
        if ($json===false || !hash_equals(hash_hmac('sha256',$json,wp_salt('auth')),$signature)) { return null; }
        $data=json_decode($json,true);
        return (int)($data['user']??0)===get_current_user_id() && (int)($data['expires']??0)>=time() ? $data : null;
    }

    static function option($location) { return 'hpads_usb_batch_'.(int)$location; }

    static function admin_url($location,$device=0) {
        return HIVE_URLs::query(['action'=>'hpads_usb_latest', 'location'=>$location, 'device'=>$device,
            '_wpnonce'=>wp_create_nonce('hpads_usb_latest_'.$location.'_'.$device)], admin_url('admin-post.php'));
    }

    static function current_batch($location) {
        $batch = get_option(self::option($location), []);
        if (!preg_match('/^[a-f0-9]{32}$/D', $batch['id'] ?? '')) {
            return null;
        }
        $path = self::directory().'/'.$batch['id'].'.zip';
        return is_file($path) ? [$batch, $path] : null;
    }

    static function tv_archive($source, $folder) {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Downloading a TV ZIP requires PHP ZIP support.');
        }
        $input = new ZipArchive();
        if ($input->open($source, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The saved batch could not be opened.');
        }
        $temp = tempnam(dirname($source), 'tv-');
        $output = new ZipArchive();
        $parts = [];
        try {
            if (!$temp || $output->open($temp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The TV ZIP could not be prepared.');
            }
            for ($i = 0; $i < $input->numFiles; $i++) {
                $name = $input->getNameIndex($i);
                if (!preg_match('~^'.preg_quote($folder, '~').'/[0-9]{3}\.jpg$~D', $name)) {
                    continue;
                }
                $part = tempnam(dirname($source), 'slide-');
                if (!$part) { throw new RuntimeException('The TV ZIP could not be prepared.'); }
                $parts[] = $part;
                $stream = $input->getStream($name);
                $destination = @fopen($part, 'wb');
                try {
                    $expected = $input->statIndex($i)['size'];
                    if (!$stream || !$destination || stream_copy_to_stream($stream, $destination) !== $expected) {
                        throw new RuntimeException('A saved slide could not be read.');
                    }
                } finally {
                    if ($stream) { fclose($stream); }
                    if ($destination) { fclose($destination); }
                }
                if (!$output->addFile($part, $name)) {
                    throw new RuntimeException('A saved slide could not be added.');
                }
            }
            if (!$parts || !$output->close() || !($file = fopen($temp, 'rb'))) {
                throw new RuntimeException('The TV ZIP could not be prepared.');
            }
            return $file;
        } finally {
            unset($output);
            $input->close();
            foreach ($parts as $part) { @unlink($part); }
            if ($temp) { @unlink($temp); }
        }
    }

    static function admin_download() {
        $location = absint($_GET['location'] ?? 0);
        $device = absint($_GET['device'] ?? 0);
        check_admin_referer('hpads_usb_latest_'.$location.'_'.$device);
        $tv = $device ? HPADS_Core::get($device, 'device') : null;
        if (!HPADS_Core::can(HPADS_Core::get($location, 'location'), true) ||
            ($device && (!HPADS_Core::can($tv, true) || HPADS_USB_Writer::is_writer($tv) ||
                (int)$tv['parent_id'] !== $location))) {
            wp_die('You cannot download this saved USB ZIP.', '', ['response'=>403]);
        }
        $folder = '';
        try {
            $saved = self::current_batch($location);
            $folder = $device ? ($saved[0]['devices'][$device] ?? '') : '';
            $file = !$saved ? false : ($device ?
                (preg_match('/^TV-0[1-9]$/D', $folder) ? self::tv_archive($saved[1], $folder) : false) :
                @fopen($saved[1], 'rb'));
        } catch (RuntimeException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response'=>503]);
        }
        if (!$file) {
            wp_die('No saved ZIP is available. Use Send to USB writers to save a batch for this location.', '', ['response'=>404]);
        }
        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="'.($folder ?: 'hivertise-usb').'.zip"');
        header('Content-Length: '.fstat($file)['size']);
        fpassthru($file);
        fclose($file);
        exit;
    }

    static function admin_links($locations,$device=0) {
        $links = [];
        foreach ($locations as $location) {
            $id = (int)$location['id'];
            if (!HPADS_Core::can(HPADS_Core::get($id, 'location'), true)) {
                continue;
            }
            try {
                $saved = self::current_batch($id);
            } catch (RuntimeException $error) {
                continue;
            }
            if ($saved && (!$device || isset($saved[0]['devices'][$device]))) {
                $links[] = '<li><a href="'.esc_url(self::admin_url($id,$device)).'">'.($device ? 'Download this TV’s saved ZIP' : 'Download latest saved batch').'</a> — '.
                    esc_html($location['name']).'</li>';
            }
        }
        echo '<div class="hpads-usb-saved"><h3>Saved USB batches</h3>';
        echo $links ? '<ul>'.implode('', $links).'</ul>' : '<p>No saved USB batch is available.</p>';
        echo '</div>';
    }

    static function validate_zip($path,$folders) {
        if (!class_exists('ZipArchive')) { throw new RuntimeException('Sending batches requires the PHP ZIP extension.'); }
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::CHECKCONS)!==true) { throw new RuntimeException('Invalid export ZIP.'); }
        try {
            $expected=[];
            foreach ($folders as $folder=>$count) for ($i=1;$i<=$count;$i++) {
                $expected[sprintf('%s/%03d.jpg',$folder,$i)]=true;
            }
            $manifest=$zip->numFiles===count($expected)+1;
            if ((!$manifest && $zip->numFiles!==count($expected)) || !$expected) { throw new RuntimeException('Batch does not match the preview.'); }
            $manifest_seen=false;
            for ($i=0;$i<$zip->numFiles;$i++) {
                $file=$zip->statIndex($i);
                if($manifest && !$manifest_seen && $file && $file['name']==='adpoc-export.json' && $file['size']>0 && $file['size']<=65536 && $file['comp_method']===ZipArchive::CM_STORE){$manifest_seen=true;continue;}
                if (!$file || empty($expected[$file['name']]) || $file['size']<4 || $file['size']>20*1024*1024 ||
                    $file['comp_method']!==ZipArchive::CM_STORE || !empty($file['encryption_method'])) {
                    throw new RuntimeException('Batch contains an unexpected file.');
                }
                unset($expected[$file['name']]);
            }
            if($expected||($manifest&&!$manifest_seen))throw new RuntimeException('Batch does not match the preview.');
        } finally { $zip->close(); }
    }

    static function upload() {
        check_ajax_referer('hpads_usb_plan','nonce');
        $data=self::verify_ticket(wp_unslash($_POST['ticket']??''));
        $location=(int)($data['id']??0);
        if (!$location || !HPADS_Core::can(HPADS_Core::get($location,'location'),true)) {
            wp_send_json_error(['message'=>'Preview a single authorized location again before sending.'],403);
        }
        $file=$_FILES['batch']??[];
        if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'') ||
            !($size=filesize($file['tmp_name'])) || $size>self::LIMIT) {
            wp_send_json_error(['message'=>'The batch could not be uploaded. Check the hosting upload limit or try a smaller export.'],400);
        }
        try {
            self::validate_zip($file['tmp_name'],$data['folders']);
            $batch=self::store($location,$file['tmp_name'],$size,function($source,$destination) {
                return move_uploaded_file($source,$destination);
            }, $data['devices'] ?? []);
        } catch (RuntimeException $error) {
            wp_send_json_error(['message'=>$error->getMessage()],400);
        }
        unset($batch['devices']);
        wp_send_json_success($batch + ['admin_download_url'=>esc_url_raw(self::admin_url($location))]);
    }

    static function store($location,$source,$size,$move,$devices=[]) {
        $directory=self::directory();
        $lock=fopen($directory.'/location-'.(int)$location.'.lock','c');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) {
            if ($lock) { fclose($lock); }
            throw new RuntimeException('Another batch is being published. Try again shortly.');
        }
        $name=bin2hex(random_bytes(16));
        $path=$directory.'/'.$name.'.zip';
        try {
            if (!$move($source,$path) || !chmod($path,0600) || !($sha=hash_file('sha256',$path))) {
                throw new RuntimeException('Could not save the batch to private storage.');
            }
            $old=get_option(self::option($location),[]);
            $batch=['id'=>$name,'bytes'=>(int)$size,'sha256'=>$sha,'created_at'=>gmdate('c'),'devices'=>$devices];
            if (!update_option(self::option($location),$batch,false)) {
                throw new RuntimeException('Could not publish the batch.');
            }
            $path=null;
            if (preg_match('/^[a-f0-9]{32}$/D',$old['id']??'')) { @unlink($directory.'/'.$old['id'].'.zip'); }
            return $batch;
        } finally {
            if ($path && is_file($path)) { @unlink($path); }
            flock($lock,LOCK_UN);
            fclose($lock);
        }
    }

    static function download($request) {
        $writer=$request->get_param('_hpads_usb_writer');
        $location=absint($request->get_url_params()['location']??0);
        if (!in_array($location,array_column(HPADS_USB_Writer::authorized_locations($writer),'id'),true)) {
            return HPADS_Core::error('This writer is not authorized for that location.',403);
        }
        $batch=get_option(self::option($location),[]);
        if (!preg_match('/^[a-f0-9]{32}$/D',$batch['id']??'')) {
            return HPADS_Core::error('No batch has been sent for this location.',404);
        }
        try {
            $path=self::directory().'/'.$batch['id'].'.zip';
            if (!is_file($path)) { return HPADS_Core::error('The batch is unavailable. Send a fresh export.',404); }
        } catch (RuntimeException $error) {
            return HPADS_Core::error($error->getMessage(),503);
        }
        if (!$request->has_param('download')) {
            unset($batch['devices']);
            $response=new WP_REST_Response($batch);
            $response->header('Cache-Control','private, no-store');
            return $response;
        }
        if ($request->get_param('download')!==$batch['id']) {
            return HPADS_Core::error('Newer batch available. Refresh the batch list.',409);
        }
        $file=@fopen($path,'rb');
        if (!$file) { return HPADS_Core::error('The batch is unavailable. Refresh the batch list.',404); }
        $response=new WP_REST_Response(null);
        $response->header('Cache-Control','private, no-store');
        $response->header('Content-Type','application/zip');
        $response->header('Content-Length',(string)$batch['bytes']);
        $response->header('Content-Disposition','attachment; filename="hivertise-usb.zip"');
        add_filter('rest_pre_serve_request',function($served,$result,$current_request)use($file,$request) {
            if ($current_request!==$request) { return $served; }
            if (!$served && $request->get_method()!=='HEAD') { fpassthru($file); }
            fclose($file);
            return true;
        },10,3);
        return $response;
    }
}
