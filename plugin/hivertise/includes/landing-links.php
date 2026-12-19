<?php
if (!defined('ABSPATH')) { exit; }
/** Published landing destinations only; no caller-supplied redirect URL is accepted. */
final class HPADS_Landing_Links {
    static function destination($url) {
        if(!is_string($url)||$url===''||$url[0]==='#')return '';
        $url=html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8');
        // Relative editor links resolve against the same published landing-page base.
        if(!preg_match('~^[a-z][a-z0-9+.-]*:~i',$url))$url=WP_Http::make_absolute_url($url,home_url('/'));
        $p=wp_parse_url($url);
        if(!$p||!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass']))return '';
        parse_str($p['query']??'',$query);
        foreach(['adpoc_visit','adpoc_embed_click','adpoc_landing_click'] as $key)if(isset($query[$key]))return '';
        return esc_url_raw($url,['http','https']);
    }
    static function label($text,$fallback) {
        $text=trim(preg_replace('/\s+/u',' ',html_entity_decode(wp_strip_all_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8')));
        return $text!==''?$text:$fallback;
    }
    static function anchors($html,$unique=true) {
        // HTML attributes are read by WordPress's tokenizer; this expression only finds anchor labels.
        $html=preg_replace('~<!--.*?-->|<(script|style)\b[^>]*>.*?</\1\s*>~is','',$html);
        preg_match_all('~<a\b(?:[^>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>(.*?)</a\s*>~is',$html,$matches,PREG_SET_ORDER);
        $out=[];foreach($matches as $match){$p=new WP_HTML_Tag_Processor($match[0]);if(!$p->next_tag('A'))continue;$url=self::destination($p->get_attribute('href'));if(!$url)continue;
            $label=self::label($match[1],(string)($p->get_attribute('aria-label')?:$p->get_attribute('title')?:$url));
            $id='content_'.substr(hash('sha256',$url."\n".$label),0,32);$entry=['id'=>$id,'label'=>$label,'url'=>$url,'type'=>'content'];if($unique)$out[$id]=$entry;else $out[]=$entry;
        }return $out;
    }
    static function snapshot($item) {
        $d=$item['landing']??[];$prior=HPADS_Landing_Layout::$context;HPADS_Landing_Layout::$context=$item;
        try{
            $content=(!empty($d['custom_layout'])||!empty($d['divi_builder']))?($d['description']??''):HPADS_Landing_Layout::text($d);
            $html=HPADS_Landing_Layout::render_body($content);$links=self::anchors($html);
        }finally{HPADS_Landing_Layout::$context=$prior;}
        $url=self::destination($d['external_url']??'');if($url)$links['website']=['id'=>'website','label'=>'Visit website','url'=>$url,'type'=>'button'];
        return ['schema'=>1,'items'=>$links];
    }
    static function catalog($item) {
        $saved=$item['landing']['links']??null;
        if(is_array($saved)&&($saved['schema']??0)===1)return $saved['items']??[];
        // Older publications remain immutable. Only literal frozen anchors can be recovered.
        $d=$item['landing']??[];$links=self::anchors(wp_kses_post(($d['main_text']??'').' '.($d['description']??'')));
        $url=self::destination($d['external_url']??'');if($url)$links['website']=['id'=>'website','label'=>'Visit website','url'=>$url,'type'=>'button'];return $links;
    }
    static function url($item,$link,$context) {
        if(!HPADS_Visit_Metrics::valid_context($context))return '';
        $id=(int)$item['placement_id'];$version=(int)$item['version_id'];
        $variant=(int)($item['variant_id']??0);
        $grant=hash_hmac('sha256','landing-content:'.$id.':'.$version.':'.$link.'|'.wp_json_encode($context).($variant?'|creative-v1|'.$variant:''),wp_salt('auth'));
        return HIVE_URLs::query(['adpoc_landing_click'=>$link,'placement'=>$id,'publication'=>$version,'link_grant'=>$grant]+
            ($variant?['creative'=>$variant]:[])+HPADS_Visit_Metrics::context_query($context),home_url('/'));
    }
    static function rewrite($html,$item) {
        if(empty($item['version_id']))return $html;
        $catalog=self::catalog($item);$context=$item['tracking_context']??['source'=>'unknown','partner'=>'','origin'=>'unknown','journey'=>''];
        $queues=[];foreach(self::anchors($html,false) as $entry)$queues[$entry['url']][]=$entry['id'];$p=new WP_HTML_Tag_Processor($html);
        while($p->next_tag('A')){$url=self::destination($p->get_attribute('href'));if(!$url)continue;$candidates=[];foreach($catalog as $key=>$link)if(($link['type']??'')==='content'&&($link['url']??'')===$url)$candidates[$key]=$link;
            if(!$candidates)continue;
            // Distinct labels to the same destination retain their frozen identities where possible.
            $candidate=!empty($queues[$url])?array_shift($queues[$url]):null;$key=isset($candidates[$candidate])?$candidate:array_key_first($candidates);
            $tracked=self::url($item,$key,$context);if($tracked)$p->set_attribute('href',$tracked);
        }return $p->get_updated_html();
    }
    static function route() {
        if(!isset($_GET['adpoc_landing_click']))return;
        $link=$_GET['adpoc_landing_click'];$id=absint($_GET['placement']??0);$version=absint($_GET['publication']??0);$context=HPADS_Visit_Metrics::query_context($_GET);$grant=$_GET['link_grant']??'';
        if(!is_string($link)||!preg_match('/^content_[a-f0-9]{32}$/D',$link)||!is_array($context)||!is_string($grant))wp_die('This published link is unavailable.','HIVE',['response'=>404]);
        $variant=absint($_GET['creative']??0);
        $expected=hash_hmac('sha256','landing-content:'.$id.':'.$version.':'.$link.'|'.wp_json_encode($context).($variant?'|creative-v1|'.$variant:''),wp_salt('auth'));
        if(!hash_equals($expected,$grant))wp_die('This published link is unavailable.','HIVE',['response'=>404]);
        $item=HPADS_Visit_Metrics::item($id,$version);if($variant)$item=HPADS_Placement_Photos::variant($item,$variant);$catalog=$item?self::catalog($item):[];$entry=$catalog[$link]??null;$url=$entry?self::destination($entry['url']??''):'';
        if(!$url)wp_die('This published link is unavailable.','HIVE',['response'=>404]);
        $item['tracking_context']=$context;$item['link_id']=$link;
        nocache_headers();header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');
        HPADS_Visit_Metrics::record('landing_content',$item,HPADS_Event_Ledger::request_id());
        wp_redirect($url,302,'HIVE');exit;
    }
}
