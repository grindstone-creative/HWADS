<?php
if (!defined('ABSPATH')) { exit; }
/** One native WordPress list for both ad types; records and editors stay independent. */
final class HPADS_Ad_Library {
    static function init() {
        add_action('restrict_manage_posts',[__CLASS__,'filters'],30,2);
        add_filter('posts_results',[__CLASS__,'restore_list_type'],10,2);
        add_filter('views_edit-hpads_placement',[__CLASS__,'views'],30);
        add_filter('manage_hpads_placement_posts_columns',[__CLASS__,'columns'],30);
    }
    static function filters($type,$which) {
        if ($which!=='top' || !in_array($type,['hpads_playlist','hpads_placement'],true)) { return; }
        foreach (['hivertise_status','hivertise_category','work_status','my_ads'] as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key])) {
                echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr(sanitize_key($_GET[$key])).'">';
            }
        }
        if ($type!=='hpads_placement' || !self::active()) { return; }

        $owners=[];
        foreach (HPADS_Core::all('creative',($_GET['post_status']??'')==='trash') as $ad) {
            if (!HPADS_Core::can($ad)) { continue; }
            [$kind,$id]=HPADS_Workflow::owner_ref($ad);
            $key=$kind.':'.$id;
            if (isset($owners[$key])) { continue; }
            $owner=HPADS_Core::get($id,$kind);
            if (HPADS_Core::can($owner)) {
                $owners[$key]=($kind==='company'?'Venue':'Advertiser').' · '.$owner['title'];
            }
        }
        natcasesort($owners);
        echo '<label class="screen-reader-text" for="adpoc_ads_owner">Ad owner</label><select id="adpoc_ads_owner" name="adpoc_ads_owner"><option value="">All owners</option>';
        foreach ($owners as $key=>$label) {
            echo '<option value="'.esc_attr($key).'"'.selected(self::filter_value('adpoc_ads_owner'),$key,false).'>'.esc_html($label).'</option>';
        }
        echo '</select> ';

        echo '<label class="screen-reader-text" for="adpoc_ads_destination">Venue or location</label><select id="adpoc_ads_destination" name="adpoc_ads_destination"><option value="">All venues and locations</option>';
        foreach (['company'=>'Venues','location'=>'Locations'] as $kind=>$group) {
            $options=[];
            foreach (HPADS_Core::all($kind) as $record) {
                if (!HPADS_Core::can($record)) { continue; }
                $venue=$kind==='location'?HPADS_Core::get($record['parent_id'],'company'):null;
                $options[$kind.':'.$record['id']]=(HPADS_Core::can($venue)?$venue['title'].' / ':'').$record['title'];
            }
            if (!$options) { continue; }
            natcasesort($options);
            echo '<optgroup label="'.esc_attr($group).'">';
            foreach ($options as $key=>$label) {
                echo '<option value="'.esc_attr($key).'"'.selected(self::filter_value('adpoc_ads_destination'),$key,false).'>'.esc_html($label).'</option>';
            }
            echo '</optgroup>';
        }
        echo '</select> ';
    }
    private static function filter_value($key) {
        $value=$_GET[$key]??'';
        return is_string($value) && preg_match('/^(company|advertiser|location):[1-9][0-9]*$/D',$value)?$value:'';
    }
    static function tab() { $tab=sanitize_key($_GET['adpoc_ads'] ?? 'all');return in_array($tab,['all','templates','placements'],true)?$tab:'all'; }
    static function active() { return isset($_GET['adpoc_ads']) && ($_GET['post_type'] ?? '')==='hpads_placement'; }
    static function url($tab='all') { return HIVE_URLs::query(['post_type'=>'hpads_placement','adpoc_ads'=>$tab],admin_url('edit.php')); }
    static function rows($tab=null) {
        $tab=$tab ?? self::tab();$rows=[];
        $owner=self::filter_value('adpoc_ads_owner');
        [$destination,$id]=array_pad(explode(':',self::filter_value('adpoc_ads_destination'),2),2,0);
        $scope=['adpoc_location'=>$destination==='location'?$id:0,'adpoc_venue'=>$destination==='company'?$id:0];
        foreach (HPADS_Core::all('creative',($_GET['post_status']??'')==='trash') as $r) {
            if (!HPADS_Core::can($r) || !HPADS_Venue_Workspace::matches_context($r)) { continue; }
            if ($owner && implode(':',HPADS_Workflow::owner_ref($r))!==$owner) { continue; }
            if ($destination && !HPADS_Venue_Workspace::matches_context($r,$scope)) { continue; }
            if (($_GET['my_ads']??'')==='1' && HPADS_Workflow::advertiser_member() &&
                !HPADS_Workflow::owns_advertiser_content($r)) { continue; }
            $template=HPADS_Placements::is_template($r);
            if (($tab==='templates' && !$template) || ($tab==='placements' && $template)) { continue; }
            $filter=sanitize_key($_GET['approval_filter'] ?? '');
            if ($filter) {
                if ($template) { continue; }$match=false;
                foreach ($r['data']['locations'] ?? [] as $lid) { if (HPADS_Approvals::context($r,$lid)['status']===$filter) { $match=true;break; } }
                if (!$match) { continue; }
            }
            $work=sanitize_key($_GET['work_status']??'');if($work&&in_array($work,['pending','rejected','draft','approved','denied'],true)&&($template||HPADS_Dashboards::placement_status($r)!==$work))continue;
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
        $filters=array_filter([
            'adpoc_ads_owner'=>self::filter_value('adpoc_ads_owner'),
            'adpoc_ads_destination'=>self::filter_value('adpoc_ads_destination'),
        ]);
        foreach (['all'=>'All','templates'=>'Templates','placements'=>'Placements'] as $tab=>$label) {
            $url=HIVE_URLs::query($filters,self::url($tab));
            $out[$tab]='<a href="'.esc_url($url).'"'.(self::tab()===$tab && ($_GET['hivertise_status']??'all')==='all'?' class="current" aria-current="page"':'').'>'.esc_html($label).' <span class="count">('.count(self::rows($tab)).')</span></a>';
        }
        if (class_exists('HPADS_Navigation')) {
            $current=sanitize_key($_GET['hivertise_status']??'all');
            echo '<p>';
            foreach (HPADS_Navigation::ADS as $view=>$label) {
                echo '<a href="'.esc_url(HPADS_Navigation::ad_url($view)).'"'.($current===$view?' aria-current="page"':'').'>'.esc_html($label).'</a> &nbsp; ';
            }
            echo '</p>';
        }
        echo '<p>Templates are reusable designs. Placements are independent ads assigned to playlists. Inactive and expired ads remain available here.</p>';
        if (HPADS_Admin::can_add('creative')) { echo '<p><a class="button" href="'.esc_url(HPADS_Native_Editor::url('hpads_template',0)).'">Add Template</a> <a class="button" href="'.esc_url(HPADS_Native_Editor::url('hpads_placement',0)).'">Add Placement</a></p>'; }
        if (self::tab()==='templates') { HPADS_Placements::template_upload_panel(); }
        if(isset($views['trash']))$out['trash']=$views['trash'];
        return $out;
    }
    static function columns($columns) { if (self::active()) { $columns=['cb'=>$columns['cb'] ?? '<input type="checkbox">','title'=>$columns['title'] ?? 'Name','hpads_preview'=>$columns['hpads_preview'] ?? 'Preview']+$columns; }return $columns; }
}
