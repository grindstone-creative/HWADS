<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);
function branding_ok($ok,$text){if(!$ok)throw new Exception($text);echo "PASS $text\n";}
$demo=json_decode(file_get_contents(WP_PLUGIN_DIR.'/hpads/docs/demo/content.json'),true);$raw=base64_decode(reset($demo['media'])['bytes']);$upload=wp_upload_bits('brand.png',null,$raw);$aid=wp_insert_attachment(['post_title'=>'Venue logo','post_mime_type'=>'image/png','post_author'=>1],$upload['file']);
$company=HPADS_Core::put('company','Brand venue',0,['branding_attachment_id'=>$aid,'ad_approval_policy'=>['required'=>false,'mode'=>'any','reviewers'=>[]]]);$location=HPADS_Core::put('location','Brand location',$company,[]);$loc=HPADS_Core::get($location);
branding_ok(HPADS_Branding::payload($loc)['source']==='company','location inherits venue branding');
$d=HPADS_Branding::save(['branding_attachment_id'=>$aid],[]);branding_ok(!is_wp_error($d),'owner can choose valid PNG');$r=HPADS_Core::get($location);HPADS_Core::put('location',$r['title'],$company,$d,$location,$r['revision']);branding_ok(HPADS_Branding::payload(HPADS_Core::get($location))['source']==='location','location image overrides venue');
branding_ok(HPADS_Branding::save(['branding_attachment_id'=>0],$d)['branding_attachment_id']===0,'clear logo restores inheritance');
branding_ok(HPADS_Branding::payload(['title'=>'Empty location','parent_id'=>0,'data'=>[]])['source']==='default','no selected logo uses built-in placeholder');
$item=['placement_id'=>1,'qr_url'=>'https://example.test/signed','qr_enabled'=>true];$projected=HPADS_API::player_manifest(['schema'=>1,'items'=>[$item]]);branding_ok($projected['items'][0]['qr_url']===$item['qr_url'],'signed QR URL survives actual Box API projection');
$b=HPADS_Migration::bundle([$company]);branding_ok(isset($b['media'][$aid]),'selective export includes branding media');$copy=HPADS_Migration::remap(['branding_attachment_id'=>$aid],[],[$aid=>99],[]);branding_ok($copy['branding_attachment_id']===99,'import remaps branding attachment');
$uid=wp_create_user('brand_scoped',wp_generate_password());(new WP_User($uid))->set_role('hpads_venue_admin');wp_set_current_user($uid);branding_ok(is_wp_error(HPADS_Branding::save(['branding_attachment_id'=>$aid],[])),'scoped user cannot adopt another users image');wp_set_current_user(1);
$venue=HPADS_Core::get($company);$data=$venue['data'];$data['branding_attachment_id']=0;HPADS_Core::put('company',$venue['title'],0,$data,$company,$venue['revision']);$venue=HPADS_Core::get($company);$saved=HPADS_Native_Editor::save_record(HPADS_Storage::post_id($company),['post_title'=>$venue['title'],'parent_id'=>0,'hwads_revision'=>$venue['revision'],'venue_active'=>1,'branding_attachment_id'=>$aid]);branding_ok(!is_wp_error($saved)&&HPADS_Core::get($company)['data']['branding_attachment_id']===$aid,'native venue save actually persists the logo field');
$device=HPADS_Core::put('device','Branded Box',$location,['enabled'=>true,'orientation'=>'horizontal']);$q=new WP_REST_Request('GET');$q->set_param('_hpads_authenticated_device',$device);$payload=HPADS_API::playlist($q)->get_data();branding_ok($payload['branding']['source']==='location'&&$payload['branding']['sha256']===hash('sha256',$raw),'actual Box playlist API carries verified branding');
file_put_contents('/wordpress/wp-content/hwads-branding-fixture.json',wp_json_encode(['venue_pid'=>HPADS_Storage::post_id($company),'attachment'=>$aid]));
$fixture=json_decode(file_get_contents('/wordpress/wp-content/hwads-native-fixture.json'),true);$playlist=HPADS_Core::get($fixture['playlist']);$manifest=HPADS_Core::version($playlist['data']['published_version']);$box=HPADS_Core::put('device','QR contract Box',$playlist['parent_id'],['enabled'=>true,'orientation'=>$manifest['items'][0]['orientation'],'primary_playlist'=>$playlist['id'],'key_hash'=>hash('sha256',str_repeat('c',43))]);$_SERVER['HTTPS']='on';$request=new WP_REST_Request('GET','/hpads/v1/devices/'.$box.'/playlist');$request->set_header('Authorization','Bearer '.str_repeat('c',43));$response=rest_do_request($request);$actual=$response->get_data();branding_ok($response->get_status()===200&&!empty($actual['primary']['items'][0]['qr_url'])&&strpos($actual['primary']['items'][0]['qr_url'],'hwads_visit=qr')!==false,'authenticated Box REST route retains signed QR URL end to end');
echo "BRANDING CHECKS PASSED\n";
// Independent parent defaults and venue/location startup overrides.
$settings=get_option('hpads_settings',[]);
update_option('hpads_settings',array_merge($settings,['startup_branding_attachment_id'=>$aid]));
$empty=['title'=>'Inheritance test','parent_id'=>0,'data'=>[]];
branding_ok(HPADS_Branding::payload($empty,'startup_branding_attachment_id')['source']==='parent','startup inherits parent default');
branding_ok(HPADS_Branding::payload($empty)['source']==='default','startup default does not change desktop logo');
$empty['data']['startup_branding_attachment_id']=$aid;
$empty['kind']='location';
branding_ok(HPADS_Branding::payload($empty,'startup_branding_attachment_id')['source']==='location','location startup overrides parent');
$pair=HPADS_Branding::save(['startup_branding_attachment_id'=>$aid],['branding_attachment_id'=>$aid]);
branding_ok($pair['branding_attachment_id']===$aid&&$pair['startup_branding_attachment_id']===$aid,'saving startup preserves desktop field');
$cleared=HPADS_Branding::save(['startup_branding_attachment_id'=>0],$pair);
branding_ok($cleared['startup_branding_attachment_id']===0&&$cleared['branding_attachment_id']===$aid,'clearing startup preserves desktop field');
branding_ok(HPADS_Migration::remap(['startup_branding_attachment_id'=>$aid],[],[$aid=>99],[])['startup_branding_attachment_id']===99,'migration remaps startup logo');
update_option('hpads_settings',$settings);
