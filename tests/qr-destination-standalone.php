<?php
/** Each scenario exercises the real exit-based public route in an isolated PHP process. */
define('ABSPATH',1);$scenario=$argv[1]??'external';$events=[];$target=null;$safe=null;$status=null;$rendered=false;
$_SERVER['REQUEST_METHOD']=$scenario==='head'?'HEAD':'GET';
$url='https://www.tickettailor.com/events/highwatercomedy/2519890?ref=hwsite';
$item=['placement_id'=>9,'placement_revision'=>2,'title'=>'Comedy','qr_enabled'=>true,'landing'=>['external_url'=>in_array($scenario,['internal','landing'],true)?'':($scenario==='unsafe'?'javascript:alert(1)':$url)]];
$manifest=['playlist_id'=>22,'items'=>[$item]];
class DB{public $prefix='wp_';function insert($table,$row){$GLOBALS['events'][]=$row['channel'];return 1;}function prepare($sql,...$args){return $sql;}function get_var($sql){return json_encode($GLOBALS['manifest']);}}
$wpdb=new DB();
class HPADS_Core{static function version($id){return $id===41?$GLOBALS['manifest']:null;}static function table($v=false){return 'versions';}static function get($id,$kind=null){if($id===9)return ['id'=>9,'data'=>['record_type'=>'placement','rotation_id'=>22]];if($id===22)return ['id'=>22,'data'=>['published_version'=>41]];return null;}}
class HPADS_Web_Metrics{static function quota(){return true;}}
class HPADS_Landing_Layout{static function render($item){$GLOBALS['rendered']=true;return true;}}
function get_option($key,$default=null){return $key==='hwads_visit_schema'?'4':$default;}
function absint($x){return abs((int)$x);}
function sanitize_key($x){return preg_replace('/[^a-z0-9_-]/','',strtolower($x));}
function wp_salt($x){return 'fixture-salt';}
function home_url($x){return 'https://hwads.example/';}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function wp_parse_url($url){return parse_url($url);}
function esc_url_raw($url,...$args){return $url;}
function wp_date($format){return gmdate($format);}
function nocache_headers(){}
function status_header($status){$GLOBALS['status']=$status;}
function wp_safe_redirect($url,$status){$GLOBALS['target']=$url;$GLOBALS['safe']=true;$GLOBALS['status']=$status;}
function wp_redirect($url,$status,...$args){$GLOBALS['target']=$url;$GLOBALS['safe']=false;$GLOBALS['status']=$status;}
function wp_die($message,$title,$args){$GLOBALS['status']=$args['response'];exit;}
require __DIR__.'/../plugin/hivertise/includes/visit-metrics.php';
require __DIR__.'/../plugin/hivertise/includes/placements.php';
register_shutdown_function(function(){echo json_encode(['target'=>$GLOBALS['target'],'safe'=>$GLOBALS['safe'],'status'=>$GLOBALS['status'],'channels'=>$GLOBALS['events'],'rendered'=>$GLOBALS['rendered']]);});
if($scenario==='legacy'){
 $_GET=['hpads_ad'=>9,'hwads_source'=>'qr'];HPADS_Placements::public_page();
}elseif($scenario==='landing'||$scenario==='landing-external'){
 $_GET=['hpads_ad'=>9,'hwads_publication'=>41,'hwads_landing'=>HPADS_Visit_Metrics::token('landing',9,41)];HPADS_Placements::public_page();
}else{
 $_GET=['hwads_visit'=>'qr','placement'=>9,'publication'=>41,'grant'=>$scenario==='invalid'?'invalid':HPADS_Visit_Metrics::token('qr',9,41)];HPADS_Visit_Metrics::route();
}
