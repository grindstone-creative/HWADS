<?php
if (!defined('ABSPATH')) { exit; }
/** Stable public Hive device references, issued only in authenticated playback payloads. */
final class HPADS_Box_Attribution {
    static function context($device) {
        $id=(int)($device['id']??0);if(!$id)return ['source'=>'box'];
        $key='hwads_box_ref_'.$id;$ref=get_option($key,'');
        if(!self::valid($ref)){
            $new=bin2hex(random_bytes(16));
            if(!add_option('hwads_box_reference_'.$new,$id,'','no'))return ['source'=>'box'];
            if(add_option($key,$new,'','no'))$ref=$new;else{delete_option('hwads_box_reference_'.$new);$ref=get_option($key,'');}
        }
        return self::valid($ref)?['source'=>'box','box_ref'=>$ref]:['source'=>'box'];
    }
    static function valid($ref) { return is_string($ref)&&preg_match('/^[a-f0-9]{32}$/D',$ref); }
    static function device($context) {
        if(($context['source']??'')!=='box'||!self::valid($context['box_ref']??''))return 0;
        return (int)get_option('hwads_box_reference_'.$context['box_ref'],0);
    }
}
