<?php
require '/wordpress/wp-load.php';wp_set_current_user(1);
function select_check($ok,$name){if(!$ok)throw new Exception($name);echo "PASS $name\n";}
$demo=json_decode(file_get_contents(WP_PLUGIN_DIR.'/hpads/docs/demo/content.json'),true);
$records=$demo['records'];
$ids=[];foreach($records as $r)$ids[$r['kind']]=$r['id'];
$playlist=$ids['playlist'];$location=$ids['location'];$company=$ids['company'];
$sibling=null;foreach($records as $r)if($r['kind']==='playlist'){$sibling=$r;$sibling['id']=901;$sibling['title']='Unrelated playlist';$sibling['data']['items']=[];}$records[]=$sibling;
foreach($records as &$r)if($r['id']===$location){$r['data']['primary_playlist']=901;$r['data']['playback_mix']=['enabled'=>true,'groups'=>[['playlist_id'=>901,'weight'=>100]]];}unset($r);
$demo['records']=$records;
$chosen=HPADS_Migration_Selection::subset($demo,[$playlist]);HPADS_Migration::validate($chosen);
select_check(!in_array(901,array_column($chosen['records'],'id'),true),'playlist selection excludes sibling assignments');
foreach($chosen['records'] as $r)if($r['id']===$location)select_check(!isset($r['data']['primary_playlist'],$r['data']['playback_mix']),'required location drops unrelated playback assignments');
$template=$records[0];$template['id']=902;$template['kind']='creative';$template['parent_id']=0;$template['title']='Unrelated template';$template['data']=['record_type'=>'template','owner_type'=>'company','owner_id'=>$company,'template_venue'=>$company,'template_scope'=>'company'];$withtemplate=$demo;$withtemplate['records'][]=$template;
$templateonly=HPADS_Migration_Selection::subset($withtemplate,[902]);HPADS_Migration::validate($templateonly);select_check(count($templateonly['records'])===2 && count($templateonly['media'])===0,'template export excludes sibling playlists and unused media');
$other=HPADS_Core::put('company','Other target venue',0,['active'=>true]);$otherloc=HPADS_Core::put('location','Other target location',$other,['active'=>true]);
$whole=HPADS_Migration_Selection::subset($demo,[$company]);select_check(in_array(901,array_column($whole['records'],'id'),true),'venue selection includes child playlists');
$target=HPADS_Core::put('company','Selective target venue',0,['active'=>true]);$targetloc=HPADS_Core::put('location','Selective target location',$target,['active'=>true]);
try{HPADS_Migration_Selection::destinations($chosen,[$company=>$other,$location=>$targetloc]);throw new Exception('conflict accepted');}catch(RuntimeException $e){echo "PASS conflicting destination venue rejected\n";}
$before=HPADS_Core::get($target);$beforeloc=HPADS_Core::get($targetloc);
$reuse=HPADS_Migration_Selection::destinations($chosen,[$location=>$targetloc]);select_check($reuse[$company]===$target,'location destination resolves existing venue');
$expected=HPADS_Migration_Selection::destination_revisions($chosen,$reuse);$fingerprint=HPADS_Migration::action_fingerprint($chosen,'skip',$reuse);
$result=HPADS_Migration::import($chosen,'skip',$reuse,$expected,$fingerprint);
select_check($result['reused']===2 && $result['created']===count($chosen['records'])-2,'selected import reuses destination parents');
select_check(HPADS_Core::get($target)===$before && HPADS_Core::get($targetloc)===$beforeloc,'existing destination records stay unchanged');
$profile=HPADS_Migration::import_profile($chosen,$reuse);$map=get_option('hwads_import_map')[$profile];$new=HPADS_Core::get($map[$playlist]);select_check($new['parent_id']===$targetloc && empty($new['data']['published_version']),'new playlist targets existing location as unpublished draft');
$again=HPADS_Migration::import($chosen,'skip',$reuse);select_check($again['created']===0 && $again['media']===0,'repeat selected import skips records and media');
try{HPADS_Migration::import($chosen,'skip',$reuse,$expected,$fingerprint);throw new Exception('stale action accepted');}catch(RuntimeException $e){select_check(strpos($e->getMessage(),'changed')!==false,'stale import action preview rejected');}
$changed=$beforeloc['data'];$changed['description']='edited';HPADS_Core::put('location',$beforeloc['title'],$target,$changed,$targetloc,$beforeloc['revision']);
try{HPADS_Migration::import($chosen,'skip',$reuse,$expected);throw new Exception('stale destination accepted');}catch(RuntimeException $e){select_check(strpos($e->getMessage(),'changed')!==false,'stale destination preview rejected');}
try{HPADS_Migration_Selection::subset($demo,[]);throw new Exception('empty accepted');}catch(RuntimeException $e){echo "PASS empty selection rejected\n";}
$wrong=$demo;foreach($wrong['records'] as &$r)if($r['id']===$playlist)$r['data']['description']='[hwads_playlist id="'.$company.'"]';unset($r);
try{HPADS_Migration_Selection::subset($wrong,[$playlist]);throw new Exception('wrong shortcode accepted');}catch(RuntimeException $e){echo "PASS wrong-type shortcode rejected\n";}
echo "SELECTIVE MIGRATION CHECKS PASSED\n";
