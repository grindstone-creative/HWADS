<?php
define('ABSPATH',1);$options=[];$visible=true;$role='designer';
function get_option($key,$fallback=null){return $GLOBALS['options'][$key]??$fallback;}
function add_option($key,$value,...$args){if(isset($GLOBALS['options'][$key]))return false;$GLOBALS['options'][$key]=$value;return true;}
function delete_option($key){unset($GLOBALS['options'][$key]);}
function get_user_by($key,$id){return $id===7?(object)['ID'=>7,'display_name'=>'Example account']:false;}
class HPADS_Teams{static function visible($u){return $GLOBALS['visible'];}}
class HPADS_Core{static function get(...$args){return null;}static function can($r){return false;}}
require __DIR__.'/../plugin/hivertise/includes/partner-accounts.php';
function check($ok,$text){if(!$ok)throw new Exception($text);echo "PASS $text\n";}
$code=HPADS_Partner_Accounts::code('user:7');check((bool)preg_match('/^acct-[a-f0-9]{32}$/D',$code),'public identifier is opaque');
$role='staff';check(HPADS_Partner_Accounts::code('user:7')===$code,'same account retains identity across role changes');
check(str_contains(HPADS_Partner_Accounts::label($code),'Example account'),'report resolves permitted account name');
$visible=false;check(HPADS_Partner_Accounts::code('user:7')===''&&HPADS_Partner_Accounts::label($code)===$code,'inaccessible account cannot be selected or disclosed');
check(HPADS_Partner_Accounts::code('user:999')===''&&HPADS_Partner_Accounts::code(['user:7'])==='','forged and malformed accounts rejected');
check(HPADS_Partner_Accounts::label('misc-partner')==='misc-partner','miscellaneous historical identifiers unchanged');
