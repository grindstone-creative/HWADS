<?php
if(!defined('ABSPATH'))exit;
/** Native CPT URLs and WordPress preview requests; public content stays immutable. */
final class HPADS_Native_Landing {
    static $requested=0;
    static $native_request=false;
    static $old_slug=false;
    static $naming=false;
    private static $public_post=null;
    private static $publication=null;
    private static $shared_layout=null;
    static function init(){
        add_filter('oembed_response_data',[__CLASS__,'oembed'],30,2);
        add_action('post_updated',[__CLASS__,'remember_slug'],30,3);
        add_filter('wp_insert_post_data',[__CLASS__,'unique_slug'],30,4);
        add_action('parse_request',[__CLASS__,'capture']);
        add_action('init',[__CLASS__,'upgrade'],40);
        add_action('save_post_hpads_placement',[__CLASS__,'slug'],30);
    }
    static function oembed($data,$post){
        if($post->post_type!=='hpads_placement')return $data;
        $r=HPADS_Post_Types::record($post->ID);$item=$r?HPADS_Placements::published_item($r['id']):null;
        if(!$item||!is_array($data))return false;
        $data['title']=$item['title'];
        $public=clone $post;$public->post_title=$item['title'];$public->post_status='publish';$data['html']=get_post_embed_html($data['width']??600,$data['height']??338,$public);
        unset($data['thumbnail_url'],$data['thumbnail_width'],$data['thumbnail_height']);
        if(strpos($item['mime']??'','image/')===0){$data['thumbnail_url']=$item['url'];$data['thumbnail_width']=(int)($item['width']??0);$data['thumbnail_height']=(int)($item['height']??0);}
        return $data;
    }
    static function remember_slug($pid,$after,$before){
        if($after->post_type!=='hpads_placement'||in_array($after->post_status,['trash','auto-draft'],true)||in_array($before->post_status,['trash','auto-draft'],true)||!$before->post_name||!$after->post_name||$before->post_name===$after->post_name||!HPADS_Post_Types::record($pid))return;
        if(!in_array($before->post_name,get_post_meta($pid,'_wp_old_slug'),true))add_post_meta($pid,'_wp_old_slug',$before->post_name);
        delete_post_meta($pid,'_wp_old_slug',$after->post_name);
    }
    static function unique_slug($data,$postarr,$raw,$update){
        if(($data['post_type']??'')==='hpads_placement'&&!in_array($data['post_status']??'',['auto-draft','trash'],true)&&!empty($data['post_name']))$data['post_name']=wp_unique_post_slug($data['post_name'],absint($postarr['ID']??$raw['ID']??0),'publish','hpads_placement',0);
        return $data;
    }
    static function slug($pid){
        if(self::$naming)return;$post=get_post($pid);
        if(!$post||$post->post_type!=='hpads_placement'||in_array($post->post_status,['auto-draft','trash'],true)||$post->post_name||!HPADS_Post_Types::record($pid))return;
        $slug=wp_unique_post_slug(sanitize_title($post->post_title)?:'ad-'.$pid,$pid,'publish','hpads_placement',0);
        self::$naming=true;$prior=HPADS_Native_Editor::$writing;HPADS_Native_Editor::$writing=true;
        try{wp_update_post(['ID'=>$pid,'post_name'=>$slug]);}finally{HPADS_Native_Editor::$writing=$prior;self::$naming=false;}
    }
    static function upgrade(){
        global $wpdb;
        // Backfill native slugs without changing the authored content or approvals.
        if(get_option('hivertise_ad_slugs_ready')!=='1'){
        $ids=$wpdb->get_col("SELECT p.ID FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_hpads_id' WHERE p.post_type='hpads_placement' AND p.post_name='' AND p.post_status NOT IN ('trash','auto-draft') LIMIT 100");
        foreach($ids?:[] as $pid)self::slug((int)$pid);
            if(is_array($ids)&&count($ids)<100)update_option('hivertise_ad_slugs_ready','1',false);
        }
        if(get_option('hivertise_ad_permalink_schema')!=='1'){flush_rewrite_rules(false);update_option('hivertise_ad_permalink_schema','1',false);}
    }
    static function url($id){
        $pid=HPADS_Storage::post_id($id);$post=$pid?get_post($pid):null;
        if(!$post||$post->post_type!=='hpads_placement')return HIVE_URLs::query('pla',(int)$id,home_url('/'));
        // Approval/publication is separate from WordPress's editorial post status.
        // A clone generates the ordinary public URL without publishing a draft.
        $public=clone $post;$public->post_status='publish';
        if(!$public->post_name)$public->post_name=sanitize_title($public->post_title)?:'ad-'.$pid;
        return get_permalink($public);
    }
    static function capture($request){
        $q=$request->query_vars;$type=$q['post_type']??'';$pid=absint($q['p']??0);
        $slug=$q['hpads_placement']??($type==='hpads_placement'?($q['name']??''):'');
        if($type!=='hpads_placement'&&!$slug&&!$pid)return;
        $post=$pid?get_post($pid):null;
        if(!$post&&is_string($slug)&&$slug!==''){
            // Ads are non-hierarchical, but post_parent records their account owner.
            // get_page_by_path() treats that owner as URL ancestry and rejects it.
            global $wpdb;$slug=sanitize_title_for_query($slug);$found=$wpdb->get_var($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_type='hpads_placement' AND post_name=%s AND post_status NOT IN ('trash','auto-draft') ORDER BY ID LIMIT 1",$slug));
            if(!$found){$found=$wpdb->get_var($wpdb->prepare("SELECT p.ID FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id=p.ID WHERE p.post_type='hpads_placement' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_key='_wp_old_slug' AND m.meta_value=%s ORDER BY p.ID LIMIT 1",$slug));self::$old_slug=(bool)$found;}
            $post=$found?get_post((int)$found):null;
        }
        if($type!=='hpads_placement'&&!$slug&&(!$post||$post->post_type!=='hpads_placement'))return;
        self::$native_request=true;
        if(!$post||$post->post_type!=='hpads_placement'||$post->post_status==='trash')return;
        $r=HPADS_Post_Types::record($post->ID);if($r)self::$requested=(int)$r['id'];
    }
    static function public_context($item){
        global $wp_query,$post;
        $pid=HPADS_Storage::post_id($item['placement_id']);
        $source=$pid?get_post($pid):null;
        if(!$source||$source->post_type!=='hpads_placement'||!($wp_query instanceof WP_Query))return false;

        // The theme reads a real singular placement. Only the request-local copy
        // receives publication fields, so neither drafts nor the object cache change.
        $published=clone $source;
        $published->post_status='publish';
        $published->post_title=$item['title'];
        $published->post_content=HPADS_Landing_Layout::published_body($item['landing']??[]);
        $published->post_excerpt='';
        $published->post_password='';
        self::$public_post=$published;
        self::$publication=$item;
        self::$shared_layout=HPADS_Landing_Layout::base();
        HPADS_Landing_Layout::$context=$item;

        $wp_query->is_404=$wp_query->is_home=$wp_query->is_posts_page=$wp_query->is_archive=false;
        $wp_query->is_page=$wp_query->is_attachment=$wp_query->is_feed=$wp_query->is_embed=false;
        $wp_query->is_singular=$wp_query->is_single=true;
        $wp_query->set('post_type',$published->post_type);
        $wp_query->set('p',$pid);
        $wp_query->post=$wp_query->queried_object=$post=$published;
        $wp_query->posts=[$published];
        $wp_query->post_count=$wp_query->found_posts=$wp_query->max_num_pages=1;
        $wp_query->queried_object_id=$pid;
        setup_postdata($post);

        add_filter('redirect_canonical','__return_false');
        add_filter('the_content',[__CLASS__,'frozen_content'],0);
        add_filter('the_content',[__CLASS__,'decorate_content'],PHP_INT_MAX);
        add_filter('the_title',[__CLASS__,'display_title'],0,2);
        add_filter('document_title_parts',[__CLASS__,'document_title']);
        add_filter('post_thumbnail_id',[__CLASS__,'thumbnail'],10,2);
        add_filter('get_post_metadata',[__CLASS__,'builder_metadata'],10,4);
        HPADS_Divi::prepare_modules($published->post_content);
        return true;
    }
    static function frozen_content($content){
        $post=$GLOBALS['post']??null;
        if(!$post||$post->ID!==self::$public_post->ID||$post===self::$public_post)return $content;
        // Block themes and builders may read the placement again by ID.
        return get_the_content(null,false,self::$public_post);
    }
    static function decorate_content($content){
        if(($GLOBALS['post']->ID??0)!==self::$public_post->ID)return $content;
        return HPADS_Landing_Layout::decorate_published($content,self::$publication,self::$shared_layout);
    }
    static function display_title($title,$pid){
        if((int)$pid!==self::$public_post->ID)return $title;
        if(!(self::$publication['landing']['show_title']??true))return '';
        $shared=self::$shared_layout->post_content??'';
        if(has_shortcode($shared,'hive_ad_title')||has_shortcode($shared,'hwads_ad_title'))return '';
        return self::$public_post->post_title;
    }
    static function document_title($parts){
        $parts['title']=self::$public_post->post_title;
        return $parts;
    }
    static function thumbnail($thumbnail,$post){
        // The frozen ad media is rendered once in the body, including video and captions.
        return $post->ID===self::$public_post->ID?0:$thumbnail;
    }
    static function builder_metadata($value,$pid,$key,$single){
        if($pid!==self::$public_post->ID||$key!=='_et_pb_use_builder')return $value;
        $builder=!empty(self::$publication['landing']['divi_builder'])||has_shortcode(self::$public_post->post_content,'et_pb_section');
        $flag=$builder?'on':'off';
        return $single?$flag:[$flag];
    }
    static function builder_request(){return self::$native_request&&self::$requested&&isset($_GET['et_fb'])&&HPADS_Divi::editor_enabled()&&is_user_logged_in()&&current_user_can('edit_post',HPADS_Storage::post_id(self::$requested));}
    static function preview(){
        if(self::builder_request())return;
        if(!self::$native_request||empty($_GET['preview']))return;
        $pid=self::$requested?HPADS_Storage::post_id(self::$requested):0;
        if(!$pid||!is_user_logged_in()||!current_user_can('edit_post',$pid))wp_die('Preview unavailable.','Hivertise',['response'=>403]);
        $autosave=get_post($pid);
        if(isset($_GET['preview_id'])||isset($_GET['preview_nonce'])){
            $nonce=$_GET['preview_nonce']??'';
            if(absint($_GET['preview_id']??0)!==$pid||!is_string($nonce)||!wp_verify_nonce($nonce,'post_preview_'.$pid))wp_die('Preview unavailable.','Hivertise',['response'=>403]);
            $autosave=wp_get_post_autosave($pid,get_current_user_id())?:$autosave;
        }
        HPADS_Placements::preview_record(self::$requested,$autosave);
    }
}
