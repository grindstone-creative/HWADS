<?php
if (!defined('ABSPATH')) { exit; }
/** A shared WordPress/Divi page supplies layout; ad text remains a frozen per-placement value. */
final class HPADS_Landing_Layout {
    static $context=null;
    static $rendering_content=false;
    static function init() {
        add_shortcode('hwads_ad_content',[__CLASS__,'content']);
        add_shortcode('hwads_ad_title',[__CLASS__,'title']);
        add_shortcode('hwads_ad_media',[__CLASS__,'media']);
        add_filter('default_content',[__CLASS__,'default_body'],10,2);
    }
    static function candidate($id,$check_access=false) {
        $p=get_post($id);return $p && $p->post_type==='page' && in_array($p->post_status,['publish','private'],true) && !$p->post_password && (!$check_access || current_user_can('edit_post',$p->ID))?$p:null;
    }
    static function base() { return self::candidate(absint(get_option('hpads_settings',[])['landing_page_id'] ?? 0)); }
    static function setting() {
        $options=[0=>'Built-in layout (no shared page)'];
        foreach (get_posts(['post_type'=>'page','post_status'=>['publish','private'],'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']) as $p) { if (self::candidate($p->ID,true)) { $options[$p->ID]=$p->post_title; } }
        HPADS_Admin::select('Default landing-page layout','landing_page_id',$options,get_option('hpads_settings',[])['landing_page_id'] ?? 0);
        echo '<p>Choose a WordPress page for the shared layout. Put <code>[hive_ad_title]</code> and <code>[hive_ad_media]</code> in separate rows so each row can be omitted when its ad setting is unchecked. Each ad’s saved landing-page body is displayed below the shared layout. Published bodies still come from the published ad version.</p>';
    }
    static function placeholder($text) { return is_user_logged_in() && current_user_can('edit_pages')?'<p class="hwads-layout-placeholder">'.esc_html($text).'</p>':''; }
    static function is_layout($body) {
        if(!is_string($body))return true;
        return (bool)preg_match('/\[(?:et_pb_[a-z0-9_]+|(?:hwads|hive)_ad_(?:content|title|media))\b/i',$body);
    }
    static function text($landing) {
        $text=$landing['main_text']??null;
        // The native WordPress editor stores the landing body in description. Older
        // publication snapshots can also contain an explicitly empty main_text from
        // before that editor became the single source of ad content. A real plain body
        // in the same frozen snapshot must remain visible in that case.
        if(is_string($text)&&$text!=='')return $text;
        $body=$landing['description']??'';
        if(!empty($landing['divi_builder'])||!empty($landing['custom_layout'])||self::is_layout($body))return '';
        return is_string($body)?$body:'';
    }
    static function simple_content($landing) { return wpautop(wp_kses_post(self::text($landing))); }
    /** Render ordinary editor HTML without Divi's builder-only content filters. */
    static function render_body($body) {
        $body=wp_kses_post((string)$body);
        if (preg_match('/\[et_pb_[a-z0-9_]+(?:\s|\])/i',$body)) { return HPADS_Divi::render($body); }
        return do_shortcode(shortcode_unautop(wpautop($body)));
    }
    /** Inline old ad-text placeholders without evaluating unrelated shortcodes or Divi modules. */
    static function editor_body($body,$data) {
        $text=(string)($data['landing_text']??'');
        $body=preg_replace('~<p>\s*(\[(?:hwads|hive)_ad_content\s*\])\s*</p>~i','$1',$body);
        if(preg_match('/(?<!\[)\[(?:hwads|hive)_ad_content\s*\](?!\])/i',$body))return preg_replace_callback('/(?<!\[)\[(?:hwads|hive)_ad_content\s*\](?!\])/i',function()use($text){return $text;},$body);
        if(trim($body)==='')return $text;
        if($text==='' || str_contains($body,$text))return $body;
        if(preg_match('/\[et_pb_[a-z0-9_]+\b/i',$body))return $body."\n".'[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]'.$text.'[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
        return $body."\n\n".$text;
    }
    static function normalize_input($in,$old=[],$builder=false) {
        if(!empty($in['single_landing_editor'])){
            $in['landing_text']='';
            // The native editor is the ad's text editor. Plain copy must not be
            // tagged as a custom Divi layout, or the published body can be sent
            // through Divi's builder-only rendering path and disappear.
            if(!$builder&&!self::is_layout($in['description']??''))$in['_hwads_plain_content']=true;
            return $in;
        }
        if($builder||!empty($old['landing_layout_custom'])||empty($in['landing_options'])||!is_string($in['description']??null))return $in;
        $body=$in['description'];$before=$old['description']??'';
        // A plain Classic body edit is ad text, not a new layout. An explicitly edited/cleared
        // dedicated text field takes priority; builder/layout bodies are never inferred as text.
        if($body!==$before&&!self::is_layout($body)&&(!array_key_exists('landing_text',$in)||$in['landing_text']===($old['landing_text']??''))){
            $in['landing_text']=$body;
            if(self::is_layout($before))$in['description']=$before;
            $in['_hwads_plain_content']=true;
        }
        return $in;
    }
    static function content() {
        if (!self::$context) { return self::placeholder('Ad text will appear here.'); }
        if (self::$rendering_content) { return ''; }self::$rendering_content=true;
        try { return do_shortcode(shortcode_unautop(wpautop(wp_kses_post(self::text(self::$context['landing']))))); }
        finally { self::$rendering_content=false; }
    }
    static function title($attrs=[]) {
        if (!self::$context) { return self::placeholder('Ad title'); }
        if (!(self::$context['landing']['show_title'] ?? true)) { return ''; }
        $text=esc_html(self::$context['title'] ?? '');$level=absint(is_array($attrs)?($attrs['heading'] ?? 0):0);return $level>=1 && $level<=6?'<h'.$level.'>'.$text.'</h'.$level.'>':$text;
    }
    static function media() {
        if (!self::$context) { return self::placeholder('Ad image or video will appear here.'); }
        $item=self::$context;
        if (!empty($item['gallery'])) { return self::album($item['gallery']); }
        if (!($item['landing']['show_ad']??true)) { return ''; }
        $url=esc_url($item['url']??'');
        if (strpos($item['mime']??'','video/')===0) {
            return '<video controls playsinline style="max-width:100%;height:auto" src="'.$url.'"></video>';
        }
        $alt=esc_attr($item['landing']['alt']??$item['title']??'');
        $image='<img style="max-width:100%;height:auto" src="'.$url.'" alt="'.$alt.'">';
        if (empty($item['qr_enabled']) || empty($item['version_id'])) { return $image; }

        $qr_url=HPADS_Visit_Metrics::qr_url($item,(int)$item['version_id'],(int)($item['playlist_id']??0),['source'=>'unknown']);
        if (!$qr_url) { return $image; }
        wp_enqueue_style('hwads-overlays',plugins_url('assets/overlays.css',HPADS_FILE),[],HPADS_VERSION);
        wp_enqueue_script('hpads-qr-library',plugins_url('assets/vendor/qrcodegen.js',HPADS_FILE),[],HPADS_VERSION,true);
        wp_enqueue_script('hwads-overlays',plugins_url('assets/overlays.js',HPADS_FILE),['hpads-qr-library'],HPADS_VERSION,true);
        wp_enqueue_script('hivertise-landing-qr',plugins_url('assets/landing-qr.js',HPADS_FILE),['hwads-overlays'],HPADS_VERSION,true);
        $qr=['qr_enabled'=>true,'qr_url'=>$qr_url,'qr_layout'=>$item['qr_layout']??[]];
        $width=max(1,(int)($item['width']??1920));
        return '<div class="hwads-surface" style="width:'.$width.'px;max-width:100%" data-hivertise-landing-qr="'.esc_attr(wp_json_encode($qr)).'">'.
            '<img style="display:block;width:100%;height:auto" src="'.$url.'" alt="'.$alt.'"></div>';
    }
    private static function album($photos) {
        $html='<section class="hivertise-photo-album" aria-label="Photo album"><h2>Photos</h2><ul style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr));gap:12px;margin:0;padding:0;list-style:none">';
        foreach ($photos as $index=>$photo) {
            $url=esc_url($photo['url']);
            if (!$url) { continue; }
            $label=trim((string)($photo['alt']??''))?:'Photo '.($index+1);
            $html.='<li><a href="'.$url.'" aria-label="'.esc_attr('View '.$label.' at full size').'"><img src="'.$url.'" alt="'.esc_attr($label).'" loading="lazy" decoding="async" width="'.(int)$photo['width'].'" height="'.(int)$photo['height'].'" style="display:block;width:100%;height:auto"></a></li>';
        }
        return $html.'</ul></section>';
    }
    static function default_body($content,$post) {
        if ($content!=='' || !in_array($post->post_type ?? '',['hpads_template','hpads_placement'],true)) { return $content; }
        $source=!empty($_GET['source_template_id'])?HPADS_Placements::source(absint($_GET['source_template_id'])):null;
        return $source?self::editor_body($source['data']['description'] ?? '',$source['data']):$content;
    }
    static function draft_item($r) {
        $d=$r['data'];$builder=$d['review_divi_builder']??HPADS_Divi::custom_layout($r['id']);
        [$owner_type,$owner_id]=HPADS_Workflow::owner_ref($r);$playlist=HPADS_Core::get($d['rotation_id']??0,'playlist');$location=HPADS_Core::get($playlist['parent_id']??($d['locations'][0]??0),'location');
        $gallery=[];
        $gallery_ids=($d['photo_mode']??'album')==='album'?($d['photo_ids']??[]):[];
        foreach ($gallery_ids as $id) {
            $photo=HPADS_Placement_Photos::gallery_info($id);
            if (!is_wp_error($photo)) { $gallery[]=$photo; }
        }
        return ['gallery'=>$gallery,'placement_id'=>$r['id'],'location_id'=>(int)($location['id']??0),'owner_type'=>$owner_type,'owner_id'=>(int)$owner_id,'title'=>$r['title'],'url'=>wp_get_attachment_url($d['attachment_id']),'mime'=>get_post_mime_type($d['attachment_id']),'landing'=>['custom_layout'=>!empty($d['landing_layout_custom']),'description'=>$d['description'] ?? '','main_text'=>$d['landing_text'] ?? ($builder?'':($d['description'] ?? '')),'main_text_explicit'=>array_key_exists('landing_text',$d),'show_ad'=>$d['show_ad_on_page'] ?? true,'show_title'=>$d['show_page_title'] ?? true,'show_logo'=>$d['show_logo_on_page'] ?? true,'divi_builder'=>$builder,'alt'=>$d['media_alt'] ?? '', 'caption'=>$d['caption'] ?? '', 'external_url'=>$d['link_url'] ?? '']];
    }
    /** Remove reserved slots from render-time copies and discard wrappers emptied by the removal. */
    private static function without_slots($markup,$slots) {
        $tags=[];
        foreach ($slots as $slot) {
            $tags[]='hive_ad_'.$slot;
            $tags[]='hwads_ad_'.$slot;
        }
        if (!preg_match('/'.get_shortcode_regex($tags).'/s',$markup)) { return $markup; }
        $empty_slot='<!--hivertise-empty-ad-slot-->';
        $wrappers=['et_pb_section','et_pb_row','et_pb_row_inner','et_pb_column','et_pb_column_inner','et_pb_text','et_pb_code'];
        $pattern='/'.get_shortcode_regex(array_merge($tags,$wrappers)).'/s';
        $result=preg_replace_callback($pattern,static function($match) use ($tags,$slots,$empty_slot) {
            if ($match[1] || $match[6]) { return $match[0]; }
            if (in_array($match[2],$tags,true)) { return $empty_slot; }
            $inner=$match[5] ?? '';
            $next=self::without_slots($inner,$slots);
            if ($next===$inner) { return $match[0]; }
            // A legacy layout may wrap a reserved slot in a paragraph, heading, or div.
            if (trim(strip_tags($next,'<img><video><audio><iframe><svg><figure><hr><input>'))==='') {
                return '';
            }
            return '['.$match[2].$match[3].']'.$next.'[/'.$match[2].']';
        },$markup);
        $result=preg_replace('~<(p|h[1-6]|div)(?:\s[^>]*)?>\s*'.preg_quote($empty_slot,'~').'\s*</\1>~i','',$result);
        return str_replace($empty_slot,'',$result);
    }

