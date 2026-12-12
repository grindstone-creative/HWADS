<?php
if (!defined('ABSPATH')) { exit; }
/** Legacy layout compatibility and explicitly optional landing-page builder editing. */
final class HPADS_Divi {
    private static $syncing=false;
    static function init() {
        add_action('save_post',[__CLASS__,'sync'],100,3);
        add_action('template_redirect',[__CLASS__,'protect'],-10);
        add_filter('wp_sitemaps_post_types',function($types){unset($types['hpads_template'],$types['hpads_placement'],$types['hpads_venue'],$types['hpads_location']);return $types;});
    }
    static function editor_enabled() { return self::available(); }
    static function editor_mode($in) {
        $mode=sanitize_key($in['landing_editor'] ?? (get_option('hpads_settings',[])['landing_editor'] ?? 'classic'));
        return in_array($mode,['classic','divi'],true)?$mode:HPADS_Core::error('Choose Classic Editor or Divi for landing-page editing.');
    }
    static function setting() {
        echo '<p>Ad landing pages use the standard WordPress editor. When Divi is installed, its normal builder controls are available for My Ads and My Ad Templates. Company and location profile pages can use Divi Theme Builder templates assigned to the Hivertise Venues and Locations post types. Add a Post Content module or the Hivertise profile shortcodes in Text modules. Existing ad layouts are preserved.</p>';
    }
    static function editor_url($pid) { return HIVE_URLs::query('et_fb','1',get_preview_post_link($pid)); }
    static function sync($pid,$post,$update) {
        if (HPADS_Native_Editor::working_copy_request()) { return; }
        if (!self::editor_enabled() || self::$syncing || HPADS_Native_Editor::$writing || !in_array($post->post_type,self::types(),true) || !empty($_POST['hwads_native_nonce']) || wp_is_post_revision($pid) || wp_is_post_autosave($pid) || !current_user_can('edit_post',$pid) || HPADS_View_As::state()) { return; }
        $r=HPADS_Post_Types::record($pid);
        if (!$r || !HPADS_Workflow::can_ad($r,true) || (($r['data']['description'] ?? '')===$post->post_content && $r['title']===$post->post_title)) { return; }
        $d=$r['data'];$d['description']=$post->post_content;if(!has_shortcode($post->post_content,'hwads_ad_content'))$d['landing_text']='';$d['landing_layout_custom']=true;$d['content_revision']=(int)($d['content_revision'] ?? 0)+1;
        $d['state']='draft';$d['submission_revision']=0;$d['reviews']=[];$d['manager_review']=[];$d['approved_locations']=[];$d=HPADS_Approvals::authored($d,$r,$post->post_title);
        self::$syncing=true;
        try { $result=HPADS_Core::put('creative',$post->post_title,$r['parent_id'],$d,$r['id'],$r['revision']);if (is_wp_error($result)) { wp_die('The landing page changed in another tab. Reload before saving.','HIVE',['response'=>409]); } }
        finally { self::$syncing=false; }
        // Divi's backend builder saves the layout by AJAX before the parent form
        // submits. The parent form omits the body and still has its original revisions.
        if (doing_action('wp_ajax_et_fb_ajax_save') && absint($_POST['post_id']??0)===(int)$pid &&
            rest_sanitize_boolean($_POST['options']['conditional_tags']['is_bfb']??false) &&
            self::uses_builder($pid) && $r['title']===$post->post_title) {
            set_transient('hivertise_divi_layout_'.$r['id'],[
                'session'=>hash('sha256',wp_get_session_token()),
                'storage_revision'=>(int)$r['revision'],
                'content_revision'=>(int)($r['data']['content_revision']??1),
            ],5*MINUTE_IN_SECONDS);
        }
        HPADS_Approved_Playlist_Refresh::saved($result,$r,$d);
    }
    static function follows_layout_save($record,$raw) {
        if (($raw['et_pb_use_builder']??'')!=='on' || array_key_exists('content',$raw) || array_key_exists('post_content',$raw)) {
            return false;
        }
        $layout=get_transient('hivertise_divi_layout_'.$record['id']);
        // Only merge with the immediately preceding layout save from this login.
        // A concurrent change to the ad's other fields still triggers recovery.
        return $layout && $layout['session']===hash('sha256',wp_get_session_token()) &&
            $layout['storage_revision']===(int)($raw['hwads_revision']??0) &&
            $layout['storage_revision']+1===(int)$record['revision'] &&
            $layout['content_revision']===(int)($raw['hwads_content_revision']??0) &&
            $layout['content_revision']+1===(int)$record['data']['content_revision'];
    }
    // Read stored metadata independently of the admin-only builder UI override.
    static function stored_meta($pid,$key) { $all=get_post_meta($pid);return isset($all[$key][0])?maybe_unserialize($all[$key][0]):''; }
    static function uses_builder($pid) { return self::stored_meta($pid,'_et_pb_use_builder')==='on'; }
    static function custom_layout($id) {
        $pid=HPADS_Storage::post_id($id);$r=HPADS_Core::get($id);
        return self::uses_builder($pid) && (!get_post_meta($pid,'_hwads_divi_starter',true) || !empty($r['data']['landing_layout_custom']));
    }
    static function types() { return ['hpads_template','hpads_placement']; }
    static function available() { return function_exists('et_pb_is_pagebuilder_used') || defined('ET_BUILDER_VERSION'); }
    static function protect() {
        if(class_exists('HPADS_Native_Landing')&&HPADS_Native_Landing::$native_request&&!isset($_GET['et_fb'])){if(!empty($_GET['preview']))HPADS_Native_Landing::preview();return;}
        if (!is_singular(self::types())) { return; }$pid=get_queried_object_id();
        // Templates and actual front-end builder sessions remain private editing routes.
        if (!is_user_logged_in() || !current_user_can('edit_post',$pid)) { global $wp_query;$wp_query->set_404();status_header(404);nocache_headers();wp_die('Ad editing preview unavailable.','HIVE',['response'=>404]); }
        if (isset($_GET['et_fb']) && !self::editor_enabled()) { wp_safe_redirect(HIVE_URLs::query(['post'=>$pid,'action'=>'edit'],admin_url('post.php')));exit; }
        $record=HPADS_Post_Types::record($pid);if ($record) { HPADS_Landing_Layout::$context=HPADS_Landing_Layout::draft_item($record); }
        nocache_headers();header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex, nofollow');
    }
    static function copy_meta($source_id,$destination_id) {
        $source=HPADS_Storage::post_id($source_id);$destination=HPADS_Storage::post_id($destination_id);if (!$source || !$destination) { return; }
        foreach (['_et_pb_use_builder','_et_pb_page_layout','_et_pb_side_nav','_hwads_divi_starter'] as $key) { $value=self::stored_meta($source,$key);if ($value!=='') { update_post_meta($destination,$key,$value); } }
    }
    static function prepare_modules($content) {
        // Divi may defer module registration on requests whose published body
        // uses the builder but whose editable post currently uses plain text.
        if (!preg_match('/\[et_pb_[a-z0-9_]+(?:\s|\])/', $content) || shortcode_exists('et_pb_section')) { return; }
        if (function_exists('et_builder_init_global_settings')) { et_builder_init_global_settings(); }
        if (function_exists('et_builder_add_main_elements')) { et_builder_add_main_elements(); }
    }
    static function render($content,$id=0) {
        $pid=$id?HPADS_Storage::post_id($id):0;$original=$GLOBALS['post'] ?? null;
        if ($pid) { $p=get_post($pid);if ($p) { $p=clone $p;$p->post_content=$content;$GLOBALS['post']=$p;setup_postdata($p); } }
        try { self::prepare_modules($content);return apply_filters('the_content',$content); }
        finally { $GLOBALS['post']=$original;if ($original) { setup_postdata($original); } }
    }
}
