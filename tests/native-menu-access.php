<?php
require '/wordpress/wp-load.php';require_once ABSPATH.'wp-admin/includes/admin.php';wp_set_current_user(1);
$n=0;function native_menu_ok($ok,$label){global $n;if(!$ok)throw new Exception($label);$n++;echo "PASS: $label\n";}
$uid=wp_create_user('native_menu_admin',wp_generate_password());(new WP_User($uid))->set_role('hpads_team_admin');wp_set_current_user($uid);
native_menu_ok(!current_user_can('edit_posts'),'HWADS Admin does not acquire WordPress Posts permission');
function native_menu_routes(){global $menu,$submenu,$admin_page_hooks,$_registered_pages,$_parent_pages,$_wp_menu_nopriv,$_wp_submenu_nopriv,$pagenow,$typenow,$parent_file,$plugin_page;
 $menu=[];$submenu=[];$admin_page_hooks=[];$_registered_pages=[];$_parent_pages=[];$_wp_menu_nopriv=['edit.php'=>true];$_wp_submenu_nopriv=['edit.php'=>['post-new.php'=>true]];unset($plugin_page);HPADS_Admin::menu();HPADS_Admin_Access::menus();
 foreach(['hpads_venue','hpads_location','hpads_device','hpads_advertiser','hpads_placement'] as $type){$pagenow='edit.php';$typenow=$type;$parent_file='';native_menu_ok(get_admin_page_parent()==='hpads-dashboard' && user_can_access_admin_page(),'native '.$type.' passes WordPress parent-menu access check');set_current_screen('edit-'.$type);native_menu_ok(HPADS_Post_Types::menu_child('')==='edit.php?post_type='.$type,'native '.$type.' highlights visible sidebar entry');$pagenow='post-new.php';$parent_file='';native_menu_ok(get_admin_page_parent()==='hpads-dashboard' && user_can_access_admin_page(),'native '.$type.' creation route uses its own capability');}
}
native_menu_routes();
$cookies=[AUTH_COOKIE=>wp_generate_auth_cookie($uid,time()+3600,'auth'),LOGGED_IN_COOKIE=>wp_generate_auth_cookie($uid,time()+3600,'logged_in')];file_put_contents('/wordpress/wp-content/hwads-native-menu-fixture.json',wp_json_encode(['user'=>$uid,'cookies'=>$cookies]));
wp_set_current_user(1);set_transient(HPADS_View_As::key(),['role'=>'hpads_team_admin'],600);native_menu_ok(!current_user_can('edit_posts'),'View As Admin retains effective role permissions');native_menu_routes();delete_transient(HPADS_View_As::key());
set_current_screen('dashboard');$_GET=[];native_menu_ok(HPADS_Post_Types::menu_child('index.php')==='index.php','non-HWADS screen preserves submenu without a null array key');
echo "NATIVE MENU ACCESS: $n checks passed\n";