    private static function body($landing) {
        $description=(string)($landing['description'] ?? '');
        if (!empty($landing['custom_layout']) || !empty($landing['divi_builder']) || self::is_layout($description)) {
            if (trim($description)!=='') {
                return self::editor_body($description,['landing_text'=>self::text($landing)]);
            }
        }
        return self::text($landing);
    }

    static function published_body($landing) {
        // Match the native editor's treatment of historical text and placeholders.
        $description=(string)($landing['description']??'');
        $body=self::editor_body($description,['landing_text'=>$landing['main_text']??'']);
        return self::without_slots($body,['title','media','content']);
    }

    static function decorate_published($content,$item,$base) {
        $landing=$item['landing']??[];
        $show_title=$landing['show_title']??true;
        $show_media=!empty($item['gallery'])||(($landing['show_ad']??true)&&!empty($item['url']));
        $omit=['content'];
        if(!$show_title)$omit[]='title';
        if(!$show_media)$omit[]='media';
        $shell=($show_title||$show_media)?self::without_slots($base->post_content??'',$omit):'';
        $header=HPADS_Public_Landing_Pages::logo($item);
        if($base&&trim($shell)!==''){
            $original=$GLOBALS['post'];
            $GLOBALS['post']=clone $base;
            $GLOBALS['post']->post_content=$shell;
            setup_postdata($GLOBALS['post']);
            try{$header.=HPADS_Divi::render($shell);}
            finally{$GLOBALS['post']=$original;setup_postdata($original);}
        }
        if($show_media){
            if(!has_shortcode($shell,'hive_ad_media')&&!has_shortcode($shell,'hwads_ad_media')){
                $header.='<div class="hivertise-landing-media">'.self::media().'</div>';
            }
            if(!empty($landing['caption']))$header.='<p class="hivertise-landing-caption">'.esc_html($landing['caption']).'</p>';
        }
        if(!empty($landing['external_url'])){
            $url=HPADS_Visit_Metrics::url('landing_link',$item['placement_id'],$item['version_id'],$item['tracking_context'],(int)($item['variant_id']??0));
            if($url)$content.='<p><a rel="noopener noreferrer" href="'.esc_url($url).'">Visit website</a></p>';
        }
        return HPADS_Landing_Links::rewrite($header.$content,$item);
    }

