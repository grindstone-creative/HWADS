<?php
/** Isolated contract tests using real branding/API classes and minimal host adapters. */
define('ABSPATH',__DIR__);
$staff=true;$admin=true;$caps=[];$settings=[];$records=[];$files=[];$checks=0;
function current_user_can($cap){return $GLOBALS['caps'][$cap]??false;}
function get_current_user_id(){return 1;}
function absint($v){return abs((int)$v);}
function get_option($key,$default=[]){return $GLOBALS['settings'];}
function get_attached_file($id){return $GLOBALS['files'][$id]??false;}
function get_post_type($id){return isset($GLOBALS['files'][$id])?'attachment':false;}
function get_post_mime_type($id){return isset($GLOBALS['files'][$id])?'image/png':false;}
function get_post_field($field,$id){return 1;}
function wp_get_attachment_url($id){return 'https://example.test/logo-'.$id.'.png';}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_attr($s);}
function selected($a,$b,$echo=false){return $a===$b?'selected="selected"':'';}
function is_wp_error($x){return $x instanceof WP_Error;}
function wp_json_encode($x){return json_encode($x);}
function is_ssl(){return true;}
class WP_Error {function __construct(public $message,public $code=400){}}
class HPADS_Workflow {static function global_staff(){return $GLOBALS['staff'];}static function global_admin(){return $GLOBALS['admin'];}}
class HPADS_Core {
 static function error($message,$code=400){return new WP_Error($message,$code);}
 static function get($id,$kind=null){return $GLOBALS['records'][$id]??null;}
 static function selected($d){return [];}
 static function interval(){return 300;}
}
class HPADS_Playback_Mix {static function payload($d,$l){return [];}}
class WP_REST_Response {public $headers=[];function __construct(public $data,public $status=200){}function header($key,$value){$this->headers[$key]=$value;}}
class Request {
 public $params=[];public $headers=[];
 function get_param($key){return $this->params[$key]??null;}
 function set_param($key,$value){$this->params[$key]=$value;}
 function get_header($key){return $this->headers[$key]??'';}
 function get_url_params(){return ['id'=>3];}
 function get_route(){return '/hpads/v1/devices/3/playlist';}
}
require __DIR__.'/../plugin/hivertise/includes/branding.php';
require __DIR__.'/../plugin/hivertise/includes/api.php';
require __DIR__.'/../plugin/hivertise/includes/migration.php';
function check($ok,$message){if(!$ok)throw new Exception($message);$GLOBALS['checks']++;echo "PASS $message\n";}
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jVv0AAAAASUVORK5CYII=');
for($id=1;$id<=4;$id++){$file=tempnam(sys_get_temp_dir(),'hwads-logo-');file_put_contents($file,$png);$files[$id]=$file;}
register_shutdown_function(function(){foreach($GLOBALS['files'] as $path)@unlink($path);});
$startup='startup_branding_attachment_id';$desktop='branding_attachment_id';
$settings=[$startup=>1,$desktop=>4];
$records=[1=>['id'=>1,'kind'=>'company','title'=>'Venue','parent_id'=>0,'data'=>[$startup=>2,$desktop=>2]],2=>['id'=>2,'kind'=>'location','title'=>'Location','parent_id'=>1,'data'=>[]],3=>['id'=>3,'kind'=>'device','title'=>'Box','parent_id'=>2,'data'=>['enabled'=>true,'key_hash'=>hash('sha256',str_repeat('a',43))]]];
function resolve_logo($key){return HPADS_Branding::payload($GLOBALS['records'][2],$key,$GLOBALS['records'][3]);}
check(resolve_logo($startup)['source']==='company','startup inherits company override');
$records[2]['data'][$startup]=3;
check(resolve_logo($startup)['source']==='location','startup location override');
$records[3]['data'][$startup]=4;
check(resolve_logo($startup)['source']==='device','startup Box override');
$records[3]['data'][$startup.'_mode']='inherit';
check(resolve_logo($startup)['source']==='location','explicit inherit ignores retained custom image');
$records[3]['data'][$startup.'_mode']='default';
check(resolve_logo($startup)['source']==='parent'&&resolve_logo($startup)['url']===wp_get_attachment_url(1),'Box may bypass location and venue for global startup default');
check(resolve_logo($desktop)['source']==='company','startup overrides do not change desktop branding');
$records[3]['data'][$desktop]=4;
check(resolve_logo($desktop)['source']==='device','desktop Box override');
$records[3]['data'][$desktop.'_mode']='default';
check(resolve_logo($desktop)['source']==='parent','desktop explicit generic fallback');
unset($settings[$desktop]);
check(resolve_logo($desktop)['source']==='default','desktop builtin fallback when generic image unset');
$records[3]['data'][$startup.'_mode']='custom';$files[4].='.missing';
check(resolve_logo($startup)['source']==='location','missing Box image inherits valid parent');
$files[4]=substr($files[4],0,-8);
$saved=HPADS_Branding::save([$startup=>3,$startup.'_mode'=>'custom'],[$desktop=>2]);
check(!is_wp_error($saved)&&$saved[$desktop]===2&&$saved[$startup]===3,'staff startup save preserves desktop');
check(is_wp_error(HPADS_Branding::save([$startup=>0,$startup.'_mode'=>'custom'],[])),'custom mode needs an image');
check(is_wp_error(HPADS_Branding::save([$desktop.'_mode'=>'invalid'],[])),'invalid mode rejected');
$cleared=HPADS_Branding::save([$startup=>0,$startup.'_mode'=>'inherit'],$saved);
check($cleared[$startup]===0&&$cleared[$desktop]===2,'clearing startup leaves desktop unchanged');
$staff=false;$admin=false;
check(is_wp_error(HPADS_Branding::save([$startup=>2],[])),'nonstaff forged startup image rejected');
check(is_wp_error(HPADS_Branding::save([$startup.'_mode'=>'default'],[])),'nonstaff forged startup source rejected');
$unchanged=HPADS_Branding::save([$desktop=>2],[$startup=>3,$startup.'_mode'=>'custom']);
check(!is_wp_error($unchanged)&&$unchanged[$startup]===3,'ordinary venue edit preserves staff startup setting');
ob_start();HPADS_Branding::field([],'company');$html=ob_get_clean();
check(strpos($html,'Startup logo')===false&&strpos($html,'Venue / desktop logo')!==false,'nonstaff cannot see startup controls');
$caps['hpads_account_manager']=true;
ob_start();HPADS_Branding::field([],'device');$html=ob_get_clean();
check(strpos($html,'Startup logo')!==false&&strpos($html,'Inherit from parent')!==false,'HWADS account manager sees startup and inheritance controls');
$staff=true;$admin=true;
$copy=HPADS_Migration::remap([$startup=>3,$startup.'_mode'=>'custom'],[],[3=>99],[]);
check($copy[$startup]===99&&$copy[$startup.'_mode']==='custom','migration preserves branding mode and remaps image');
$q=new Request();$q->headers['authorization']='Bearer '.str_repeat('a',43);
check(HPADS_API::auth($q)===true,'Box authentication succeeds with correct key');
$response=HPADS_API::playlist($q);
check($response->status===200&&$response->data['startup_branding']['source']==='device','real API method resolves Box startup override');
$q->headers['if-none-match']=$response->headers['ETag'];
check(HPADS_API::playlist($q)->status===304,'unchanged branding returns not modified');
$records[3]['data'][$startup.'_mode']='default';
check(HPADS_API::playlist($q)->status===200,'branding change invalidates content ETag');
$q->headers['authorization']='Bearer '.str_repeat('b',43);
check(is_wp_error(HPADS_API::auth($q)),'wrong Box key rejected');
echo 'BRANDING CONTRACT CHECKS PASSED: '.$checks."\n";
