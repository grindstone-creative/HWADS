<?php
define('ABSPATH',__DIR__);define('DAY_IN_SECONDS',86400);define('MINUTE_IN_SECONDS',60);
$options=[];$records=[];$can=true;$checks=0;$uid=1;
class WP_Error {function __construct(public $message,public $code=400){}function get_error_message(){return $this->message;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function sanitize_text_field($s){return strip_tags((string)$s);}
function get_current_user_id(){return $GLOBALS['uid'];}
function get_transient($key){return $GLOBALS['options'][$key]??false;}
function get_post($pid){return (object)['post_type'=>'hpads_playlist'];}
class HPADS_Native_Editor {static function supports($type){return $type==='hpads_playlist';}}
function current_user_can($cap,...$args){return true;}
function get_option($k,$default=[]){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$v,...$args){$GLOBALS['options'][$k]=$v;return true;}
function add_option($k,$v,...$args){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function maybe_serialize($x){return serialize($x);}
function wp_cache_delete(...$x){}
function wp_generate_uuid4(){return sprintf('%s-%s-%s-%s-%s',bin2hex(random_bytes(4)),bin2hex(random_bytes(2)),bin2hex(random_bytes(2)),bin2hex(random_bytes(2)),bin2hex(random_bytes(6)));}
class DB {public $options='options';function delete($table,$where){unset($GLOBALS['options'][$where['option_name']]);}}
$wpdb=new DB();
class HPADS_Core {static function error($m,$c=400){return new WP_Error($m,$c);}static function get($id,$kind=null){return $GLOBALS['records'][$id]??null;}static function can($r,$write=false){return $GLOBALS['can'];}static function all($kind){return array_values(array_filter($GLOBALS['records'],fn($r)=>($r['kind']??'')===$kind));}}
class HPADS_Admin {static function can_add($kind){return true;}static function url($kind,$id){return 'https://example.test/edit/'.$id;}}
class HPADS_View_As {static function state(){return false;}}
class WP_REST_Response {function __construct(public $data,public $status=200){}}
class Request {
 function __construct(public $body){}
 function get_body(){return json_encode($this->body);}
 function get_json_params(){return $this->body;}
 function get_param($key){return 1;}
}
require __DIR__.'/../plugin/hivertise/includes/editor-guard.php';
require __DIR__.'/../plugin/hivertise/includes/play-rules.php';
require __DIR__.'/../plugin/hivertise/includes/playlist-limits.php';
require __DIR__.'/../plugin/hivertise/includes/player-updates.php';
function check($ok,$message){if(!$ok)throw new Exception($message);$GLOBALS['checks']++;echo "PASS $message\n";}
$fields=HPADS_Editor_Guard::fields(['hwads_revision'=>'4','revision'=>'4','post_title'=>'New playlist','playlist_description'=>'Unsaved description','items'=>'[{"creative_id":9}]','hwads_native_nonce'=>'secret','action'=>'editpost','publish'=>'Publish','hwads'=>['attachment_id'=>5,'landing_text'=>'<p>Keep me</p>','device_key'=>'secret']]);
check($fields['post_title']==='New playlist'&&$fields['playlist_description']==='Unsaved description'&&$fields['items']==='[{"creative_id":9}]','recovery preserves title description and placement edits');
check(!isset($fields['action'],$fields['hwads_native_nonce'],$fields['publish'],$fields['hwads']['device_key'],$fields['hwads_revision'],$fields['revision']),'recovery excludes actions nonces and secrets');
check($fields['hwads']['landing_text']==='<p>Keep me</p>','landing content retained without rendering HTML');
check(is_wp_error(HPADS_Editor_Guard::playlist_check(['post_title'=>'New playlist','parent_id'=>0],null)),'missing playlist location rejected before save');
$token='12345678-1234-1234-1234-123456789012';$_GET=['post'=>42,'hwads_editor_error'=>$token];
$options[HPADS_Editor_Guard::key(42,$token)]=['message'=>'Choose a location','fields'=>array_merge($fields,['hwads_revision'=>'4'])];
check(HPADS_Editor_Guard::recovery()['fields']['post_title']==='New playlist','server recovery restores the same user and post');
check(!isset(HPADS_Editor_Guard::recovery()['fields']['hwads_revision']),'old recovery transients cannot restore a stale revision');
$property=new ReflectionProperty(HPADS_Editor_Guard::class,'recovery');$property->setValue(null,null);$uid=2;
check(HPADS_Editor_Guard::recovery()===[],'another user cannot recover submitted content');
$property->setValue(null,null);$uid=1;$_GET['post']=43;
check(HPADS_Editor_Guard::recovery()===[],'recovery is bound to the edited post');
$property->setValue(null,null);$_GET=['post'=>42,'hwads_editor_error'=>'invalid'];
check(HPADS_Editor_Guard::recovery()===[],'invalid recovery tokens are ignored');
$records[2]=['id'=>2,'kind'=>'location','parent_id'=>3];
$input=['post_title'=>'New playlist','parent_id'=>2,'purpose'=>'primary','category'=>'ads','active_limit'=>15];
check(!is_wp_error(HPADS_Editor_Guard::playlist_check($input,null)),'valid new playlist passes precheck');
$can=false;check(is_wp_error(HPADS_Editor_Guard::playlist_check($input,null)),'inaccessible location remains rejected');$can=true;
check(is_wp_error(HPADS_Editor_Guard::playlist_check(array_merge($input,['active_limit'=>0]),null)),'invalid active limit rejected before save');
check(is_wp_error(HPADS_Editor_Guard::playlist_check(array_merge($input,['post_title'=>'']),null)),'missing name rejected before save');
$records[1]=['id'=>1,'kind'=>'device','title'=>'Test Box','data'=>['enabled'=>true,'key_hash'=>hash('sha256',str_repeat('a',43))]];
$release=['id'=>'release-063','version'=>'0.6.3','sha256'=>str_repeat('b',64),'bytes'=>999,'url'=>'https://example.test/box.zip'];$options['hwads_player_releases']=['release-063'=>$release];
function ready($startup=true){return ['seen_at'=>time(),'report'=>['ready'=>true,'updater_protocol'=>1,'installed_version'=>'0.6.2','staged_updates_v1'=>true,'startup_updates_v1'=>$startup]];}
$options['hwads_player_update_1']=ready(false);
check(is_wp_error(HPADS_Player_Updates::queue(1,'release-063',false,'next_boot')),'older bootstrap cannot receive a startup-only request');
$options['hwads_player_update_1']=ready();$id=HPADS_Player_Updates::queue(1,'release-063',false,'next_boot');
check(!is_wp_error($id),'capable bootstrap accepts startup-only download without location schedule');
$state=HPADS_Player_Updates::device(1);$state['seen_at']=0;$options['hwads_player_update_1']=$state;
$body=array_merge(ready()['report'],['id'=>$id,'status'=>'staged']);
$wire=HPADS_Player_Updates::poll(new Request($body))->data['command'];
file_put_contents('/private/tmp/hwads-nextboot-command.json',json_encode($wire));
check($wire['stage_policy']==='next_boot'&&$wire['not_before']===0,'poll preserves startup-only policy instead of converting to timed install');
check(HPADS_Player_Updates::device(1)['status']==='scheduled','downloaded update remains pending until installation');
$values=[];foreach(['type','id','release_id','version','sha256','bytes','url','expires_at'] as $key)$values[]=(string)$wire[$key];
check(hash_equals(hash_hmac('sha256',implode('|',$values).'|staged-v1|0|next_boot',$records[1]['data']['key_hash']),$wire['signature']),'startup-only authorization is signed');
$state=HPADS_Player_Updates::device(1);$state['seen_at']=0;$options['hwads_player_update_1']=$state;
$body['startup_updates_v1']=false;
check(HPADS_Player_Updates::poll(new Request($body))->data['command']===null,'unsupported bootstrap never receives a downgraded immediate command');
check(HPADS_Player_Updates::cancel(1)===true,'pending startup installation can request cancellation');
check(HPADS_Player_Updates::device(1)['status']==='cancel_requested','downloaded cancellation still requires Box acknowledgement');
$state=HPADS_Player_Updates::device(1);$state['seen_at']=0;$options['hwads_player_update_1']=$state;
$body['status']='cancelled';$body['startup_updates_v1']=true;
check(HPADS_Player_Updates::poll(new Request($body))->data['command']===null&&HPADS_Player_Updates::device(1)['status']==='cancelled','cancellation acknowledgement ends delivery');
$options['hwads_player_update_1']=ready(false);
check(!is_wp_error(HPADS_Player_Updates::queue(1,'release-063')),'Install Now remains compatible with older bootstrap');
$legacy=HPADS_Player_Updates::device(1);$legacy['status']='scheduled';$legacy['seen_at']=0;$legacy['not_before']=time()+3600;$legacy['command']['stage_policy']='scheduled_or_next_boot';$legacy['command']['not_before']=$legacy['not_before'];$options['hwads_player_update_1']=$legacy;
$body=array_merge(ready(false)['report'],['id'=>'','status'=>'idle']);$wire=HPADS_Player_Updates::poll(new Request($body))->data['command'];
check($wire['stage_policy']==='scheduled_or_next_boot'&&$wire['not_before']>time(),'existing timed authorization is preserved until completed or cancelled');
function esc_url($s){return $s;}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return esc_attr($s);}
function admin_url($s){return 'https://example.test/wp-admin/'.$s;}
function add_query_arg(...$args){return 'https://example.test/devices';}
function size_format($n){return (string)$n;}
function disabled($a,$b,$echo=false){return $a===$b?'disabled':'';}
function wp_nonce_field(...$args){}
function submit_button($text,...$args){echo '<button>'.esc_html($text).'</button>';}
ob_start();HPADS_Player_Updates::page();$html=ob_get_clean();
check(strpos($html,'value="next_boot"')!==false&&strpos($html,'Install Now on Selected Devices')!==false,'update page offers immediate and next-startup actions');
check(strpos($html,'value="schedule"')===false&&strpos($html,'Schedule Selected Devices')===false,'new scheduling controls removed');
check(strpos($html,'Cancel Pending Update')!==false,'previous pending requests remain visible and cancellable');
require __DIR__.'/../plugin/hivertise/includes/update-policy.php';
ob_start();HPADS_Update_Policy::render($records[1]);$html=ob_get_clean();
check($html==='','location and device time-window section is removed');
echo 'EDITOR / STARTUP CHECKS PASSED: '.$checks."\n";
