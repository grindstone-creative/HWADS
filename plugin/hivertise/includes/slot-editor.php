<?php
if(!defined('ABSPATH'))exit;
/** Native playlist management: immutable approved creatives and separate pending replacements. */
final class HPADS_Slot_Editor {
    static $activating=false;
    static function init(){
        add_action('wp_ajax_hwads_slot_editor',[__CLASS__,'ajax']);
        add_action('show_user_profile',[__CLASS__,'profile']);add_action('edit_user_profile',[__CLASS__,'profile']);
        add_action('personal_options_update',[__CLASS__,'save_profile']);add_action('edit_user_profile_update',[__CLASS__,'save_profile']);
    }
    static function profile($user){if(!HPADS_Workflow::global_admin())return;echo '<h2>Hivertise playlist permissions</h2><p><label><input type="checkbox" name="hwads_slot_reorder" value="1" '.checked($user->has_cap('hpads_reorder_slots'),true,false).'> Allow this user to reorder Ad Slots in playlists they can access.</label></p>';wp_nonce_field('hwads_slot_reorder','hwads_slot_reorder_nonce');}
    static function save_profile($uid){if(!HPADS_Workflow::global_admin()||!current_user_can('edit_user',$uid)||empty($_POST['hwads_slot_reorder_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hwads_slot_reorder_nonce'])),'hwads_slot_reorder'))return;$u=get_userdata($uid);if($u){if(empty($_POST['hwads_slot_reorder']))$u->remove_cap('hpads_reorder_slots');else $u->add_cap('hpads_reorder_slots');}}
    static function token($r){return hash('sha256',implode('|',[$r['status'],$r['approval_id'],$r['assignment_id'],$r['pending_token']??'']));}
    static function can_reorder($p){return !HPADS_View_As::state()&&HPADS_Core::can($p)&&(current_user_can('hpads_reorder_slots')||HPADS_Core::can($p,true)&&(HPADS_Workflow::global_admin()||current_user_can('hpads_account_manager')||current_user_can('hpads_admin')));}
    static function can_manage($r){if(!$r)return false;$p=HPADS_Core::get($r['playlist_id'],'playlist');return !HPADS_View_As::state()&&HPADS_Core::can($p)&&($r['status']??'')==='active'&&(($bounds=HPADS_Credits::bounds($r))&&$bounds['end']>time())&&(HPADS_Ad_Slots::may_manage_advertiser($r['advertiser_id'])||HPADS_Core::can($p,true)&&(HPADS_Workflow::global_admin()||current_user_can('hpads_account_manager')||current_user_can('hpads_admin')));}
    static function can_use($ad,$r){
        if(!$ad||(class_exists('HPADS_Ad_Trash')&&!HPADS_Ad_Trash::available($ad))||!empty($ad['data']['archived'])||!HPADS_Ad_Slots::library($ad)||HPADS_Placements::is_template($ad)||!HPADS_Workflow::can_ad($ad))return false;
        [$type,$owner]=HPADS_Workflow::owner_ref($ad);
        $access=HPADS_Workflow::team_owns($type,$owner)||HPADS_Content_Access::grant($ad,false);
        return $access&&($type==='advertiser'?HPADS_Ad_Slots::location_allowed($owner,$r['location_id']):$type==='company'&&(int)$owner===(int)HPADS_Core::get($r['location_id'],'location')['parent_id']);
    }
    static function rows($playlist,$date){$window=HPADS_Credits::day($date);if(!$window)return null;$rows=HPADS_Credits::inventory($playlist);if($rows===null)return null;$out=array_values(array_filter($rows,function($r)use($window){$bounds=HPADS_Credits::bounds($r);return $bounds&&HPADS_Credits::overlaps($bounds,$window)&&($r['status']!=='held'||(int)$r['hold_until']>time());}));usort($out,fn($a,$b)=>[(int)($a['sort_order']?:$a['slot_no']),(int)$a['slot_no']]<=>[(int)($b['sort_order']?:$b['slot_no']),(int)$b['slot_no']]);return $out;}
    static function render($p,$managed=false){
        if(!HPADS_Core::can($p))return;
        wp_enqueue_script('hwads-slot-editor',plugins_url('assets/slot-editor.js',HPADS_FILE),['hwads-overlays'],HPADS_VERSION,true);
        wp_enqueue_style('hwads-slot-editor',plugins_url('assets/slot-editor.css',HPADS_FILE),[],HPADS_VERSION);
        wp_localize_script('hwads-slot-editor','HivertiseSlots',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hwads_slot_editor'),'playlist'=>(int)$p['id'],'can_configure'=>HPADS_Core::can($p,true),'managed'=>$managed,'action'=>$managed?'hivertise_playlist_manager':'hwads_slot_editor']);
        $date=isset($_GET['hivertise_date'])&&HPADS_Credits::parse_date($_GET['hivertise_date'])?$_GET['hivertise_date']:wp_date('Y-m-d');
        echo '<div id="hivertise-slot-editor"><div class="hivertise-slot-toolbar"><label>View reservations on <input type="date" data-date value="'.esc_attr($date).'"></label><button type="button" class="button" data-load>Show Ad Slots</button></div><div class="hivertise-slot-toolbar" data-playlist-tools hidden><button type="button" class="button button-primary" data-bulk-open>Add multiple ads</button></div><div class="hivertise-slot-preview" data-preview></div><p data-selection></p><div class="hivertise-slot-strip" data-strip></div><p data-capacity></p><div class="hivertise-slot-toolbar"><button type="button" class="button button-primary" data-choose hidden>Choose an ad</button><button type="button" class="button" data-move="-1" hidden>← Move</button><button type="button" class="button" data-move="1" hidden>Move →</button><button type="button" class="button" data-remove hidden>Remove ad</button><a class="button" data-edit hidden>Edit ad</a></div><p class="description" data-pending></p><p role="status" data-status>Loading Ad Slots…</p>';
        ?>
        <dialog data-picker aria-labelledby="hivertise-picker-title">
            <header class="hivertise-picker-header">
                <div class="hivertise-picker-title">
                    <h2 id="hivertise-picker-title">Choose an Ad for this Ad Slot</h2>
                    <button type="button" class="button" data-close>Close</button>
                </div>
                <div class="hivertise-picker-filters">
                    <label>Search ads <input type="search" data-search autofocus></label>
                    <label>Output <select data-orientation><option value="horizontal">Landscape · 16:9</option><option value="vertical">Portrait · 9:16</option></select></label>
                    <label>Approval <select data-filter><option value="approved">Approved</option><option value="all">All statuses</option></select></label>
                    <label>Sort by <select data-sort><option value="name">Name</option><option value="id">ID</option></select></label>
                </div>
            </header>
            <div class="hivertise-picker-list" role="region" aria-label="Available ads" tabindex="0">
                <table class="widefat striped">
                    <thead><tr><th scope="col">Preview</th><th scope="col">Name</th><th scope="col">ID</th><th scope="col">Location status</th><th scope="col">Actions</th></tr></thead>
                    <tbody data-choices></tbody>
                </table>
            </div>
            <footer class="hivertise-picker-footer">
                <p data-picker-status role="status" hidden></p>
                <div class="hivertise-picker-bulk" data-bulk hidden>
                    <button type="button" class="button" data-select-visible>Select all visible approved ads</button>
                    <span data-bulk-count aria-live="polite">0 selected</span>
                    <button type="button" class="button button-primary" data-bulk-add disabled>Add selected ads</button>
                </div>
            </footer>
        </dialog>
        </div>
        <?php
        if(!$managed)HPADS_Slot_Commerce::playlist_panel($p);
    }
    static function payload($p,$month){
        $rows=self::rows($p['id'],$month);if($rows===null)return HPADS_Core::error('Ad Slot inventory could not be read.',503);$occupied=[];$rank=[];$published=!empty($p['data']['published_version'])?HPADS_Core::version($p['data']['published_version']):null;$delivered=[];foreach($published['items']??[] as $entry)$delivered[(int)($entry['slot_reservation_id']??0)]=$entry;
        foreach($rows as $r){if($r['status']==='held'&&(int)$r['hold_until']<=time())continue;$occupied[(int)$r['slot_no']]=$r;$rank[(int)$r['slot_no']]=(int)($r['sort_order']?:$r['slot_no']);}
        $slots=[];for($n=1;$n<=HPADS_Playlist_Limits::cap($p);$n++){
            $r=$occupied[$n]??null;$a=$r&&!empty($r['approval_id'])?HPADS_Ad_Slots::approval($r['approval_id']):null;$item=$a?json_decode($a['manifest'],true):null;
            if($r&&isset($delivered[(int)$r['id']])&&($delivered[(int)$r['id']]['slot_assignment_id']??'')===$r['assignment_id'])$item=$delivered[(int)$r['id']];
            $item=HPADS_Playlist_QR_Preview::item($item,$published);
            $ad=$a?HPADS_Core::get($a['ad_id'],'creative'):null;$can=$r&&self::can_manage($r);$pending=$r&&!empty($r['pending_ad_id'])?HPADS_Core::get($r['pending_ad_id'],'creative'):null;
            $slots[]=['number'=>$n,'reservation'=>$r?(int)$r['id']:0,'token'=>$r?self::token($r):'','reserved'=>(bool)$r,'held'=>$r&&$r['status']==='held','manage'=>(bool)$can,'rank'=>$rank[$n]??$n,'item'=>$item,'ad_id'=>$a?(int)$a['ad_id']:0,'edit'=>$ad&&HPADS_Workflow::can_ad($ad,true)?HPADS_Admin::url('creative',$ad['id']):'','thumbnail'=>$item&&strpos($item['mime']??'','image/')===0?$item['url']:($ad&&$a&&(int)($ad['data']['content_revision']??1)===(int)$a['revision']?wp_get_attachment_image_url(get_post_thumbnail_id(HPADS_Storage::post_id($ad['id'])),'medium'):''),'period'=>$r?wp_date('M j, Y',HPADS_Credits::bounds($r)['start']).' → '.wp_date('M j, Y',HPADS_Credits::bounds($r)['end']):'','pending'=>$pending&&$can?$pending['title'].' · revision '.(int)$r['pending_revision']:''];
        }
        usort($slots,fn($a,$b)=>[$a['rank'],$a['number']]<=>[$b['rank'],$b['number']]);
        return ['slots'=>$slots,'reorder'=>self::can_reorder($p),'revision'=>(int)$p['revision']];
    }
    static function choices($r,$orientation='horizontal'){
        if(!self::can_manage($r))return HPADS_Core::error('This Ad Slot is outside your management access.',403);
        global $wpdb;$out=[];
        foreach(HPADS_Core::all('creative') as $ad){if(!self::can_use($ad,$r))continue;$rev=(int)($ad['data']['content_revision']??1);$context=HPADS_Approvals::context($ad,(int)$r['location_id']);$stored=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.HPADS_Ad_Slots::table('approvals').' WHERE ad_id=%d AND revision=%d AND location_id=%d',$ad['id'],$rev,$r['location_id']));
            if(!$stored||!HPADS_Menu_Manager::fits($ad,$orientation))continue;
            $status=$stored?'approved':($context['status']==='pending'?'pending':'draft');$submit=HPADS_Workflow::can_ad($ad,true);if(!$stored&&!$submit)continue;
            $out[]=['id'=>(int)$ad['id'],'revision'=>$rev,'record_revision'=>(int)$ad['revision'],'title'=>$ad['title'],'status'=>$status,'label'=>$stored?'Approved':$context['label'],'thumbnail'=>wp_get_attachment_image_url(get_post_thumbnail_id(HPADS_Storage::post_id($ad['id']))?:$ad['data']['attachment_id'],'medium')?:'','can_submit'=>$submit];
        }return $out;
    }
    static function choose($id,$adid,$revision,$record_revision,$expected,$orientation=null){
        $r=HPADS_Ad_Slots::get($id);$ad=HPADS_Core::get($adid,'creative');$month=$r?HPADS_Credits::bounds($r):null;
        if(!$r||!$month||$month['end']<=time()||!self::can_manage($r)||!self::can_use($ad,$r)||!HPADS_Ad_Slots::location_allowed($r['advertiser_id'],$r['location_id']))return HPADS_Core::error('Choose an accessible ad and a valid reserved Ad Slot.',403);
        if(!hash_equals(self::token($r),(string)$expected)||(int)$ad['data']['content_revision']!==$revision||(int)$ad['revision']!==$record_revision)return HPADS_Core::error('The ad or Ad Slot changed. Reload the picker.',409);
        global $wpdb;$approval=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.HPADS_Ad_Slots::table('approvals').' WHERE ad_id=%d AND revision=%d AND location_id=%d',$adid,$revision,$r['location_id']));
        if($orientation!==null&&(!$approval||!HPADS_Menu_Manager::fits($ad,$orientation)))return HPADS_Core::error('Choose an approved ad with a matching output.',403);
        if($approval)return HPADS_Ad_Slots::assign($id,$approval,true,$expected);
        if(!HPADS_Workflow::can_ad($ad,true))return HPADS_Core::error('You may not submit this draft.',403);
        $targets=HPADS_Core::ids($ad['data']['locations']??[]);if(!in_array((int)$r['location_id'],$targets,true)){
            $d=$ad['data'];$d['locations'][]=(int)$r['location_id'];$saved=HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$d,$ad['id'],$ad['revision']);if(is_wp_error($saved))return $saved;$ad=HPADS_Core::get($adid,'creative');
        }
        $context=HPADS_Approvals::context($ad,(int)$r['location_id']);
        if($context['status']!=='pending'){$submitted=HPADS_Approvals::submit($ad);if(is_wp_error($submitted))return $submitted;}
        $queued=HPADS_Ad_Slots::locked(function()use($id,$adid,$revision,$expected) {
            global $wpdb;
            $r=HPADS_Ad_Slots::get($id);
            $current=HPADS_Playlist_Limits::fresh($adid,'creative');
            if (!$r || !hash_equals(self::token($r),(string)$expected) || !self::can_manage($r) ||
                !self::can_use($current,$r) || (int)$current['data']['content_revision']!==$revision) {
                return HPADS_Core::error('The ad or Ad Slot changed. Reload and select it again.',409);
            }
            $token=wp_generate_uuid4();
            if ($wpdb->update(HPADS_Ad_Slots::table(),['pending_ad_id'=>$adid,'pending_revision'=>$revision,
                'pending_by'=>get_current_user_id(),'pending_token'=>$token],['id'=>$id,'pending_token'=>$r['pending_token']])!==1) {
                return HPADS_Core::error('Could not save the pending replacement.',503);
            }
            HPADS_Ad_Slots::audit($id,'replacement_requested',['ad_id'=>$adid,'revision'=>$revision]);
            return true;
        });
        if(!is_wp_error($queued))self::activate_pending($adid);return $queued;
    }
    static function activate_pending($adid=0){
        if(self::$activating||!HPADS_Ad_Slots::enabled())return;self::$activating=true;$actor=get_current_user_id();
        try{global $wpdb;$sql='SELECT * FROM '.HPADS_Ad_Slots::table()." WHERE status='active' AND pending_ad_id>0";if($adid)$sql.=$wpdb->prepare(' AND pending_ad_id=%d',$adid);$rows=$wpdb->get_results($sql,ARRAY_A);
            foreach($rows?:[] as $r){$user=get_userdata((int)$r['pending_by']);if(!$user)continue;wp_set_current_user($user->ID);$record=HPADS_Core::get($r['pending_ad_id'],'creative');if(!$record||!self::can_use($record,$r)||!self::can_manage($r))continue;$ad=HPADS_Approvals::approved_version($record,(int)$r['location_id'],(int)$r['pending_revision']);if(!$ad)continue;
                $approval=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.HPADS_Ad_Slots::table('approvals').' WHERE ad_id=%d AND revision=%d AND location_id=%d',$r['pending_ad_id'],$r['pending_revision'],$r['location_id']));if(!$approval){$approval=HPADS_Ad_Slots::capture($ad,(int)$r['location_id']);if(is_wp_error($approval))continue;}if($approval)HPADS_Ad_Slots::assign((int)$r['id'],(int)$approval,true,self::token($r));
            }
        }finally{wp_set_current_user($actor);self::$activating=false;}
    }
    static function reorder($p,$month,$ids){
        if(!self::can_reorder($p))return HPADS_Core::error('You may not reorder this playlist.',403);
        return HPADS_Ad_Slots::locked(function()use($p,$month,$ids){global $wpdb;$rows=self::rows($p['id'],$month);if($rows===null)return HPADS_Core::error('Ad Slot inventory unavailable.',503);$expected=array_map('intval',array_column($rows,'id'));$actual=array_map('intval',$ids);$a=$actual;$b=$expected;sort($a);sort($b);if($a!==$b||count($actual)!==count(array_unique($actual)))return HPADS_Core::error('Ad Slots changed. Reload before reordering.',409);
            $wpdb->query('START TRANSACTION');foreach($actual as $i=>$id)if($wpdb->update(HPADS_Ad_Slots::table(),['sort_order'=>$i+1],['id'=>$id])===false){$wpdb->query('ROLLBACK');return HPADS_Core::error('Could not save Ad Slot order.',503);}$wpdb->query('COMMIT');$published=HPADS_Ad_Slots::publish($p['id']);if(is_wp_error($published)){foreach($rows as $row)$wpdb->update(HPADS_Ad_Slots::table(),['sort_order'=>$row['sort_order']],['id'=>$row['id']]);return $published;}return true;});
    }
    static function ajax(){
        check_ajax_referer('hwads_slot_editor','nonce');if(!current_user_can('hpads_access'))wp_send_json_error(['message'=>'Access denied.'],403);
        $p=HPADS_Core::get(absint($_POST['playlist']??0),'playlist');$month=sanitize_text_field(wp_unslash($_POST['date']??$_POST['month']??''));$window=HPADS_Credits::day($month);if(!HPADS_Ad_Slots::playlist($p)||!HPADS_Core::can($p)||!$window)wp_send_json_error(['message'=>'Playlist unavailable.'],403);
        $op=sanitize_key($_POST['operation']??'load');$id=absint($_POST['reservation']??0);$r=$id?HPADS_Ad_Slots::get($id):null;if($id&&(!$r||(int)$r['playlist_id']!==(int)$p['id']||!HPADS_Credits::overlaps(HPADS_Credits::bounds($r),$window)))wp_send_json_error(['message'=>'Ad Slot outside this playlist or selected date.'],403);
        if(HPADS_View_As::state()&&!in_array($op,['load','choices'],true))wp_send_json_error(['message'=>'Role preview is read-only.'],403);
        if($op==='choices')$result=self::choices($r,HPADS_Menu_Manager::orientation($_POST['orientation']??''));
        elseif($op==='choose')$result=self::choose($id,absint($_POST['ad']??0),absint($_POST['revision']??0),absint($_POST['record_revision']??0),sanitize_text_field(wp_unslash($_POST['token']??'')),HPADS_Menu_Manager::orientation($_POST['orientation']??''));
        elseif($op==='remove')$result=HPADS_Ad_Slots::assign($id,0,true,sanitize_text_field(wp_unslash($_POST['token']??'')));
        elseif($op==='reorder')$result=self::reorder($p,$month,HPADS_Core::ids($_POST['order']??[]));
        elseif($op==='load')$result=true;else $result=HPADS_Core::error('Unknown operation.');
        if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],$result->get_error_data()['status']??400);
        if($op!=='choices')$result=self::payload(HPADS_Core::get($p['id'],'playlist'),$month);
        if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],503);wp_send_json_success($result);
    }
}
