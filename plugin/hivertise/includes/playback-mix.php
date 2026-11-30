<?php
if (!defined('ABSPATH')) { exit; }
/** Location-owned mix of immutable playlist publications. Device legacy overrides remain available. */
final class HPADS_Playback_Mix {
    const LIMIT=20;
    static function choices($lid) {
        $out=[];foreach (HPADS_Core::all('playlist') as $p) { if ((int)$p['parent_id']===(int)$lid && HPADS_Core::can($p)) { $published=!empty($p['data']['published_version'])?HPADS_Core::version($p['data']['published_version']):null;$ready=$published&&(int)($published['playlist_id']??0)===(int)$p['id']&&(int)($published['location_id']??0)===(int)$lid;$out[(int)$p['id']]=$p['title'].($ready?'':' — Unpublished'); } }return $out;
    }
    static function mode($d) { return $d['playback_mix_mode'] ?? (!empty($d['primary_playlist']) || !empty($d['secondary_playlist']) || !empty($d['house_playlist'])?'legacy':'inherit'); }
    static function preview_sources($location) {
        $id=(int)$location['id'];$url=HPADS_Embeds::url('location',$id);$out=[];
        foreach(['horizontal'=>'Location defaults — landscape','vertical'=>'Location defaults — portrait'] as $orientation=>$label){
            $out[$orientation]=['label'=>$label,'ratio'=>$orientation==='vertical'?'9/16':'16/9','query'=>['orientation'=>$orientation],'url'=>HIVE_URLs::query('orientation',$orientation,$url)];
        }
        foreach(HPADS_Core::all('device') as $device){
            if(HPADS_USB_Writer::is_writer($device)||(int)$device['parent_id']!==$id||empty($device['data']['enabled'])||!HPADS_Core::can($device))continue;
            $out['device:'.$device['id']]=['label'=>$device['title'],'ratio'=>($device['data']['orientation']??'')==='vertical'?'9/16':'16/9','query'=>['device_id'=>(int)$device['id']],'url'=>HIVE_URLs::query('device_id',$device['id'],$url)];
        }
        return $out;
    }
    static function save_preview_source($location_id,$choice){
        $location=HPADS_Core::get($location_id,'location');
        if(!get_current_user_id()||!$location||!HPADS_Core::can($location))return HPADS_Core::error('Location preview unavailable.',403);
        $sources=self::preview_sources($location);
        if(!is_string($choice)||!isset($sources[$choice]))return HPADS_Core::error('Choose an accessible preview source.',403);
        $key='hwads_preview_source_'.(int)$location_id;
        update_user_meta(get_current_user_id(),$key,$choice);
        if(get_user_meta(get_current_user_id(),$key,true)!==$choice)return HPADS_Core::error('Could not save your preview choice.');
        return true;
    }
    static function preview_source_ajax(){
        check_ajax_referer('hwads_preview_source','nonce');
        $result=self::save_preview_source(absint($_POST['location_id']??0),wp_unslash($_POST['source']??''));
        if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],403);
        wp_send_json_success(['saved'=>true]);
    }
    static function compilation($location) {
        if(!$location||!HPADS_Core::can($location))return;
        $id=(int)$location['id'];$sources=self::preview_sources($location);$choice=get_user_meta(get_current_user_id(),'hwads_preview_source_'.$id,true);
        if(!is_string($choice)||!isset($sources[$choice]))$choice='horizontal';$source=$sources[$choice];
        echo '<section class="hwads-playlist-compilation" data-location="'.$id.'" aria-label="Location player preview"><h3>Location player preview</h3><p><label>Preview source <select class="hwads-location-preview-source">';
        foreach($sources as $key=>$option)echo '<option value="'.esc_url($option['url']).'" data-source="'.esc_attr($key).'" data-ratio="'.$option['ratio'].'" '.selected($choice,$key,false).'>'.esc_html($option['label']).'</option>';
        echo '</select></label></p><p class="hwads-location-preview-status" role="status">This preview choice is remembered for your account at this location.</p><div style="max-width:760px">'.HPADS_Embeds::frame('location',$id,$source['ratio'],$source['query']).'</div></section>';
    }
    static function render($kind,$r,$d,$lid) {
        echo '<h3>Playback mix</h3>';
        if ($kind==='device') { HPADS_Admin::select('Playback source','playback_mix_mode',['inherit'=>'Inherit location Playback mix','legacy'=>'Use this device’s Primary / House assignments'],self::mode($d));echo '<input type="hidden" name="hwads_mix_settings" value="1"><p>When the location mix is disabled, inherited devices continue using the existing Primary / House settings. Existing device assignments stay as overrides until you choose inheritance.</p>';return; }
        $mix=$d['playback_mix'] ?? ['enabled'=>false,'groups'=>[],'fallback_id'=>(int)($d['house_playlist'] ?? 0)];$choices=self::choices($lid);
        echo '<input type="hidden" name="hwads_mix_settings" value="1"><div class="hwads-playback-mix" data-choices="'.esc_attr(wp_json_encode($choices)).'" data-mix="'.esc_attr(wp_json_encode($mix)).'"><input type="hidden" name="playback_mix" value="'.esc_attr(wp_json_encode($mix)).'"><p><label><input class="hwads-mix-enabled" type="checkbox" '.checked(!empty($mix['enabled']),true,false).'> Enable weighted shuffle for this location</label></p><div class="hwads-mix-rows"></div><p><button type="button" class="button hwads-mix-add">Add Playlist</button> <strong class="hwads-mix-total" aria-live="polite"></strong></p><p><label>Fallback playlist <select class="hwads-mix-fallback"><option value="0">Local placeholders when no mix can play</option>';
        foreach ($choices as $id=>$name) { echo '<option value="'.(int)$id.'" '.selected((int)($mix['fallback_id'] ?? 0),(int)$id,false).'>'.esc_html($name).'</option>'; }echo '</select></label></p><p class="description">Percentages must total 100%. The player shuffles placements and balances actual playback time. Shares are long-term targets; long videos and avoiding repeats can affect short runs. Accessible playlists at this location can be configured before publication. Unpublished, empty, expired or wrong-orientation playlists are skipped; available shares rebalance automatically. The fallback plays only when no mixed playlist can play. Requires Hive device player 0.5.0 or newer; older players continue Primary / House playback.</p><p class="hwads-mix-status" role="status"></p></div>';
        if (!$lid || !$choices) { echo '<p>Save this location and create playlists at this location to populate the choices.</p>'; }
    }
    static function save($kind,$in,$r,$d) {
        if (empty($in['hwads_mix_settings'])) { return $d; }
        if (HPADS_View_As::state() || ($r && !HPADS_Core::can($r,true))) { return HPADS_Core::error('You cannot change this playback configuration.',403); }
        if ($kind==='device') { $mode=sanitize_key($in['playback_mix_mode'] ?? 'inherit');if (!in_array($mode,['inherit','legacy'],true)) { return HPADS_Core::error('Choose a valid playback source.'); }$d['playback_mix_mode']=$mode;return $d; }
        $raw=$in['playback_mix'] ?? '';if (!is_string($raw) || strlen($raw)>16384 || !is_array($mix=json_decode($raw,true))) { return HPADS_Core::error('Invalid Playback mix.'); }
        if (empty($mix['enabled'])) { $d['playback_mix']=array_merge($d['playback_mix'] ?? [],['enabled'=>false]);if(isset($mix['groups'])&&$mix['groups']===[])$d['playback_mix']['groups']=[];return $d; }
        $groups=$mix['groups'] ?? null;if (!is_array($groups) || !$groups || count($groups)>self::LIMIT) { return HPADS_Core::error('Choose 1–20 playlists for the Playback mix.'); }
        $choices=self::choices($r['id'] ?? 0);$seen=[];$sum=0;$clean=[];
        foreach ($groups as $index=>$g) {
            if (!is_array($g)) { return HPADS_Core::error('Invalid mix row.'); }
            $row=(int)$index+1;if(!is_scalar($g['playlist_id']??null))return HPADS_Core::error('Playback mix row '.$row.': choose a playlist.');$id=absint($g['playlist_id'] ?? 0);$weight=$g['weight'] ?? null;
            if(!$id)return HPADS_Core::error('Playback mix row '.$row.': choose a playlist or remove the unused row.');if(!isset($choices[$id]))return HPADS_Core::error('Playback mix row '.$row.': playlist #'.$id.' is unavailable at this location. Choose another playlist or remove this row.');if(isset($seen[$id]))return HPADS_Core::error('Playback mix row '.$row.': this playlist is already selected in another row.');if(filter_var($weight,FILTER_VALIDATE_INT)===false||(int)$weight<1||(int)$weight>100)return HPADS_Core::error('Playback mix row '.$row.': enter a whole-number share from 1–100%.');
            $seen[$id]=true;$sum+=(int)$weight;$clean[]=['playlist_id'=>$id,'weight'=>(int)$weight];
        }
        if ($sum!==100) { return HPADS_Core::error('Playback mix percentages must total 100%.'); }
        $fallback=absint($mix['fallback_id'] ?? 0);if ($fallback && !isset($choices[$fallback])) { return HPADS_Core::error('Choose an accessible fallback playlist at this location.'); }
        $d['playback_mix']=['enabled'=>true,'groups'=>$clean,'fallback_id'=>$fallback];return $d;
    }
    static function manifest($pid,$device,$location) {
        $p=HPADS_Core::get($pid,'playlist');if (!$p || (int)$p['parent_id']!==(int)$location['id'] || empty($p['data']['published_version'])) { return null; }
        $m=HPADS_Core::version($p['data']['published_version']);if (!$m || (int)$m['playlist_id']!==(int)$p['id'] || (int)$m['location_id']!==(int)$location['id']) { return null; }
        $m['items']=array_values(array_filter($m['items'],function($item) use($device){return ($item['orientation'] ?? '')===($device['data']['orientation'] ?? 'horizontal');}));$m['analytics_grant']=HPADS_Analytics::grant($device,$location,$m['version_id']);return HPADS_API::player_manifest($m,HPADS_Box_Attribution::context($device));
    }
    static function payload($device,$location) {
        $mix=$location['data']['playback_mix'] ?? [];
        if (empty($mix['enabled']) || self::mode($device['data'])!=='inherit') { return ['enabled'=>false]; }
        $out=['enabled'=>true,'schema'=>1,'signature'=>hash('sha256',wp_json_encode($mix)),'groups'=>[],'fallback'=>self::manifest((int)($mix['fallback_id'] ?? 0),$device,$location)];
        foreach ($mix['groups'] ?? [] as $g) { $out['groups'][]=['playlist_id'=>$g['playlist_id'],'weight'=>$g['weight'],'manifest'=>self::manifest($g['playlist_id'],$device,$location)]; }return $out;
    }
}
