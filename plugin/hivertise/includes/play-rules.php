<?php
if (!defined('ABSPATH')) { exit; }
/** A publication freezes its play-counting policy; report filters never rewrite it. */
final class HPADS_Play_Rules {
    const DEFAULT_PERCENT=75;
    static function valid($value) { return !is_bool($value) && is_scalar($value) && preg_match('/^(?:[1-9]|[1-9][0-9]|100)$/D',(string)$value); }
    static function input($in,$prior,$global=false) {
        if (!array_key_exists('video_play_percent',$in)) { return $prior; }
        $value=$in['video_play_percent'];
        if ($value==='' && !$global) { unset($prior['video_play_percent']);return $prior; }
        if (!self::valid($value)) { return HPADS_Core::error('Video play threshold must be a whole percentage from 1 to 100, or empty to inherit.'); }
        $prior['video_play_percent']=(int)$value;return $prior;
    }
    static function resolve($placement,$playlist,$location) {
        $settings=get_option('hpads_settings',[]);$percent=self::valid($settings['video_play_percent']??null)?(int)$settings['video_play_percent']:self::DEFAULT_PERCENT;$source='global';
        $venue=HPADS_Core::get($location['parent_id']??0,'company');
        foreach (['venue'=>$venue,'location'=>$location,'playlist'=>$playlist,'placement'=>$placement] as $level=>$r) {
            if ($r && self::valid($r['data']['video_play_percent']??null)) { $percent=(int)$r['data']['video_play_percent'];$source=$level; }
        }
        return ['schema'=>1,'video_percent'=>$percent,'source'=>$source,'image'=>'visible'];
    }
    static function init() {
        add_action('add_meta_boxes',function($type){if(in_array($type,['hpads_venue','hpads_location','hpads_playlist','hpads_placement'],true))add_meta_box('hwads-play-rule','Playback reporting',[__CLASS__,'box'],$type,'side','default');});
    }
    static function box($post) {
        $r=HPADS_Post_Types::record($post->ID);$name=$post->post_type==='hpads_placement'?'hwads[video_play_percent]':'video_play_percent';
        $inherited=self::global_percent();$source='global';
        if($r){
            $candidate=$r;unset($candidate['data']['video_play_percent']);$playlist=null;$location=null;
            if($r['kind']==='creative'){$playlist=HPADS_Core::get($r['data']['rotation_id']??0,'playlist');$location=HPADS_Core::get($playlist['parent_id']??0,'location');}
            elseif($r['kind']==='playlist'){$playlist=$candidate;$location=HPADS_Core::get($r['parent_id'],'location');}
            elseif($r['kind']==='location')$location=$candidate;
            $rule=self::resolve($r['kind']==='creative'?$candidate:null,$playlist,$location);$inherited=$rule['video_percent'];$source=$rule['source'];
        }
        HPADS_Admin::field('Video played to count one play (%)',$name,$r['data']['video_play_percent']??'','number','Empty inherits '.$inherited.'% from '.$source.'. Order: global → venue → location → playlist → placement. Images count once loaded and visible. Publish or Update the playlist to apply changes; historical publications keep their rule.');
    }
    static function global_percent() { $s=get_option('hpads_settings',[]);return self::valid($s['video_play_percent']??null)?(int)$s['video_play_percent']:self::DEFAULT_PERCENT; }
    static function setting() { HPADS_Admin::field('Default video played to count one play (%)','video_play_percent',self::global_percent(),'number','1–100. Venue, location, playlist and placement overrides inherit when empty. Images count once loaded and visible. This affects newly published playlists, not historical reporting.'); }
}
