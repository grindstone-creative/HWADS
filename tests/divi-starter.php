<?php
// Regression for retiring automatic builder starters while preserving legacy content.
$_COOKIE['playground_auto_login_already_happened']='1';require '/wordpress/wp-load.php';wp_set_current_user(1);$_POST=[];
$count=0;function divi_ok($v,$name){global $count;if(!$v)throw new Exception('FAIL: '.$name);$count++;echo "PASS: $name\n";}
$post=(object)['ID'=>0,'post_type'=>'hpads_placement'];$body=HPADS_Landing_Layout::default_body('',$post);
divi_ok(strpos($body,'et_pb_')===false&&strpos($body,'[hwads_ad_content]')!==false,'new ad uses plain Classic Editor starter');
divi_ok(has_action('load-post.php',['HPADS_Divi','initialize_default'])===false,'editor opening does not rewrite ad content');
$legacy='[et_pb_section]Existing layout[/et_pb_section]';divi_ok(HPADS_Landing_Layout::default_body($legacy,$post)===$legacy,'legacy authored content remains unchanged');
divi_ok(HPADS_Native_Editor::classic_editors([], 'hpads_template')===['classic_editor'=>true,'block_editor'=>false],'template uses installed Classic Editor');
echo "CLASSIC STARTER TOTAL: $count checks passed\n";
