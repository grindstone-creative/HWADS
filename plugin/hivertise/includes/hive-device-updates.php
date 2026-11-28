<?php
if (!defined('ABSPATH')) { exit; }
/** Device-scoped controls over the existing signed updater. Never grants a new capability. */
final class HIVE_Device_Updates {
    static function init() { add_action('admin_post_hive_device_update',[__CLASS__,'save']); }
    static function allowed($device) {
        return is_user_logged_in() && HPADS_Player_Updates::owner() && $device && $device['kind']==='device' && HPADS_Core::can($device,true);
    }
    static function render($device) {
        if (!self::allowed($device)) { return ''; }
        if (HPADS_USB_Writer::is_writer($device)) { return '<section class="hive-updates"><h2>Hive device software</h2><p>This USB Writer uses its station installer. Playback-device packages cannot be installed on a Writer.</p></section>'; }
        $id=(int)$device['id'];$state=HPADS_Player_Updates::device($id);$report=$state['report']??[];
        $ready=!empty($device['data']['enabled']) && !empty($report['ready']) && ($report['updater_protocol']??0)===1 && time()-(int)($state['seen_at']??0)<180;
        $pending=!empty($state['command']) && !in_array($state['status']??'',['completed','failed','rolled_back','expired','cancelled'],true) && (($state['status']??'')==='scheduled'||($state['command']['expires_at']??0)>time());
        ob_start();echo '<section class="hive-updates" id="hive-device-updates"><h2>Hive device software</h2><p>Use this page on your phone or sign in here on the Hive device itself. Installation runs on the selected device.</p>';
        echo '<p><strong>'.esc_html($device['title']).'</strong> · Installed: '.esc_html($report['installed_version']??'Not reported').'</p><p role="status">'.esc_html(in_array($state['status']??'',['','idle'],true)?($ready?'Ready for updates':'Waiting for device connection'):HPADS_Player_Updates::status_label($state['status'])).' '.esc_html($state['message']??'').'</p>';
        $notice=get_transient('hive_device_notice_'.get_current_user_id().'_'.$id);if($notice){delete_transient('hive_device_notice_'.get_current_user_id().'_'.$id);echo '<p role="alert">'.esc_html($notice).'</p>';}
        if (!$ready) { echo '<p>The device has not reported a ready updater recently. For initial setup, download the setup kit below and open it on the Hive device. Existing installations must reconnect before updating.</p>'; }
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hive_device_update"><input type="hidden" name="device_id" value="'.$id.'">';wp_nonce_field('hive_device_update_'.$id);
        echo '<label>Software release <select name="release"><option value="">Choose release</option>';
        foreach(array_reverse(HPADS_Player_Updates::releases()) as $rid=>$release){echo '<option value="'.esc_attr($rid).'">'.esc_html($release['version']).'</option>';}
        echo '</select></label><div class="hive-update-actions"><button name="operation" value="install" '.disabled(!$ready||$pending,true,false).'>Install now</button><button name="operation" value="next_boot" '.disabled(!$ready||$pending||empty($report['startup_updates_v1'])||empty($report['staged_updates_v1']),true,false).'>Install on next startup</button></div>';
        if(($state['status']??'')==='scheduled'){echo '<button name="operation" value="cancel">Cancel pending update</button>';}
        if($ready && !$pending && !empty($report['rollback_available'])){echo '<button name="operation" value="rollback">Restore previous release</button>';}
        echo '<hr><h3>Initial setup on this Hive device</h3><p>Select an uploaded release, download the kit, extract it on the Hive device and open <strong>Start Hive Setup</strong>. Enter the device key in the local setup window. The kit contains no device key. A supported desktop with the required playback components must already be available.</p><button name="operation" value="setup">Download initial setup kit</button><hr><label>Upload a Hive device software ZIP <input type="file" name="package" accept=".zip"></label><button name="operation" value="upload">Upload release</button><p>Uploading stores a release; it does not install it. Refresh this page to see the latest installation report.</p></form></section>';
        return ob_get_clean();
    }
    static function perform($id,$operation,$release='',$upload=null) {
        $device=HPADS_Core::get($id,'device');
        if (!self::allowed($device) || HPADS_USB_Writer::is_writer($device)) { return HPADS_Core::error('You cannot install playback software on this device.',403); }
        if ($operation==='upload') { return HPADS_Player_Updates::import($upload); }
        if ($operation==='setup') { return self::setup($device,$release); }
        if ($operation==='cancel') { return HPADS_Player_Updates::cancel($id); }
        if (!in_array($operation,['install','next_boot','rollback'],true)) { return HPADS_Core::error('Choose an update action.'); }
        if($operation==='rollback'){$release=HPADS_Player_Updates::device($id)['report']['previous_release_id']??'';}
        return HPADS_Player_Updates::queue($id,$release,$operation==='rollback',$operation==='next_boot'?'next_boot':false);
    }
    static function setup($device,$rid) {
        if(!self::allowed($device)||HPADS_USB_Writer::is_writer($device)){return HPADS_Core::error('Setup is not available.',403);}
        if(empty($device['data']['enabled']))return HPADS_Core::error('Enable this Hive device before preparing setup.');
        $release=HPADS_Player_Updates::releases()[$rid]??null;if(!$release)return HPADS_Core::error('Choose an uploaded release first.');
        $uploads=wp_upload_dir();$path=$uploads['basedir'].'/hwads-player-updates/'.$rid.'.zip';
        if(!preg_match('/^[a-f0-9]{64}$/D',$rid)||!is_file($path)||!hash_equals($release['sha256'],hash_file('sha256',$path)))return HPADS_Core::error('The stored release failed verification. Upload it again.');
        $valid=HPADS_Player_Updates::validate_zip($path);if(is_wp_error($valid))return $valid;
        $site=site_url('/');if(wp_parse_url($site,PHP_URL_SCHEME)!=='https')return HPADS_Core::error('Initial setup requires an HTTPS site.');
        require_once ABSPATH.'wp-admin/includes/file.php';
        $temp=wp_tempnam('hive-setup');$zip=new ZipArchive();if($zip->open($temp,ZipArchive::OVERWRITE)!==true){@unlink($temp);return HPADS_Core::error('Could not prepare setup.');}
        $zip->addFile($path,'Hive Setup/runtime.zip');
        foreach(['hive_setup.py','Start Hive Setup.sh','Start Hive Setup.desktop','README.txt'] as $file){$zip->addFile(dirname(__DIR__).'/setup/'.$file,'Hive Setup/'.$file);$zip->setExternalAttributesName('Hive Setup/'.$file,ZipArchive::OPSYS_UNIX,(in_array($file,['Start Hive Setup.sh','Start Hive Setup.desktop'],true)?0100700:0100600)<<16);}
        $zip->addFromString('Hive Setup/setup.json',wp_json_encode(['site_url'=>untrailingslashit($site),'device_id'=>(int)$device['id'],'title'=>$device['title'],'sha256'=>$release['sha256'],'version'=>$release['version']]));$zip->close();return $temp;
    }
    static function save() {
        $id=absint($_POST['device_id']??0);$device=HPADS_Core::get($id,'device');if(!self::allowed($device)){wp_die('Device update access denied.','HIVE',['response'=>403]);}
        check_admin_referer('hive_device_update_'.$id);$operation=sanitize_key($_POST['operation']??'');$upload=null;
        if($operation==='upload'){$file=$_FILES['package']??[];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??'')){wp_die('Choose a software ZIP within the upload limit.','HIVE',['response'=>400]);}$upload=$file['tmp_name'];}
        $result=self::perform($id,$operation,sanitize_text_field(wp_unslash($_POST['release']??'')),$upload);
        if($operation==='setup'&&!is_wp_error($result)){nocache_headers();header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="hive-device-'.$id.'-setup.zip"');header('Content-Length: '.filesize($result));readfile($result);unlink($result);exit;}
        set_transient('hive_device_notice_'.get_current_user_id().'_'.$id,is_wp_error($result)?$result->get_error_message():($operation==='upload'?'Release uploaded. Select it to install or prepare initial setup.':'Request accepted. Waiting for the Hive device to report progress.'),120);
        wp_safe_redirect(HPADS_Device_QR::url($id).'#hive-device-updates');exit;
    }
}
