<?php
// Isolated contract tests: no WordPress database or licensed theme required.
define('ABSPATH',__DIR__);define('ET_BUILDER_VERSION','simulated');
$admin=true;$hooks=[];$settings=[];$meta=[10=>['_et_pb_use_builder'=>['on'],'_hwads_divi_starter'=>['1']]];
function get_option($key,$default=[]){return $key==='hpads_settings'?$GLOBALS['settings']:$default;}
function sanitize_key($value){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$value));}
function is_admin(){return $GLOBALS['admin'];}
function add_action($hook,$callback,...$args){$GLOBALS['hooks'][$hook][]=$callback;}
function add_filter($hook,$callback,...$args){$GLOBALS['hooks'][$hook][]=$callback;}
function get_post_type($id){return $id===10?'hpads_placement':'page';}
function get_post_meta($id,$key='',$single=false){$m=$GLOBALS['meta'][$id]??[];return $key===''?$m:($single?($m[$key][0]??''):($m[$key]??[]));}
function maybe_unserialize($value){return $value;}
function absint($v){return abs((int)$v);}
class HPADS_Placements{static function source($id){return null;}}
require __DIR__.'/../plugin/hivertise/includes/native-editor.php';
require __DIR__.'/../plugin/hivertise/includes/divi.php';
require __DIR__.'/../plugin/hivertise/includes/landing-layout.php';
$n=0;function classic_ok($v,$name){global $n;if(!$v)throw new Exception('FAIL '.$name);$n++;echo "PASS: $name\n";}
HPADS_Native_Editor::init();HPADS_Divi::init();
classic_ok(isset($hooks['load-post.php']),'legacy draft conversion is registered without activating Divi');
classic_ok(in_array(['HPADS_Divi','sync'],$hooks['save_post'],true),'builder sync registers before theme functions become available');
classic_ok(HPADS_Native_Editor::classic_editors([], 'hpads_placement')===['classic_editor'=>true,'block_editor'=>false],'installed Classic Editor enforced for placement');
classic_ok(HPADS_Native_Editor::classic_editors(['block_editor'=>true], 'page')===['block_editor'=>true],'ordinary page editor unchanged');
classic_ok(HPADS_Native_Editor::builder_types(['post','page','hpads_template','hpads_placement'])===['post','page','hpads_template','hpads_placement','hpads_venue','hpads_location'],'installed Divi supports ad and public profile types by default');
classic_ok(HPADS_Native_Editor::builder_editor_meta(null,10,'_et_pb_use_builder',true)===null,'stored Divi metadata is not overridden by the old Classic preference');
classic_ok(HPADS_Divi::uses_builder(10) && $meta[10]['_et_pb_use_builder'][0]==='on','legacy stored layout flags preserved for publication and copying');
classic_ok(HPADS_Native_Editor::builder_editor_meta(null,20,'_et_pb_use_builder',true)===null,'ordinary page metadata untouched');
$admin=false;classic_ok(HPADS_Native_Editor::builder_editor_meta(null,10,'_et_pb_use_builder',true)===null,'front-end legacy renderer retains its metadata');classic_ok(HPADS_Native_Editor::builder_types(['page','hpads_placement'])===['page','hpads_template','hpads_placement','hpads_venue','hpads_location'],'front-end builder receives ad and public profile types');
$post=(object)['ID'=>10,'post_type'=>'hpads_placement'];$body=HPADS_Landing_Layout::default_body('',$post);classic_ok(strpos($body,'et_pb_')===false&&strpos($body,'[hwads_ad_content]')===false,'new content has no separate ad-text placeholder');
classic_ok(HPADS_Landing_Layout::default_body('[et_pb_section]Old layout[/et_pb_section]',$post)==='[et_pb_section]Old layout[/et_pb_section]','existing layout content never rewritten on load');
$admin=true;$settings=['landing_editor'=>'divi'];
classic_ok(HPADS_Divi::editor_enabled(),'installed Divi is automatically available');
classic_ok(HPADS_Native_Editor::builder_types(['post','page','hpads_device'])===['post','page','hpads_template','hpads_placement','hpads_venue','hpads_location'],'device records stay out of the builder');
classic_ok(HPADS_Native_Editor::builder_editor_meta(null,10,'_et_pb_use_builder',true)===null,'opt-in restores original builder metadata reads');
HPADS_Divi::init();classic_ok(in_array(['HPADS_Divi','sync'],$hooks['save_post'],true),'opt-in connects authorized builder saves');
classic_ok(HPADS_Divi::editor_mode([])==='divi','older settings forms preserve the existing choice');
$settings=['landing_editor'=>'classic'];classic_ok(HPADS_Divi::editor_enabled() && HPADS_Divi::uses_builder(10),'old Classic preference no longer disables native Divi editing');
echo "CLASSIC EDITOR UNIT: $n checks passed\n";
