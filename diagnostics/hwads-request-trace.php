<?php
/**
 * Plugin Name: HWADS Temporary Request Trace
 * Description: Temporary test-site request milestones. Remove after collecting a stalled request.
 * Upload directly to HWADSTEST/wp-content/mu-plugins/hwads-request-trace.php.
 * Requires WP_DEBUG. Uses the existing PHP error-log destination. Does not disable other plugins.
 */
if (!defined('ABSPATH') || !defined('WP_DEBUG') || !WP_DEBUG) { return; }
// Avoid accidentally tracing the production installation. Remove this file after testing.
if (strcasecmp(basename(rtrim(ABSPATH,'/\\')),'HWADSTEST')!==0) { return; }
$hwads_trace_path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
$hwads_trace_script=basename($_SERVER['SCRIPT_NAME']??'');
$hwads_trace_admin=(defined('WP_ADMIN') && WP_ADMIN) || (is_string($hwads_trace_path) && strpos($hwads_trace_path,'/wp-admin/')!==false) || in_array($hwads_trace_script,['index.php','edit.php','post.php','post-new.php','admin.php','plugins.php','admin-ajax.php'],true);
$hwads_trace_rest=is_string($hwads_trace_path)&&preg_match('~/wp-json/(?:hpads/v1|wp/v2)/~',$hwads_trace_path);
$hwads_trace_embed=isset($_GET['hwads_embed']);
if (!$hwads_trace_admin && !$hwads_trace_rest && !$hwads_trace_embed) { return; }
final class HWADS_Temporary_Request_Trace {
    private static $started;
    private static $id;
    private static $last='';
    private static $lines=0;
    static function log($stage,$extra=[]) {
        if (++self::$lines>160 && $stage!=='shutdown') { return; }
        global $wpdb;
        self::$last=$stage;
        $row=['id'=>self::$id,'stage'=>$stage,'ms'=>(int)round((microtime(true)-self::$started)*1000),'queries'=>isset($wpdb->num_queries)?(int)$wpdb->num_queries:0,'memory_mb'=>round(memory_get_usage(true)/1048576,1)]+$extra;
        error_log('[HWADS TRACE] '.json_encode($row,JSON_UNESCAPED_SLASHES|JSON_PARTIAL_OUTPUT_ON_ERROR));
    }
    static function boot($path,$script) {
        self::$started=microtime(true);self::$id=bin2hex(random_bytes(5));
        $extra=['method'=>in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST','HEAD'],true)?$_SERVER['REQUEST_METHOD']:'other','path'=>(string)$path];
        foreach(['post_type','page','hwads_tab'] as $key)if(isset($_GET[$key])&&is_string($_GET[$key])&&preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$_GET[$key]))$extra[$key]=$_GET[$key];
        foreach(['post','hwads_location','hwads_venue'] as $key)if(isset($_GET[$key])&&is_scalar($_GET[$key])&&preg_match('/^[0-9]{1,12}$/D',(string)$_GET[$key]))$extra[$key]=(int)$_GET[$key];
        if($script==='admin-ajax.php'){$action=$_POST['action']??$_GET['action']??null;if(is_string($action)&&preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$action))$extra['ajax_action']=$action;}
        $extra['trace_revision']=4;
        self::log('mu-plugin-loaded',$extra);
        foreach(['plugins_loaded','init','admin_init','current_screen','load-edit.php','load-post.php','load-post-new.php','admin_enqueue_scripts','pre_get_posts','pre_post_update','save_post','wp_insert_post','rest_api_init','template_redirect'] as $hook){
            add_action($hook,function()use($hook){self::log('enter:'.$hook);},-99999,0);
            add_action($hook,function()use($hook){self::log('leave:'.$hook);},99999,0);
        }
        foreach(['wp_insert_post_data','rest_pre_dispatch','rest_post_dispatch'] as $hook){
            add_filter($hook,function($value)use($hook){self::log('enter:'.$hook);return $value;},-99999,1);
            add_filter($hook,function($value)use($hook){self::log('leave:'.$hook);return $value;},99999,1);
        }
        add_action('after_setup_theme',function(){self::log('theme-ready',['theme'=>get_stylesheet(),'hwads'=>defined('HPADS_VERSION')?HPADS_VERSION:'not loaded','plugins'=>array_values((array)get_option('active_plugins',[]))]);},99999,0);
        add_filter('pre_http_request',function($pre,$args,$url){$callers=[];foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,18) as $frame){$file=$frame['file']??'';if($file===__FILE__||strpos($file,ABSPATH.'wp-content/')!==0)continue;$relative=substr($file,strlen(ABSPATH));if(!in_array($relative,$callers,true))$callers[]=$relative;if(count($callers)>=4)break;}self::log('http:start',['host'=>parse_url($url,PHP_URL_HOST),'caller_files'=>$callers]);return $pre;},-99999,3);
        add_filter('rest_post_dispatch',function($response,$server,$request){
            if(!is_object($request)||!method_exists($request,'get_route')||!preg_match('~^/hpads/v1/devices/[0-9]+/events/?$~D',$request->get_route()))return $response;
            if(!is_object($response)||!method_exists($response,'get_data'))return $response;
            $data=$response->get_data();$summary=[];
            foreach(['acknowledged','rejected'] as $key)if(is_array($data[$key]??null))$summary[$key.'_count']=count($data[$key]);
            if(method_exists($response,'get_status'))$summary['status']=$response->get_status();
            self::log('playback-upload-result',$summary);return $response;
        },99998,3);
        add_action('http_api_debug',function($response,$context,$class,$args,$url){self::log('http:result',['host'=>parse_url($url,PHP_URL_HOST),'context'=>(string)$context,'error'=>is_wp_error($response)?$response->get_error_code():null]);},99999,5);
        add_action('doing_it_wrong_run',function($function){
            if($function!=='map_meta_cap')return;
            $frames=[];foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,12) as $f){$file=$f['file']??'';if(strpos($file,ABSPATH)===0)$file=substr($file,strlen(ABSPATH));$frames[]=$file.':'.($f['line']??0).' '.($f['class']??'').($f['type']??'').($f['function']??'');}
            self::log('map_meta_cap:notice',['stack'=>$frames]);
        },10,1);
        register_shutdown_function(function(){
            $error=error_get_last();$fatal=$error&&in_array($error['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true);
            self::log('shutdown',['last_stage'=>self::$last,'status'=>http_response_code(),'peak_mb'=>round(memory_get_peak_usage(true)/1048576,1),'fatal'=>$fatal?['type'=>$error['type'],'file'=>$error['file'],'line'=>$error['line']]:null]);
        });
    }
}
HWADS_Temporary_Request_Trace::boot($hwads_trace_path,$hwads_trace_script);
unset($hwads_trace_path,$hwads_trace_script,$hwads_trace_admin,$hwads_trace_rest,$hwads_trace_embed);
