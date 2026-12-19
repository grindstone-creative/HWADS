<?php
define('ABSPATH',1);define('ARRAY_A','ARRAY_A');$allowed=true;$starts=4;$queries=0;$n=0;
class HPADS_Core {
 static function get($id,$kind=null){return ['id'=>$id,'title'=>[9=>'Comedy ad',2=>'Test Box',3=>'Test location'][$id]??'Playlist','data'=>['record_type'=>'placement']];}
 static function can($r){return $GLOBALS['allowed'];}
 static function display_datetime($x){return 'November 18, 2026';}
}
class HPADS_Engagement {
 static function record_data(...$args){return ['has_album'=>$GLOBALS['album']??false,'screen_ready'=>true,'totals'=>['plays'=>3,'elapsed_ms'=>120000,'observations'=>4,'assessed'=>4]];}
 static function metric($v,...$args){return (string)$v;}
 static function url($args){return add_query_arg($args,admin_url('admin.php'));}
}
function is_wp_error($v){return false;}
class HPADS_Post_Types {static function record($pid){return $pid===0?null:HPADS_Core::get($pid);}}
class HPADS_Placements {static function is_template($r){return false;}}
class HPADS_Web_Metrics {static function report(...$args){echo '<h3>Website embed impressions</h3><p>2</p>';}}
class HPADS_Visit_Metrics {static function report(...$args){echo '<h3>QR and link activity</h3><p>QR arrivals: 3 · Landing-page loads: 1 · Website-link clicks: 2</p>';}}
class DB{
 public $prefix='wp_';function prepare($sql,...$args){return $sql;}
 function get_results($sql,$mode){$GLOBALS['queries']++;if(str_contains($sql,'GROUP BY'))return [['device_id'=>2,'location_id'=>3,'starts'=>$GLOBALS['starts'],'completed'=>3,'elapsed_ms'=>120000,'last_received'=>'2026-11-18 16:00:00']];return [['starts'=>$GLOBALS['starts'],'completed'=>3,'elapsed_ms'=>120000]];}
}
$wpdb=new DB();
function wp_date($format,$stamp=null){return gmdate($format,$stamp??strtotime('2026-11-18 16:00:00 UTC'));}
function wp_timezone(){return new DateTimeZone('America/Chicago');}
function wp_timezone_string(){return 'America/Chicago';}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_url($s){return esc_html($s);}
function wp_parse_url($s,$component=-1){return parse_url($s,$component);}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function admin_url($path){return 'https://example.test/wp-admin/'.$path;}
function number_format_i18n($n,$decimals=0){return number_format($n,$decimals);}
function get_option($name,$default=[]){return $default;}
require __DIR__.'/../plugin/hivertise/includes/urls.php';
require __DIR__.'/../plugin/hivertise/includes/analytics.php';
function check($ok,$message){if(!$ok)throw new Exception($message);$GLOBALS['n']++;echo "PASS $message\n";}
$post=(object)['ID'=>9,'post_type'=>'hpads_placement'];
ob_start();HPADS_Analytics::box($post);$html=ob_get_clean();
check(strpos($html,'Plays: 3')!==false&&strpos($html,'Playback upload diagnostics')!==false,'placement box renders qualifying plays separately from upload diagnostics');
check(strpos($html,'QR and link activity')!==false&&strpos($html,'Website embed impressions')!==false,'placement box includes web QR landing and link sections');
check(strpos($html,'Test Box')!==false&&strpos($html,'Test location')!==false,'placement box includes per-Box breakdown');
check(strpos($html,'View screen engagement')===false&&strpos($html,'<form')===false,'inline report has no report-navigation button or nested form');
check(strpos($html,'This month')!==false&&strpos($html,'2026-11-01 through 2026-11-18')!==false,'inline date range is explicit');
$album=true;ob_start();HPADS_Analytics::box($post);$album_html=ob_get_clean();$album=false;
check(str_contains($album_html,'View placement engagement')&&str_contains($album_html,'tab=visits'),'album editor links to the placement QR and landing tab');
$allowed=false;$before=$queries;ob_start();HPADS_Analytics::box($post);$denied=ob_get_clean();
check(strpos($denied,'do not have access')!==false&&$queries===$before&&strpos($denied,'QR arrivals: 3')===false,'unauthorized report does not query or expose metrics');$allowed=true;
$starts=0;ob_start();HPADS_Analytics::box($post);$empty=ob_get_clean();
check(strpos($empty,'QR arrivals: 3')!==false&&strpos($empty,'No screen observations')!==false,'web engagement remains visible without Box playback observations');
ob_start();HPADS_Analytics::box((object)['ID'=>22,'post_type'=>'hpads_playlist']);$playlist=ob_get_clean();
check(strpos($playlist,'View screen engagement')!==false,'playlist editor keeps its existing report link');
ob_start();HPADS_Analytics::box((object)['ID'=>0,'post_type'=>'hpads_placement']);$new=ob_get_clean();
check(strpos($new,'Save this record')!==false,'unsaved placements show the save-first message');
echo 'INLINE ENGAGEMENT CHECKS PASSED: '.$n."\n";
