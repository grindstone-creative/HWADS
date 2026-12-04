<?php
if (!defined('ABSPATH')) { exit; }

final class HPADS_Website_Playlists {
    const TYPE = 'hpads_web_rotation';
    const PAGE = 'hive-website-playlists';
    const DEFAULTS = ['mode'=>'carousel','desktop'=>3,'tablet'=>2,'mobile'=>1,'seconds'=>7,'mobile_seconds'=>7,
        'gap'=>11,'padding'=>11,'transition'=>450,'autoplay'=>true,'loop'=>true,'arrows'=>true,'dots'=>false,'swipe'=>true];

    static function init() {
        add_action('init',function () { register_post_type(self::TYPE,['public'=>false,'show_ui'=>false]); });
        add_action('admin_menu', [self::class,'menu'], 32);
        add_action('admin_post_hive_website_playlist', [self::class,'save']);
        add_action('template_redirect', [self::class,'route'], 0);
        add_action('wp_ajax_hive_website_preview',[self::class,'preview_ajax']);
        add_shortcode('hive_website_playlist', [self::class,'shortcode']);
    }

    static function locations() {
        return array_filter(HPADS_Core::all('location'),fn($location)=>self::manage($location['id']));
    }

    static function manage($id) {
        if (HPADS_View_As::state()) { return false; }
        $location=HPADS_Core::get($id,'location');
        if (!$location || (HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($id))==='trash')) { return false; }
        return HPADS_Core::can($location,true) ||
            (HPADS_Workflow::venue_admin() && HPADS_Core::can($location));
    }

    static function menu() {
        if (current_user_can('hpads_access') && self::locations()) {
            add_submenu_page(null,'Website Playlists','Website Playlists','hpads_access',self::PAGE,[self::class,'page']);
        }
    }

    static function page_url($args=[]) {
        return HIVE_URLs::query($args+['page'=>self::PAGE],admin_url('admin.php'));
    }

    static function record($id) {
        $post=get_post($id);
        if (!$post || $post->post_type!==self::TYPE || $post->post_status!=='publish') { return null; }
        $data=get_post_meta($id,'_hive_website_playlist',true);
        return is_array($data)?$data+['id'=>(int)$id,'title'=>$post->post_title]:null;
    }

    static function sources($location) {
        return array_filter(HPADS_Core::all('playlist'),fn($p)=>
            (int)$p['parent_id']===(int)$location && HPADS_Core::can($p));
    }

    /** Cache a compact JPEG rendition of immutable image media for website playback. */
    static function image_url($item) {
        $url=(string)($item['url']??'');
        $path=wp_parse_url($url,PHP_URL_PATH)?:'';
        if (!preg_match('~/hpads-snapshots/([a-f0-9]{64})\.(jpg|png|webp)$~i',$path,$match)) { return $url; }
        $uploads=wp_upload_dir();
        if (!empty($uploads['error'])) { return $url; }
        $source=$uploads['basedir'].'/hpads-snapshots/'.$match[1].'.'.strtolower($match[2]);
        if (!is_readable($source)) { return $url; }
        $key=hash('sha256','hive-website-jpeg-v1|'.$match[1].'|1280|78');
        $directory=$uploads['basedir'].'/hpads-web-cache';
        $destination=$directory.'/'.$key.'.jpg';
        if (!is_file($destination)) {
            if (!wp_mkdir_p($directory)) { return $url; }
            $editor=wp_get_image_editor($source);
            if (is_wp_error($editor)) { return $url; }
            $resized=$editor->resize(1280,1280,false);
            if (is_wp_error($resized)) { return $url; }
            if (method_exists($editor,'set_quality')) { $editor->set_quality(78); }
            $temporary=$destination.'.'.wp_generate_password(10,false,false).'.tmp.jpg';
            $saved=$editor->save($temporary,'image/jpeg');
            if (is_wp_error($saved) || empty($saved['path']) || !is_file($saved['path']) || (!@rename($saved['path'],$destination) && !is_file($destination))) {
                if (is_array($saved) && !empty($saved['path']) && is_file($saved['path'])) { wp_delete_file($saved['path']); }
                return $url;
            }
        }
        return trailingslashit($uploads['baseurl']).'hpads-web-cache/'.$key.'.jpg';
    }

    static function warm_images($items) {
        foreach ((array)$items as $item) {
            if (strpos((string)($item['mime']??''),'image/')===0) { self::image_url($item); }
        }
    }

    static function uses_source($playlist_id) {
        foreach (get_posts(['post_type'=>self::TYPE,'post_status'=>'publish','posts_per_page'=>-1,'fields'=>'ids']) as $website_id) {
            $record=self::record($website_id);
            if ($record && in_array((int)$playlist_id,array_map('intval',$record['sources']),true)) { return true; }
        }
        return false;
    }

    static function page() {
        $locations=self::locations();
        if (!$locations) { wp_die('No locations are available.','',['response'=>403]); }
        $id=absint($_GET['id']??0);
        $record=$id?self::record($id):null;
        if ($id && (!$record || !self::manage($record['location']))) { wp_die('Website playlist unavailable.','',['response'=>403]); }
        $location=(int)($record['location']??absint($_GET['location']??0));
        echo '<div class="wrap"><h1>Website Playlists</h1>';
        if (!$id && !$location) {
            echo '<p>Combine published playlists for a website embed.</p><ul>';
            foreach (get_posts(['post_type'=>self::TYPE,'posts_per_page'=>-1]) as $post) {
                $saved=self::record($post->ID);
                if ($saved && self::manage($saved['location'])) {
                    echo '<li><a href="'.esc_url(self::page_url(['id'=>$post->ID])).'">'.esc_html($post->post_title).'</a></li>';
                }
            }
            echo '</ul><form method="get"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'">';
            HPADS_Admin::select('Location','location',array_column($locations,'title','id'),0);
            submit_button('Add Website Playlist');echo '</form></div>';return;
        }
        if (!self::manage($location)) { wp_die('Location unavailable.','',['response'=>403]); }
        $display=($record['display']??[])+self::DEFAULTS;
        wp_enqueue_style('hive-website-editor',plugins_url('assets/website-editor.css',HPADS_FILE),[],HPADS_VERSION);
        foreach (['website-rotation','website-editor'] as $asset) { wp_enqueue_script('hive-'.$asset,plugins_url('assets/'.$asset.'.js',HPADS_FILE),[],HPADS_VERSION,true); }
        wp_localize_script('hive-website-editor','HIVEWebsiteEditor',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hive_website_editor_'.$location),'location'=>$location]);
        $preview_url=HIVE_URLs::query(['hive_website_editor_preview'=>$location,'_wpnonce'=>wp_create_nonce('hive_website_editor_'.$location)],home_url('/'));
        echo '<section class="hive-website-workspace"><h2>Website playlist preview</h2><div class="hive-website-sizes">';
        foreach (['Desktop'=>1100,'Tablet'=>820,'Mobile'=>390] as $label=>$width) { echo '<button type="button" class="button" data-preview-width="'.$width.'" aria-pressed="'.($width===1100?'true':'false').'">'.$label.'</button> '; }
        echo '</div><div class="hive-website-preview-viewport"><iframe id="hive-website-editor-frame" title="Website playlist preview" src="'.esc_url($preview_url).'"></iframe></div><p id="hive-website-preview-status" role="status">Select source playlists to preview their published ads.</p><div id="hive-website-thumbnails" aria-label="Website playback order"></div></section>';
        echo '<p><a href="'.esc_url(HPADS_Venue_Workspace::url($location)).'">Location playlists</a></p>';
        if (!empty($_GET['saved'])) { echo '<div class="notice notice-success"><p>Website playlist saved.</p></div>'; }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="hpads-form">';
        wp_nonce_field('hive_website_playlist_'.$id);
        echo '<input type="hidden" name="action" value="hive_website_playlist"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="location" value="'.$location.'">';
        if ($record) {
            echo '<input type="hidden" name="revision" value="'.esc_attr(self::revision($record)).'">';
        }
        HPADS_Admin::field('Name','title',$record['title']??'');
        echo '<fieldset><legend><strong>Source playlists</strong></legend><p>Eligible ads rotate between the selected playlists.</p>';
        foreach (self::sources($location) as $source) {
            if (!HPADS_Core::can($source)) { continue; }
            echo '<label><input type="checkbox" name="sources[]" value="'.(int)$source['id'].'" '.checked(in_array((int)$source['id'],$record['sources']??[],true),true,false).'> '.esc_html($source['title']).'</label><br>';
        }
        echo '</fieldset><h2>Website Display</h2>';
        HPADS_Admin::select('Mode','mode',['single'=>'Single slide','carousel'=>'Multi-slide carousel'],$display['mode']);
        foreach (['desktop'=>'Desktop slides visible (1024px and wider)','tablet'=>'Tablet slides visible (768–1023px)',
            'mobile'=>'Mobile slides visible (under 768px)','seconds'=>'Desktop and tablet seconds per slide',
            'mobile_seconds'=>'Mobile seconds per slide','gap'=>'Gap (px)','padding'=>'Outer padding (px)','transition'=>'Transition (ms)'] as $key=>$label) {
            HPADS_Admin::field($label,$key,$display[$key],'number');
        }
        foreach (['autoplay'=>'Autoplay','loop'=>'Loop','arrows'=>'Arrows','dots'=>'Dots','swipe'=>'Drag/swipe'] as $key=>$label) {
            HPADS_Admin::check($label,$key,$display[$key]);
        }
        submit_button('Save Website Playlist');echo '</form>';
        if ($record) {
            echo '<h2>Preview and embed code</h2>';
            echo '<p><label>Venue website embed code<textarea readonly rows="5" class="large-text code" onclick="this.select()">'.esc_textarea(self::frame($id,['source'=>'client'])).'</textarea></label></p>';
            echo '<p><label>Shortcode for this site<input class="large-text code" readonly onclick="this.select()" value="'.esc_attr('[hive_website_playlist id="'.$id.'"]').'"></label></p>';
        }
        echo '</div>';
    }

    static function preview_ajax() {
        $location=absint($_POST['location']??0);
        check_ajax_referer('hive_website_editor_'.$location,'nonce');
        if (!self::manage($location)) { wp_send_json_error(['message'=>'Location unavailable.'],403); }
        $sources=HPADS_Core::ids($_POST['sources']??[]);
        $available=array_column(self::sources($location),'id');
        if (count($sources)>10 || array_diff($sources,$available)) { wp_send_json_error(['message'=>'Choose playlists at this location.'],403); }
        $display=self::DEFAULTS;
        $display['mode']=($_POST['mode']??'')==='single'?'single':'carousel';
        foreach (['desktop'=>[1,6],'tablet'=>[1,6],'mobile'=>[1,3],'seconds'=>[2,120],'mobile_seconds'=>[2,120],
            'gap'=>[0,48],'padding'=>[0,48],'transition'=>[0,1500]] as $key=>[$min,$max]) {
            $value=$_POST[$key]??self::DEFAULTS[$key];$display[$key]=max($min,min($max,is_scalar($value)?(int)$value:self::DEFAULTS[$key]));
        }
        foreach (['loop','autoplay','arrows','dots','swipe'] as $key) { $display[$key]=!empty($_POST[$key]); }
        wp_send_json_success(self::payload(['location'=>$location,'sources'=>$sources,'display'=>$display],[],true));
    }

    static function revision($record) { return hash('sha256',wp_json_encode($record)); }

    static function save() {
        $id=absint($_POST['id']??0);
        check_admin_referer('hive_website_playlist_'.$id);
        $old=$id?self::record($id):null;
        $location=absint($_POST['location']??0);
        if (($id && (!$old || $location!==(int)$old['location'])) || !self::manage($location)) { wp_die('Location unavailable.','',['response'=>403]); }
        $available=array_column(array_filter(self::sources($location),fn($p)=>HPADS_Core::can($p)),null,'id');
        $sources=HPADS_Core::ids($_POST['sources']??[]);
        $title=sanitize_text_field(wp_unslash($_POST['title']??''));
        if (!$title || strlen($title)>200 || !$sources || count($sources)>10 || array_diff($sources,array_keys($available))) {
            wp_die('Enter a name and choose up to ten playlists at this location.','',['back_link'=>true]);
        }
        $display=['mode'=>($_POST['mode']??'')==='single'?'single':'carousel'];
        foreach (['desktop'=>[1,6],'tablet'=>[1,6],'mobile'=>[1,3],'seconds'=>[2,120],'mobile_seconds'=>[2,120],
            'gap'=>[0,48],'padding'=>[0,48],'transition'=>[0,1500]] as $key=>[$min,$max]) {
            $value=$_POST[$key]??self::DEFAULTS[$key];
            $display[$key]=max($min,min($max,is_scalar($value)?(int)$value:self::DEFAULTS[$key]));
        }
        foreach (['loop','autoplay','arrows','dots','swipe'] as $key) { $display[$key]=!empty($_POST[$key]); }
        $data=['location'=>$location,'sources'=>$sources,'display'=>$display];
        $post=['post_type'=>self::TYPE,'post_status'=>'publish','post_title'=>$title,'meta_input'=>['_hive_website_playlist'=>$data]];
        if ($old) { $post['ID']=$id; }
        // Use a separate lock from the regular playlist IDs.
        $result=HPADS_Playlist_Limits::locked(-$id,function () use ($old,$id,$post,$location) {
            if (!self::manage($location)) { return HPADS_Core::error('Location unavailable.',403); }
            if ($old && (!is_string($_POST['revision']??null) ||
                !hash_equals(self::revision(self::record($id)),$_POST['revision']))) {
                return HPADS_Core::error('This website playlist was changed elsewhere. Reload it before saving.',409);
            }
            return wp_insert_post(wp_slash($post),true);
        });
        if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()),'',['back_link'=>true]); }
        foreach ($sources as $source_id) {
            $source=HPADS_Core::get($source_id,'playlist');
            $manifest=$source&&!empty($source['data']['published_version'])?HPADS_Core::version($source['data']['published_version']):null;
            if ($manifest) { self::warm_images($manifest['items']??[]); }
        }
        wp_safe_redirect(self::page_url(['id'=>$result,'saved'=>1]));exit;
    }

    static function shortcode($attrs) {
        $a=shortcode_atts(['id'=>0,'source'=>'client','partner'=>''],$attrs);
        return self::record(absint($a['id'])) && HPADS_Web_Metrics::valid_context($a['source'],$a['partner'])
            ? self::frame(absint($a['id']),['source'=>$a['source'],'partner'=>$a['partner']]) : '';
    }

    static function frame($id,$context=[],$preview=false) {
        $query=['hive_website_playlist'=>$id]+HPADS_Web_Metrics::embed_query('website',$id,$context['source']??'',$context['partner']??'');
        if ($preview) { $query['hive_preview']=wp_create_nonce('hive_website_preview_'.$id); }
        $bridge=HIVE_URLs::query('ver',HPADS_VERSION,plugins_url('assets/website-frame.js',HPADS_FILE));
        return '<iframe data-hive-website-playlist src="'.esc_url(HIVE_URLs::query($query,home_url('/'))).'" title="Website ad playlist" loading="lazy" allow="autoplay" style="display:block;width:100%;height:auto;aspect-ratio:16/9;border:0"></iframe><script defer src="'.esc_url($bridge).'"></script>';
    }

    static function payload($record,$context,$preview=false) {
        $groups=[];
        $location=HPADS_Core::get($record['location'],'location');
        $venue=$location?HPADS_Core::get($location['parent_id'],'company'):null;
        if ($venue && ($venue['data']['active']??true) && (!HPADS_Storage::active() ||
            !in_array('trash',[get_post_status(HPADS_Storage::post_id($location['id'])),get_post_status(HPADS_Storage::post_id($venue['id']))],true))) {
            foreach ($record['sources'] as $id) {
                $p=HPADS_Core::get($id,'playlist');
                if (!$p || (int)$p['parent_id']!==(int)$record['location'] || empty($p['data']['published_version']) ||
                    (HPADS_Storage::active() && get_post_status(HPADS_Storage::post_id($id))==='trash')) { continue; }
                $m=HPADS_Core::version($p['data']['published_version']);
                if (!$m || (int)$m['playlist_id']!==(int)$id || (int)$m['location_id']!==(int)$record['location']) { continue; }
                $items=HPADS_Embeds::public_items($m['items'],$m['version_id'],$id,$context+['source'=>'unknown']);
                foreach ($items as &$item) { if (empty($item['video'])) { $item['url']=self::image_url($item); } } unset($item);
                if ($preview) { foreach ($items as &$item) { $item['href']='#'; if (!empty($item['qr_enabled'])) { $raw=null;foreach($m['items'] as $candidate){if((int)($candidate['placement_id']??0)===$item['id']){$raw=$candidate;break;}}$item['qr_url']=$raw?(!empty($raw['qr_fixed'])?HPADS_Visit_Metrics::qr_url($raw,$m['version_id'],$id,['source'=>'screensaver']):(HPADS_Visit_Metrics::external_destination($raw)?:HPADS_Visit_Metrics::landing_url($item['id'],$m['version_id'],['source'=>'screensaver','origin'=>'qr']))):''; } } unset($item); }
                $groups[]=['id'=>(int)$id,'name'=>$p['title'],'items'=>$items,'metrics'=>$preview?null:HPADS_Web_Metrics::config('playlist',$id,$m['version_id'],$context)];
            }
        }
        return ['groups'=>$groups,'display'=>$record['display']+self::DEFAULTS,'preview'=>$preview];
    }

    static function route() {
        if (isset($_GET['hive_website_editor_preview'])) {
            $location=absint($_GET['hive_website_editor_preview']);
            if (!self::manage($location) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce']??'')),'hive_website_editor_'.$location)) { status_header(404);exit; }
            nocache_headers();header("Content-Security-Policy: frame-ancestors 'self'");
            self::document(['groups'=>[],'display'=>self::DEFAULTS,'preview'=>true]);
        }
        if (!isset($_GET['hive_website_playlist'])) { return; }
        $id=absint($_GET['hive_website_playlist']);
        $record=self::record($id);
        $context=HPADS_Web_Metrics::embed_context('website',$id,$_GET);
        $preview=isset($_GET['hive_preview']);
        if (!$record || $context===null || ($preview && (!self::manage($record['location']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['hive_preview'])),'hive_website_preview_'.$id)))) {
            status_header(404);exit;
        }
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header_remove('X-Frame-Options');
        header($preview?"Content-Security-Policy: frame-ancestors 'self'":'Content-Security-Policy: frame-ancestors *');
        $payload=self::payload($record,$context,$preview);
        $json=wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        if (($_GET['format']??'')==='json') {
            $tag='"'.hash('sha256',$json).'"';
            header('ETag: '.$tag);
            if (($_SERVER['HTTP_IF_NONE_MATCH']??'')===$tag) { status_header(304);exit; }
            header('Content-Type: application/json; charset=UTF-8');echo $json;exit;
        }
        self::document($payload);
    }

    static function document($payload) {
        $json=wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Website ad playlist</title>';
        foreach (['overlays.css','website-playlist.css'] as $asset) {
            echo '<link rel="stylesheet" href="'.esc_url(HIVE_URLs::query('ver',HPADS_VERSION,plugins_url('assets/'.$asset,HPADS_FILE))).'">';
        }
        echo '</head><body><main id="hive-carousel" aria-label="Website ads"><div id="hive-cards"></div><button type="button" id="hive-prev" aria-label="Previous ad" hidden>‹</button><button type="button" id="hive-next" aria-label="Next ad" hidden>›</button><nav id="hive-dots" aria-label="Choose ad" hidden></nav></main>';
        echo '<script type="application/json" id="hive-carousel-data">'.$json.'</script>';
        foreach (['vendor/qrcodegen.js','overlays.js','website-rotation.js','website-playlist.js'] as $asset) {
            echo '<script defer src="'.esc_url(HIVE_URLs::query('ver',HPADS_VERSION,plugins_url('assets/'.$asset,HPADS_FILE))).'"></script>';
        }
        echo '</body></html>';exit;
    }
}