    static function render($item) {
        $landing=$item['landing'] ?? [];
        $base=self::base();
        $pid=HPADS_Storage::post_id($item['placement_id'] ?? 0);
        $post=$pid?get_post($pid):null;
        if (!$post) { return false; }

        $show_title=($landing['show_title'] ?? true);
        $show_media=!empty($item['gallery']) || (($landing['show_ad'] ?? true) && !empty($item['url']));
        $shell=$base->post_content ?? '';
        $omit=['content'];
        if (!$show_title) { $omit[]='title'; }
        if (!$show_media) { $omit[]='media'; }
        $shell=($show_title || $show_media) ? self::without_slots($shell,$omit) : '';
        $body=self::without_slots(self::body($landing),['title','media','content']);

        $prior=self::$context;
        $original=$GLOBALS['post'] ?? null;
        self::$context=$item;
        try {
            // Render the shared page and saved body separately so Divi sections in the body
            // render as their own sections, with the correct post context and full row width.
            $header='';
            if ($show_title && !has_shortcode($shell,'hive_ad_title') && !has_shortcode($shell,'hwads_ad_title')) {
                $header.='<div class="hivertise-landing-title" style="max-width:840px;width:88%;margin:1.5rem auto;text-align:center">'.self::title(['heading'=>1]).'</div>';
            }
            if ($base && trim($shell)!=='') {
                $GLOBALS['post']=clone $base;
                $GLOBALS['post']->post_content=$shell;
                setup_postdata($GLOBALS['post']);
                $header.=HPADS_Divi::render($shell);
            }
            if ($show_media && !has_shortcode($shell,'hive_ad_media') && !has_shortcode($shell,'hwads_ad_media')) {
                $header.='<div class="hivertise-landing-media" style="max-width:760px;width:88%;margin:1.5rem auto;text-align:center">'.self::media().'</div>';
            }
            $GLOBALS['post']=clone $post;
            $GLOBALS['post']->post_title=$item['title'] ?? '';
            $GLOBALS['post']->post_content=$body;
            setup_postdata($GLOBALS['post']);
            $rendered=trim($body)!==''?self::render_body($body):'';
            if (!$base && empty($landing['custom_layout']) && empty($landing['divi_builder'])) {
                if ($show_media && !empty($landing['caption'])) {
                    $header.='<p class="hivertise-landing-caption">'.esc_html($landing['caption']).'</p>';
                }
                if (!empty($landing['external_url'])) {
                    $rendered.='<p><a rel="noopener noreferrer" href="'.esc_url($landing['external_url']).'">Visit website</a></p>';
                }
            }
            $output=HPADS_Public_Landing_Pages::logo($item).HPADS_Landing_Links::rewrite($header.$rendered,$item);
            get_header();
            echo '<div id="main-content"><div class="entry-content">'.$output.'</div></div>';
            get_footer();
        }
        finally {
            self::$context=$prior;
            $GLOBALS['post']=$original;
            if ($original) { setup_postdata($original); }
        }
        return true;
    }
}
