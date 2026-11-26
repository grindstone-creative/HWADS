<?php
define('ABSPATH',1);$hooks=[];$submenu=[];$top=[];
function current_user_can(...$args){return true;}function sanitize_key($x){return $x;}function add_action($hook,$fn,...$args){$GLOBALS['hooks'][$hook][]=$fn;}function add_submenu_page($parent,$title,$label,$cap,$slug,$callback=null){$GLOBALS['submenu'][$parent][] = [$label,$cap,$slug,$title];}function add_menu_page($title,$label,$cap,$slug,$callback,$icon,$position){$GLOBALS['top']=compact('title','label','position');}
class HPADS_Core{const KINDS=['company','location','device','advertiser','creative','playlist'];static function all($kind){return [];}static function assigned(...$args){return [];}}
class HPADS_Workflow{static function global_admin(){return true;}static function global_staff(){return true;}}
class HPADS_Content_Access{static function content_role(){return false;}static function designer(){return false;}}
class HPADS_Player_Updates{static function owner(){return true;}}
class HPADS_Teams{static function can_manage(){return true;}}
class HPADS_Approvals{static function rows(...$args){return [];}}
class HPADS_Ads{static function owners(...$args){return [1=>'Demo'];}}
class HPADS_Engagement{static $visits=0;static function page(){self::$visits++;}}
require __DIR__.'/../plugin/hivertise/includes/admin.php';require __DIR__.'/../plugin/hivertise/includes/analytics.php';
HPADS_Admin::menu();HPADS_Analytics::init();foreach($hooks['admin_menu'] as $callback)$callback();
function check($v,$label){if(!$v)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
check($top['label']==='Hivertise'&&$top['position']===21,'Hivertise sits below the standard Pages position');$entries=[];foreach($submenu['hpads-dashboard'] as $entry)$entries[$entry[2]]=$entry;
check(isset($entries['edit.php?post_type=hpads_venue'],$entries['edit.php?post_type=hpads_playlist'])&&($entries['edit.php?post_type=hpads_playlist'][4]??'')!=='hidden','Companies and Playlists are both visible');check(isset($entries['hwads-engagement']),'Engagement remains its own menu link');check(isset($entries['hpads-billing']),'Billing remains available as a separate menu link');$_GET=['page'=>'hpads-dashboard'];HPADS_Admin::page();check(HPADS_Engagement::$visits===1,'Dashboard routes directly to the engagement panel');
