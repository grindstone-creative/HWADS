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
        echo '<p>Choose a WordPress page for the shared layout. Put <code>[hive_ad_content]</code> where each ad’s simple-editor text should appear. Optional: <code>[hive_ad_title]</code> and <code>[hive_ad_media]</code>. Changing this page updates the shared design for all ads using it; published ad text remains frozen until its playlist is updated. Existing custom ad layouts keep their saved content.</p>';
    }
    static function placeholder($text) { return is_user_logged_in() && current_user_can('edit_pages')?'<p class="hwads-layout-placeholder">'.esc_html($text).'</p>':''; }
    static function is_layout($body) {
        if(!is_string($body))return true;
        return (bool)preg_match('/\[(?:et_pb_[a-z0-9_]+|hwads_ad_(?:content|title|media))\b/i',$body);
    }
    static function text($landing) {
        $text=$landing['main_text']??null;
        // New publications distinguish an intentional empty text field from old empty defaults.
        if(is_string($text)&&($text!==''||!empty($landing['main_text_explicit'])))return $text;
        $body=$landing['description']??'';
        if(!empty($landing['divi_builder'])||!empty($landing['custom_layout'])||self::is_layout($body))return '';
        return is_string($body)?$body:'';
    }
    static function simple_content($landing) { return wpautop(wp_kses_post(self::text($landing))); }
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
        if(!empty($in['single_landing_editor'])){$in['landing_text']='';return $in;}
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
        $i=self::$context;if (!($i['landing']['show_ad'] ?? true)) { return ''; }return strpos($i['mime'] ?? '','video/')===0?'<video controls playsinline style="max-width:100%;height:auto" src="'.esc_url($i['url']).'"></video>':'<img style="max-width:100%;height:auto" src="'.esc_url($i['url'] ?? '').'" alt="'.esc_attr($i['landing']['alt'] ?? $i['title'] ?? '').'">';
    }
    static function default_body($content,$post) {
        if ($content!=='' || !in_array($post->post_type ?? '',['hpads_template','hpads_placement'],true)) { return $content; }
        $source=!empty($_GET['source_template_id'])?HPADS_Placements::source(absint($_GET['source_template_id'])):null;
        return $source?self::editor_body($source['data']['description'] ?? '',$source['data']):'[hive_ad_title heading="1"]
[hive_ad_media]';
    }
    static function draft_item($r) {
        $d=$r['data'];$pid=HPADS_Storage::post_id($r['id']);$builder=HPADS_Divi::custom_layout($r['id']);
        return ['placement_id'=>$r['id'],'title'=>$r['title'],'url'=>wp_get_attachment_url($d['attachment_id']),'mime'=>get_post_mime_type($d['attachment_id']),'landing'=>['custom_layout'=>!empty($d['landing_layout_custom']),'description'=>$d['description'] ?? '','main_text'=>$d['landing_text'] ?? ($builder?'':($d['description'] ?? '')),'main_text_explicit'=>array_key_exists('landing_text',$d),'show_ad'=>$d['show_ad_on_page'] ?? true,'show_title'=>$d['show_page_title'] ?? true,'divi_builder'=>$builder,'alt'=>$d['media_alt'] ?? '']];
    }
    static function render($item) {
        $base=empty($item['landing']['divi_builder']) && empty($item['landing']['custom_layout'])?self::base():null;
        $body=$base?$base->post_content:($item['landing']['description'] ?? '');
        $custom=!empty($item['landing']['custom_layout']) || !empty($item['landing']['divi_builder']) || self::is_layout($body);
        if (!$base && !$custom) { return false; }
        $layout=$base?:get_post(HPADS_Storage::post_id($item['placement_id'] ?? 0));if (!$layout) { return false; }
        $prior=self::$context;$original=$GLOBALS['post'] ?? null;self::$context=$item;$GLOBALS['post']=clone $layout;$GLOBALS['post']->post_content=$body;setup_postdata($GLOBALS['post']);
        try {
            // Render before wp_head so module-generated styles can be enqueued in time.
            $rendered=HPADS_Landing_Links::rewrite(HPADS_Divi::render($body),$item);
            get_header();echo '<div id="main-content"><div class="entry-content">'.$rendered.'</div></div>';get_footer();
        }
        finally { self::$context=$prior;$GLOBALS['post']=$original;if ($original) { setup_postdata($original); } }
        return true;
    }
}
