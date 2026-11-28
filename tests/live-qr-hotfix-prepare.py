import json,sys
from pathlib import Path
root=Path(__file__).resolve().parent
b=json.loads((root/'featured-wordpress-blueprint.json').read_text())
b['steps'].append({'step':'runPHP','code':'<?php try {'+(root/'live-qr-hotfix-fixture.php').read_text().removeprefix('<?php')+'}catch(Throwable $e){echo get_class($e).": ".$e->getMessage()."\\n".$e->getTraceAsString();exit(1);}'})
b['steps'].append({'step':'writeFile','path':'/wordpress/live-hotfix.php','data':'''<?php require '/wordpress/wp-load.php';if(!current_user_can('manage_options'))wp_die('Denied','',['response'=>403]);$f=get_option('live_qr_hotfix_fixture');if(($_GET['op']??'')==='publish'){$result=HPADS_Core::publish($f['playlist']);if(is_wp_error($result))wp_die($result->get_error_message());}$f['ad_record']=HPADS_Core::get($f['ad'],'creative');$f['draft_record']=HPADS_Core::get($f['draft'],'creative');$f['draft_post']=HPADS_Storage::post_id($f['draft']);$f['playlist_post']=HPADS_Storage::post_id($f['playlist']);$f['version']=HPADS_Core::get($f['playlist'],'playlist')['data']['published_version'];$f['manifest']=HPADS_Core::version($f['version']);header('Content-Type:application/json');echo wp_json_encode($f);'''})
Path(sys.argv[1]).write_text(json.dumps(b))
