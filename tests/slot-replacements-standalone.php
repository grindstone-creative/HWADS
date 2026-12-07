<?php
/** Domain checks with isolated WordPress adapters; no live database or bookings. */
define('ABSPATH',1);define('ARRAY_A',1);$actor=1;$denied=[];$records=[];$preview=false;
class WP_Error{function __construct(public $message,public $status=400){}function get_error_message(){return $this->message;}}
function is_wp_error($x){return $x instanceof WP_Error;}function get_option($k,...$args){return $k==='hwads_ad_slots_enabled'?'1':false;}function wp_timezone(){return new DateTimeZone('America/Chicago');}function wp_timezone_string(){return 'America/Chicago';}function wp_json_encode($v){return json_encode($v);}function get_current_user_id(){return $GLOBALS['actor'];}function wp_set_current_user($id){$GLOBALS['actor']=$id;}function get_userdata($id){return $id?(object)['ID'=>$id]:false;}function current_user_can($cap,...$args){return !in_array(get_current_user_id(),$GLOBALS['denied'],true);}function wp_generate_uuid4(){static $i=0;return 'intent-'.++$i;}
class HPADS_Core{
 static function get($id,$kind=''){return $GLOBALS['records'][$id]??null;}static function can($r,...$args){return $r&&current_user_can('read');}static function ids($x){return array_values(array_unique(array_map('intval',$x)));}static function error($m,$s=400){return new WP_Error($m,$s);}static function table($v=false){return 'versions';}
 static function put($kind,$title,$parent,$data,$id,$rev){$r=self::get($id);if($r['revision']!==$rev)return self::error('stale',409);$GLOBALS['records'][$id]['data']=$data;$GLOBALS['records'][$id]['revision']++;return $id;}
}
class HPADS_Workflow{static function global_admin(){return true;}static function venue_admin(){return false;}static function team_owns(...$args){return current_user_can('read');}static function owner_ref($a){return ['advertiser',10];}static function can_ad($a,...$args){return $a&&current_user_can('read');}static function approved($a,$lid){return ($a['data']['approval']??'')==='approved';}}
class HPADS_Content_Access{static function grant(...$args){return false;}}
class HPADS_View_As{static function state(){return $GLOBALS['preview'];}}
class HPADS_Placements{static function is_template($a){return false;}}
class HPADS_Playlist_Limits{static function locked($id,$fn){return $fn();}static function fresh($id,$kind){return HPADS_Core::get($id,$kind);}}
class HPADS_Play_Rules{static function resolve(...$args){return [];}}
class HPADS_Native_Editor{static $writing=false;}
class HPADS_Storage{static function mark_published(...$args){}}
class HPADS_Approvals{static function context($a,$lid){return ['status'=>$a['data']['approval']??'draft'];}static function approved_version($a,$lid,$revision){return (int)$a['data']['content_revision']===(int)$revision&&HPADS_Workflow::approved($a,$lid)?$a:null;}static function submit($a){$GLOBALS['records'][$a['id']]['data']['approval']='pending';$GLOBALS['records'][$a['id']]['revision']++;return $a['id'];}}
class DB{
 public $prefix='wp_',$insert_id=1000,$last_error='',$reservations=[],$approvals=[],$publications=[];
 function prepare($s,...$args){$i=0;return preg_replace_callback('/%[ds]/',function($m)use(&$i,$args){$v=$args[$i++];return $m[0]==='%d'?(int)$v:"'".$v."'";},$s);}
 function get_row($sql,...$args){preg_match('/WHERE id=(\d+)/',$sql,$m);return str_contains($sql,'_approvals')?($this->approvals[(int)($m[1]??0)]??null):($this->reservations[(int)($m[1]??0)]??null);}
 function get_var($sql){preg_match('/ad_id=(\d+) AND revision=(\d+) AND location_id=(\d+)/',$sql,$m);foreach($this->approvals as $a)if($m&&$a['ad_id']==$m[1]&&$a['revision']==$m[2]&&$a['location_id']==$m[3])return $a['id'];return null;}
 function get_results($sql,...$args){return array_values(array_filter($this->reservations,function($r)use($sql){return $r['status']==='active'&&(!str_contains($sql,'pending_ad_id>0')||$r['pending_ad_id']>0)&&(!str_contains($sql,'approval_id>0')||$r['approval_id']>0);}));}
 function update($table,$data,$where){foreach($this->reservations as &$r){$match=true;foreach($where as $k=>$v)if((string)$r[$k]!== (string)$v)$match=false;if($match){$changed=false;foreach($data as $k=>$v){if((string)($r[$k]??'')!==(string)$v)$changed=true;$r[$k]=$v;}return $changed?1:0;}}return 0;}
 function insert($table,$data){$this->insert_id++;if($table==='versions')$this->publications[]=json_decode($data['manifest'],true);return 1;}function query($s){return 1;}
}
require __DIR__.'/../plugin/hivertise/includes/ad-slots.php';require __DIR__.'/../plugin/hivertise/includes/credits.php';require __DIR__.'/../plugin/hivertise/includes/slot-editor.php';
function check($v,$label){if(!$v)throw new Exception('FAIL '.$label);echo 'PASS '.$label."\n";}
$records=[10=>['id'=>10,'data'=>['venues'=>[20],'approved_placements'=>[30]]],20=>['id'=>20],30=>['id'=>30,'parent_id'=>20],40=>['id'=>40,'kind'=>'playlist','parent_id'=>30,'title'=>'Paid slots','revision'=>1,'data'=>['ad_slots'=>1,'purpose'=>'primary']],50=>['id'=>50,'kind'=>'creative','parent_id'=>10,'title'=>'Original ad','revision'=>1,'data'=>['slot_library'=>1,'content_revision'=>1,'approval'=>'approved','locations'=>[30]]],51=>['id'=>51,'kind'=>'creative','parent_id'=>10,'title'=>'Replacement draft','revision'=>1,'data'=>['slot_library'=>1,'content_revision'=>1,'approval'=>'draft','locations'=>[30]]]];
$wpdb=new DB();$wpdb->reservations[1]=['id'=>1,'playlist_id'=>40,'location_id'=>30,'advertiser_id'=>10,'month_key'=>(new DateTimeImmutable('now',wp_timezone()))->format('Y-m'),'slot_no'=>1,'sort_order'=>0,'status'=>'active','approval_id'=>100,'assignment_id'=>'old-assignment','pending_ad_id'=>0,'pending_revision'=>0,'pending_by'=>0,'pending_token'=>''];
$wpdb->approvals[100]=['id'=>100,'ad_id'=>50,'revision'=>1,'location_id'=>30,'manifest'=>json_encode(['placement_id'=>50,'title'=>'Original ad','start_utc'=>null,'end_utc'=>null])];
$r=$wpdb->reservations[1];$ok=HPADS_Slot_Editor::choose(1,51,1,1,HPADS_Slot_Editor::token($r));check(!is_wp_error($ok),'draft can be submitted and queued');check($wpdb->reservations[1]['approval_id']===100,'pending replacement keeps current approved ad');check($wpdb->reservations[1]['pending_ad_id']===51&&$records[51]['data']['approval']==='pending','pending intent references separate draft post');
$stale=HPADS_Ad_Slots::assign(1,0,true,HPADS_Slot_Editor::token($r));check(is_wp_error($stale)&&$stale->status===409,'stale slot token cannot erase a newer replacement intent');
HPADS_Slot_Editor::activate_pending();check($wpdb->reservations[1]['approval_id']===100,'unapproved replacement never activates');
$records[51]['data']['approval']='approved';$wpdb->approvals[101]=['id'=>101,'ad_id'=>51,'revision'=>1,'location_id'=>30,'manifest'=>json_encode(['placement_id'=>51,'title'=>'Replacement','start_utc'=>null,'end_utc'=>null])];HPADS_Slot_Editor::activate_pending();check($wpdb->reservations[1]['approval_id']===101&&$wpdb->reservations[1]['pending_ad_id']===0,'approval activates exact queued revision and clears pending intent');check($records[50]['data']['approval']==='approved','old ad remains approved');check(end($wpdb->publications)['items'][0]['placement_id']===51,'publication contains the approved replacement');check($actor===1,'approval handoff restores request user');
$r=$wpdb->reservations[1];$ok=HPADS_Ad_Slots::assign(1,0,true,HPADS_Slot_Editor::token($r));check(!is_wp_error($ok)&&$wpdb->reservations[1]['status']==='active','remove preserves paid reservation');
$records[51]['data']['approval']='draft';$records[51]['data']['content_revision']=2;$ok=HPADS_Slot_Editor::choose(1,51,2,$records[51]['revision'],HPADS_Slot_Editor::token($wpdb->reservations[1]));check(!is_wp_error($ok)&&$wpdb->reservations[1]['approval_id']===0,'empty slot remains blank while pending');
$records[51]['data']['content_revision']=3;$records[51]['data']['approval']='approved';HPADS_Slot_Editor::activate_pending();check($wpdb->reservations[1]['approval_id']===0,'later unselected revision cannot activate an older intent');
$denied=[1];check(!HPADS_Slot_Editor::can_manage($wpdb->reservations[1]),'revoked user access blocks slot management');$denied=[];$preview=true;check(!HPADS_Slot_Editor::can_manage($wpdb->reservations[1]),'role preview cannot mutate slots');
$preview=false;
$now=time();
$wpdb->reservations[1]['approval_id']=100;
$wpdb->reservations[1]['starts_at']=$now-3600;
$wpdb->reservations[1]['ends_at']=$now+3600;
$item=json_decode($wpdb->approvals[100]['manifest'],true);
$item['start_utc']=gmdate('c',$now-1800);
$item['end_utc']=gmdate('c',$now+7200);
$wpdb->approvals[100]['manifest']=json_encode($item);
check(!is_wp_error(HPADS_Ad_Slots::publish(40)),'ad overlapping its paid slot publishes');
$published=end($wpdb->publications)['items'][0];
check(strtotime($published['start_utc'])===$now-1800&&strtotime($published['end_utc'])===$now+3600,'ad starts on schedule and stops at paid slot expiration');
$item['start_utc']=gmdate('c',$now+3600);
$wpdb->approvals[100]['manifest']=json_encode($item);
check(!is_wp_error(HPADS_Ad_Slots::publish(40))&&end($wpdb->publications)['items']===[],'ad starting at slot expiration has no playable overlap');
echo "SLOT REPLACEMENT CHECKS PASSED\n";
