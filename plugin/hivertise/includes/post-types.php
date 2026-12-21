<?php
if (!defined('ABSPATH')) { exit; }
final class HPADS_Post_Types {
    const TYPES=['hpads_venue'=>'Venues','hpads_location'=>'Locations','hpads_device'=>'Hive devices','hpads_advertiser'=>'Advertisers','hpads_template'=>'My Ad Templates','hpads_placement'=>'Ads','hpads_playlist'=>'Playlists'];
    const KINDS=['hpads_venue'=>'company','hpads_location'=>'location','hpads_device'=>'device','hpads_advertiser'=>'advertiser','hpads_template'=>'creative','hpads_placement'=>'creative','hpads_playlist'=>'playlist'];
    static function landing_permalink($html,$pid,$new_title=null,$new_slug=null,$post=null) {
        return $html; // Keep WordPress's native permalink and slug editor.
    }
    static function register() {
        foreach (self::TYPES as $type=>$label) {
            $singular=['hpads_template'=>'Ad Template','hpads_placement'=>'Ad Placement','hpads_playlist'=>'Playlist'][$type] ?? rtrim($label,'s');
            $public_profile=in_array($type,['hpads_venue','hpads_location'],true);
            register_post_type($type,['label'=>$label,'labels'=>['name'=>$label,'singular_name'=>$singular,'add_new_item'=>'Add New '.$singular,'edit_item'=>'Edit '.$singular,'new_item'=>'New '.$singular]+($type==='hpads_placement'?['search_items'=>'Search Ads','not_found'=>'No ads found.']:[]),'public'=>$public_profile||in_array($type,['hpads_template','hpads_placement'],true),'publicly_queryable'=>$public_profile||in_array($type,['hpads_template','hpads_placement'],true),'exclude_from_search'=>true,'has_archive'=>false,'show_ui'=>true,'show_in_menu'=>false,'show_in_rest'=>false,'rewrite'=>$type==='hpads_placement'?['slug'=>'ads','with_front'=>true]:false,'query_var'=>$public_profile?false:true,'supports'=>$public_profile?['title']:(in_array($type,['hpads_template','hpads_placement'],true)?['title','editor','thumbnail','revisions']:['title']),'capabilities'=>['edit_posts'=>'hpads_access','create_posts'=>'create_'.$type,'publish_posts'=>HPADS_Native_Editor::supports($type)?'hpads_access':'do_not_allow','delete_posts'=>$type==='hpads_placement'?'hpads_access':'do_not_allow','edit_others_posts'=>'hpads_access','read_private_posts'=>'hpads_access'],'map_meta_cap'=>true,'delete_with_user'=>false]);
            add_filter('manage_'.$type.'_posts_columns',[__CLASS__,'columns']);
            add_action('manage_'.$type.'_posts_custom_column',[__CLASS__,'column'],10,2);
        }
    }
    static function init() {
        add_action('admin_init',[__CLASS__,'editor_redirect']);
        add_filter('parent_file',[__CLASS__,'menu_parent']);
        add_filter('submenu_file',[__CLASS__,'menu_child']);
        add_action('pre_get_posts',[__CLASS__,'scope']);
        add_filter('map_meta_cap',[__CLASS__,'caps'],10,4);
        add_filter('wp_count_posts',[__CLASS__,'counts'],10,3);
        add_filter('post_row_actions',[__CLASS__,'actions'],10,2);
        add_filter('get_edit_post_link',[__CLASS__,'edit_link'],10,3);
        add_action('restrict_manage_posts',[__CLASS__,'upload_panel'],10,2);
        add_filter('views_edit-hpads_template',[__CLASS__,'template_upload']);
    }
    static function menu_section() {
        $screen=get_current_screen();
        $type=$screen?(string)($screen->post_type ?? ''):'';
        if ($type==='hpads_playlist') { return 'playlist'; }
        if (isset(self::KINDS[$type])) { return in_array($type,['hpads_template','hpads_placement'],true)?'creative':self::KINDS[$type]; }
        $page=sanitize_key($_GET['page'] ?? '');
        if ($page==='hivertise-remove-ad') { return 'creative'; }
        if (in_array($page,['hpads-updates','hwads-pending-playback'],true)) { return 'device'; }
        foreach (array_keys(HPADS_Admin::PAGES) as $section) { if ($page==='hpads-'.$section) { return $section; } }
        return null;
    }
    static function menu_parent($parent) { return self::menu_section()!==null?'hpads-dashboard':$parent; }
    static function menu_child($child) { $section=self::menu_section();if ($section===null) { return $child; }$native=['company'=>'hpads_venue','location'=>'hpads_location','device'=>'hpads_device','advertiser'=>'hpads_advertiser','creative'=>'hpads_placement','playlist'=>'hpads_playlist'];return isset($native[$section])?'edit.php?post_type='.$native[$section]:($section!==null?'hpads-'.$section:$child); }
    static function kind_page($post) { return $post->post_type==='hpads_template'?'templates':self::KINDS[$post->post_type]; }
    static function record($pid) { $id=get_post_meta($pid,'_hpads_id',true);return $id?HPADS_Core::get((int)$id):null; }
    static function caps($caps,$cap,$uid,$args) {
        if (strpos($cap,'create_hpads_')===0) { $type=substr($cap,7);return (int)$uid===get_current_user_id() && isset(self::KINDS[$type]) && HPADS_Admin::can_add(self::KINDS[$type])?['hpads_access']:['do_not_allow']; }
        if (!in_array($cap,['edit_post','read_post','delete_post'],true) || empty($args[0])) { return $caps; }
        $p=get_post($args[0]);if (!$p || !isset(self::TYPES[$p->post_type])) { return $caps; }
        // HIVE record checks are based on the logged-in actor, matching native admin requests.
        if($cap==='delete_post'&&(int)$uid===get_current_user_id()&&class_exists('HPADS_Ad_Trash')&&$p->post_type==='hpads_placement'){
            if($p->post_status==='trash'){$r=self::record($p->ID);return $r&&!HPADS_View_As::state()&&HPADS_Workflow::can_ad($r,true)?['hpads_access']:['do_not_allow'];}
            // The Ads list uses a separate confirmation page for deletion.
            if (($GLOBALS['pagenow']??'')==='edit.php') { return ['do_not_allow']; }
            return HPADS_Ad_Trash::eligible($p)?['hpads_access']:['do_not_allow'];
        }
        if ((int)$uid!==get_current_user_id() || $cap==='delete_post') { return ['do_not_allow']; }
        $r=self::record($p->ID);if($r && $cap==='edit_post' && $p->post_type==='hpads_playlist' && class_exists('HPADS_Ad_Slots') && HPADS_Ad_Slots::playlist($r) && HPADS_Core::can($r))return ['hpads_access'];if (!$r && HPADS_Native_Editor::supports($p->post_type) && (int)$p->post_author===(int)$uid && HPADS_Admin::can_add(self::KINDS[$p->post_type])) { return ['hpads_access']; }return $r && HPADS_Core::can($r,$cap==='edit_post')?['hpads_access']:['do_not_allow'];
    }
    static function scope($q) {
        if (!is_admin() || !$q->is_main_query() || !HPADS_Storage::active()) { return; }
        if (HPADS_Ad_Library::active() && $q->get('post_type')==='hpads_placement') { HPADS_Ad_Library::scope($q);return; }
        $type=$q->get('post_type');if (!is_string($type) || !isset(self::KINDS[$type])) { return; }
        $ids=[];foreach (HPADS_Core::all(self::KINDS[$type]) as $r) {
            if (HPADS_Storage::type($r['kind'],$r['data'])!==$type) { continue; }
            if ($type==='hpads_placement' && !empty($r['data']['archived'])) { continue; }
            if ($type==='hpads_placement' && empty($_GET['show_past']) && in_array(HPADS_Placements::time_state($r),['past','inactive'],true)) { continue; }
            if ($type==='hpads_placement' && !empty($_GET['approval_filter'])) { $match=false;foreach ($r['data']['locations'] ?? [] as $lid) { if (HPADS_Approvals::context($r,$lid)['status']===sanitize_key($_GET['approval_filter'])) { $match=true;break; } }if (!$match) { continue; } }
            if($type==='hpads_playlist'&&!empty($_GET['hivertise_category'])){$category=sanitize_key($_GET['hivertise_category']);$actual=HPADS_Playlist_Limits::category($r);if($category==='house'?!in_array($actual,['house','menus'],true):$category!==$actual)continue;}
            if (!HPADS_Venue_Workspace::matches_context($r)) { continue; }
            $ids[]=HPADS_Storage::post_id($r['id']);
        }
        $q->set('post__in',$ids?:[0]);
    }
    static function counts($counts,$type,$perm) {
        if (!isset(self::KINDS[$type]) || !HPADS_Storage::active()) { return $counts; }
        $out=new stdClass();foreach (get_post_stati() as $status) { $out->$status=0; }
        foreach (HPADS_Core::all(self::KINDS[$type],true) as $r) { if (HPADS_Storage::type($r['kind'],$r['data'])!==$type || !HPADS_Venue_Workspace::matches_context($r)) { continue; }$status=get_post_status(HPADS_Storage::post_id($r['id']));if ($status) { $out->$status++; } }
        return $out;
    }
    static function edit_link($link,$pid,$context) {
        $p=get_post($pid);if (!$p || !isset(self::KINDS[$p->post_type]) || !HPADS_Storage::active()) { return $link; }
        if (HPADS_Native_Editor::supports($p->post_type)) { return $link; }
        $r=self::record($pid);return $r?HPADS_Admin::url(self::kind_page($p),$r['id']):'';
    }
    static function editor_redirect() {
        global $pagenow;
        if (!HPADS_Storage::active()) { return; }
        $page=sanitize_key($_GET['page'] ?? '');
        if (($pagenow==='edit.php' && in_array($_GET['post_type'] ?? '',['hpads_template','hpads_placement'],true) && !isset($_GET['adpoc_ads'])) || ($pagenow==='admin.php' && !isset($_GET['edit']) && in_array($page,['hpads-creative','hpads-templates'],true))) {
            $tab=($_GET['post_type'] ?? '')==='hpads_template' || $page==='hpads-templates'?'templates':'all';
            $args=array_intersect_key($_GET,array_flip(['s','orderby','order','paged','approval_filter','work_status','my_ads','post_status','m','adpoc_location','adpoc_venue']));
            wp_safe_redirect(HIVE_URLs::query($args,HPADS_Ad_Library::url($tab)));exit;
        }
        if ($pagenow==='admin.php' && isset($_GET['edit']) && in_array($page,['hpads-creative','hpads-templates','hpads-playlist'],true)) { $type=$page==='hpads-templates'?'hpads_template':($page==='hpads-playlist'?'hpads_playlist':'hpads_placement');wp_safe_redirect(HPADS_Native_Editor::url($type,absint($_GET['edit'])));exit; }
        if ($pagenow==='admin.php' && ($page==='hpads-playlist' && (isset($_GET['revision']) || isset($_GET['copy_playlist'])))) { return; }
        if ($pagenow==='admin.php' && !isset($_GET['edit'])) { foreach (self::KINDS as $type=>$kind) { $slug=$type==='hpads_template'?'templates':$kind; if ($page==='hpads-'.$slug) { wp_safe_redirect(HIVE_URLs::query('post_type',$type,admin_url('edit.php')));exit; } } }
        if ($pagenow==='post-new.php' && isset(self::KINDS[$_GET['post_type'] ?? ''])) {
            $type=sanitize_key($_GET['post_type']);if (HPADS_Native_Editor::supports($type)) { return; }$kind=$type==='hpads_template'?'templates':self::KINDS[$type];wp_safe_redirect(HPADS_Admin::url($kind,0));exit;
        }
        if ($pagenow!=='post.php' || empty($_REQUEST['post'])) { return; }
        $p=get_post(absint($_REQUEST['post']));if (!$p || !isset(self::KINDS[$p->post_type])) { return; }
        if (HPADS_Native_Editor::supports($p->post_type)) { return; }
        $r=self::record($p->ID);if (!$r || !HPADS_Core::can($r)) { HPADS_Admin::fail('Entry unavailable.'); }
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') { HPADS_Admin::fail('Save this record through its HIVE editor.'); }
        wp_safe_redirect(HPADS_Admin::url(self::kind_page($p),$r['id']));exit;
    }
    static function actions($actions,$p) {
        if (!isset(self::KINDS[$p->post_type])) { return $actions; }
        $r=self::record($p->ID);if (!$r || !HPADS_Core::can($r)) { return []; }
        $out=['edit'=>'<a href="'.esc_url(HPADS_Admin::url(self::kind_page($p),$r['id'])).'">'.(HPADS_Core::can($r,true)?'Edit':'View').'</a>'];
        if ($p->post_type==='hpads_placement' && !empty($r['data']['submission_revision'])) { $out['review']='<a href="'.esc_url(HPADS_Approvals::url($r)).'">Review Ad</a>'; }
        if ($p->post_type==='hpads_placement' && HPADS_Placements::published_item($r['id'])) { $out['view']='<a href="'.esc_url(HPADS_Placements::public_url($r['id'])).'">View Ad</a>'; }
        if ($p->post_type==='hpads_device' && HPADS_Device_Duplicate::allowed($r)) { $out['duplicate']='<a href="'.esc_url(HPADS_Device_Duplicate::url($r)).'">Duplicate</a>'; }
        return $out;
    }
    static function columns($columns) {
        $out=['cb'=>$columns['cb'] ?? '<input type="checkbox" />','title'=>'Name'];
        if (in_array(current_filter(),['manage_hpads_template_posts_columns','manage_hpads_placement_posts_columns'],true)) { $out['hpads_preview']='Preview';$out['hive_placement_type']='Placement type'; }
        if (current_filter()==='manage_hpads_device_posts_columns') { $out['hpads_device_type']='Device type'; }
        return $out+['hpads_id'=>'ID','hpads_parent'=>current_filter()==='manage_hpads_venue_posts_columns'?'Locations':'Owner / location','hpads_state'=>'Hivertise status','date'=>'Date'];
    }
    static function preview($record) {
        if (!$record || $record['kind']!=='creative' || !HPADS_Core::can($record)) { return ''; }
        $aid=(int)($record['data']['attachment_id'] ?? 0);if (!$aid) { return '<span aria-label="No media">—</span>'; }
        $video=strpos((string)get_post_mime_type($aid),'video/')===0;
        $featured=get_post_thumbnail_id(HPADS_Storage::post_id($record['id']));
        $image=$featured?:($video?get_post_thumbnail_id($aid):$aid);
        $label=$record['title'].($video?' (video)':'');
        $content=$image?wp_get_attachment_image($image,'medium',false,['alt'=>$label,'loading'=>'lazy','style'=>'width:100px;height:56px;object-fit:contain;display:block;']):'';
        if (!$content) { $content='<span class="dashicons '.($video?'dashicons-video-alt3':'dashicons-format-image').'" aria-hidden="true"></span><span class="screen-reader-text">'.esc_html($video?'Video':'Media unavailable').'</span>'; }
        if ($video && !$featured) { $content='<span data-video-thumbnail="'.esc_url(wp_get_attachment_url($aid)).'" data-thumbnail-time="'.esc_attr((float)($record['data']['thumbnail_time'] ?? 1)).'" data-thumbnail-alt="'.esc_attr($label).'" style="display:block;width:100px;height:56px">'.$content.'</span>'; }
        return '<a href="'.esc_url(HPADS_Admin::url(HPADS_Placements::is_template($record)?'templates':'creative',$record['id'])).'" aria-label="'.esc_attr('Edit '.$label).'">'.$content.'</a>';
    }
    static function column($column,$pid) {
        $r=self::record($pid);if (!$r || !HPADS_Core::can($r)) { return; }
        if($column==='hive_placement_type'){echo esc_html(HPADS_Placements::TYPES[$r['data']['placement_type']??'advertising']??'Advertising');return;}
        if ($column==='hpads_preview') { echo self::preview($r);return; }
        if ($column==='hpads_device_type' && $r['kind']==='device') {
            echo esc_html(HPADS_Core::TYPES[$r['data']['type']??'mixed']??'Playback');
            return;
        }
        if ($column==='hpads_id') { echo (int)$r['id']; }
        if ($column==='hpads_parent' && $r['kind']==='company') { echo HPADS_Venue_Workspace::location_links($r['id']);return; }
        if ($column==='hpads_parent' && $r['kind']==='location') { $v=HPADS_Core::get($r['parent_id'],'company');echo esc_html($v['title'] ?? '').'<br><a href="'.esc_url(HPADS_Venue_Workspace::url($r['id'])).'">Open venue dashboard</a>';return; }
        if ($column==='hpads_parent') { $p=$r['kind']==='creative'?HPADS_Workflow::owner_record($r):HPADS_Core::get($r['parent_id']);$venue=$r['kind']==='device' && $p?HPADS_Core::get($p['parent_id'],'company'):null;echo esc_html(($venue?$venue['title'].' / ':'').($p['title'] ?? '')); }
        if ($column==='hpads_state' && $r['kind']==='device') { echo (empty($r['data']['enabled'])?'Disabled · ':'').HPADS_Admin::status($r['id'],true);return; }
        if ($column==='hpads_state' && $r['kind']==='company') { echo empty($r['data']['active']) && isset($r['data']['active'])?'Inactive':'Active';return; }
        if ($column==='hpads_state' && $r['kind']==='creative') {
            $template=HPADS_Placements::is_template($r);
            echo esc_html($template?'Template':HPADS_Workflow::summary($r));
            if (!$template) { echo '<br><strong>'.esc_html(HPADS_Navigation::playback_label($r)).'</strong>'; }
            $updated=!empty($r['updated_at'])?HPADS_Core::display_datetime($r['updated_at'],true):'';
            if($updated!=='')echo '<br><small class="description">Last updated '.esc_html($updated).'</small>';
            $approval=$template?null:HPADS_Approvals::last_approval($r);
            if($approval){
                $previous=$approval['revision']!==(int)($r['data']['content_revision']??1);
                $date=HPADS_Core::display_datetime($approval['time'],true);
                echo '<br><small class="description">Last approved '.esc_html($date).($previous?' · revision '.(int)$approval['revision']:'').'</small>';
            }
            return;
        }
        if ($column==='hpads_state' && $r['kind']==='playlist') {
            $version=(int)($r['data']['published_version']??0);
            if (!$version) { echo 'Never published';return; }
            echo 'Published version #'.$version;
            $manifest=HPADS_Core::version($version);
            $stamp=strtotime($manifest['published_at']??'');
            if ($stamp!==false) {
                echo '<br><time class="description" datetime="'.esc_attr(gmdate('c',$stamp)).'">'.esc_html(HPADS_Core::display_datetime($stamp,true)).'</time>';
            }
        }
    }
    static function template_upload($views) {
        if (HPADS_Storage::active()) { HPADS_Placements::template_upload_panel(); }
        return $views;
    }
    static function upload_panel($type,$which='top') {
        if ($which!=='top') { return; }
        if ($type==='hpads_playlist') { echo '<a class="button" href="'.esc_url(HPADS_Ad_Library::url()).'">Ads</a> '; }
        if ($type==='hpads_placement' && HPADS_Ad_Library::active()) { echo '<label class="screen-reader-text" for="adpoc_work_status">Work</label><select id="adpoc_work_status" name="work_status"><option value="">All work</option>';foreach(['draft'=>'Unpublished changes','pending'=>'Awaiting venue review','rejected'=>'Changes requested','approved'=>'Published revision'] as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected(sanitize_key($_GET['work_status']??''),$key,false).'>'.esc_html($label).'</option>';echo '</select> '; }
        if ($type==='hpads_placement') { echo '<label class="screen-reader-text" for="adpoc_approval_filter">Approval</label><select id="adpoc_approval_filter" name="approval_filter"><option value="">All approval statuses</option>';foreach (['pending'=>'Pending approval','approved'=>'Approved','rejected'=>'Changes requested','draft'=>'Not submitted / resubmit','setup'=>'Venue setup needed'] as $key=>$label) { echo '<option value="'.esc_attr($key).'" '.selected(sanitize_key($_GET['approval_filter'] ?? ''),$key,false).'>'.esc_html($label).'</option>'; }echo '</select> ';if (!HPADS_Ad_Library::active()) echo '<label><input type="checkbox" name="show_past" value="1" '.checked(!empty($_GET['show_past']),true,false).'> Include past/inactive placements</label>'; }
    }
    static function notice() {
        if (HPADS_Storage::active() || !HPADS_Workflow::global_admin()) { return; }
        global $wpdb;$count=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.HPADS_Core::table());
        echo '<div class="notice notice-warning"><p><strong>HIVE post-type upgrade:</strong> '.(int)$count.' records will be copied to WordPress posts. Existing IDs, device keys, media and published versions are preserved; legacy tables are retained. Back up your database and uploads first.</p><form action="'.esc_url(admin_url('admin-post.php')).'" method="post"><input type="hidden" name="action" value="hpads_migrate">';wp_nonce_field('hpads_migrate');submit_button('Migrate HIVE Records','primary','submit',false);echo '</form><p>Editing is temporarily unavailable while the upgrade runs.</p></div>';
    }
    static function migrate() {
        if (!HPADS_Workflow::global_admin()) { wp_die('Not allowed.','HIVE',['response'=>403]); }
        check_admin_referer('hpads_migrate');$result=HPADS_Storage::migrate();if (is_wp_error($result)) { HPADS_Admin::fail($result->get_error_message()); }
        wp_safe_redirect(HPADS_Admin::url('dashboard'));exit;
    }
}
