<?php
define('ABSPATH',1);$uid=1;$meta=[];$denied=[];$n=0;
function get_current_user_id(){return $GLOBALS['uid'];}
function get_user_meta($uid,$key,$single=true){return $GLOBALS['meta'][$uid][$key]??'';}
function update_user_meta($uid,$key,$value){$GLOBALS['meta'][$uid][$key]=$value;return true;}
function absint($x){return abs((int)$x);}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return esc_attr($s);}
function esc_url($s){return esc_attr($s);}
function selected($a,$b,$echo=false){return $a===$b?'selected="selected"':'';}
function home_url($path){return 'https://example.test'.$path;}
function add_query_arg($a,$b=null,$c=null){if(is_array($a)){$query=$a;$url=$b;}else{$query=[$a=>$b];$url=$c;}return $url.(str_contains($url,'?')?'&':'?').http_build_query($query);}
class WP_Error{}
function is_wp_error($x){return $x instanceof WP_Error;}
class HPADS_Core{
 static function get($id,$kind=null){return $GLOBALS['records'][$id]??null;}
 static function all($kind){return array_values(array_filter($GLOBALS['records'],fn($r)=>$r['kind']===$kind));}
 static function can($r){return !in_array($r['id'],$GLOBALS['denied'],true);}
 static function error(...$x){return new WP_Error();}
}
$records=[2=>['id'=>2,'kind'=>'location','title'=>'Location','parent_id'=>1],3=>['id'=>3,'kind'=>'device','title'=>'Portrait Box','parent_id'=>2,'data'=>['enabled'=>true,'orientation'=>'vertical']],4=>['id'=>4,'kind'=>'location','parent_id'=>1],5=>['id'=>5,'kind'=>'device','title'=>'Other Box','parent_id'=>4,'data'=>['enabled'=>true]],6=>['id'=>6,'kind'=>'device','title'=>'Disabled Box','parent_id'=>2,'data'=>['enabled'=>false]]];
require __DIR__.'/../plugin/hivertise/includes/embeds.php';require __DIR__.'/../plugin/hivertise/includes/playback-mix.php';
function check($ok,$message){if(!$ok)throw new Exception($message);$GLOBALS['n']++;echo "PASS $message\n";}
$before=serialize($records);
check(HPADS_Playback_Mix::save_preview_source(2,'device:3')===true,'accessible Box choice saves');
ob_start();HPADS_Playback_Mix::compilation($records[2]);$html=ob_get_clean();
check(strpos($html,'data-source="device:3" data-ratio="9/16" selected')!==false,'saved Box selected when dashboard is rendered again');
check(preg_match('/<iframe[^>]*src="[^"]*device_id=3/',$html)===1,'initial iframe loads saved Box without a default landscape flash');
check(strpos($html,'aspect-ratio:9/16')!==false,'portrait aspect ratio is restored');
check(HPADS_Playback_Mix::save_preview_source(4,'vertical')===true&&get_user_meta(1,'hwads_preview_source_2',true)==='device:3','different locations remember independent choices');
$uid=2;ob_start();HPADS_Playback_Mix::compilation($records[2]);$html=ob_get_clean();
check(strpos($html,'data-source="horizontal" data-ratio="16/9" selected')!==false,'another account does not inherit this user preference');$uid=1;
check(is_wp_error(HPADS_Playback_Mix::save_preview_source(2,'device:5')),'cross-location Box preference rejected');
check(is_wp_error(HPADS_Playback_Mix::save_preview_source(2,'device:6')),'disabled Box preference rejected');
check(is_wp_error(HPADS_Playback_Mix::save_preview_source(2,'https://evil.test/')),'arbitrary preview URLs rejected');
$denied=[3];check(is_wp_error(HPADS_Playback_Mix::save_preview_source(2,'device:3')),'inaccessible Box preference rejected');
ob_start();HPADS_Playback_Mix::compilation($records[2]);$html=ob_get_clean();
check(strpos($html,'data-source="horizontal" data-ratio="16/9" selected')!==false,'inaccessible old preference safely falls back');
$denied=[2];check(is_wp_error(HPADS_Playback_Mix::save_preview_source(2,'vertical')),'inaccessible location preference rejected');$denied=[];
$uid=0;check(is_wp_error(HPADS_Playback_Mix::save_preview_source(2,'vertical')),'anonymous preference write rejected');$uid=1;
check(serialize($records)===$before,'preview preferences do not modify playback or Box configuration');
echo 'PREVIEW PREFERENCE CHECKS PASSED: '.$n."\n";
