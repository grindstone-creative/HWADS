<?php
/**
 * Plugin Name: Hivertise Translation Caller Trace (temporary)
 * Description: Logs one argument-free stack for early hwads-base translation notices per request.
 */
if(!defined('ABSPATH'))exit;
add_action('doing_it_wrong_run',function($function,$message,$version){
    static $logged=false;
    if($logged||$function!=='_load_textdomain_just_in_time'||strpos($message,'hwads-base')===false)return;
    $logged=true;$frames=[];
    foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,20) as $frame){
        $file=$frame['file']??'';if($file&&defined('ABSPATH'))$file=str_replace(ABSPATH,'[wordpress]/',$file);
        $frames[]=['file'=>$file,'line'=>(int)($frame['line']??0),'call'=>($frame['class']??'').($frame['type']??'').($frame['function']??'')];
    }
    error_log('[Hivertise translation caller] '.wp_json_encode(['during'=>function_exists('current_filter')?current_filter():'','after_setup_theme'=>did_action('after_setup_theme'),'init'=>did_action('init'),'stack'=>$frames]));
},10,3);
