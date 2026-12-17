<?php
if (!defined('ABSPATH')) { exit; }

final class HPADS_Website_Playlists {
    const TYPE = 'hpads_web_rotation';
    const PAGE = 'hive-website-playlists';
    const DEFAULTS = ['mode'=>'carousel','desktop'=>3,'tablet'=>2,'mobile'=>1,'seconds'=>7,'mobile_seconds'=>7,
        'gap'=>11,'padding'=>11,'transition'=>450,'autoplay'=>true,'loop'=>true,'arrows'=>true,'dots'=>false,'swipe'=>true];

    static function init() {
        add_action('admin_init',[self::class,'migrate_legacy'],9);
        add_action('admin_menu', [self::class,'menu'], 32);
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
        $playlist=HPADS_Core::get($id,'playlist');
        if(!$playlist||HPADS_Playlist_Limits::category($playlist)!=='website')return null;
        return ['id'=>(int)$playlist['id'],'title'=>$playlist['title'],'location'=>(int)$playlist['parent_id'],
            'sources'=>array_values(array_map('intval',$playlist['data']['sources']??[])),
            'display'=>($playlist['data']['website_display']??[])+self::DEFAULTS,'data'=>$playlist['data'],'revision'=>(int)$playlist['revision']];
    }

    static function resolve_id($id) {
        $id=absint($id);$map=get_option('hive_website_playlist_id_map',[]);
        return absint(is_array($map)?($map[$id]??$id):$id);
    }

    static function is_website($playlist) { return $playlist && HPADS_Playlist_Limits::category($playlist)==='website'; }

