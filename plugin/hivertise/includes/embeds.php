<?php
if (!defined('ABSPATH')) { exit; }
/** Public embeds expose published snapshot content only, never templates or drafts. */
final class HPADS_Embeds {
    static function init() {
        add_shortcode('hwads_playlist',[__CLASS__,'playlist_shortcode']);
        add_shortcode('hwads_placement',[__CLASS__,'placement_shortcode']);
        add_action('template_redirect',[__CLASS__,'route'],0);
    }
    static function url($type,$id,$json=false) { return HIVE_URLs::query(array_filter(['adpoc_embed'=>$type,'id'=>(int)$id,'format'=>$json?'json':null]),home_url('/')); }
    static function payload($type,$id,$context=[]) {
        if ($type==='location') { return self::location_payload($id); }
        if ($type==='device') { return self::device_payload($id); }
        if (!in_array($type,['playlist','placement'],true) || !$id) { return null; }
        if ($type==='placement') { $item=HPADS_Placements::published_item($id);if (!$item) { return null; }$items=[$item];$version=(int)($item['version_id']??0); }
        else {
            $p=HPADS_Core::get($id,'playlist');if (!$p || empty($p['data']['published_version'])) { return null; }
            $m=HPADS_Core::version($p['data']['published_version']);if (!$m || (int)$m['playlist_id']!==(int)$id) { return null; }$items=$m['items'];$version=$m['version_id'];
        }
        $playlist=(int)($type==='placement'?($item['playlist_id']??0):$m['playlist_id']);
        $public=self::public_items($items,$version,$playlist,$context+['source'=>'unknown']);
        return ['type'=>$type,'id'=>(int)$id,'version'=>$version,'items'=>$public,'metrics'=>HPADS_Web_Metrics::config($type,$id,$version,$context)];
    }
    static function public_items($items,$version=0,$playlist=0,$context=[]) {
        $qr_context=$context?['source'=>$context['source']??'unknown','partner'=>$context['partner']??'']:[];
        $out=[];foreach ($items as $item) {
            if (empty($item['placement_id'])) { continue; }
            $out[]=array_merge(['overlays'=>$item['overlays'] ?? [],'qr_layout'=>$item['qr_layout'] ?? HPADS_Visuals::qr([]),'qr_enabled'=>!empty($item['qr_enabled']),'qr_url'=>$version?HPADS_Visit_Metrics::qr_url($item,$version,$playlist,$qr_context):HPADS_Placements::qr_url($item['placement_id']),'width'=>$item['width'] ?? 1920,'height'=>$item['height'] ?? 1080],['id'=>(int)$item['placement_id'],'revision'=>(int)($item['placement_revision'] ?? 0),'title'=>$item['title'],'url'=>$item['url'],'video'=>strpos($item['mime'],'video/')===0,'seconds'=>$item['duration_seconds'] ?? 10,'start'=>$item['start_utc'] ?? null,'end'=>$item['end_utc'] ?? null,'entrance'=>$item['transition_in'] ?? 'none','exit'=>$item['transition_out'] ?? 'none','href'=>$version?HPADS_Web_Metrics::click_url($item['placement_id'],$version,$context):HPADS_Placements::public_url($item['placement_id'])]);
            if (!empty($item['photos'])) {
                $out[count($out)-1]['photos']=array_map(static function($photo)use($item,$version,$playlist,$context,$qr_context){
                    $out=array_intersect_key($photo,array_flip(['url','width','height','variant_id']));
                    if ($version && !empty($photo['variant_id'])) {
                        if (empty($item['gallery'])) {
                            $out['href']=HPADS_Web_Metrics::click_url($item['placement_id'],$version,$context,(int)$photo['variant_id']);
                        }
                        $out['qr_url']=HPADS_Visit_Metrics::qr_url(array_replace($item,$photo),$version,$playlist,$qr_context);
                    }
                    if (!empty($item['gallery'])) { unset($out['variant_id']); }
                    return $out;
                },$item['photos']);
            }
        }
        return $out;
    }
    static function device_payload($id) {
        $device=HPADS_Core::get($id,'device');$location=$device?HPADS_Core::get($device['parent_id'],'location'):null;
        if (!$device || !$location || ($device['data']['type']??'')==='usb_writer' || empty($device['data']['enabled'])) { return null; }
        return self::assignment_payload($device,$location);
    }
    static function location_payload($id) {
        $location=HPADS_Core::get($id,'location');
        if (!is_user_logged_in() || !$location || !HPADS_Core::can($location)) { return null; }
        $did=absint($_GET['device_id'] ?? 0);
        if ($did) {
            $device=HPADS_Core::get($did,'device');
            if (!$device || (int)$device['parent_id']!==(int)$id || !HPADS_Core::can($device)) { return null; }
            $payload=self::device_payload($did);if (!$payload) { return null; }
        } else {
            $orientation=($_GET['orientation'] ?? '')==='vertical'?'vertical':'horizontal';
            $payload=self::assignment_payload(['id'=>0,'parent_id'=>(int)$id,'data'=>['enabled'=>true,'orientation'=>$orientation,'playback_mix_mode'=>'inherit']],$location);
        }
        $payload['type']='location';$payload['id']=(int)$id;$payload['private_preview']=true;
        return $payload;
    }
    static function assignment_payload($device,$location) {
        $id=(int)$device['id'];
        $orientation=$device['data']['orientation'] ?? 'horizontal';
        $items=function($version)use($orientation){
            $manifest=HPADS_Core::version($version);if(!$manifest)return [];
            return self::public_items(array_values(array_filter($manifest['items'],function($item)use($orientation){return ($item['orientation'] ?? '')===$orientation;})),$version,(int)$manifest['playlist_id']);
        };
        $selected=HPADS_Core::selected($device);$mix=$location['data']['playback_mix'] ?? [];$groups=[];$primary=[];$secondary=[];$house=[];$fallback=[];
        $mixed=!empty($mix['enabled']) && HPADS_Playback_Mix::mode($device['data'])==='inherit';
        if($mixed){
            $versions=HPADS_Core::selected($device,true);
            foreach($mix['groups'] ?? [] as $g){$groups[]=['id'=>(int)$g['playlist_id'],'weight'=>(int)$g['weight'],'items'=>isset($versions['mix:'.$g['playlist_id']])?$items($versions['mix:'.$g['playlist_id']]):[]];}
            $fallback=isset($versions['mix:fallback'])?$items($versions['mix:fallback']):[];
        }else{
            $primary=isset($selected['primary'])?$items($selected['primary']):[];$secondary=isset($selected['secondary'])?$items($selected['secondary']):[];$house=isset($selected['house'])?$items($selected['house']):[];
        }
        return ['type'=>'device','id'=>(int)$id,'device_preview'=>true,'preview'=>true,'items'=>[],'mixed'=>$mixed,'groups'=>$groups,'fallback'=>$fallback,'primary'=>$primary,'secondary'=>$secondary,'secondary_mode'=>$location['data']['secondary_mode']??'fallback','house'=>$house,'house_rotation'=>!empty($location['data']['house_rotation'])];
    }
    static function frame($type,$id,$ratio='16/9',$query=[]) {
        $ratios=['16/9','9/16','4/3','1/1'];if (!in_array($ratio,$ratios,true)) { $ratio='16/9'; }
        $url=self::url($type,$id);if($type==='location'){if(!empty($query['device_id']))$url=HIVE_URLs::query('device_id',absint($query['device_id']),$url);elseif(in_array($query['orientation']??'',['horizontal','vertical'],true))$url=HIVE_URLs::query('orientation',$query['orientation'],$url);}
        if(in_array($type,['placement','playlist'],true)&&!empty($query['embed_source']))$url=HIVE_URLs::query(HPADS_Web_Metrics::embed_query($type,$id,$query['embed_source'],$query['partner']??''),$url);
        return '<iframe src="'.esc_url($url).'" title="'.esc_attr($type==='location'?'Location player preview':($type==='device'?'Hive device player preview':($type==='playlist'?'Ad playlist':'Ad placement'))).'" loading="lazy" allow="autoplay; fullscreen" allowfullscreen style="display:block;width:100%;aspect-ratio:'.esc_attr($ratio).';border:0;background:transparent"></iframe>';
    }
    static function playlist_shortcode($attrs) { return self::shortcode('playlist',$attrs); }
    static function placement_shortcode($attrs) { return self::shortcode('placement',$attrs); }
    static function shortcode($type,$attrs) {
        $a=shortcode_atts(['id'=>0,'ratio'=>'16/9','source'=>'','partner'=>''],is_array($attrs)?$attrs:[],'hwads_'.$type);$id=absint($a['id']);
        if($a['source']!==''&&(!in_array($a['source'],['client','third_party'],true)||!HPADS_Web_Metrics::valid_context($a['source'],$a['partner'])))return '';
        return self::payload($type,$id)?self::frame($type,$id,$a['ratio'],['embed_source'=>$a['source'],'partner'=>$a['partner']]):'';
    }
    static function box($post) {
        $r=HPADS_Post_Types::record($post->ID);if (!$r) { echo '<p>Save this record first to generate its embed code.</p>';return; }
        $type=$post->post_type==='hpads_playlist'?'playlist':'placement';$id=(int)$r['id'];
        $website=$type==='playlist'&&HPADS_Website_Playlists::is_website($r);
        wp_enqueue_script('hwads-embed-codes',plugins_url('assets/embed-codes.js',HPADS_FILE),[],HPADS_VERSION,true);
        wp_localize_script('hwads-embed-codes','HWADSEmbedCodes',['ajaxUrl'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('hwads_embed_code')]);
        $advertiser=HPADS_Partner_Accounts::advertiser_view();$account=$advertiser?'user:'.get_current_user_id():'';$default_partner=$account?HPADS_Partner_Accounts::code($account):'';
        echo '<div class="hwads-embed-codes" data-type="'.esc_attr($type).'" data-id="'.$id.'"><p>HIVE hosts the ad. The code identifies its distribution source.</p>';
        foreach(($advertiser?['third_party'=>'Third-party website']:['client'=>'Venue website','third_party'=>'Third-party website']) as $source=>$label){
            echo '<section data-embed-source="'.$source.'"><h3>'.$label.'</h3>';
            if($source==='third_party'){HPADS_Partner_Accounts::field($account);echo '<p><label>Partner identifier (optional)<input class="widefat hwads-embed-partner" maxlength="64" value="'.esc_attr($default_partner).'" '.($account?'disabled':'').' placeholder="example-partner"></label> <button type="button" class="button hwads-generate-embed">Generate partner code</button></p><p class="description">Use lowercase letters, numbers, hyphens or underscores to report each third party separately. Regenerating the same identifier produces the same embed code.</p>';}
            $partner=$source==='third_party'?$default_partner:'';
            $shortcode='[hive_'.($website?'website_playlist':$type).' id="'.$id.'"'.($website?'':' source="'.$source.'"').($partner!==''?' partner="'.$partner.'"':'').']';
            $iframe=$website?HPADS_Website_Playlists::frame($id,['source'=>$source,'partner'=>$partner]):self::frame($type,$id,'16/9',['embed_source'=>$source,'partner'=>$partner]);
            echo '<p><label>Iframe — use on external websites<textarea readonly class="widefat hwads-embed-iframe" rows="5" onclick="this.select()">'.esc_textarea($iframe).'</textarea></label></p><p class="description">Use the iframe on another website. The shortcode below requires this site’s HIVE integration; copying it to an unrelated WordPress site will not make it work.</p><p><label>HIVE shortcode — this WordPress site only<input readonly class="widefat hwads-embed-shortcode" value="'.esc_attr($shortcode).'" onclick="this.select()"></label></p></section>';
        }
        echo '<p class="hwads-embed-code-status" role="status"></p><p>Only published content is displayed. Replace older generic embeds with one of these codes for explicit client/third-party reporting. Each code retains its classification if copied to another site.</p></div>';
    }
    static function active($item,$now=null) { $now=$now??time();return (empty($item['start']) || strtotime($item['start'])<=$now) && (empty($item['end']) || strtotime($item['end'])>$now); }
    static function media($item) {
        $media=$item['video']?'<video autoplay muted playsinline controls preload="metadata" src="'.esc_url($item['url']).'"></video>':'<img src="'.esc_url($item['url']).'" alt="'.esc_attr($item['title']).'">';
        return '<a href="'.esc_url($item['href']).'" target="_blank" rel="noopener noreferrer">'.$media.'</a>';
    }
    static function route() {
        if (!isset($_GET['adpoc_embed'])) { return; }
        $type=is_string($_GET['adpoc_embed'])?sanitize_key($_GET['adpoc_embed']):'';$id=absint($_GET['id'] ?? 0);$context=in_array($type,['placement','playlist'],true)?HPADS_Web_Metrics::embed_context($type,$id,$_GET):[];$payload=$context===null?null:self::payload($type,$id,$context);
        nocache_headers();header('X-Robots-Tag: noindex, nofollow');header('Referrer-Policy: no-referrer');
        if ($type==='location') { header('Cache-Control: private, no-store, max-age=0');header('Vary: Cookie'); }
        if (!$payload) { status_header(404);header('Content-Type: text/html; charset=UTF-8');echo '<!doctype html><html><body></body></html>';exit; }
        // Deliberately frameable, public ad-only response; admin/settings routes retain their protections.
        header_remove('X-Frame-Options');
        // Hosting may append SAMEORIGIN after PHP finishes. Modern browsers give
        // an enforced frame-ancestors policy precedence over that legacy header.
        // Only published public displays may be framed by unrelated websites.
        if (in_array($type,['playlist','placement','device'],true) && empty($payload['private_preview'])) {
            header("Content-Security-Policy: frame-ancestors *");
        } else {
            header("Content-Security-Policy: frame-ancestors 'self'");
        }
        status_header(200);
        $tag='"'.hash('sha256',wp_json_encode($payload)).'"';header('ETag: '.$tag);
        if (($_GET['format'] ?? '')==='json') { header('Content-Type: application/json; charset=UTF-8');if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')===$tag) { status_header(304);exit; }echo wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit; }
        header('Content-Type: text/html; charset=UTF-8');$first=null;foreach ($payload['items'] as $item) { if (self::active($item)) { $first=$item;break; } }
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>HIVE Ad Display</title><style>html,body{margin:0;width:100%;height:100%;background:transparent;overflow:hidden}#hwads-display{position:relative;width:100%;height:100%;display:grid;place-items:center;overflow:hidden}#hwads-display a{display:block;position:relative;overflow:hidden;width:100%;height:100%}#hwads-display a>img,#hwads-display a>video{display:block;width:100%;height:100%;object-fit:contain}</style><link rel="stylesheet" href="'.esc_url(plugins_url('assets/overlays.css',HPADS_FILE)).'"></head><body><div id="hwads-display">'.($first?self::media($first):'').'</div>'.(!empty($payload['private_preview'])?HPADS_Preview::navigation():'').'<script type="application/json" id="hwads-embed-data">'.wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script><script src="'.esc_url(plugins_url('assets/vendor/qrcodegen.js',HPADS_FILE)).'"></script><script src="'.esc_url(plugins_url('assets/overlays.js',HPADS_FILE)).'"></script><script src="'.esc_url(plugins_url('assets/device-selection.js',HPADS_FILE)).'"></script><script src="'.esc_url(HIVE_URLs::query('ver',HPADS_VERSION,plugins_url('assets/action-links.js',HPADS_FILE))).'"></script><script src="'.esc_url(HIVE_URLs::query('ver',HPADS_VERSION,plugins_url('assets/embed.js',HPADS_FILE))).'"></script></body></html>';exit;
    }
}
