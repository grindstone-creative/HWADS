<?php
define('ABSPATH',1);$records=[];$versions=[];$actor=1;$denied=[];$preview=false;
class WP_Error{function __construct(public $message,public $status=400){}function get_error_message(){return $this->message;}}
function is_wp_error($x){return $x instanceof WP_Error;}function absint($x){return abs((int)$x);}function get_current_user_id(){return $GLOBALS['actor'];}function wp_set_current_user($id){$GLOBALS['actor']=$id;}function current_user_can(...$args){return !in_array($GLOBALS['actor'],$GLOBALS['denied']);}function wp_json_encode($x){return json_encode($x);}function wp_timezone_string(){return 'America/Chicago';}
class HPADS_Core{
 static function get($id,$kind=''){return $GLOBALS['records'][$id]??null;}static function can($r,...$args){return $r&&current_user_can('read');}static function entity_ids($kind){return [40];}static function error($m,$s=400){return new WP_Error($m,$s);}static function table($v=false){return 'versions';}static function version($v){return $GLOBALS['versions'][$v]??null;}
 static function put($kind,$title,$parent,$data,$id,$revision){if(self::get($id)['revision']!==$revision)return self::error('stale',409);$GLOBALS['records'][$id]['data']=$data;$GLOBALS['records'][$id]['revision']++;return $id;}
 static function publication_item($ad,$item,$p,$l){return ['placement_id'=>$ad['id'],'placement_revision'=>$ad['data']['content_revision'],'title'=>$ad['title'],'landing'=>['main_text'=>$ad['data']['text']??''],'url'=>'frozen.png'];}
}
class HPADS_Workflow{static function team_owns(...$args){return current_user_can('read');}static function owner_ref($ad){return ['company',20];}static function can_ad($ad,...$args){return $ad&&current_user_can('read');}static function approved($ad,$lid){return ($ad['data']['approval']??'')==='approved';}}
class HPADS_Content_Access{static function grant(...$args){return false;}}
class HPADS_View_As{static function state(){return $GLOBALS['preview'];}}
class HPADS_Ad_Slots{static function enabled(){return true;}static function playlist($p){return !empty($p['data']['ad_slots']);}static function library($ad){return !empty($ad['data']['slot_library']);}static function location_allowed(...$args){return true;}}
class HPADS_Placements{static function is_template($ad){return false;}}
class HPADS_Playlist_Limits{static function locked($id,$fn){return $fn();}static function fresh($id,$kind){return HPADS_Core::get($id,$kind);}static function cap($p){return 2;}}
class HPADS_Approvals{static function context($a,$lid){return ['status'=>$a['data']['approval']??'draft'];}static function submit($a){$GLOBALS['records'][$a['id']]['data']['approval']=!empty($GLOBALS['autoApprove'])?'approved':'pending';$GLOBALS['records'][$a['id']]['revision']++;return $a['id'];}}
class HPADS_Landing_Links{static function snapshot($i){return [];}}
class HPADS_Slot_Editor{static function can_reorder($p){return current_user_can('read');}}
class HPADS_Storage{static function mark_published($id){}}
class HPADS_Native_Editor{static $writing=false;}
class DB{public $insert_id=100;function query($s){return true;}function insert($table,$data){$this->insert_id++;$m=json_decode($data['manifest'],true);$m['version_id']=$this->insert_id;$GLOBALS['versions'][$this->insert_id]=$m;return true;}}
$wpdb=new DB();require __DIR__.'/../plugin/hivertise/includes/playlist-manager.php';
function check($v,$label){if(!$v)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
$records[30]=['id'=>30,'parent_id'=>20];$records[40]=['id'=>40,'kind'=>'playlist','title'=>'House','parent_id'=>30,'revision'=>1,'data'=>['purpose'=>'house','items'=>[]]];
foreach([50,51,52] as $id)$records[$id]=['id'=>$id,'revision'=>1,'parent_id'=>20,'title'=>'Ad '.$id,'data'=>['slot_library'=>1,'content_revision'=>1,'active'=>true,'locations'=>[30],'approval'=>$id===50?'approved':'draft','text'=>'Approved body']];
function change($op,$index=1,$adid=0){$p=HPADS_Core::get(40);$ad=HPADS_Core::get($adid);return HPADS_Playlist_Manager::update($p,['operation'=>$op,'reservation'=>$index,'token'=>$p['revision'],'ad'=>$adid,'revision'=>$ad['data']['content_revision']??0,'record_revision'=>$ad['revision']??0]);}
check(!is_wp_error(change('choose',1,50)),'approved ad assigns to unpaid playlist');check(empty($records[40]['data']['published_version']),'initial playlist selection stays draft until native Publish');check(!is_wp_error(HPADS_Playlist_Manager::publish(40)),'native Publish freezes unpaid membership');$old=$records[40]['data']['published_version'];
check(!is_wp_error(change('choose',1,51)),'draft replacement queues for approval');check($records[40]['data']['items'][0]['creative_id']===50,'pending replacement preserves current ad');$v=$records[40]['data']['published_version'];check($versions[$v]['items'][0]['placement_id']===50,'unapproved replacement stays out of publication');
$records[50]['data']['text']='Unapproved edit';HPADS_Playlist_Manager::publish(40);$v=$records[40]['data']['published_version'];check($versions[$v]['items'][0]['landing']['main_text']==='Approved body','later draft edit cannot rewrite frozen approved membership');
$records[51]['data']['approval']='approved';HPADS_Playlist_Manager::activate_pending(51);check($records[40]['data']['items'][0]['creative_id']===51&&empty($records[40]['data']['items'][0]['pending_id']),'approval activates exact queued revision');check($actor===1,'approval handoff restores actor');check($records[50]['data']['approval']==='approved','replaced ad remains approved');
check(!is_wp_error(change('choose',2,52))&&empty($records[40]['data']['items'][1]['creative_id']),'empty playlist position stays blank until approval');$records[52]['data']['approval']='approved';$records[52]['data']['content_revision']=2;HPADS_Playlist_Manager::activate_pending(52);check(empty($records[40]['data']['items'][1]['creative_id']),'later revision cannot activate an older pending request');
$p=HPADS_Core::get(40);$stale=HPADS_Playlist_Manager::update($p,['operation'=>'remove','reservation'=>1,'token'=>1]);check(is_wp_error($stale),'stale playlist mutation rejected');$preview=true;check(is_wp_error(change('remove')),'role preview cannot mutate unpaid membership');$preview=false;$denied=[1];check(is_wp_error(change('remove')),'revoked user cannot mutate unpaid membership');$denied=[];check(!is_wp_error(change('remove')),'removing ad clears membership without touching credit accounting');

$autoApprove=true;$records[52]['data']['approval']='draft';$records[52]['data']['content_revision']=3;$records[40]['data']['items'][1]=[];$ok=change('choose',2,52);check(!is_wp_error($ok)&&$records[40]['data']['items'][1]['creative_id']===52&&empty($records[40]['data']['items'][1]['pending_id']),'approval completed during submission activates after pending intent is saved');
