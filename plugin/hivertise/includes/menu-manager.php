<?php
if (!defined('ABSPATH')) exit;
/** Same-site Menu Manager bridge. Published PNGs become ordinary immutable local media. */
final class HPADS_Menu_Manager {
    static $updating=false;
    static function init() {
        add_action('init',function(){if(!wp_next_scheduled('hivertise_menu_refresh'))wp_schedule_event(time()+3600,'hourly','hivertise_menu_refresh');});
        add_action('hivertise_ad_approval_changed',[__CLASS__,'approved']);
        add_action('hivertise_menu_refresh',[__CLASS__,'refresh']);
        add_action('hpm_menu_published',[__CLASS__,'published'],10,2);
        add_action('wp_ajax_hivertise_menu_block',[__CLASS__,'ajax']);
        add_action('admin_enqueue_scripts',function(){if(!function_exists('get_current_screen')||!get_current_screen()||get_current_screen()->post_type!=='hpads_placement')return;wp_enqueue_script('hivertise-menu-block',plugins_url('assets/menu-manager.js',HPADS_FILE),['hwads-native'],HPADS_VERSION,true);wp_localize_script('hivertise-menu-block','HivertiseMenu',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hivertise_menu_block')]);});
    }
    static function menus() {
        if(!function_exists('hpm_published_tv_asset')||!function_exists('hpm_raw_state'))return [];
        $state=maybe_unserialize(hpm_raw_state());$out=[];
        foreach($state['menus']??[] as $menu){$outputs=[];foreach(['landscape','portrait'] as $output)if(($a=hpm_published_tv_asset($menu['id'],$output)) && [$a['width'],$a['height']]===($output==='portrait'?[1080,1920]:[1920,1080]))$outputs[]=$output;if($outputs)$out[]=['id'=>$menu['id'],'name'=>$menu['name'],'outputs'=>$outputs];}return $out;
    }
    static function ingest($menu,$output,$owner) {
        if(!in_array($output,['landscape','portrait'],true))return HPADS_Core::error('Choose a supported menu output.');
        if(!function_exists('hpm_published_tv_asset'))return HPADS_Core::error('Activate Menu Manager to choose a published menu.');
        $asset=hpm_published_tv_asset($menu,$output);if(!$asset)return HPADS_Core::error('This published menu has no matching output.');
        $base=realpath(wp_get_upload_dir()['basedir']);$path=realpath($asset['path']);$dimensions=$output==='portrait'?[1080,1920]:[1920,1080];$info=$path?@getimagesize($path):false;
        if(!$base||!$path||!str_starts_with($path,trailingslashit($base).'hpm-revisions/')||!is_file($path)||!is_readable($path)||!$info||$info[2]!==IMAGETYPE_PNG||[$info[0],$info[1]]!==$dimensions||filesize($path)>wp_max_upload_size())return HPADS_Core::error('Menu output is missing, invalid or exceeds the upload limit.');
        $identity=hash('sha256',$menu.':'.$asset['revision'].':'.$output.':'.$owner.':'.hash_file('sha256',$path));
        $existing=get_posts(['post_type'=>'attachment','post_status'=>'inherit','numberposts'=>1,'fields'=>'ids','meta_key'=>'_hivertise_menu_identity','meta_value'=>$identity]);
        if($existing&&is_readable(get_attached_file($existing[0]))&&hash_file('sha256',get_attached_file($existing[0]))===hash_file('sha256',$path))return ['attachment_id'=>(int)$existing[0],'menu_id'=>$menu,'output'=>$output,'revision'=>$asset['revision']];
        if(!add_option('hivertise_menu_copy_'.$identity,time(),'','no'))return HPADS_Core::error('This menu output is being copied. Try again.',409);
        $attachment=0;$file=null;
        try {
            $file=wp_upload_bits(sanitize_file_name('menu-'.$menu.'-'.$asset['revision'].'-'.$output.'.png'),null,file_get_contents($path));if($file['error'])return HPADS_Core::error($file['error']);
            $attachment=wp_insert_attachment(['post_title'=>'Menu '.$menu.' · '.$asset['revision'].' · '.$output,'post_mime_type'=>'image/png','post_status'=>'inherit'],$file['file'],0,true);if(is_wp_error($attachment))return $attachment;
            require_once ABSPATH.'wp-admin/includes/image.php';wp_update_attachment_metadata($attachment,wp_generate_attachment_metadata($attachment,$file['file']));
            update_post_meta($attachment,'_hpads_owner',$owner);update_post_meta($attachment,'_hivertise_menu_identity',$identity);update_post_meta($attachment,'_hivertise_menu_source',['menu_id'=>$menu,'output'=>$output,'revision'=>$asset['revision'],'owner'=>$owner]);
            return ['attachment_id'=>(int)$attachment,'menu_id'=>$menu,'output'=>$output,'revision'=>$asset['revision']];
        } finally { delete_option('hivertise_menu_copy_'.$identity);if(is_wp_error($attachment)&&!empty($file['file']))wp_delete_file($file['file']); }
    }
    static function prepare($in,$record,$data) {
        if(!array_key_exists('menu_id',$in)) { if($record&&!empty($data['menu_binding'])&&(int)$data['attachment_id']!==(int)$record['data']['attachment_id'])unset($data['menu_binding']);return $data; }
        $menu=is_string($in['menu_id'])?sanitize_key($in['menu_id']):'';
        if(!$menu){unset($data['menu_binding']);return $data;}
        $output=$in['menu_output']??'';if(!in_array($output,['landscape','portrait'],true))return HPADS_Core::error('Choose a menu output.');
        $source=get_post_meta($data['attachment_id'],'_hivertise_menu_source',true);$owner=$data['owner_type'].':'.$data['owner_id'];
        if(!is_array($source)||$source['menu_id']!==$menu||$source['output']!==$output||$source['owner']!==$owner)return HPADS_Core::error('Use + Menu Block to copy the published output for this owner.');
        $data['menu_binding']=['menu_id'=>$menu,'output'=>$output,'revision'=>$source['revision'],'by'=>get_current_user_id()];return $data;
    }
    static function approved($id) {
        $ad=HPADS_Core::get($id,'creative');if(!$ad||empty($ad['data']['menu_binding'])||!empty($ad['data']['slot_library']))return;
        $actor=get_current_user_id();wp_set_current_user((int)$ad['data']['menu_binding']['by']);
        try {
            $pid=(int)($ad['data']['rotation_id']??0);if(!$pid||!HPADS_Workflow::can_ad($ad,true)||HPADS_View_As::state())return;
            HPADS_Playlist_Limits::locked($pid,function()use($pid,$ad){
                global $wpdb;$p=HPADS_Core::get($pid,'playlist');if(!$p||!HPADS_Core::can($p,true)||empty($p['data']['published_version'])||!HPADS_Workflow::approved($ad,(int)$p['parent_id']))return;
                $manifest=HPADS_Core::version($p['data']['published_version']);if(!$manifest)return;$changed=false;
                foreach($manifest['items'] as &$item){if((int)($item['placement_id']??0)!==(int)$ad['id']||(int)($item['placement_revision']??0)===(int)$ad['data']['content_revision'])continue;
                    $d=$ad['data'];$replacement=HPADS_Core::publication_item($ad,['duration'=>$d['duration']??null,'start'=>$d['start']??'','end'=>$d['end']??''],$p,HPADS_Core::get($p['parent_id'],'location'));if(is_wp_error($replacement))return;
                    $replacement['landing']['links']=HPADS_Landing_Links::snapshot($replacement);$item=$replacement;$changed=true;
                }unset($item);if(!$changed)return;unset($manifest['version_id']);$manifest['published_at']=gmdate('c');
                $wpdb->query('START TRANSACTION');if(!$wpdb->insert(HPADS_Core::table(true),['playlist_id'=>$pid,'manifest'=>wp_json_encode($manifest),'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>get_current_user_id()])){$wpdb->query('ROLLBACK');return;}
                $d=$p['data'];$d['published_version']=(int)$wpdb->insert_id;$result=HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$d,$pid,$p['revision']);$wpdb->query(is_wp_error($result)?'ROLLBACK':'COMMIT');
            });
        } finally {wp_set_current_user($actor);}
    }
    static function refresh() {
        foreach(HPADS_Core::entity_ids('creative') as $id)self::approved($id);
        foreach(self::menus() as $menu){$a=hpm_published_tv_asset($menu['id'],$menu['outputs'][0]);if($a)self::published($menu['id'],$a['revision']);}
    }
    static function published($menu,$revision) {
        if(self::$updating)return;self::$updating=true;$actor=get_current_user_id();
        try { foreach(HPADS_Core::entity_ids('creative') as $id) {
            $ad=HPADS_Core::get($id,'creative');$binding=$ad['data']['menu_binding']??null;if(!$binding||$binding['menu_id']!==$menu||$binding['revision']===$revision||!empty($ad['data']['archived']))continue;
            wp_set_current_user((int)$binding['by']);if(HPADS_View_As::state()||!HPADS_Workflow::can_ad($ad,true))continue;
            $owner=implode(':',HPADS_Workflow::owner_ref($ad));$asset=self::ingest($menu,$binding['output'],$owner);if(is_wp_error($asset)){update_post_meta(HPADS_Storage::post_id($id),'_hivertise_menu_error',$asset->get_error_message());continue;}
            $d=$ad['data'];$d['attachment_id']=$asset['attachment_id'];$d['menu_binding']['revision']=$asset['revision'];$d['content_revision']=(int)($d['content_revision']??1)+1;$d['state']='draft';$d['submission_revision']=0;$d['reviews']=[];$d['manager_review']=[];$d['approved_locations']=[];unset($d['approval_override']);
            // A background integration never inherits the Menu Manager publisher's approval bypass.
            $saved=HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$d,$id,$ad['revision']);if(is_wp_error($saved)){update_post_meta(HPADS_Storage::post_id($id),'_hivertise_menu_error',$saved->get_error_message());continue;}$ad=HPADS_Core::get($id,'creative');delete_post_meta(HPADS_Storage::post_id($id),'_hivertise_menu_error');
            foreach(HPADS_Core::entity_ids('playlist') as $pid){$p=HPADS_Core::get($pid,'playlist');if(!HPADS_Playlist_Manager::applies($p)||!HPADS_Playlist_Manager::can_manage($p))continue;
                $entries=HPADS_Playlist_Manager::entries($p);$changed=false;foreach($entries as &$entry)if((int)($entry['creative_id']??0)===$id){$entry['pending_id']=$id;$entry['pending_revision']=$d['content_revision'];$entry['pending_by']=get_current_user_id();$changed=true;}unset($entry);if($changed)HPADS_Playlist_Manager::save($p,$entries);
            }
            global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT r.* FROM '.HPADS_Ad_Slots::table().' r INNER JOIN '.HPADS_Ad_Slots::table('approvals').' a ON r.approval_id=a.id WHERE a.ad_id=%d AND r.status=%s',$id,'active'),ARRAY_A);
            foreach($rows??[] as $row)if(HPADS_Slot_Editor::can_manage($row)){$fresh=HPADS_Core::get($id,'creative');HPADS_Slot_Editor::choose((int)$row['id'],$id,(int)$fresh['data']['content_revision'],(int)$fresh['revision'],HPADS_Slot_Editor::token($row));}
            $ad=HPADS_Core::get($id,'creative');$submitted=HPADS_Approvals::submit($ad);if(!is_wp_error($submitted))$ad=HPADS_Core::get($id,'creative');HPADS_Ad_Slots::capture_approved($ad);self::approved($id);
        } } catch(Throwable $error) { /* Menu publication remains valid even when delivery needs retry. */ update_option('hivertise_menu_bridge_error','Menu delivery could not complete. Reconnect the menu in its placement editor.',false); }
        finally {wp_set_current_user($actor);self::$updating=false;}
    }
    static function orientation($value='') {return in_array($value,['horizontal','vertical'],true)?$value:'horizontal';}
    static function fits($ad,$orientation) {
        $d=$ad['data'];$orientation=self::orientation($orientation);if(($d['orientation']??'')!==$orientation||empty($d['attachment_id']))return false;
        if(!empty($d['menu_binding'])&&function_exists('hpm_published_tv_asset')&&!hpm_published_tv_asset($d['menu_binding']['menu_id'],$d['menu_binding']['output']))return false;
        return $orientation==='vertical'?($d['height']??0)>($d['width']??0):($d['width']??0)>($d['height']??0);
    }
    static function ajax() {
        check_ajax_referer('hivertise_menu_block','nonce');$id=absint($_POST['id']??0);$ad=$id?HPADS_Core::get($id,'creative'):null;
        if(!current_user_can('hpads_access')||!current_user_can('upload_files')||HPADS_View_As::state()||($id?!$ad||!HPADS_Workflow::can_ad($ad,true):!HPADS_Admin::can_add('creative')))wp_send_json_error(['message'=>'Placement access required.'],403);
        $owner=sanitize_text_field(wp_unslash($_POST['owner']??''));$owners=HPADS_Ads::owners(true);if(!isset($owners[$owner]))wp_send_json_error(['message'=>'Choose an authorized owner.'],403);
        $result=self::ingest(sanitize_key(wp_unslash($_POST['menu']??'')),sanitize_key(wp_unslash($_POST['output']??'')),$owner);if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],400);
        $result['url']=wp_get_attachment_url($result['attachment_id']);$result['width']=$result['output']==='portrait'?1080:1920;$result['height']=$result['output']==='portrait'?1920:1080;wp_send_json_success($result);
    }
    static function box($post) {
        $ad=HPADS_Post_Types::record($post->ID);if($ad&&!HPADS_Workflow::can_ad($ad,true))return;$binding=$ad['data']['menu_binding']??[];$menus=self::menus();
        if($ad&&($error=get_post_meta($post->ID,'_hivertise_menu_error',true)))echo '<p class="notice notice-warning inline">'.esc_html($error).' The last approved slide is retained. Failed imports retry through WordPress scheduled tasks.</p>';
        echo '<div id="hivertise-menu-block" data-record="'.(int)($ad['id']??0).'"><button type="button" class="button" data-menu-open>+ Menu Block</button><div data-menu-controls hidden><p><label>Published menu <select data-menu-select>';foreach($menus as $m)echo '<option value="'.esc_attr($m['id']).'" data-outputs="'.esc_attr(wp_json_encode($m['outputs'])).'">'.esc_html($m['name']).'</option>';echo '</select></label></p><p><label>Menu output <select data-menu-output><option value="landscape">1920 × 1080 landscape</option><option value="portrait">1080 × 1920 portrait</option></select></label></p><button type="button" class="button" data-menu-use>Use published menu image</button></div><input type="hidden" name="hwads[menu_id]" value="'.esc_attr($binding['menu_id']??'').'"><input type="hidden" name="hwads[menu_output]" value="'.esc_attr($binding['output']??'landscape').'"><p data-menu-status role="status">'.esc_html($binding?'Linked to '.$binding['menu_id'].' · '.$binding['output'].' · '.$binding['revision']:'Choose a published menu; Save Draft only changes this placement draft.').'</p><button type="button" class="button-link" data-menu-disconnect>Disconnect menu updates</button><p>Published menu revisions follow Hivertise approval rules. The last approved slide keeps playing while a replacement is pending.</p></div>';
    }
}
