<?php
if (!defined('ABSPATH')) exit;
/** Explicit per-ad draft editing. Never receives or saves landing fields. */
final class HPADS_Quick_Ad_Editor {
    const FIELDS=['title','active','duration','start','end','link_url','qr_enabled','transition_in','transition_out'];
    static function init(){
        add_action('admin_menu',function(){if(HPADS_Admin::can_section('creative'))add_submenu_page('hpads-dashboard','Quick Ad Editor','Quick Ad Editor','hpads_access','hivertise-quick-ads',[__CLASS__,'page']);},40);
        add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
        add_action('wp_ajax_hivertise_quick_ads',[__CLASS__,'ajax']);
    }
    static function allowed($ad){return $ad&&!HPADS_Placements::is_template($ad)&&HPADS_Ad_Trash::available($ad)&&empty($ad['data']['archived'])&&HPADS_Workflow::can_ad($ad,true)&&current_user_can('edit_post',HPADS_Storage::post_id($ad['id']));}
    static function locations($ad){$ids=HPADS_Core::ids($ad['data']['locations']??[]);$p=HPADS_Core::get($ad['data']['rotation_id']??0,'playlist');if($p)$ids[]=(int)$p['parent_id'];return array_values(array_unique($ids));}
    static function card($ad){
        $d=$ad['data'];$aid=(int)($d['attachment_id']??0);$video=strpos((string)get_post_mime_type($aid),'video/')===0;
        return ['id'=>(int)$ad['id'],'revision'=>(int)$ad['revision'],'title'=>$ad['title'],'active'=>!empty($d['active']),'duration'=>$d['duration']??'','start'=>HPADS_Core::local_value($d['start']??''),'end'=>HPADS_Core::local_value($d['end']??''),'link_url'=>$d['link_url']??'','qr_enabled'=>!empty($d['qr_enabled']),'transition_in'=>$d['transition_in']??'none','transition_out'=>$d['transition_out']??'none','preview'=>wp_get_attachment_url($aid)?:'','thumbnail'=>get_the_post_thumbnail_url(HPADS_Storage::post_id($ad['id']),'medium')?:($video?'':wp_get_attachment_image_url($aid,'medium')),'video'=>$video,'content_only'=>HPADS_Content_Access::designer()||(!HPADS_Placements::author_owner(...HPADS_Workflow::owner_ref($ad))&&HPADS_Content_Access::grant($ad,true)),'edit'=>HPADS_Native_Editor::url('hpads_placement',$ad['id']),'locations'=>self::locations($ad)];
    }
    static function save($id,$revision,$changes){
        $ad=HPADS_Core::get($id,'creative');if(!self::allowed($ad))return HPADS_Core::error('Ad unavailable for your account.',403);
        if((int)$revision!==(int)$ad['revision'])return HPADS_Core::error('This ad changed elsewhere. Your edits are still here. Reload this ad to review the current version before saving.',409);
        if(!is_array($changes)||array_diff(array_keys($changes),self::FIELDS))return HPADS_Core::error('Unsupported ad fields.',400);
        foreach($changes as $value)if(!is_scalar($value)&&$value!==null)return HPADS_Core::error('Invalid ad field.',400);
        $limited=HPADS_Content_Access::designer()||(!HPADS_Placements::author_owner(...HPADS_Workflow::owner_ref($ad))&&HPADS_Content_Access::grant($ad,true));
        if($limited){$current=self::card($ad);foreach(['active','duration','start','end'] as $key)if(array_key_exists($key,$changes)&&(string)$changes[$key] !== (string)$current[$key])return HPADS_Core::error('Playlist managers control Active, duration and schedule.',403);}
        foreach(['active','qr_enabled'] as $key)if(isset($changes[$key])&&!is_bool($changes[$key]))return HPADS_Core::error('Invalid switch value.',400);
        if(isset($changes['duration'])&&$changes['duration']!==''&&(!preg_match('/^[0-9]+$/D',(string)$changes['duration'])||(int)$changes['duration']<1||(int)$changes['duration']>3600))return HPADS_Core::error('Image duration must be 1–3600 seconds or blank.',400);
        if(!empty($changes['link_url'])&&!preg_match('~^https?://~i',$changes['link_url']))return HPADS_Core::error('Use an HTTP or HTTPS destination.',400);
        $input=$ad['data'];$input['title']=$ad['title'];$input['start']=HPADS_Core::local_value($input['start']??'');$input['end']=HPADS_Core::local_value($input['end']??'');
        $input=array_merge($input,$changes,['id'=>$id,'revision'=>$revision,'owner'=>implode(':',HPADS_Workflow::owner_ref($ad)),'record_type'=>'placement','_local_dates'=>1]);
        // Never accept an attachment/file upload through the settings endpoint.
        if(!empty($_FILES))return HPADS_Core::error('Upload files using Add ads.',400);
        return HPADS_Placements::save($input);
    }
    static function reply($value){if(is_wp_error($value)){$data=$value->get_error_data();$status=is_array($data)?($data['status']??400):(is_int($data)?$data:400);wp_send_json_error(['message'=>$value->get_error_message()],$status);}wp_send_json_success($value);}
    static function ajax(){
        check_ajax_referer('hivertise_quick_ads','nonce');nocache_headers();
        if(!current_user_can('hpads_access')||HPADS_View_As::state())self::reply(HPADS_Core::error('Exit role preview and use an authorized account.',403));
        $op=sanitize_key($_POST['operation']??'');
        if($op==='list'){$out=[];foreach(HPADS_Core::all('creative') as $ad)if(self::allowed($ad)){$c=self::card($ad);$out[]=['id'=>$c['id'],'title'=>$c['title'],'thumbnail'=>$c['thumbnail'],'video'=>$c['video'],'locations'=>$c['locations']];}self::reply($out);}
        $id=absint($_POST['id']??0);
        if($op==='get'){$ad=HPADS_Core::get($id,'creative');self::reply(self::allowed($ad)?self::card($ad):HPADS_Core::error('Ad unavailable for your account.',403));}
        if($op==='save'){$changes=json_decode(wp_unslash($_POST['changes']??''),true);$result=self::save($id,absint($_POST['revision']??0),$changes);if(is_wp_error($result))self::reply($result);self::reply(self::card(HPADS_Core::get($result,'creative')));}
        if($op==='upload'){
            if(!HPADS_Ad_Slots::enabled()||!HPADS_Admin::can_add('creative')||!current_user_can('upload_files'))self::reply(HPADS_Core::error('Ad-library uploads are unavailable for your account.',403));
            $owner=sanitize_text_field(wp_unslash($_POST['owner']??''));$owners=HPADS_Ads::owners(true);if(!isset($owners[$owner]))self::reply(HPADS_Core::error('Choose an authorized owner.',403));
            $lid=absint($_POST['location']??0);if($lid&&!HPADS_Core::can(HPADS_Core::get($lid,'location')))self::reply(HPADS_Core::error('Location unavailable.',403));
            [$owner_type,$owner_id]=explode(':',$owner);if($lid&&!HPADS_Ad_Slots::owner_location_allowed($owner_type,(int)$owner_id,$lid))self::reply(HPADS_Core::error('This owner is not authorized for the selected location.',403));
            $title=sanitize_text_field(wp_unslash($_POST['title']??''));$result=HPADS_Placements::save(['title'=>$title,'owner'=>$owner,'record_type'=>'placement','locations'=>$lid?[$lid]:[],'active'=>true,'orientation'=>'auto','description'=>'','duration'=>'','_local_dates'=>1]);
            if(is_wp_error($result))self::reply($result);self::reply(self::card(HPADS_Core::get($result,'creative')));
        }
        self::reply(HPADS_Core::error('Unknown editor action.',400));
    }
    static function assets(){if(($_GET['page']??'')!=='hivertise-quick-ads')return;wp_enqueue_style('hivertise-quick-ads',plugins_url('assets/quick-ads.css',HPADS_FILE),[],HPADS_VERSION);wp_enqueue_script('hivertise-quick-ads',plugins_url('assets/quick-ads.js',HPADS_FILE),[],HPADS_VERSION,true);wp_localize_script('hivertise-quick-ads','HivertiseQuickAds',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hivertise_quick_ads'),'maxBytes'=>wp_max_upload_size(),'timezone'=>wp_timezone_string()]);}
    static function page(){
        if(!HPADS_Admin::can_section('creative')||HPADS_View_As::state())wp_die('Use an authorized account outside role preview.');
        echo '<div class="wrap" id="hivertise-quick-ads"><h1>Quick Ad Editor</h1><p>Edit basic settings here. Use the individual ad editor for landing content. Avoid editing the same ad in both places. Each selection loads fresh saved data; saving affects only the selected ad and does not publish it.</p><div class="hq-toolbar"><label>Location <select data-location><option value="0">All accessible locations</option>';foreach(HPADS_Core::all('location') as $l)echo '<option value="'.(int)$l['id'].'">'.esc_html($l['title']).'</option>';echo '</select></label><label>Find ad <input type="search" data-search></label><button type="button" class="button" data-refresh>Refresh list</button></div><p data-status role="status">Loading ads…</p><div class="hq-workspace"><div class="hq-preview" data-preview>Select an ad.</div><section class="hq-settings"><h2 data-heading>Ad settings</h2><form data-form hidden>';
        foreach(['title'=>'Ad name','duration'=>'Seconds override','start'=>'Start','end'=>'End','link_url'=>'External URL'] as $key=>$label){$type=['duration'=>'number','start'=>'datetime-local','end'=>'datetime-local','link_url'=>'url'][$key]??'text';echo '<p><label>'.esc_html($label).'<input name="'.$key.'" type="'.$type.'" '.($key==='title'?'required maxlength="200"':'').($key==='duration'?' min="1" max="3600"':'').'></label></p>';}
        foreach(['active'=>'Active','qr_enabled'=>'Show QR code'] as $key=>$label)echo '<p><label><input type="checkbox" name="'.$key.'"> '.esc_html($label).'</label></p>';
        foreach(['transition_in'=>'Entrance','transition_out'=>'Exit'] as $key=>$label){echo '<p><label>'.$label.'<select name="'.$key.'">';foreach(HPADS_Placements::TRANSITIONS as $value=>$text)echo '<option value="'.esc_attr($value).'">'.esc_html($text).'</option>';echo '</select></label></p>';}
        echo '<p class="description">Timezone: '.esc_html(wp_timezone_string()).'. Videos play full length. Saving follows normal approval rules; existing live versions remain unchanged.</p><div class="hq-toolbar hq-actions"><button class="button button-primary" type="submit">Save ad</button><button class="button" type="button" data-reload>Reload selected ad</button><a class="button" data-full target="_blank" rel="noopener">Open individual editor</a></div></form></section></div><div class="hq-strip" data-strip aria-label="Ads"></div><section class="hq-upload"><h2>Add ads</h2><label>Owner <select data-owner>';foreach(HPADS_Ads::owners(true) as $key=>$name)echo '<option value="'.esc_attr($key).'">'.esc_html($name).'</option>';echo '</select></label><p>New files become separate draft ads. They are not automatically assigned to slots or published. Selected Location supplies the new ad location; choose All for an unassigned draft.</p><button class="button hq-drop" type="button" data-drop>Drop images or videos here, or click to choose files</button><input type="file" data-files multiple hidden accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"><p class="description">Maximum per file: '.esc_html(size_format(wp_max_upload_size())).'. Non-landscape/portrait media may require orientation selection in the individual editor.</p><ol data-upload-results></ol></section><dialog data-dialog aria-labelledby="hq-dialog-title"><h2 id="hq-dialog-title">Unsaved ad changes</h2><p>Save your changes before continuing?</p><div class="hq-toolbar"><button class="button button-primary" data-save-continue>Save and continue</button><button class="button" data-discard>Discard</button><button class="button" data-stay>Stay</button></div></dialog></div>';
    }
}
