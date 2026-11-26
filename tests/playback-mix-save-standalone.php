<?php
define('ABSPATH',1);$records=[];
class WP_Error{function __construct(public $message){} }
function is_wp_error($x){return $x instanceof WP_Error;}function wp_json_encode($x){return json_encode($x);}function absint($x){return abs((int)$x);}function sanitize_key($x){return (string)$x;}
class HPADS_Core{static function get($id,$kind=''){return $GLOBALS['records'][$id]??null;}static function can($r,...$args){return !empty($r['allowed']);}static function all($kind){return array_values($GLOBALS['records']);}static function version($id){return $id===100?['playlist_id'=>11,'location_id'=>8]:null;}static function error($m,...$args){return new WP_Error($m);}}
class HPADS_View_As{static function state(){return false;}}
require __DIR__.'/../plugin/hivertise/includes/playback-mix.php';
function check($v,$label){if(!$v)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
$records=[11=>['id'=>11,'parent_id'=>8,'title'=>'Published','allowed'=>true,'data'=>['published_version'=>100]],12=>['id'=>12,'parent_id'=>8,'title'=>'Draft','allowed'=>true,'data'=>[]],13=>['id'=>13,'parent_id'=>9,'title'=>'Other location','allowed'=>true,'data'=>[]],14=>['id'=>14,'parent_id'=>8,'title'=>'Inaccessible','allowed'=>false,'data'=>[]]];
$location=['id'=>8,'allowed'=>true,'data'=>[]];$choices=HPADS_Playback_Mix::choices(8);check(isset($choices[11],$choices[12])&&!isset($choices[13],$choices[14]),'published and draft choices remain location- and permission-scoped');check(str_contains($choices[12],'Unpublished'),'draft choice clearly marked');
function save_mix($mix,$prior=[]){global $location;return HPADS_Playback_Mix::save('location',['hwads_mix_settings'=>1,'playback_mix'=>json_encode($mix)],$location,$prior);}
$mix=['enabled'=>true,'groups'=>[['playlist_id'=>11,'weight'=>60],['playlist_id'=>12,'weight'=>40]],'fallback_id'=>0];check(!is_wp_error(save_mix($mix)),'mix may be configured before all playlists are published');
$bad=$mix;$bad['groups'][1]['playlist_id']=11;check(str_contains(save_mix($bad)->message,'row 2'),'duplicate error identifies row');$bad=$mix;$bad['groups'][1]['playlist_id']=13;check(is_wp_error(save_mix($bad)),'foreign location rejected');$bad=$mix;$bad['groups'][1]['weight']=40.5;check(is_wp_error(save_mix($bad)),'fractional share rejected');
$cleared=save_mix(['enabled'=>false,'groups'=>[],'fallback_id'=>0],['playback_mix'=>$mix]);check(!$cleared['playback_mix']['enabled']&&$cleared['playback_mix']['groups']===[],'removing every row clears disabled mix without replaying restored invalid rows');check(HPADS_Playback_Mix::manifest(12,[],['id'=>8])===null,'unpublished playlist is never delivered to playback');