    /** Move legacy website-only posts into the shared playlist entity model, once. */
    static function migrate_legacy() {
        if(get_option('hive_website_playlist_schema')==='1')return;
        if(!HPADS_Workflow::global_admin())return;
        if(!add_option('hive_website_playlist_migrating',time(),'','no'))return;
        try {
            $map=get_option('hive_website_playlist_id_map',[]);if(!is_array($map))$map=[];
            foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>['publish','draft','private'],'posts_per_page'=>-1]) as $post){
                if(isset($map[$post->ID])&&HPADS_Core::get((int)$map[$post->ID],'playlist'))continue;
                $legacy=get_post_meta($post->ID,'_hive_website_playlist',true);if(!is_array($legacy))continue;
                $location=absint($legacy['location']??0);if(!HPADS_Core::get($location,'location'))continue;
                $display=(array)($legacy['display']??[]);$display=array_intersect_key($display,self::DEFAULTS)+self::DEFAULTS;
                $sources=[];
                foreach(array_unique(array_map('absint',(array)($legacy['sources']??[]))) as $source_id){$source=HPADS_Core::get($source_id,'playlist');if($source&&(int)$source['parent_id']===$location)$sources[]=$source_id;}
                $data=['purpose'=>'primary','category'=>'website','active_limit'=>HPADS_Playlist_Limits::ACTIVE['website'],
                    'items'=>[],'sources'=>$sources,
                    'website_display'=>$display,'managed_editor'=>1];
                $id=HPADS_Core::put('playlist',sanitize_text_field($post->post_title?:'Website'),$location,$data);
                if(is_wp_error($id))return;
                $map[(int)$post->ID]=(int)$id;
                update_option('hive_website_playlist_id_map',$map,false);
            }
            update_option('hive_website_playlist_schema','1',false);
        } finally { delete_option('hive_website_playlist_migrating'); }
    }

    static function sources($location) {
        return array_filter(HPADS_Core::all('playlist'),fn($p)=>
            (int)$p['parent_id']===(int)$location && HPADS_Core::can($p));
    }

    static function display_input($input) {
        $raw=$input['hive_website_display']??[];if(!is_array($raw))return HPADS_Core::error('Check the Website display settings.');
        $display=self::DEFAULTS;
        $display['mode']=($raw['mode']??'')==='single'?'single':'carousel';
        foreach(['desktop'=>[1,6],'tablet'=>[1,6],'mobile'=>[1,3],'seconds'=>[2,120],'mobile_seconds'=>[2,120],
            'gap'=>[0,48],'padding'=>[0,48],'transition'=>[0,1500]] as $key=>[$min,$max]){
            $value=$raw[$key]??self::DEFAULTS[$key];$display[$key]=max($min,min($max,is_scalar($value)?(int)$value:self::DEFAULTS[$key]));
        }
        foreach(['loop','autoplay','arrows','dots','swipe'] as $key)$display[$key]=!empty($raw[$key]);
        return $display;
    }

    static function playlist_box($post) {
        $playlist=HPADS_Native_Editor::record($post->ID);$location=(int)($playlist['parent_id']??absint($_GET['location_id']??0));
        if($playlist&&self::is_website($playlist)){
            $preview_url=HIVE_URLs::query(['hive_website_editor_preview'=>$location,'_wpnonce'=>wp_create_nonce('hive_website_editor_'.$location)],home_url('/'));
            echo '<section class="hive-website-workspace"><h2>Location Playback mix preview</h2><div class="hive-website-sizes">';
            foreach(['Desktop'=>1100,'Tablet'=>820,'Mobile'=>390] as $label=>$width)echo '<button type="button" class="button" data-preview-width="'.$width.'" aria-pressed="'.($width===1100?'true':'false').'">'.$label.'</button> ';
            echo '</div><div class="hive-website-preview-viewport"><iframe id="hive-website-editor-frame" title="Website preview of location Playback mix" src="'.esc_url($preview_url).'"></iframe></div><p id="hive-website-preview-status" role="status">Preview follows this location’s published Playback mix.</p><div id="hive-website-thumbnails" aria-label="Website playback order"></div></section>';
        }
        if(self::is_website($playlist)) {
            echo '<p>The website embed uses this location’s regular published playlists and Playback mix. Its content and playlist weights stay in sync with the location’s normal playback setup. Menus appear when they are included in that setup.</p>';
        } else {
            echo '<input type="hidden" name="hive_playlist_sources_present" value="1"><p>Include published playlists from this location. They play after this playlist’s own ads, in the order shown here. Each included version is saved into this playlist when you publish it.</p>';
            $sources=self::sources($location);$selected=array_values(array_map('intval',$playlist['data']['sources']??[]));$orders=array_flip($selected);
            if(!$sources){echo '<p>No other playlists are available at this location.</p>';}
            foreach($sources as $source){if((int)$source['id']===(int)($playlist['id']??0))continue;
                $version=(int)($source['data']['published_version']??0);$manifest=$version?HPADS_Core::version($version):null;$ready=$manifest&&(int)($manifest['playlist_id']??0)===(int)$source['id'];
                $disabled=!$ready;
                if($disabled&&in_array((int)$source['id'],$selected,true))echo '<input type="hidden" name="hive_playlist_sources['.(int)$source['id'].']" value="1"><input type="hidden" name="hive_playlist_source_order['.(int)$source['id'].']" value="'.((int)$orders[(int)$source['id']]+1).'">';
                echo '<p><label><input type="checkbox" name="hive_playlist_sources['.(int)$source['id'].']" value="1" '.checked(in_array((int)$source['id'],$selected,true),true,false).' '.disabled($disabled,true,false).'> '.esc_html($source['title']).'</label> ';
                echo '<label>Order <input type="number" min="1" max="20" name="hive_playlist_source_order['.(int)$source['id'].']" value="'.esc_attr(isset($orders[(int)$source['id']])?(int)$orders[(int)$source['id']]+1:count($orders)+1).'" class="small-text" '.disabled($disabled,true,false).'></label>';
                echo $ready?'<span class="description">Published</span>':'<span class="description">Publish this playlist first</span>';echo '</p>';
            }
        }
        if(self::is_website($playlist)){
            $display=($playlist['data']['website_display']??[])+self::DEFAULTS;
            echo '<hr><h3>Website display</h3><label>Mode <select name="hive_website_display[mode]">';foreach(['carousel'=>'Multi-slide carousel','single'=>'Single slide'] as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($display['mode'],$key,false).'>'.esc_html($label).'</option>';echo '</select></label>';
            foreach(['desktop'=>'Desktop slides visible','tablet'=>'Tablet slides visible','mobile'=>'Mobile slides visible','seconds'=>'Seconds per slide','mobile_seconds'=>'Mobile seconds per slide','gap'=>'Gap (px)','padding'=>'Outer padding (px)','transition'=>'Transition (ms)'] as $key=>$label)echo '<p><label>'.esc_html($label).' <input type="number" name="hive_website_display['.esc_attr($key).']" value="'.esc_attr($display[$key]).'" class="small-text"></label></p>';
            foreach(['autoplay'=>'Autoplay','loop'=>'Loop','arrows'=>'Arrows','dots'=>'Dots','swipe'=>'Drag/swipe'] as $key=>$label)echo '<p><label><input type="checkbox" name="hive_website_display['.esc_attr($key).']" value="1" '.checked(!empty($display[$key]),true,false).'> '.esc_html($label).'</label></p>';
            if(!empty($playlist['id']))echo '<p><label>Website embed shortcode<input readonly class="widefat code" onclick="this.select()" value="'.esc_attr('[hive_website_playlist id="'.$playlist['id'].'"]').'"></label></p>';
        }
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
        foreach (HPADS_Core::all('playlist') as $record) if(self::is_website($record)&&in_array((int)$playlist_id,array_map('intval',$record['data']['sources']??[]),true))return true;
        return false;
    }

    static function page() {
        $legacy_id=absint($_GET['id']??0);$map=get_option('hive_website_playlist_id_map',[]);
        $id=absint($map[$legacy_id]??$legacy_id);
        if($id){$playlist=HPADS_Core::get($id,'playlist');if(!$playlist||!self::is_website($playlist)||!self::manage($playlist['parent_id']))wp_die('Website playlist unavailable.','',['response'=>403]);wp_safe_redirect(HPADS_Native_Editor::url('hpads_playlist',$id));exit;}
        $location=absint($_GET['location']??0);
        if($location){if(!self::manage($location))wp_die('Location unavailable.','',['response'=>403]);wp_safe_redirect(HIVE_URLs::query(['location_id'=>$location,'hive_playlist_type'=>'website'],HPADS_Native_Editor::url('hpads_playlist')));exit;}
        wp_safe_redirect(admin_url('edit.php?post_type=hpads_playlist'));exit;
    }

    static function preview_ajax() {
        $location=absint($_POST['location']??0);
        check_ajax_referer('hive_website_editor_'.$location,'nonce');
        if (!self::manage($location)) { wp_send_json_error(['message'=>'Location unavailable.'],403); }
        $sources=HPADS_Core::ids($_POST['sources']??[]);
        $available=array_column(self::sources($location),'id');
        if (count($sources)>20 || array_diff($sources,$available)) { wp_send_json_error(['message'=>'Choose up to 20 playlists at this location.'],403); }
        foreach($sources as $source_id){$source=HPADS_Core::get($source_id,'playlist');$version=(int)($source['data']['published_version']??0);$manifest=$version?HPADS_Core::version($version):null;if(!$manifest||(int)($manifest['playlist_id']??0)!==(int)$source_id||(int)($manifest['location_id']??0)!==$location){wp_send_json_error(['message'=>'Publish each included playlist before previewing it.'],400);}}
        $display=self::DEFAULTS;
        $display['mode']=($_POST['mode']??'')==='single'?'single':'carousel';
        foreach (['desktop'=>[1,6],'tablet'=>[1,6],'mobile'=>[1,3],'seconds'=>[2,120],'mobile_seconds'=>[2,120],
            'gap'=>[0,48],'padding'=>[0,48],'transition'=>[0,1500]] as $key=>[$min,$max]) {
            $value=$_POST[$key]??self::DEFAULTS[$key];$display[$key]=max($min,min($max,is_scalar($value)?(int)$value:self::DEFAULTS[$key]));
        }
        foreach (['loop','autoplay','arrows','dots','swipe'] as $key) { $display[$key]=!empty($_POST[$key]); }
        wp_send_json_success(self::payload(['location'=>$location,'sources'=>$sources,'display'=>$display],[],true));
    }

    static function shortcode($attrs) {
        $a=shortcode_atts(['id'=>0,'source'=>'client','partner'=>''],$attrs);
        $id=self::resolve_id($a['id']);
        return self::record($id) && HPADS_Web_Metrics::valid_context($a['source'],$a['partner'])
            ? self::frame($id,['source'=>$a['source'],'partner'=>$a['partner']]) : '';
    }

    static function frame($id,$context=[],$preview=false) {
        $query=['hive_website_playlist'=>$id]+HPADS_Web_Metrics::embed_query('website',$id,$context['source']??'',$context['partner']??'');
        if ($preview) { $query['hive_preview']=wp_create_nonce('hive_website_preview_'.$id); }
        $bridge=HIVE_URLs::query('ver',HPADS_VERSION,plugins_url('assets/website-frame.js',HPADS_FILE));
        return '<iframe data-hive-website-playlist src="'.esc_url(HIVE_URLs::query($query,home_url('/'))).'" title="Website ad playlist" loading="lazy" allow="autoplay" style="display:block;width:100%;height:auto;aspect-ratio:16/9;border:0"></iframe><script defer src="'.esc_url($bridge).'"></script>';
    }

    static function payload($record,$context,$preview=false) {
        $groups=[];$fallback=[];
        $location=HPADS_Core::get($record['location'],'location');
        $venue=$location?HPADS_Core::get($location['parent_id'],'company'):null;
        if ($venue && ($venue['data']['active']??true) && (!HPADS_Storage::active() ||
            !in_array('trash',[get_post_status(HPADS_Storage::post_id($location['id'])),get_post_status(HPADS_Storage::post_id($venue['id']))],true))) {
            $location_data=$location['data'];$mix=$location_data['playback_mix']??[];
            $sources=[];$fallback_sources=[];$selected=HPADS_Core::selected(['id'=>0,'parent_id'=>(int)$location['id'],'data'=>[]]);
            if(!empty($mix['enabled'])){
                foreach($mix['groups']??[] as $group)$sources[]=['id'=>(int)$group['playlist_id'],'weight'=>max(1,(int)$group['weight'])];
                if(!empty($mix['fallback_id']))$fallback_sources[]=['id'=>(int)$mix['fallback_id'],'weight'=>1];
            }else{
                $primary=$selected['primary']??0;$secondary=$selected['secondary']??0;$house=$selected['house']??0;
                if(($location_data['secondary_mode']??'fallback')==='interleave'){
                    if($primary)$sources[]=['id'=>(int)HPADS_Core::version($primary)['playlist_id'],'weight'=>1];
                    if($secondary)$sources[]=['id'=>(int)HPADS_Core::version($secondary)['playlist_id'],'weight'=>1];
                }elseif($primary)$sources[]=['id'=>(int)HPADS_Core::version($primary)['playlist_id'],'weight'=>1];
                elseif($secondary)$sources[]=['id'=>(int)HPADS_Core::version($secondary)['playlist_id'],'weight'=>1];
                if(!empty($location_data['house_rotation'])&&$house)$sources[]=['id'=>(int)HPADS_Core::version($house)['playlist_id'],'weight'=>1];
                elseif($house)$fallback_sources[]=['id'=>(int)HPADS_Core::version($house)['playlist_id'],'weight'=>1];
                if(!$sources&&$secondary&&!in_array((int)HPADS_Core::version($secondary)['playlist_id'],array_column($sources,'id'),true))$sources[]=['id'=>(int)HPADS_Core::version($secondary)['playlist_id'],'weight'=>1];
            }
            $make_group=function($entry,$is_fallback=false)use($record,$context,$preview){
                $id=(int)$entry['id'];$p=HPADS_Core::get($id,'playlist');
                if(!$p||(int)$p['parent_id']!==(int)$record['location']||empty($p['data']['published_version'])||
                    (HPADS_Storage::active()&&get_post_status(HPADS_Storage::post_id($id))==='trash'))return null;
                $m=HPADS_Core::version($p['data']['published_version']);
                if(!$m||(int)$m['playlist_id']!==$id||(int)$m['location_id']!==(int)$record['location'])return null;
                $version=(int)$m['version_id'];$items=HPADS_Embeds::public_items($m['items'],$version,$id,$context+['source'=>'unknown']);
                foreach($items as &$item){$item['source_title']=$p['title'];if(empty($item['video']))$item['url']=self::image_url($item);if(!empty($item['photos']))foreach($item['photos'] as &$photo){$photo['url']=self::image_url($photo);}unset($photo);if($preview){$item['href']='#';if(!empty($item['qr_enabled'])){$raw=null;foreach($m['items'] as $candidate){if((int)($candidate['placement_id']??0)===$item['id']){$raw=$candidate;break;}}$item['qr_url']=$raw?(!empty($raw['qr_fixed'])?HPADS_Visit_Metrics::qr_url($raw,$version,$id,['source'=>'screensaver']):(HPADS_Visit_Metrics::qr_destination($raw)?:HPADS_Visit_Metrics::landing_url($item['id'],$version,['source'=>'screensaver','origin'=>'qr']))):'';}}}unset($item);
                return ['id'=>$id,'name'=>$p['title'],'weight'=>max(1,(int)($entry['weight']??1)),'fallback'=>$is_fallback,'items'=>$items,
                    'metrics'=>$preview?null:HPADS_Web_Metrics::config('playlist',$id,$version,$context)];
            };
            foreach($sources as $entry){$group=$make_group($entry);if($group)$groups[]=$group;}
            foreach($fallback_sources as $entry){$group=$make_group($entry,true);if($group)$fallback[]=$group;}
        }
        return ['groups'=>$groups,'fallback'=>$fallback,'display'=>$record['display']+self::DEFAULTS,'preview'=>$preview,'published_version_id'=>0];
    }

    static function route() {
        if (isset($_GET['hive_website_editor_preview'])) {
            $location=absint($_GET['hive_website_editor_preview']);
            if (!self::manage($location) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce']??'')),'hive_website_editor_'.$location)) { status_header(404);exit; }
            nocache_headers();header("Content-Security-Policy: frame-ancestors 'self'");
            self::document(['groups'=>[],'display'=>self::DEFAULTS,'preview'=>true]);
        }
        if (!isset($_GET['hive_website_playlist'])) { return; }
        $id=self::resolve_id($_GET['hive_website_playlist']);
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
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Location playlist display</title>';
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
