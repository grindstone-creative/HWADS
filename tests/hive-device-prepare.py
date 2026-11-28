import json,sys
from pathlib import Path
root=Path(__file__).resolve().parent
b=json.loads((root/'featured-wordpress-blueprint.json').read_text())
b['steps'].append({'step':'runPHP','code':'<?php try {'+(root/'hive-device-fixture.php').read_text().removeprefix('<?php')+'}catch(Throwable $e){echo get_class($e).": ".$e->getMessage()."\\n".$e->getTraceAsString();exit(1);}'})
b['steps'].append({'step':'writeFile','path':'/wordpress/wp-content/mu-plugins/hive-test-https.php','data':"<?php add_filter('site_url',function($url,$path){return $path==='/'?preg_replace('~^http:~','https:',$url):$url;},10,2);add_filter('admin_url',function($url){return preg_replace('~^https:~','http:',$url);});"})
b['steps'].append({'step':'writeFile','path':'/wordpress/hive-fixture.php','data':'''<?php require '/wordpress/wp-load.php';if(!current_user_can('manage_options'))wp_die('Denied','',['response'=>403]);$f=get_option('hive_device_fixture');if(($_GET['op']??'')==='ready'){$state=HPADS_Player_Updates::device($f['device']);$state['seen_at']=time();$state['status']='idle';unset($state['command']);update_option('hwads_player_update_'.$f['device'],$state);}if(($_GET['op']??'')==='custom'){$settings=get_option('hpads_settings');$settings['device_page_id']=$f['custom'];update_option('hpads_settings',$settings);}header('Content-Type: application/json');$f['state']=HPADS_Player_Updates::device($f['device']);$f['other_state']=HPADS_Player_Updates::device($f['other']);echo wp_json_encode($f);'''})
Path(sys.argv[1]).write_text(json.dumps(b))
