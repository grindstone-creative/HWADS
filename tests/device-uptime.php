<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);$count=0;
function uptime_ok($condition,$label){global $count;if(!$condition)throw new Exception('FAIL: '.$label);$count++;echo "PASS: $label\n";}
$columns=HPADS_Dashboards::device_columns(['title'=>'Name','date'=>'Date','hwads_player_software'=>'Player software']);uptime_ok(isset($columns['hwads_device_uptime']) && $columns['hwads_device_uptime']==='Device uptime' && !isset($columns['hwads_player_software']),'device uptime replaces software column');uptime_ok(array_key_last($columns)==='date','date column remains last');
$f=json_decode(file_get_contents('/wordpress/wp-content/hwads-dashboard-fixture.json'),true);$id=$f['device'];$pid=HPADS_Storage::post_id($id);global $wpdb;
foreach ([[93784,'1d 2h 3m'],[0,'0s'],[null,'Not reported'],['bad','Not reported']] as [$seconds,$expected]) {
 $wpdb->replace($wpdb->prefix.'hpads_status',['device_id'=>$id,'last_seen'=>time()-86400,'payload'=>wp_json_encode(['player_version'=>'Internal test version','system_health'=>['uptime_seconds'=>$seconds]])]);
 ob_start();HPADS_Dashboards::device_column('hwads_device_uptime',$pid);$html=ob_get_clean();uptime_ok(strpos($html,$expected)!==false && strpos($html,'Internal test version')===false,'formats reported uptime '.var_export($seconds,true));
}
$uid=wp_create_user('uptime_foreign',wp_generate_password());(new WP_User($uid))->set_role('hpads_advertiser_user');wp_set_current_user($uid);ob_start();HPADS_Dashboards::device_column('hwads_device_uptime',$pid);$html=ob_get_clean();uptime_ok($html==='','inaccessible device uptime remains private');wp_set_current_user(1);
echo "DEVICE UPTIME: $count checks passed\n";
