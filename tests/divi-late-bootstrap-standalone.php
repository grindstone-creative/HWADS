<?php
/** Divi may initialize after plugins: never decide post-type support at plugin load. */
define('ABSPATH',1);$hooks=[];
function add_action($name,$callback,...$args){$GLOBALS['hooks'][$name][]=$callback;}
function add_filter($name,$callback,...$args){$GLOBALS['hooks'][$name][]=$callback;}
function is_admin(){return true;}
function get_post_type($pid){return $pid===1?'hpads_placement':'hpads_location';}
require __DIR__.'/../plugin/hivertise/includes/divi.php';
require __DIR__.'/../plugin/hivertise/includes/native-editor.php';
HPADS_Divi::init();HPADS_Native_Editor::init();
function check($condition,$label){if(!$condition)throw new Exception($label);echo "PASS $label\n";}
check(!HPADS_Divi::available(),'test starts before Divi bootstrap');
check(in_array(['HPADS_Divi','sync'],$hooks['save_post'],true),'sync hook exists before theme initialization');
check(HPADS_Native_Editor::builder_types(['post','page','hpads_location'])===['post','page','hpads_template','hpads_placement','hpads_venue','hpads_location'],'Divi receives ad and public profile types before its functions exist');
check(HPADS_Native_Editor::builder_editor_meta('on',1,'_et_pb_use_builder',true)==='on','ad builder flag is never forced off');
check(HPADS_Native_Editor::builder_editor_meta(null,2,'_et_pb_use_builder',true)==='off','configuration records stay out of the builder');
define('ET_BUILDER_VERSION','test-contract');
check(HPADS_Divi::editor_enabled(),'late-loaded Divi is enabled without a separate Hivertise preference');
function wp_is_post_revision($id){return false;}function wp_is_post_autosave($id){return false;}
function current_user_can(...$args){return true;}function has_shortcode($body,$tag){return str_contains($body,'['.$tag);}
function is_wp_error($v){return false;}
function doing_action($hook){return false;}
class HPADS_View_As{static function state(){return [];}}
class HPADS_Post_Types{static function record($pid){return ['id'=>1,'parent_id'=>0,'revision'=>3,'title'=>'Ad','data'=>['description'=>'Old layout','landing_text'=>'Old separate field','content_revision'=>2]];}}
class HPADS_Workflow{static function can_ad(...$args){return true;}}
class HPADS_Approvals{static function authored($d,...$args){return $d;}}
class HPADS_Core{static $saved;static function put($type,$title,$parent,$data,...$args){self::$saved=$data;return 1;}}
class HPADS_Approved_Playlist_Refresh{static function saved(...$args){}}
HPADS_Divi::sync(1,(object)['post_type'=>'hpads_placement','post_content'=>'[et_pb_text]Changed body[/et_pb_text]','post_title'=>'Ad'],true);
check(HPADS_Core::$saved['landing_text']==='' && HPADS_Core::$saved['description']==='[et_pb_text]Changed body[/et_pb_text]','builder saves one canonical body and retires old separate text');
check(HPADS_Core::$saved['state']==='draft' && HPADS_Core::$saved['content_revision']===3 && HPADS_Core::$saved['approved_locations']===[],'builder edits still require fresh revision approval');
