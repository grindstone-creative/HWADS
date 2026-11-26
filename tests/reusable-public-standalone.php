<?php
define('ABSPATH',1);$records=[];$versions=[];
class HPADS_Core{static function get($id,$kind=''){return $GLOBALS['records'][$id]??null;}static function entity_ids($kind){return [20,21,22];}static function version($id){return $GLOBALS['versions'][$id]??null;}}
class HPADS_Ad_Slots{static function library($r){return !empty($r['data']['slot_library']);}}
class HPADS_Visit_Metrics{static function url($kind,$id,$version,$context=[]){return "$kind:$id:$version";}}
require __DIR__.'/../plugin/hivertise/includes/placements.php';
function check($v,$label){if(!$v)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
$records[10]=['id'=>10,'data'=>['slot_library'=>1,'content_revision'=>9,'description'=>'UNAPPROVED DRAFT']];
foreach([20,21,22] as $id)$records[$id]=['id'=>$id,'parent_id'=>30,'data'=>['published_version'=>$id+100]];
$item=['placement_id'=>10,'placement_revision'=>1,'title'=>'Approved snapshot','qr_enabled'=>true,'landing'=>['main_text'=>'Approved text'],'start_utc'=>null,'end_utc'=>null];
$versions[120]=['version_id'=>120,'playlist_id'=>20,'location_id'=>30,'items'=>[$item]];$versions[121]=['version_id'=>121,'playlist_id'=>21,'location_id'=>30,'items'=>[]];$versions[122]=['version_id'=>122,'playlist_id'=>22,'location_id'=>999,'items'=>[$item]];
$live=HPADS_Placements::published_item(10);check($live['version_id']===120&&$live['playlist_id']===20,'reusable ad resolves its current publication without a rotation_id');check($live['landing']['main_text']==='Approved text','draft content never replaces approved landing content');check(HPADS_Placements::qr_url(10)==='qr:10:120','editor QR uses the actual immutable version');
$versions[121]['items']=[$item];check(HPADS_Placements::published_item(10)['version_id']===121,'multiple locations resolve deterministically to latest current publication');$versions[121]['items'][0]['start_utc']=gmdate('c',time()+3600);check(HPADS_Placements::published_item(10)['version_id']===120,'future assignment does not become current landing content');$versions[120]['items'][0]['end_utc']=gmdate('c',time()-1);check(HPADS_Placements::published_item(10)===null,'expired and wrong-location publications are not exposed');$versions[120]['items']=[];check(HPADS_Placements::published_item(10)===null,'approval alone or removed assignment does not publish an ad');
