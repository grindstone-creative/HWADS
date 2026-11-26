<?php
if (!defined('ABSPATH')) { exit; }
/** Shared location policy; no device override and no executable update command. */
final class HPADS_Update_Policy {
    static function init() { add_action('admin_post_hwads_update_policy',[__CLASS__,'save']); }
    static function location($r) { return $r && $r['kind']==='device'?HPADS_Core::get($r['parent_id'],'location'):($r && $r['kind']==='location'?$r:null); }
    static function allowed($l) {
        return $l && HPADS_Core::can($l) && (HPADS_Workflow::global_admin() || current_user_can('hpads_admin') || current_user_can('hpads_account_manager') || HPADS_Workflow::venue_admin());
    }
    static function policy($l) { $p=$l['data']['update_policy'] ?? [];return ['enabled'=>!empty($p['enabled']),'time'=>$p['time'] ?? '','window_minutes'=>30,'timezone'=>wp_timezone_string(),'tv_off_required'=>false]; }
    static function apply($lid,$input) {
        $l=HPADS_Core::get($lid,'location');if (!self::allowed($l)) { return HPADS_Core::error('You cannot change this location update schedule.',403); }
        if ((int)($input['location_revision'] ?? -1)!==(int)$l['revision']) { return HPADS_Core::error('Location changed. Reload before saving its update schedule.',409); }
        $time=$input['update_time'] ?? '';if (!is_string($time) || ($time!=='' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time))) { return HPADS_Core::error('Choose a valid update time.'); }
        if (!empty($input['schedule_enabled']) && $time==='') { return HPADS_Core::error('Choose a time before enabling scheduled updates.'); }
        $data=$l['data'];$data['update_policy']=['enabled'=>!empty($input['schedule_enabled']),'time'=>$time];
        return HPADS_Core::put('location',$l['title'],$l['parent_id'],$data,$l['id'],$l['revision']);
    }
    static function save() {
        wp_die('Timed software update settings have been retired. Use Player Updates.','HWADS',['response'=>400]);
    }
    static function render($r) { /* Retired UI. Existing queued commands retain their authorization. */ }
}
