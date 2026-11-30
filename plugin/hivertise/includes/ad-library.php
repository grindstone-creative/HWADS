<?php
if (!defined('ABSPATH')) { exit; }
/** One native WordPress list for both ad types; records and editors stay independent. */
final class HPADS_Ad_Library {
    static function init() {
        add_action('restrict_manage_posts',[__CLASS__,'filters'],30);
        add_filter('posts_results',[__CLASS__,'restore_list_type'],10,2);
        add_filter('views_edit-hpads_placement',[__CLASS__,'views'],30);
        add_filter('manage_hpads_placement_posts_columns',[__CLASS__,'columns'],30);
        foreach (['hpads_placement','hpads_template'] as $type) { add_action('manage_'.$type.'_posts_custom_column',[__CLASS__,'column'],30,2); }
    }
    static function filters(){if(!in_array($_GET['post_type']??'',['hpads_playlist','hpads_placement'],true))return;foreach(['hivertise_status','hivertise_category'] as $key)if(isset($_GET[$key])&&is_string($_GET[$key]))echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr(sanitize_key($_GET[$key])).'">';}
    static function tab() { $tab=sanitize_key($_GET['adpoc_ads'] ?? 'all');return in_array($tab,['all','templates','placements'],true)?$tab:'all'; }
    static function active() { return isset($_GET['adpoc_ads']) && ($_GET['post_type'] ?? '')==='hpads_placement'; }
    static function url($tab='all') { return HIVE_URLs::query(['post_type'=>'hpads_placement','adpoc_ads'=>$tab],admin_url('edit.php')); }
    static function rows($tab=null) {
        $tab=$tab ?? self::tab();$rows=[];
        foreach (HPADS_Core::all('creative',($_GET['post_status']??'')==='trash') as $r) {
            if (!HPADS_Core::can($r) || !HPADS_Venue_Workspace::matches_context($r)) { continue; }
            $template=HPADS_Placements::is_template($r);
            if (($tab==='templates' && !$template) || ($tab==='placements' && $template)) { continue; }
            $filter=sanitize_key($_GET['approval_filter'] ?? '');
            if ($filter) {
                if ($template) { continue; }$match=false;
                foreach ($r['data']['locations'] ?? [] as $lid) { if (HPADS_Approvals::context($r,$lid)['status']===$filter) { $match=true;break; } }
                if (!$match) { continue; }
            }
            $work=sanitize_key($_GET['work_status']??'');if($work&&in_array($work,['pending','rejected','draft','approved'],true)&&($template||HPADS_Dashboards::placement_status($r)!==$work))continue;
            if(class_exists('HPADS_Navigation')&&!HPADS_Navigation::matches($r,sanitize_key($_GET['hivertise_status']??'all')))continue;
            $rows[]=$r;
        }
        return $rows;
    }
    static function scope($query) {
        $ids=array_map(function($r){return HPADS_Storage::post_id($r['id']);},self::rows());
        $query->set('hwads_ad_library',true);
        $query->set('post_type',['hpads_template','hpads_placement']);
        $query->set('post__in',$ids?:[0]);
    }
    static function restore_list_type($posts,$query) {
        // Native edit.php uses this scalar to build search/filter form fields after SQL executes.
        if ($query->get('hwads_ad_library')) { $query->set('post_type','hpads_placement'); }
        return $posts;
    }
    static function views($views) {
        if (!self::active()) { return $views; }
        $out=[];
        foreach (['all'=>'All','templates'=>'Templates','placements'=>'Placements'] as $tab=>$label) {
            $out[$tab]='<a href="'.esc_url(self::url($tab)).'"'.(self::tab()===$tab?' class="current" aria-current="page"':'').'>'.esc_html($label).' <span class="count">('.count(self::rows($tab)).')</span></a>';
        }
        if(class_exists('HPADS_Navigation')){echo '<p>';foreach(HPADS_Navigation::ADS as $view=>$label)echo '<a href="'.esc_url(HPADS_Navigation::ad_url($view)).'">'.esc_html($label).'</a> &nbsp; ';echo '</p>';}
        echo '<p>Templates are reusable designs. Placements are independent ads assigned to playlists. Inactive and expired ads remain available here.</p>';
        if (HPADS_Admin::can_add('creative')) { echo '<p><a class="button" href="'.esc_url(HPADS_Native_Editor::url('hpads_template',0)).'">Add Template</a> <a class="button" href="'.esc_url(HPADS_Native_Editor::url('hpads_placement',0)).'">Add Placement</a></p>'; }
        if (self::tab()==='templates') { HPADS_Placements::template_upload_panel(); }
        if(isset($views['trash']))$out['trash']=$views['trash'];
        return $out;
    }
    static function columns($columns) { if (self::active()) { $columns=['cb'=>$columns['cb'] ?? '<input type="checkbox">','title'=>$columns['title'] ?? 'Name','hpads_preview'=>$columns['hpads_preview'] ?? 'Preview','hwads_ad_type'=>'Record type']+$columns; }return $columns; }
    static function column($column,$pid) {
        if ($column!=='hwads_ad_type') { return; }$r=HPADS_Post_Types::record($pid);
        if ($r && HPADS_Core::can($r)) { echo HPADS_Placements::is_template($r)?'Template':'Placement'; }
    }
}
