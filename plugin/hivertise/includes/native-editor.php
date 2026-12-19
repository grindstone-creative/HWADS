<?php
if (!defined('ABSPATH')) { exit; }
/** Real WordPress post editors; authored content stays in the native post body. */
final class HPADS_Native_Editor {
    const TYPES=['hpads_venue','hpads_location','hpads_device','hpads_advertiser','hpads_template','hpads_placement','hpads_playlist'];
    const CONFIG=['hpads_venue'=>'company','hpads_location'=>'location','hpads_device'=>'device','hpads_advertiser'=>'advertiser'];
    private const STALE_FORM='This form was based on an older saved revision.';
    private static $saved_ad=0;
    static $writing=false;
    static $review_forms=[];
    static function init() {
        add_action('load-post.php',[__CLASS__,'prepare_landing_editor']);
        add_action('edit_form_after_title',function($post){if($post->post_type==='hpads_playlist')self::preview_top($post);});
        add_action('after_setup_theme',function(){if(!current_theme_supports('post-thumbnails'))add_theme_support('post-thumbnails');elseif(!current_theme_supports('post-thumbnails','hpads_placement')||!current_theme_supports('post-thumbnails','hpads_template')){$support=get_theme_support('post-thumbnails');add_theme_support('post-thumbnails',array_values(array_unique(array_merge((array)($support[0]??[]),['hpads_placement','hpads_template']))));}});
        add_filter('enter_title_here',[__CLASS__,'title_placeholder'],10,2);
        add_action('add_meta_boxes',[__CLASS__,'boxes']);
        add_action('admin_footer',[__CLASS__,'review_forms']);
        add_action('save_post',[__CLASS__,'save'],20,3);
        add_filter('wp_insert_post_data',[__CLASS__,'validate'],20,4);
        add_filter('use_block_editor_for_post_type',[__CLASS__,'classic'],PHP_INT_MAX,2);
        add_filter('classic_editor_enabled_editors_for_post_type',[__CLASS__,'classic_editors'],PHP_INT_MAX,2);
        add_filter('et_builder_post_types',[__CLASS__,'builder_types'],PHP_INT_MAX);
        add_filter('et_fb_post_types',[__CLASS__,'builder_types'],PHP_INT_MAX);
        add_filter('get_post_metadata',[__CLASS__,'builder_editor_meta'],PHP_INT_MAX,4);
        add_action('admin_notices',[__CLASS__,'notices']);
        add_action('admin_notices',['HPADS_Editor_Guard','notice']);
        add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
        add_action('post_submitbox_misc_actions',[__CLASS__,'sidebar']);
        add_filter('redirect_post_location',[__CLASS__,'redirect'],20,2);
    }
    /** Move legacy separate text into the native draft only; published snapshots stay frozen. */
    static function prepare_landing_editor() {
        $pid=absint($_GET['post']??0);$post=get_post($pid);
        if(!$post || !in_array($post->post_type,HPADS_Divi::types(),true) || !current_user_can('edit_post',$pid) || HPADS_View_As::state())return;
        $r=self::record($pid);if(!$r)return;
        if(get_post_meta($pid,'_hivertise_single_editor',true) && $post->post_content!==($r['data']['description']??''))return;
        $body=HPADS_Landing_Layout::editor_body($post->post_content,$r['data']);
        if($body!==$post->post_content){
            self::$writing=true;
            try{$result=wp_update_post(wp_slash(['ID'=>$pid,'post_content'=>$body]),true);}
            finally{self::$writing=false;}
            if(is_wp_error($result))return;
        }
        update_post_meta($pid,'_hivertise_single_editor',1);
    }
    static function title_placeholder($placeholder,$post) { return ['hpads_placement'=>'Placement name','hpads_template'=>'Template name'][$post->post_type] ?? $placeholder; }
    static function notices() {
        $featured_error=get_transient('hwads_featured_error_'.get_current_user_id());if($featured_error){delete_transient('hwads_featured_error_'.get_current_user_id());echo '<div class="notice notice-warning"><p>'.esc_html($featured_error).' The ad was saved; its previous featured image was retained.</p></div>';}
        $screen=get_current_screen();if (!$screen || $screen->post_type!=='hpads_device') { return; }
        $key=get_transient('hpads_key_'.get_current_user_id());if (!$key || !preg_match('/Device #(\d+):/',$key,$match) || !HPADS_Core::can(HPADS_Core::get((int)$match[1],'device'),true)) { return; }
        delete_transient('hpads_key_'.get_current_user_id());echo '<div class="notice notice-warning"><p><strong>Save this device key now. It is shown once; rotating invalidates the previous key.</strong></p><p><code>'.esc_html($key).'</code></p></div>';
    }
    static function supports($type) { return in_array($type,self::TYPES,true); }
    static function classic_editors($editors,$type) { return self::supports($type)?['classic_editor'=>true,'block_editor'=>false]:$editors; }
    static function builder_types($types) {
        if(!is_array($types))return $types;
        // Divi can ask for supported post types before exposing its version/functions.
        // Register support unconditionally; Divi itself owns whether its UI is loaded.
        return array_values(array_unique(array_merge(array_diff($types,self::TYPES),HPADS_Divi::types(),['hpads_venue','hpads_location'])));
    }
    static function builder_editor_meta($value,$pid,$key,$single) {
        if ($key==='_et_pb_use_builder' && is_admin() && self::supports(get_post_type($pid)) && !in_array(get_post_type($pid),HPADS_Divi::types(),true)) { return $single?'off':['off']; }
        return $value;
    }

