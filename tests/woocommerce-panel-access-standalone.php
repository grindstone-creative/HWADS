<?php
const ABSPATH=__DIR__;
$GLOBALS['hive_access']=true;$GLOBALS['logged_in']=true;$GLOBALS['pagenow']='admin.php';$_GET=['page'=>'hpads-dashboard'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
function wp_get_current_user(){return new class{function has_cap($cap){return current_user_can($cap);}};}
function is_user_logged_in(){return $GLOBALS['logged_in'];}
function current_user_can($cap){return $cap==='hpads_access'&&$GLOBALS['hive_access'];}
final class HPADS_Admin{const PAGES=['dashboard'=>'Dashboard'];static function can_section($key){return $key==='dashboard';}}
require __DIR__.'/../plugin/hivertise/includes/admin-access.php';
function verify($condition,$message){if(!$condition)throw new Exception($message);echo 'PASS '.$message."\n";}
verify(HPADS_Admin_Access::woocommerce_admin_access(true)===false,'authorized Hivertise dashboard bypasses WooCommerce customer redirect');
$_GET=['page'=>'wc-admin'];verify(HPADS_Admin_Access::woocommerce_admin_access(true)===true,'WooCommerce administration retains original restriction');
$GLOBALS['pagenow']='plugins.php';verify(HPADS_Admin_Access::woocommerce_admin_access(true)===true,'plugin management is not granted');
$GLOBALS['pagenow']='index.php';verify(HPADS_Admin_Access::woocommerce_admin_access(true)===false,'Hivertise guard can route admin index to scoped dashboard');
$GLOBALS['hive_access']=false;verify(HPADS_Admin_Access::woocommerce_admin_access(true)===true,'ordinary customers retain WooCommerce redirect');
$GLOBALS['hive_access']=true;$GLOBALS['logged_in']=false;verify(HPADS_Admin_Access::woocommerce_admin_access(true)===true,'anonymous users gain no access');
verify(HPADS_Admin_Access::woocommerce_admin_access(false)===false,'existing allowed access is unchanged');
