<?php
define('ABSPATH',1);define('ARRAY_A',1);$allowed=true;$preview=false;$records=[10=>['id'=>10,'kind'=>'creative','data'=>[]]];$posts=[100=>(object)['ID'=>100,'post_type'=>'hpads_placement','post_status'=>'draft']];$members=[];$history=[];$audit=[];$approvals=[];$reserved=false;$events=false;
class WP_Error{}function is_wp_error($x){return $x instanceof WP_Error;}function get_post_status($id){return $GLOBALS['posts'][$id]->post_status;}function wp_trash_post($id){$post=$GLOBALS['posts'][$id];$check=HPADS_Ad_Trash::trash(null,$post);if($check!==null)return $check;$post->post_status='trash';return $post;}
class HPADS_Core{static function entity_ids($kind){return array_keys($GLOBALS['members']);}static function get($id,$kind=''){return $GLOBALS['members'][$id]??$GLOBALS['records'][$id]??null;}static function table(...$args){return 'versions';}static function error(...$args){return new WP_Error();}}
class HPADS_Playlist_Limits{static function fresh($id,$kind){return HPADS_Core::get($id,$kind);}}
class HPADS_Placements{static function is_template($ad){return false;}}
class HPADS_Storage{static function active(){return true;}static function post_id($id){return 100;}}
class HPADS_Workflow{static function can_ad($ad,...$x){return $GLOBALS['allowed'];}}
class HPADS_View_As{static function state(){return $GLOBALS['preview'];}}
class HPADS_Post_Types{static function record($id){return $GLOBALS['records'][10];}}
class HPADS_Ad_Slots{static $locks=0;static function enabled(){return true;}static function table($n=''){return 'reservations'.$n;}static function locked($fn){self::$locks++;return $fn();}}
class HPADS_Visit_Metrics{static function table(){return 'events';}}
class HPADS_Web_Metrics{static function table(){return 'events';}}
class HPADS_Analytics{static function table(){return 'events';}static function daily_table(){return 'events';}}
class DB{public $last_error='';function prepare($s,...$x){return $s;}function get_var($sql){return str_contains($sql,'FROM events')?($GLOBALS['events']?10:null):($GLOBALS['reserved']?1:null);}function get_col($sql){return $GLOBALS['approvals'];}function get_results($sql,...$x){return str_contains($sql,'FROM reservationsaudit')?$GLOBALS['audit']:$GLOBALS['history'];}}
$wpdb=new DB();require __DIR__.'/../plugin/hivertise/includes/ad-trash.php';function check($v,$l){if(!$v)throw new Exception('FAIL '.$l);echo "PASS $l\n";}
$p=$posts[100];check(HPADS_Ad_Trash::eligible($p),'unused owned ad may enter Trash');$allowed=false;check(!HPADS_Ad_Trash::eligible($p),'another account cannot trash ad');$allowed=true;$preview=true;check(!HPADS_Ad_Trash::eligible($p),'role preview cannot trash');$preview=false;
$members=[40=>['data'=>['items'=>[['creative_id'=>10]]]]];check(!HPADS_Ad_Trash::eligible($p),'assigned unpaid membership blocks trash');$members=[40=>['data'=>['items'=>[['pending_id'=>10]]]]];check(!HPADS_Ad_Trash::eligible($p),'pending unpaid replacement blocks trash');$members=[];$reserved=true;check(!HPADS_Ad_Trash::eligible($p),'paid reservation history or pending selection blocks trash');$reserved=false;
$events=true;check(!HPADS_Ad_Trash::eligible($p),'legacy metrics without a publication still block Trash');$events=false;
$approvals=[27];check(HPADS_Ad_Trash::eligible($p),'unused approval snapshots alone do not prove a booking');
$audit=[['id'=>1,'detail'=>json_encode(['previous_approval'=>27])]];check(!HPADS_Ad_Trash::eligible($p),'retired booking assignment is protected');
$audit=[['id'=>1,'detail'=>json_encode(['ad_id'=>10])]];check(!HPADS_Ad_Trash::eligible($p),'previous pending booking is protected');$audit=[];$approvals=[];
$history=[['id'=>1,'manifest'=>json_encode(['items'=>[],'hidden_items'=>[['placement_id'=>10]]])]];check(!HPADS_Ad_Trash::eligible($p),'hidden publication history is protected');
$history=[['id'=>1,'manifest'=>json_encode(['items'=>[['placement_id'=>10]]])]];check(!HPADS_Ad_Trash::eligible($p),'retired immutable publication blocks trash');$history=[['id'=>1,'manifest'=>'broken']];check(!HPADS_Ad_Trash::eligible($p),'unreadable history fails closed');$history=[];$wpdb->last_error='database unavailable';check(!HPADS_Ad_Trash::eligible($p),'database failure does not permit deletion');$wpdb->last_error='';
check((bool)HPADS_Ad_Trash::trash(null,$p)&&$p->post_status==='trash'&&HPADS_Ad_Slots::$locks===1,'native Trash executes inside assignment lock');check(!HPADS_Ad_Trash::available($records[10]),'trashed ad is unavailable to assignment picker');check(HPADS_Ad_Trash::delete(null,$p,true)===false,'permanent deletion is blocked, preserving media and logical identity');check(HPADS_Ad_Trash::restore(null,$p)===null,'owner can restore');$allowed=false;check(HPADS_Ad_Trash::restore(null,$p)===false,'restore is permission scoped');