    static function classic($use,$type) { return self::supports($type)?false:$use; }
    static function url($type,$id=0) { return $id?HIVE_URLs::query(['post'=>HPADS_Storage::post_id($id),'action'=>'edit'],admin_url('post.php')):add_query_arg('post_type',$type,admin_url('post-new.php')); }
    static function record($pid) { return HPADS_Post_Types::record($pid); }
    static function assets() {
        $s=get_current_screen();if (!$s || !self::supports($s->post_type) || $s->base!=='post') { return; }
        wp_enqueue_media();HPADS_Admin::assets('hpads-native');
        if(in_array($s->post_type,['hpads_venue','hpads_location','hpads_device','hpads_advertiser'],true))wp_enqueue_script('hwads-branding',plugins_url('assets/branding.js',HPADS_FILE),['media-views'],HPADS_VERSION,true);
        if (in_array($s->post_type,['hpads_location','hpads_device'],true)) { wp_enqueue_script('hwads-playback-mix',plugins_url('assets/playback-mix.js',HPADS_FILE),[],HPADS_VERSION,true); }
        if ($s->post_type==='hpads_device') { wp_enqueue_script('hpads-qr-library',plugins_url('assets/vendor/qrcodegen.js',HPADS_FILE),[],HPADS_VERSION,true);wp_enqueue_script('hpads-device-qr',plugins_url('assets/device-qr.js',HPADS_FILE),['hpads-qr-library'],HPADS_VERSION,true); }
        wp_enqueue_script('hpads-qr-library',plugins_url('assets/vendor/qrcodegen.js',HPADS_FILE),[],HPADS_VERSION,true);
        wp_enqueue_style('hwads-overlays',plugins_url('assets/overlays.css',HPADS_FILE),[],HPADS_VERSION);
        wp_enqueue_script('hwads-overlays',plugins_url('assets/overlays.js',HPADS_FILE),['hpads-qr-library'],HPADS_VERSION,true);
        if (in_array($s->post_type,['hpads_playlist','hpads_template','hpads_placement'],true)) {
            wp_enqueue_script('hwads-single-workspace',plugins_url('assets/single-workspace.js',HPADS_FILE),['hwads-native','hwads-overlays'],HPADS_VERSION,true);
            wp_enqueue_style('hwads-workspace',plugins_url('assets/workspace.css',HPADS_FILE),['hpads','hwads-overlays'],HPADS_VERSION);
            if (in_array($s->post_type,['hpads_placement','hpads_template'],true)) {
                wp_enqueue_script('hwads-placement-photos',plugins_url('assets/placement-photos.js',HPADS_FILE),['hwads-workspace','media-views'],HPADS_VERSION,true);
                $featured=HPADS_Featured_Image::qr_config(absint($_GET['post']??0));
                $dependencies=['hwads-workspace'];
                if ($featured) {
                    wp_enqueue_script('hivertise-featured-render',plugins_url('assets/featured-render.js',HPADS_FILE),['hwads-overlays'],HPADS_VERSION,true);
                    $dependencies[]='hivertise-featured-render';
                }
                wp_enqueue_script('hwads-featured-image',plugins_url('assets/featured-image.js',HPADS_FILE),$dependencies,HPADS_VERSION,true);
                if ($featured) { wp_localize_script('hwads-featured-image','HivertiseFeaturedQR',$featured); }
            }
            wp_enqueue_editor();
            wp_enqueue_script('hwads-workspace',plugins_url('assets/workspace.js',HPADS_FILE),['hpads','hwads-overlays','hwads-single-workspace','jquery-ui-sortable'],HPADS_VERSION,true);
            wp_localize_script('hwads-workspace','HWADSFonts',HPADS_Fonts::catalog());
        }
        if($s->post_type==='hpads_playlist'){$record=self::record(absint($_GET['post']??0));if(HPADS_Website_Playlists::is_website($record)){
            wp_enqueue_style('hive-website-editor',plugins_url('assets/website-editor.css',HPADS_FILE),[],HPADS_VERSION);
            wp_enqueue_script('hive-website-rotation',plugins_url('assets/website-rotation.js',HPADS_FILE),[],HPADS_VERSION,true);
            wp_enqueue_script('hive-website-editor',plugins_url('assets/website-editor.js',HPADS_FILE),['hive-website-rotation'],HPADS_VERSION,true);
            wp_localize_script('hive-website-editor','HIVEWebsiteEditor',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hive_website_editor_'.$record['parent_id']),'location'=>(int)$record['parent_id']]);
        }}
        wp_enqueue_script('hwads-editor-guard',plugins_url('assets/editor-guard.js',HPADS_FILE),['hpads'],HPADS_VERSION,true);
        wp_localize_script('hwads-editor-guard','HWADSGuard',['postType'=>$s->post_type,'recovery'=>HPADS_Editor_Guard::recovery()]);
        wp_enqueue_script('hwads-native',plugins_url('assets/native-editor.js',HPADS_FILE),['hpads','hwads-editor-guard'],HPADS_VERSION,true);
        $labels=['hpads_venue'=>'Save Venue','hpads_location'=>'Save Location','hpads_device'=>'Save Device','hpads_advertiser'=>'Save Advertiser','hpads_template'=>'Save Changes'];wp_localize_script('hwads-native','HWADSNative',['saveLabel'=>$labels[$s->post_type] ?? 'Save Draft','postType'=>$s->post_type]);
    }
    static function boxes($type) {
        if (!self::supports($type)) { return; }
        global $wp_meta_boxes;if (isset($wp_meta_boxes[$type]['side']['core']['submitdiv'])) { $wp_meta_boxes[$type]['side']['core']['submitdiv']['title']='Save'; }
        if (in_array($type,['hpads_placement','hpads_template'],true)) { add_meta_box('hwads-ad-editor','Ad Editor',[__CLASS__,'preview_top'],$type,'normal','high'); }
        if ($type==='hpads_placement') { add_meta_box('hwads-approvals','Ad Approvals',[__CLASS__,'approvals'],$type,'normal','default'); }
        if ($type==='hpads_playlist') { add_meta_box('hwads-playlist-settings','Playlist Settings',[__CLASS__,'playlist_settings'],$type,'side','default');add_meta_box('hive-playlist-composition','Included Playlists',[HPADS_Website_Playlists::class,'playlist_box'],$type,'normal','default'); }
        if (in_array($type,['hpads_playlist','hpads_placement'],true)) { add_meta_box('hwads-embed','Shortcode & Embed Code',['HPADS_Embeds','box'],$type,'side','low'); }
        add_meta_box('hwads-details',$type==='hpads_playlist'?'Playlist Details':(isset(self::CONFIG[$type])?HPADS_Admin::PAGES[self::CONFIG[$type]].' Details':'Ad Details'),[__CLASS__,'details'],$type,$type==='hpads_venue'?'side':'normal',$type==='hpads_venue'?'default':'high');
    }
    /** Review submissions use separate forms, never nested inside WordPress's post form. */
    static function approvals($post) {
        $r=self::record($post->ID);
        if (!$r) { echo '<p>Save this placement before submitting it for approval.</p>';return; }
        if (!HPADS_Workflow::can_ad($r)) { return; }
        echo '<p><strong>Saved draft '.(int)($r['data']['content_revision'] ?? 1).'</strong> · '.esc_html(HPADS_Workflow::summary($r)).'</p><p class="description">Save your edits before submitting. Reviewers see the submitted version even if you keep editing your draft.</p>';
        ob_start();HPADS_Ads::controls($r);$html=ob_get_clean();
        $html=preg_replace_callback('~<form\b([^>]*)>(.*?)</form>~s',function($m) {
            $id='hwads-review-'.(count(self::$review_forms)+1);
            self::$review_forms[$id]=$m[1];
            $body=preg_replace('~<(input|textarea|select|button)\b~','<$1 form="'.$id.'"',$m[2]);
            return '<div class="hwads-review-action">'.$body.'</div>';
        },$html);
        echo $html;
    }
    static function review_forms() {
        foreach (self::$review_forms as $id=>$attributes) { echo '<form id="'.esc_attr($id).'" '.$attributes.'></form>'; }
        self::$review_forms=[];
    }
    static function playlist_settings($post) {
        $r=self::record($post->ID);$d=$r['data'] ?? [];
        HPADS_Admin::select('Location','parent_id',HPADS_Admin::choices('location'),$r['parent_id'] ?? absint($_GET['location_id'] ?? 0));
        HPADS_Admin::select('Purpose','purpose',['primary'=>'Primary','house'=>'House / placeholder'],$d['purpose'] ?? (HPADS_Workflow::venue_admin()&&!HPADS_Core::staff()?'house':'primary'));
        $default_category=!$r&&($_GET['hive_playlist_type']??'')==='website'?'website':HPADS_Playlist_Limits::category(['data'=>$d]);
        HPADS_Admin::select('Content type','category',HPADS_Playlist_Limits::TYPES,$default_category);
        HPADS_Playlist_Management::fields($r);
        HPADS_Admin::field(!empty($d['ad_slots'])?'Ad Slot capacity':'Maximum active placements','active_limit',HPADS_Playlist_Limits::cap(['data'=>$d]),'number',!empty($d['ad_slots'])?'1–100 simultaneous reserved Ad Slots. Existing reservations are preserved.':'1–100. Counts Active switches, including scheduled or expired slides. This playlist can hold 100 placements total.');
    }
    static function context($post) {
        $r=self::record($post->ID);$source=null;
        if (!$r && !empty($_GET['source_template_id'])) { $source=HPADS_Placements::source(absint($_GET['source_template_id'])); }
        $d=$r['data'] ?? ($source?HPADS_Placements::fresh_data($source,$post->post_type==='hpads_template'?'template':'placement'):[]);
        return [$r,$d,$source];
    }
    static function preview_top($post) {
        if ($post->post_type==='hpads_playlist') { if(class_exists('HPADS_Ad_Slots')&&HPADS_Ad_Slots::playlist(self::record($post->ID))||class_exists('HPADS_Playlist_Manager')&&HPADS_Playlist_Manager::applies(self::record($post->ID)))return;echo '<div id="hwads-workspace-mount"></div>';return; }
        if (!in_array($post->post_type,['hpads_template','hpads_placement'],true)) { return; }
        [$r,$d,$source]=self::context($post);$aid=(int)($d['attachment_id'] ?? 0);$url=$aid?wp_get_attachment_url($aid):'';
        $parent_playlist=HPADS_Core::get($d['rotation_id'] ?? 0,'playlist');$counts=$parent_playlist?HPADS_Playlist_Limits::stats(HPADS_Playlist_Limits::rows($parent_playlist)):['active'=>0];
        $card=array_merge(HPADS_Visuals::payload($d),['active_limit'=>$parent_playlist?HPADS_Playlist_Limits::cap($parent_playlist):15,'playlist_active'=>$counts['active'],'content_only'=>HPADS_Content_Access::designer() || ($r && !HPADS_Placements::author_owner(...HPADS_Workflow::owner_ref($r)) && HPADS_Content_Access::grant($r,true)),'original_active'=>!empty($d['active'])],['default_duration'=>HPADS_Core::inherited_duration($r ?: ['data'=>$d]),'id'=>(int)($r['id'] ?? 0),'title'=>$r['title'] ?? $post->post_title,'preview'=>$url,'video'=>strpos((string)get_post_mime_type($aid),'video/')===0,'width'=>$d['width'] ?? 1920,'height'=>$d['height'] ?? 1080,'video_thumbnail_id'=>(int)($d['video_thumbnail_id']??0),'video_thumbnail_url'=>wp_get_attachment_image_url((int)($d['video_thumbnail_id']??0),'full')?:'','qr_url'=>$post->post_type==='hpads_placement' && $r?HPADS_Placements::qr_url($r['id']):'']);
        echo '<div id="hwads-workspace-mount" data-single="'.($post->post_type==='hpads_template'?'template':'placement').'" data-card="'.esc_attr(wp_json_encode($card)).'"></div>';
        self::photo_panel($d,$r,$source);
        echo '<div class="hwads-placement-preview hwads-legacy-preview" hidden><div id="hwads-native-preview">';
        if ($url) { echo strpos((string)get_post_mime_type($aid),'video/')===0?'<video controls preload="none" data-src="'.esc_url($url).'"></video>':'<img src="'.esc_url($url).'" alt="'.esc_attr($d['media_alt'] ?? '').'">'; }
        else { echo '<p>Choose media in the details card below to preview this ad.</p>'; }
        $base=HPADS_Landing_Layout::base();if ($base && empty($d['landing_layout_custom']) && !HPADS_Divi::uses_builder($post->ID)) { echo '<p>Landing-page layout: <strong>'.esc_html($base->post_title).'</strong>. Add ad text in the editor below; the shared page supplies its design.</p>'; }
        echo '</div></div>';
        if($r&&$post->post_type==='hpads_placement'){
            $refresh_error=get_post_meta($post->ID,'_hivertise_playlist_refresh_error',true);
            if($refresh_error)echo '<div class="notice notice-warning inline"><p>Could not update the published playlists. '.esc_html($refresh_error).'</p></div>';
            $published=HPADS_Placements::published_item($r['id']);
            $saved_text=$d['landing_text']??(HPADS_Divi::uses_builder($post->ID)?'':($d['description']??''));
            if($published&&(($d['description']??'')!==($published['landing']['description']??'')||$saved_text!==HPADS_Landing_Layout::text($published['landing']??[])))echo '<div class="notice notice-warning inline"><p>The saved landing page differs from the live version. The playlist updates after approval. Earlier signed links open the publication they were issued for.</p></div>';
        }

    }
    private static function photo_panel($d,$record,$source) {
        $cover=(int)($d['attachment_id']??0);
        $ids=$d['photo_ids']??[$cover];
        $sizing=$d['image_sizing']??'';
        $photo_mode=$d['photo_mode']??'album';
        $recovery=HPADS_Editor_Guard::recovery()['fields']['hwads']??[];
        if (isset($recovery['photo_ids'])) {
            $submitted=HPADS_Placement_Photos::ids($recovery['photo_ids']);
            $owner=explode(':',(string)($recovery['owner']??''));
            if (is_array($submitted) && count($owner)===2) {
                $ids=array_values(array_filter($submitted,static function($id)use($owner,$record,$source){
                    return HPADS_Ads::can_media($id,$owner[0],(int)$owner[1],$record?:$source);
                }));
                if (in_array($recovery['image_sizing']??'',HPADS_Placement_Photos::SIZING,true)) { $sizing=$recovery['image_sizing']; }
                if (in_array($recovery['photo_mode']??null,['album','rotation'],true)) { $photo_mode=$recovery['photo_mode']; }
            }
        }
        $photos=[];
        foreach ($ids as $id) {
            if (!in_array(get_post_mime_type($id),HPADS_Placement_Photos::MIMES,true)) { continue; }
            $metadata=wp_get_attachment_metadata($id)?:[];
            $photos[]=['id'=>(int)$id,'url'=>wp_get_attachment_url($id),'thumb'=>wp_get_attachment_image_url($id,'thumbnail'),'title'=>get_the_title($id),'type'=>'image','width'=>$metadata['width']??0,'height'=>$metadata['height']??0];
        }
        echo '<section id="hwads-photos" class="hwads-photos" aria-label="Placement photos" data-photos="'.esc_attr(wp_json_encode($photos)).'">';
        echo '<div class="hwads-photo-actions"><div><label for="hwads-image-sizing">Image sizing</label><select name="hwads[image_sizing]" id="hwads-image-sizing">';
        if ($photos && !$sizing) { echo '<option value="">Existing framing</option>'; }
        foreach (['fit'=>'Fit (show whole photo)','fill'=>'Fill (crop to screen)','none'=>'None (original size)'] as $mode=>$label) {
            echo '<option value="'.$mode.'" '.selected($sizing,$mode,false).'>'.esc_html($label).'</option>';
        }
        echo '</select></div><button type="button" class="button" id="hwads-add-photos">Add photos</button></div>';
        echo '<p class="hwads-photo-mode" hidden><label for="hwads-photo-mode">Playback type</label> <select name="hwads[photo_mode]" id="hwads-photo-mode"><option value="album" '.selected($photo_mode,'album',false).'>Photo album</option><option value="rotation" '.selected($photo_mode,'rotation',false).'>Ad rotation</option></select></p>';
        echo '<input type="hidden" name="hwads[photo_ids]" value="'.esc_attr(wp_json_encode(array_column($photos,'id'))).'"><ol class="hwads-photo-list" hidden></ol>';
        echo '<p class="description hwads-photo-help" hidden></p><span class="screen-reader-text" role="status"></span></section>';
    }
    static function details($post) {
        [$r,$d,$source]=self::context($post);
        wp_nonce_field('hwads_native_save','hwads_native_nonce');
        echo '<input type="hidden" name="hwads_revision" value="'.(int)($r['revision'] ?? 0).'"><input type="hidden" name="id" value="'.(int)($r['id'] ?? 0).'">';
        if ($r && in_array($post->post_type,['hpads_placement','hpads_template'],true)) {
            // Approval/status updates can advance the storage revision without changing
            // the authored ad. Use the content revision for the editor's stale-form
            // check; the final storage write still uses the latest CAS revision.
            echo '<input type="hidden" name="hwads_content_revision" value="'.(int)($r['data']['content_revision'] ?? 1).'">';
        }
        if (isset(self::CONFIG[$post->post_type])) {
            $kind=self::CONFIG[$post->post_type];if ($r && in_array($kind,['location','device'],true) && !HPADS_USB_Writer::is_writer($r)) { HPADS_Update_Policy::render($r); }ob_start();HPADS_Admin::editor($kind,(int)($r['id'] ?? 0));$html=ob_get_clean();
            if (preg_match('~<fieldset[^>]*>(.*?)</fieldset></form>~s',$html,$m)) { $body=preg_replace('~<p><label><strong>Name</strong>.*?</p>~s','',$m[1],1);$body=preg_replace('~<p class="submit">.*?</p>~s','',$body);echo $body; }
            if ($kind==='company') { HPADS_Admin::check('Venue active','venue_active',$d['active'] ?? true);echo '<p>A saved venue is available immediately; it does not require approval. Active/inactive is its administrative status. Device playback is managed separately.</p>'; }return;
        }
        if ($post->post_type==='hpads_playlist' && $r && HPADS_Community_Sections::manage(HPADS_Community_Sections::playlist($r['id']))) {
            echo '<p><a class="button" href="'.esc_url(HPADS_Community_Sections::manager_url($r['id'])).'">Manage Community sections</a></p>';
        }
        if ($post->post_type==='hpads_playlist' && class_exists('HPADS_Ad_Slots') && HPADS_Ad_Slots::playlist($r)) { HPADS_Slot_Editor::render($r);echo '<p class="description">Manage assignments here. Edit ad content in its separate ad editor; location approval and the ad schedule apply independently of the paid reservation.</p>';return; }
        if($post->post_type==='hpads_playlist'&&$r&&class_exists('HPADS_Playlist_Manager')&&HPADS_Playlist_Manager::applies($r)){HPADS_Slot_Editor::render($r,true);echo '<p>Manage playlist membership here. Edit ad content in its separate ad editor. Update this playlist to publish approved QR changes. Manually managed playlists do not require credits or reservations.</p>';return;}
        if ($post->post_type==='hpads_playlist') {
            // Reuse the tested bucket controls inside WordPress's own post form, not a nested form.
            ob_start();HPADS_Admin::editor('playlist',(int)($r['id'] ?? 0));$html=ob_get_clean();
            if (preg_match('~<fieldset[^>]*>(.*?)</fieldset></form>~s',$html,$m)) {
                $body=preg_replace('~<p><label><strong>Name</strong>.*?</p>~s','',$m[1],1);
                $body=preg_replace('~<p><label><strong>(?:Location|Purpose|Content type|Maximum active placements)</strong>.*?</p>~s','',$body);$body=preg_replace('~<p class="submit">.*?</p>~s','',$body);$body=preg_replace('~<p><a[^>]*href="[^"]*hpads_playlist_preview[^"]*"[^>]*>Preview Playlist</a></p>~','',$body);
                echo $body;
            }
            echo '<div class="hwads-playlist-summary"><p><label for="hwads-playlist-description"><strong>Description</strong></label></p><textarea id="hwads-playlist-description" name="playlist_description" rows="3" class="widefat">'.esc_textarea($d['description'] ?? '').'</textarea><p>Choose a slide above to edit its settings. Drag thumbnails or use Move to arrange the playlist. Publish or Update makes the saved playlist live.</p></div>';
            echo '<p class="description">This playlist contains placement cards only. Edit web content on the ad template or placement. Save Draft keeps your changes; Publish or Update makes the playlist live.</p>';return;
        }
        $mode=$post->post_type==='hpads_template'?'template':'placement';$owners=HPADS_Ads::owners(true);
        $owner=($r||$source)?implode(':',HPADS_Workflow::owner_ref($r?:$source)):sanitize_text_field($_GET['owner'] ?? '');
        $rotation=absint($d['rotation_id'] ?? $_GET['rotation_id'] ?? 0);if (!$r && !empty($_GET['rotation_id'])) { $rotation=absint($_GET['rotation_id']); }
        $p=$rotation?HPADS_Core::get($rotation,'playlist'):null;
        if (!$r && !$source && $p) { $owners=array_filter($owners,function($label,$key) use($p){[$t,$id]=explode(':',$key);return HPADS_Placements::can_bind($t,(int)$id,$p);},ARRAY_FILTER_USE_BOTH); }
        if (!isset($owners[$owner]) && !$r && !$source) { $owner=array_key_first($owners) ?? ''; }
        [$type,$oid]=array_pad(explode(':',$owner),2,0);
        echo '<div class="hpads-native-card hpads-item"><div class="hpads-native-media">';$aid=(int)($d['attachment_id'] ?? 0);$url=$aid?wp_get_attachment_url($aid):'';
        echo '<p>Ad media is previewed above.</p><input type="hidden" name="hwads[attachment_id]" id="hwads-attachment" value="'.$aid.'"><button type="button" class="button" id="hwads-choose-media">Choose / Upload Media</button></div><div class="hpads-native-fields">';
        if (!$r || HPADS_Workflow::production() || HPADS_Placements::manager()) {
            if ($owner && !isset($owners[$owner])) { $o=HPADS_Core::get((int)$oid,$type);$owners[$owner]=$o['title'] ?? 'Current owner'; }
            HPADS_Admin::select('Owner','hwads[owner]',$owners,$owner);
        } else { $o=HPADS_Core::get((int)$oid,$type);echo '<p><strong>Owner:</strong> '.esc_html($o['title'] ?? 'Unavailable owner').'</p><input type="hidden" name="hwads[owner]" value="'.esc_attr($owner).'">'; }

        HPADS_Admin::select('Orientation','hwads[orientation]',['auto'=>'Detect from media','horizontal'=>'Horizontal','vertical'=>'Vertical'],$d['orientation'] ?? 'auto');

        if ($source) { echo '<input type="hidden" name="hwads[source_template_id]" value="'.(int)$source['id'].'">'; }
        if ($mode==='template') { $readonly_scope=$r && (HPADS_Content_Access::designer() || (!HPADS_Placements::author_owner($type,(int)$oid)&&HPADS_Content_Access::grant($r,true)));if($readonly_scope)echo '<fieldset disabled>';HPADS_Venue_Workspace::scope_fields(array_merge(['owner_type'=>$type,'owner_id'=>(int)$oid,'template_venue'=>$type==='company'?(int)$oid:0],$d),'hwads');if($readonly_scope)echo '</fieldset>'; }
        if ($mode==='placement' && class_exists('HPADS_Ad_Slots') && HPADS_Ad_Slots::enabled() && (!$r||HPADS_Ad_Slots::library($r))) { echo '<input type="hidden" name="hwads[slot_library]" value="1"><div class="hpads-native-destinations">';
            $locations=[];foreach(HPADS_Workflow::eligible_locations($type,(int)$oid) as $location)if(HPADS_Ad_Slots::owner_location_allowed($type,(int)$oid,(int)$location['id']))$locations[$location['id']]=$location['title'];
            if(!$r){$resolved=HPADS_Ad_Destination::resolve($type,(int)$oid,$d['locations']??[],['rotation_id'=>$rotation,'location_id'=>absint($_GET['location_id']??0)]);if(!is_wp_error($resolved))$d['locations']=$resolved;}
            $limited=$r&&(HPADS_Content_Access::designer()||(!HPADS_Placements::author_owner($type,(int)$oid)&&HPADS_Content_Access::grant($r,true)));if($limited)echo '<fieldset disabled>';echo '<input type="hidden" name="hwads[locations][]" value="0">';echo '<details'.(empty($d['locations'])?' open':'').'><summary>Destination locations'.(!empty($d['locations'])?' — '.esc_html(implode(', ',array_intersect_key($locations,array_flip($d['locations'])))):'').'</summary><p class="description">The destination is selected automatically when there is one eligible location or a playlist context. Adjust Destination locations when needed, save and complete any required approval. Only approved matching outputs appear in the playlist picker.</p>';HPADS_Admin::multi('Eligible locations','hwads[locations]',$locations,$d['locations']??[]);echo '</details>';if($limited)echo '</fieldset>';echo '</div>'; }
        elseif ($mode==='placement') {
            if ($r && $rotation) { echo '<p><strong>Playlist:</strong> '.esc_html($p['title'] ?? 'Unavailable playlist').'</p><input type="hidden" name="hwads[rotation_id]" value="'.$rotation.'">'; }
            else { HPADS_Admin::select('Playlist','hwads[rotation_id]',HPADS_Placements::rotations($type,(int)$oid),$rotation); }
            echo '<p id="hwads-owner-status" role="status"></p>';
        }
        HPADS_Admin::select('Placement type','hwads[placement_type]',HPADS_Placements::TYPES,$d['placement_type'] ?? 'advertising');
        HPADS_Admin::field('Seconds override','hwads[duration]',$d['duration'] ?? '','number','Empty inherits the location default; videos play full length.');
        if ($mode==='placement') { HPADS_Admin::field('Start','hwads[start]',HPADS_Core::local_value($d['start'] ?? ''),'datetime-local');HPADS_Admin::field('End','hwads[end]',HPADS_Core::local_value($d['end'] ?? ''),'datetime-local');HPADS_Admin::check('Active','hwads[active]',$d['active'] ?? true);echo '<p>Timezone: '.esc_html(wp_timezone_string()).'</p>'; }
        HPADS_Admin::check('Show QR Code','hwads[qr_enabled]',$d['qr_enabled'] ?? false);
        echo '<input type="hidden" name="hwads[qr_fixed_present]" value="1">';
        HPADS_Visit_Metrics::fixed_qr_field('hwads[qr_fixed]',$d['qr_fixed'] ?? false);
        HPADS_Admin::select('Entrance','hwads[transition_in]',HPADS_Placements::TRANSITIONS,$d['transition_in'] ?? 'none');HPADS_Admin::select('Exit','hwads[transition_out]',HPADS_Placements::TRANSITIONS,$d['transition_out'] ?? 'none');
        HPADS_Admin::field('Alternative text','hwads[media_alt]',$d['media_alt'] ?? '');HPADS_Admin::field('Caption','hwads[caption]',$d['caption'] ?? '');
        echo '</div></div>';
        if ($mode==='placement') { echo '<p>Approved changes update this ad in its published playlists. Submit the saved revision for review if approval is required.</p>'; }
    }
    static function input($post,$raw) {
        $r=self::record($post->ID);$in=isset($raw['hwads']) && is_array($raw['hwads'])?$raw['hwads']:[];
        // A tab opened before Menu Block was removed may still submit the old fields.
        unset($in['menu_id'],$in['menu_output']);
        if(!empty($in['qr_fixed_present']))$in['qr_fixed']=!empty($in['qr_fixed']);
        $in['single_landing_editor']=1;
        return array_merge($in,['title'=>$raw['post_title'] ?? $post->post_title,'description'=>$raw['content'] ?? $raw['post_content'] ?? $post->post_content,'record_type'=>$post->post_type==='hpads_template'?'template':'placement','_local_dates'=>1,'id'=>$r['id'] ?? 0,'revision'=>absint($raw['hwads_revision'] ?? 0)]);
    }
    static function working_copy_request(){
        // WordPress and Divi can autosave directly to the original draft post ID.
        return (defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)||($_POST['wp-preview']??'')==='dopreview';
    }
    static function validate($data,$postarr,$raw,$update) {
        if(self::working_copy_request()&&in_array($data['post_type']??'',HPADS_Divi::types(),true))return $data;
        if(!self::$writing && $update && ($data['post_type']??'')==='hpads_playlist' && class_exists('HPADS_Ad_Slots')){$record=self::record((int)($postarr['ID']??$raw['ID']??0));if(HPADS_Ad_Slots::playlist($record)&&!HPADS_Core::can($record,true))wp_die('You may manage authorized Ad Slots, but cannot change this playlist configuration.','Hivertise',['response'=>403]);}
        if (self::$writing || !self::supports($data['post_type'] ?? '') || empty($_POST['hwads_native_nonce'])) { return $data; }
        $pid=absint($postarr['ID']??$raw['ID']??0);
        // WordPress may update the post again after the submitted ad was saved,
        // for example to normalize attachment links. The form is already applied.
        if (!$pid || $pid!==absint($_POST['post_ID']??0) || $pid===self::$saved_ad) { return $data; }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hwads_native_nonce'])),'hwads_native_save')) { wp_die('Invalid editor nonce.','HIVE',['response'=>403]); }
        $post=get_post($pid);
        if (!$post || $data['post_type']!==$post->post_type || !current_user_can('edit_post',$pid)) { wp_die('Entry unavailable.','HIVE',['response'=>403]); }
        $r=self::record($pid);$input=wp_unslash($_POST);
        if (self::stale($r,$input)) { HPADS_Editor_Guard::fail($pid,HPADS_Core::error(self::STALE_FORM),$input); }
        if (isset(self::CONFIG[$post->post_type])) { $check=self::prepare_config(self::CONFIG[$post->post_type],$input,$r);if (is_wp_error($check)) { HPADS_Editor_Guard::fail($pid,$check,$input); } }
        elseif ($post->post_type==='hpads_playlist') { $check=HPADS_Editor_Guard::playlist_check($input,$r);if(is_wp_error($check))HPADS_Editor_Guard::fail($pid,$check,$input); }
        elseif ($post->post_type!=='hpads_playlist') { $in=self::input($post,$input);$check=HPADS_Placements::prepare($in,$r);if (is_wp_error($check)) { HPADS_Editor_Guard::fail($pid,$check,$input); } }
        $data['post_status']=isset(self::CONFIG[$post->post_type])?($post->post_type==='hpads_venue' && empty($input['venue_active'])?'draft':'publish'):($post->post_type==='hpads_playlist'?(self::publishing($input)?'publish':(!empty($r['data']['published_version'])?'publish':'draft')):$data['post_status']);return $data;
    }
    static function save($pid,$post,$update) {
        if(self::working_copy_request()&&in_array($post->post_type,HPADS_Divi::types(),true))return;
        if (self::$writing || !self::supports($post->post_type) || empty($_POST['hwads_native_nonce']) || wp_is_post_revision($pid) || wp_is_post_autosave($pid)) { return; }
        if ((int)$pid!==absint($_POST['post_ID']??0) || (int)$pid===self::$saved_ad) { return; }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hwads_native_nonce'])),'hwads_native_save') || !current_user_can('edit_post',$pid)) { return; }
        self::$writing=true;
        try { $result=self::save_record($pid,wp_unslash($_POST));if (is_wp_error($result)) { $record=self::record($pid);wp_update_post(['ID'=>$pid,'post_status'=>!empty($record['data']['published_version'])?'publish':'draft']);HPADS_Editor_Guard::fail($pid,$result,wp_unslash($_POST)); } }
        finally { self::$writing=false; }
    }
    static function save_record($pid,$raw) {
        $post=get_post($pid);if (!$post || !self::supports($post->post_type) || !current_user_can('edit_post',$pid)) { return HPADS_Core::error('Entry unavailable.',403); }
        $r=self::record($pid);
        if (self::stale($r,$raw)) { return HPADS_Core::error(self::STALE_FORM); }
        if (isset(self::CONFIG[$post->post_type])) {
            $kind=self::CONFIG[$post->post_type];$values=self::prepare_config($kind,$raw,$r);if (is_wp_error($values)) { return $values; }$key='';
            if ($kind==='device' && (!$r || !empty($raw['rotate_key']))) { $key=rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$values['data']['key_hash']=hash('sha256',$key); }
            $store=fn()=>HPADS_Storage::put($kind,$values['title'],$values['parent'],$values['data'],$r['id'] ?? 0,$r['revision'] ?? 0,$pid);$result=in_array($kind,['company','location'],true)&&array_key_exists('hive_pricing',$raw)?HPADS_Ad_Slots::locked($store):$store();
            if (!is_wp_error($result) && $key) { set_transient('hpads_key_'.get_current_user_id(),'Device #'.$result.': '.$key,120); }return $result;
        }
        if ($post->post_type==='hpads_playlist') {
            $in=$raw;$in['revision']=absint($raw['hwads_revision'] ?? 0);$in['title']=$raw['post_title'] ?? $post->post_title;$in['description']=$raw['playlist_description'] ?? $raw['content'] ?? $post->post_content;
            $location_id=(int)($r['parent_id']??absint($raw['parent_id']??0));
            $category=$raw['category']??($r?$r['data']['category']:'ads');
            $source_data=$r['data']??['category'=>$category];
            $source_ids=HPADS_Playlist_Limits::source_input(['id'=>(int)($r['id']??0),'parent_id'=>$location_id,'data'=>$source_data],$raw);
            if(is_wp_error($source_ids))return $source_ids;
            $in['_hive_source_ids']=$source_ids;
            if($category==='website'||($r&&HPADS_Website_Playlists::is_website($r))){$display=HPADS_Website_Playlists::display_input($raw);if(is_wp_error($display))return $display;$in['_hive_website_display']=$display;}
            if ($r && class_exists('HPADS_Ad_Slots') && HPADS_Ad_Slots::playlist($r)) { $settings=HPADS_Playlist_Limits::settings($in,$r['data']);if(is_wp_error($settings))return $settings;if($settings['category']!=='ads')return HPADS_Core::error('A paid Ad Slot playlist must remain Vendor Ads. Create a separate playlist for other content.');global $wpdb;$highest=(int)$wpdb->get_var($wpdb->prepare('SELECT MAX(slot_no) FROM '.HPADS_Ad_Slots::table()." WHERE playlist_id=%d AND status IN ('active','held')",$r['id']));if($settings['active_limit']<$highest)return HPADS_Core::error('Cannot reduce Ad Slots below existing reservations.');$d=array_merge($r['data'],$settings);$d['sources']=$source_ids;$result=HPADS_Core::put('playlist',sanitize_text_field($in['title']),$r['parent_id'],$d,$r['id'],$r['revision']); }
            elseif($r&&class_exists('HPADS_Playlist_Manager')&&HPADS_Playlist_Manager::applies($r)){$result=HPADS_Playlist_Manager::settings($r,$in);}
            elseif ($r) { $result=HPADS_Placements::save_playlist($r,$in); }
            else {
                $lid=absint($in['parent_id'] ?? 0);$l=HPADS_Core::get($lid,'location');$purpose=sanitize_key($in['purpose'] ?? 'primary');$candidate=['kind'=>'playlist','parent_id'=>$lid,'data'=>['purpose'=>$purpose]];
                if (!$l || !in_array($purpose,['primary','house'],true) || !HPADS_Core::can($candidate,true) || !HPADS_Admin::can_add('playlist')) { return HPADS_Core::error('Choose an accessible playlist location.',403); }
                $settings=HPADS_Playlist_Limits::settings($in,['purpose'=>$purpose]);if (is_wp_error($settings)) { return $settings; }
                $data=array_merge(['purpose'=>$purpose,'items'=>[],'sources'=>$source_ids,'description'=>$post->post_content,'ad_slots'=>class_exists('HPADS_Ad_Slots')&&HPADS_Ad_Slots::enabled()&&$settings['category']==='ads'&&HPADS_Playlist_Management::default_mode($lid)==='reserved'?1:0],$settings);
                if(isset($in['_hive_website_display']))$data['website_display']=$in['_hive_website_display'];
                $result=HPADS_Storage::put('playlist',sanitize_text_field($in['title']),$lid,$data,0,0,$pid);
            }
            if(!is_wp_error($result)&&$r){$fresh=HPADS_Core::get($result,'playlist');if($fresh){$d=$fresh['data'];$d['sources']=$source_ids;if(isset($in['_hive_website_display']))$d['website_display']=$in['_hive_website_display'];$result=HPADS_Core::put('playlist',$fresh['title'],$fresh['parent_id'],$d,$fresh['id'],$fresh['revision']);}}
            if (!is_wp_error($result) && self::publishing($raw)) { $published=HPADS_Core::publish($result);if (is_wp_error($published)) { return $published; } }
            return $result;
        }
        $in=self::input($post,$raw);$values=HPADS_Placements::prepare($in,$r);if (is_wp_error($values)) { return $values; }
        if (!$values['title']) { return HPADS_Core::error('Enter an ad name.'); }
        $result=HPADS_Playlist_Limits::locked($values['data']['rotation_id'] ?? 0,function() use($values,$r,$pid){
            $limits=HPADS_Playlist_Limits::placement($r['id'] ?? 0,$values['data']);if (is_wp_error($limits)) { return $limits; }
            return HPADS_Storage::put('creative',$values['title'],$values['parent'],$values['data'],$r['id'] ?? 0,$r['revision'] ?? 0,$pid);
        });
        if (!is_wp_error($result)) {
            self::$saved_ad=(int)$pid;
            HPADS_Featured_Image::mode($pid,$raw);
            if (!empty($raw['hwads_featured_warning'])) {
                set_transient('hwads_featured_error_'.get_current_user_id(),sanitize_text_field($raw['hwads_featured_warning']),120);
            }
        }
        if (!is_wp_error($result) && !empty($raw['hwads_featured_image'])) { $featured=HPADS_Featured_Image::save($pid,$raw['hwads_featured_image']);if(is_wp_error($featured))set_transient('hwads_featured_error_'.get_current_user_id(),$featured->get_error_message(),120); }
        if (!is_wp_error($result) && !$r && !empty($in['source_template_id'])) { HPADS_Divi::copy_meta(absint($in['source_template_id']),$result); }
        if (!is_wp_error($result)) { HPADS_Approved_Playlist_Refresh::saved($result,$r,$values['data']); }
        if (!is_wp_error($result) && ($raw['hwads_copy'] ?? '')==='template') { $copy=HPADS_Placements::copy(HPADS_Core::get($result),'template');if (!is_wp_error($copy)) { self::$redirect=HPADS_Native_Editor::url('hpads_template',$copy); } }
        return $result;
    }
    /** Detect content changes while allowing review/status-only updates to be rebased. */
    static function stale($record,$raw) {
        if (!$record) { return false; }
        if (in_array($record['kind']??'',['creative'],true) && array_key_exists('hwads_content_revision',$raw)) {
            return (int)$raw['hwads_content_revision']!==(int)($record['data']['content_revision']??1) &&
                !HPADS_Divi::follows_layout_save($record,$raw);
        }
        return (int)($raw['hwads_revision']??0)!==(int)$record['revision'];
    }
    static function publishing($raw) { return !empty($raw['hwads_publish']) || (!empty($raw['publish']) && empty($raw['save'])) || (!empty($raw['save']) && ($raw['original_post_status'] ?? '')==='publish' && ($raw['post_status'] ?? '')==='publish'); }
    static function prepare_config($kind,$in,$r) {
        if ($r ? !HPADS_Core::can($r,true) : !HPADS_Admin::can_add($kind)) { return HPADS_Core::error('Access denied.',403); }
        $title=sanitize_text_field($in['post_title'] ?? '');if (!$title || strlen($title)>200) { return HPADS_Core::error('Enter a name of no more than 200 bytes.'); }
        $parent=absint($in['parent_id'] ?? 0);$d=$r['data'] ?? [];
        if ($kind==='device' && HPADS_USB_Writer::requested($in,$r)) {
            $data=HPADS_USB_Writer::prepare($in,$r,$parent);
            return is_wp_error($data) ? $data : ['title'=>$title,'parent'=>$parent,'data'=>$data];
        }
        if ($r && $parent!==(int)$r['parent_id']) { return HPADS_Core::error('The parent cannot be changed. Create a new record instead.'); }
        if (in_array($kind,['company','advertiser'],true)) {
            $parent=0;$d['email']=sanitize_email($in['email'] ?? '');
            if ($kind==='company') { $d=HPADS_Playlist_Management::company_input($in,$d);if(is_wp_error($d))return $d;$d['active']=!empty($in['venue_active']);$d=HPADS_Approvals::save_policy($in,$r,$d);if (is_wp_error($d)) { return $d; } }
            else {
                if (HPADS_Workflow::relations()) { $d['venues']=HPADS_Core::ids($in['venues'] ?? []);foreach ($d['venues'] as $cid) { if (!HPADS_Core::can(HPADS_Core::get($cid,'company'))) { return HPADS_Core::error('Venue outside your scope.',403); } } }
                if (HPADS_Workflow::global_admin() || current_user_can('hpads_admin') || current_user_can('hpads_account_manager')) {
                    $d['approved_placements']=HPADS_Core::ids($in['approved_placements'] ?? []);
                    foreach ($d['approved_placements'] as $lid) { $l=HPADS_Core::get($lid,'location');if (!$l || !HPADS_Core::can($l) || !in_array((int)$l['parent_id'],$d['venues'] ?? [],true)) { return HPADS_Core::error('Approved locations must belong to an accessible connected venue.'); } }
                }
            }
        } else {
            $p=HPADS_Core::get($parent,$kind==='location'?'company':'location');if (!$p || !HPADS_Core::can($p)) { return HPADS_Core::error('Choose an accessible parent.',403); }
            if (!HPADS_Workflow::global_admin() && !current_user_can('hpads_admin') && !current_user_can('hpads_account_manager')) { return HPADS_Core::error('Location/device management requires account-manager access.',403); }
            if ($kind==='location' && array_key_exists('address',$in)) { $address=sanitize_textarea_field($in['address']);if (strlen($address)>2000 || mb_strlen($address)>500) { return HPADS_Core::error('Location address must be 500 characters or fewer.'); }$d['address']=$address; }
            if ($kind==='location') { $duration=(int)($in['duration'] ?? 10);if ($duration<1 || $duration>3600) { return HPADS_Core::error('Duration must be 1–3600 seconds.'); }$d=array_merge($d,['duration'=>$duration,'approval_required'=>!empty($in['approval_required']),'allow_house'=>!empty($in['allow_house']),'house_rotation'=>!empty($in['house_rotation'])]); }
            else { $d=HPADS_Admin::expected_address_input($in,$d);if (is_wp_error($d)) { return $d; } $type=sanitize_key($in['type'] ?? 'mixed');$orientation=sanitize_key($in['orientation'] ?? 'horizontal');if (!isset(HPADS_Core::TYPES[$type]) || !in_array($orientation,['horizontal','vertical'],true)) { return HPADS_Core::error('Choose a valid device type and orientation.'); }$d=array_merge($d,['type'=>$type,'orientation'=>$orientation,'custom_type'=>sanitize_text_field($in['custom_type'] ?? ''),'enabled'=>!empty($in['enabled'])]); }
            if ($kind==='device') { $d=HPADS_Admin::remote_access_input($in,$d);if (is_wp_error($d)) { return $d; } }
            foreach (['primary','secondary','house'] as $purpose) { $id=absint($in[$purpose.'_playlist'] ?? 0);if ($id) { $pl=HPADS_Core::get($id,'playlist');$lid=$kind==='location'?($r['id'] ?? 0):$parent;if (!$pl || !HPADS_Core::can($pl) || (int)$pl['parent_id']!==(int)$lid || ($pl['data']['purpose'] ?? '')!==($purpose==='house'?'house':'primary')) { return HPADS_Core::error('Playlist must match this location and purpose.'); } }$d[$purpose.'_playlist']=$id; }
        }
        if($kind==='location'&&array_key_exists('secondary_mode',$in)){if(!in_array($in['secondary_mode'],['fallback','interleave'],true))return HPADS_Core::error('Choose a valid Secondary playlist use.');$d['secondary_mode']=$in['secondary_mode'];}
        if (in_array($kind,['location','device'],true)) { $d=HPADS_Playback_Mix::save($kind,$in,$r,$d);if (is_wp_error($d)) { return $d; } }
        if(in_array($kind,['company','location','device','advertiser'],true)){$d=HPADS_Branding::save($in,$d);if(is_wp_error($d))return $d;}
        if(in_array($kind,['company','location','advertiser'],true)){$d=HPADS_Public_Landing_Pages::save_fields($kind,$in,$d);if(is_wp_error($d))return $d;}
        if (in_array($kind,['company','location'],true)) { $d=HPADS_Play_Rules::input($in,$d);if(is_wp_error($d))return $d; }
        if(in_array($kind,['company','location'],true)){$d=HIVE_Credit_Pilot::pricing_input($kind,$in,$r,$d);if(is_wp_error($d))return $d;}
        return ['title'=>$title,'parent'=>$parent,'data'=>$d];
    }
    static $redirect='';
    static function redirect($url,$pid) {
        if (self::$redirect) { return self::$redirect; }
        $url=remove_query_arg('adpoc_editor_error',$url);
        // A cached copy of WordPress's repeated message URL can contain the prior
        // form revision. Give each completed ad save its own editor response.
        if (self::$saved_ad && self::$saved_ad===(int)$pid) {
            $url=add_query_arg('adpoc_saved',wp_generate_uuid4(),$url);
        }
        return $url;
    }
    static function sidebar($post) {
        if (!self::supports($post->post_type)) { return; }$r=self::record($post->ID);
        if (isset(self::CONFIG[$post->post_type])) { echo '<div class="misc-pub-section">Save makes this record available immediately. No approval or player-publication step is required.</div>';if ($r && $post->post_type==='hpads_device') { echo '<div class="misc-pub-section"><strong>Device status</strong><p>'.HPADS_Admin::status($r['id'],true).'</p></div>'; }return; }
        if (in_array($post->post_type,['hpads_placement','hpads_template'],true)) {
            [, $d]=self::context($post);
            $recovered=HPADS_Editor_Guard::recovery()['fields']['hwads']??[];
            $visibility=[
                'show_ad_on_page'=>'Show ad placement on page',
                'show_page_title'=>'Show page title',
                'show_logo_on_page'=>'Show company or advertiser logo',
            ];
            echo '<div class="misc-pub-section hwads-external-url">';
            HPADS_Admin::field('External URL (optional)','hwads[link_url]',$d['link_url']??'','url');
            echo '<input type="hidden" name="hwads[landing_options]" value="1">';
            foreach ($visibility as $key=>$label) {
                // Render the recovered choice immediately, before the browser
                // restores the rest of the submitted form.
                $checked=!empty($recovered['landing_options'])?!empty($recovered[$key]):($d[$key]??true);
                HPADS_Admin::check($label,'hwads['.$key.']',$checked);
            }
            echo '</div>';
        }
        if ($post->post_type==='hpads_placement') { echo '<div class="misc-pub-section">Changes go live in published playlists after approval. Use Ad Approvals to submit a revision that needs review.</div>'; }

        if($r&&$post->post_type==='hpads_placement'&&HPADS_Placements::published_item($r['id']))echo '<div class="misc-pub-section"><a target="_blank" rel="noopener" href="'.esc_url(HPADS_Placements::public_url($r['id'])).'">View Ad</a></div>';
        if ($r && $post->post_type==='hpads_template') { echo '<div class="misc-pub-section"><a class="button" target="_blank" rel="noopener" href="'.esc_url(HPADS_Placements::preview_url($r['id'])).'">Preview Ad Template</a><p>Private preview of the last saved template.</p></div>'; }
        if ($r && $post->post_type==='hpads_placement' && HPADS_Placements::author_owner(...HPADS_Workflow::owner_ref($r))) { echo '<div class="misc-pub-section"><button class="button" name="hwads_copy" value="template">Save as New Template</button></div>'; }
    }
}
