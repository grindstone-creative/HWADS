<?php
if(!defined('ABSPATH'))exit;
/** Unpaid playlist membership: approved snapshots, no credit or reservation accounting. */
final class HPADS_Playlist_Manager {
    static $activating=false;
    static function init(){add_action('wp_ajax_hivertise_playlist_manager',[__CLASS__,'ajax']);}
    static function applies($p){return $p&&($p['kind']??'')==='playlist'&&class_exists('HPADS_Ad_Slots')&&HPADS_Ad_Slots::enabled()&&!HPADS_Ad_Slots::playlist($p);}
    static function can_manage($p){return !HPADS_View_As::state()&&HPADS_Core::can($p,true);}
    static function can_use($ad,$p){
        if(!$ad||!empty($ad['data']['community_submission'])||(class_exists('HPADS_Ad_Trash')&&!HPADS_Ad_Trash::available($ad))||!empty($ad['data']['archived'])||HPADS_Placements::is_template($ad)||!HPADS_Workflow::can_ad($ad))return false;
        [$type,$owner]=HPADS_Workflow::owner_ref($ad);$location=HPADS_Core::get($p['parent_id'],'location');
        if(!$location||!HPADS_Workflow::team_owns($type,$owner)&&!HPADS_Content_Access::grant($ad,false))return false;
        if($type==='company')return (int)$owner===(int)$location['parent_id'];
        return ($p['data']['purpose']??'')!=='house'&&HPADS_Ad_Slots::location_allowed($owner,$location['id']);
    }
    static function snapshot($ad,$p){
        if(!HPADS_Workflow::approved($ad,(int)$p['parent_id']))return HPADS_Core::error('This revision needs location approval.',403);
        $d=$ad['data'];$item=HPADS_Core::publication_item($ad,['duration'=>$d['duration']??null,'start'=>$d['start']??'','end'=>$d['end']??''],$p,HPADS_Core::get($p['parent_id'],'location'));
        if(!is_wp_error($item))$item['landing']['links']=HPADS_Landing_Links::snapshot($item);return $item;
    }
    static function entries($p){
        $entries=array_values($p['data']['items']??[]);$version=(int)($p['data']['published_version']??0);$m=$version?HPADS_Core::version($version):null;
        if($m&&(int)($m['playlist_id']??0)===(int)$p['id']&&(int)($m['location_id']??0)===(int)$p['parent_id'])foreach($entries as &$entry){if(!empty($entry['snapshot']))continue;foreach($m['items']??[] as $item)if((int)($item['placement_id']??0)===(int)($entry['creative_id']??0)){$entry['snapshot']=$item;break;}}unset($entry);
        return $entries;
    }
    static function settings($p,$in){return HPADS_Playlist_Limits::locked($p['id'],function()use($p,$in){
        $fresh=HPADS_Playlist_Limits::fresh($p['id'],'playlist');if(!self::can_manage($fresh))return HPADS_Core::error('Playlist configuration access required.',403);
        if((int)$fresh['revision']!==absint($in['revision']??0))return HPADS_Core::error('Playlist changed. Reload before saving.',409);
        $settings=HPADS_Playlist_Limits::settings($in,$fresh['data']);if(is_wp_error($settings))return $settings;
        $entries=self::entries($fresh);$purpose=sanitize_key($in['purpose']??$fresh['data']['purpose']);
        foreach($entries as $i=>$entry){if($i>=$settings['active_limit']&&(!empty($entry['creative_id'])||!empty($entry['pending_id'])))return HPADS_Core::error('Remove occupied positions before reducing playlist capacity.');
            if($purpose==='house')foreach(['creative_id','pending_id'] as $key){$ad=!empty($entry[$key])?HPADS_Core::get($entry[$key],'creative'):null;if($ad&&HPADS_Workflow::owner_ref($ad)[0]!=='company')return HPADS_Core::error('Remove advertiser ads before changing this playlist to House.');}}
        $d=array_merge($fresh['data'],$settings,['purpose'=>$purpose,'items'=>$entries]);
        if(isset($in['_hive_source_ids']))$d['sources']=array_values(array_map('intval',$in['_hive_source_ids']));
        if(isset($in['_hive_website_display']))$d['website_display']=$in['_hive_website_display'];
        return HPADS_Core::put('playlist',sanitize_text_field($in['title']),$fresh['parent_id'],$d,$fresh['id'],$fresh['revision']);
    });}

    static function payload($p){
        $entries=self::entries($p);$slots=[];$can=self::can_manage($p);$published=!empty($p['data']['published_version'])?HPADS_Core::version($p['data']['published_version']):null;
        for($i=0;$i<max(HPADS_Playlist_Limits::cap($p),count($entries));$i++){
            $entry=$entries[$i]??[];$id=(int)($entry['creative_id']??0);$ad=$id?HPADS_Core::get($id,'creative'):null;$item=$entry['snapshot']??null;
            if(!$item&&$ad)foreach($published['items']??[] as $live)if((int)($live['placement_id']??0)===$id){$item=$live;break;}
            $item=HPADS_Playlist_QR_Preview::item($item,$published);
            $pending=!empty($entry['pending_id'])?HPADS_Core::get($entry['pending_id'],'creative'):null;
            $slots[]=['number'=>$i+1,'reservation'=>$i+1,'token'=>(string)$p['revision'],'reserved'=>false,'held'=>false,'manage'=>$can,'item'=>$item,'ad_id'=>$id,'edit'=>$ad&&HPADS_Workflow::can_ad($ad,true)?HPADS_Admin::url('creative',$id):'','thumbnail'=>$item&&strpos($item['mime']??'','image/')===0?$item['url']:($ad&&$item&&(int)($ad['data']['content_revision']??1)===(int)($item['placement_revision']??0)?wp_get_attachment_image_url(get_post_thumbnail_id(HPADS_Storage::post_id($id)),'medium'):''),'pending'=>$pending&&$can?$pending['title'].' · revision '.(int)$entry['pending_revision']:'','period'=>''];
        }return ['slots'=>$slots,'reorder'=>self::can_manage($p)&&HPADS_Slot_Editor::can_reorder($p),'revision'=>(int)$p['revision'],'published'=>!empty($p['data']['published_version'])];
    }
    static function choices($p,$orientation='horizontal'){$out=[];$selected=[];foreach(self::entries($p) as $entry){foreach(['creative_id','pending_id'] as $key)if(!empty($entry[$key]))$selected[(int)$entry[$key]]=true;}foreach(HPADS_Core::all('creative') as $ad){
        if(!self::can_use($ad,$p))continue;
        $approved=HPADS_Approvals::approved_version($ad,(int)$p['parent_id'])??$ad;
        if(!HPADS_Menu_Manager::fits($approved,$orientation)||!HPADS_Workflow::approved($approved,(int)$p['parent_id']))continue;
        $out[]=['id'=>(int)$ad['id'],'revision'=>(int)$approved['data']['content_revision'],'record_revision'=>(int)$ad['revision'],'title'=>$approved['title'],'status'=>'approved','label'=>HPADS_Approvals::context($approved,(int)$p['parent_id'])['label'],'thumbnail'=>wp_get_attachment_image_url((int)($approved['data']['attachment_id']??0),'medium')?:'','can_submit'=>HPADS_Workflow::can_ad($ad,true),'selected'=>isset($selected[(int)$ad['id']])];
    }return $out;}
    static function save($p,$entries){$d=$p['data'];$d['items']=array_values($entries);$d['managed_editor']=1;return HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$d,$p['id'],$p['revision']);}
    static function update($p,$in){
        return HPADS_Ad_Slots::locked(static function()use($p,$in){return self::update_membership($p,$in);});
    }
    private static function update_membership($p,$in){
        $result=HPADS_Playlist_Limits::locked($p['id'],function()use($p,$in){
            $fresh=HPADS_Playlist_Limits::fresh($p['id'],'playlist');if(!$fresh||!self::can_manage($fresh))return HPADS_Core::error('Playlist management access required.',403);
            if((string)$fresh['revision']!==(string)($in['token']??''))return HPADS_Core::error('Playlist changed. Reload before managing its ads.',409);
            $p=$fresh;$entries=self::entries($p);$index=absint($in['reservation']??0)-1;$op=$in['operation']??'';
            if($op==='bulk_add'){
                $ads=$in['ads']??[];if(is_string($ads))$ads=json_decode($ads,true);if(!is_array($ads)||!$ads||count($ads)>HPADS_Playlist_Limits::TOTAL)return HPADS_Core::error('Select between 1 and 100 ads.');
                $limit=max(HPADS_Playlist_Limits::cap($p),count($entries));$open=[];for($n=0;$n<$limit;$n++)if(empty($entries[$n]['creative_id'])&&empty($entries[$n]['pending_id']))$open[]=$n;
                if(count($ads)>count($open))return HPADS_Core::error('There are only '.count($open).' open playlist positions. Remove ads or select fewer.');
                $seen=[];$prepared=[];foreach($ads as $choice){if(!is_array($choice))return HPADS_Core::error('Reload the ad list and try again.');$ad=HPADS_Playlist_Limits::fresh(absint($choice['id']??0),'creative');if(!$ad||isset($seen[(int)$ad['id']])||!self::can_use($ad,$p))return HPADS_Core::error('Every selected ad must be approved and available for this playlist.');
                    $approved=HPADS_Approvals::approved_version($ad,(int)$p['parent_id'])??$ad;
                    if((int)$ad['revision']!==absint($choice['record_revision']??0)||(int)$approved['data']['content_revision']!==absint($choice['revision']??0))return HPADS_Core::error('An ad changed. Reload the picker and try again.',409);
                    if(!HPADS_Menu_Manager::fits($approved,$in['orientation']??'horizontal')||!HPADS_Workflow::approved($approved,(int)$p['parent_id']))return HPADS_Core::error('Every selected ad must be approved and available for this playlist.');
                    foreach($entries as $entry)if((int)($entry['creative_id']??0)===(int)$ad['id']||(int)($entry['pending_id']??0)===(int)$ad['id'])return HPADS_Core::error('An ad is already selected in this playlist. Reload the picker.');
                    $seen[(int)$ad['id']]=true;$item=self::snapshot($approved,$p);if(is_wp_error($item))return $item;$prepared[]=['creative_id'=>(int)$ad['id'],'snapshot'=>$item,'inactive'=>empty($approved['data']['active'])];
                }
                foreach($prepared as $n=>$entry)$entries[$open[$n]]=$entry;$saved=self::save($p,$entries);if(is_wp_error($saved))return $saved;
                if(!empty($p['data']['published_version'])){$published=self::publish($p['id']);if(is_wp_error($published)){$new=HPADS_Core::get($p['id'],'playlist');HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$p['data'],$p['id'],$new['revision']);return $published;}}
                return true;
            }
            if($op==='reorder'){
                if(!HPADS_Slot_Editor::can_reorder($p))return HPADS_Core::error('Reordering access required.',403);
                $ids=array_map('intval',$in['order']??[]);$expected=range(1,max(HPADS_Playlist_Limits::cap($p),count($entries)));$sorted=$ids;sort($sorted);if($sorted!==$expected)return HPADS_Core::error('Playlist positions changed.',409);
                $ordered=[];foreach($ids as $n)$ordered[]=$entries[$n-1]??[];$entries=$ordered;
            }else{
                if($index<0||$index>=max(HPADS_Playlist_Limits::cap($p),count($entries)))return HPADS_Core::error('Playlist position unavailable.');
                while(count($entries)<=$index)$entries[]=[];
                if($op==='remove')$entries[$index]=[];
                elseif($op==='choose'){
                    $ad=HPADS_Playlist_Limits::fresh(absint($in['ad']??0),'creative');if(!self::can_use($ad,$p))return HPADS_Core::error('Ad unavailable for this location.',403);
                    $revision=absint($in['revision']??0);
                    if(!$revision||(int)$ad['revision']!==absint($in['record_revision']??0))return HPADS_Core::error('Ad changed. Reload the picker.',409);
                    $approved=HPADS_Approvals::approved_version($ad,(int)$p['parent_id'],$revision);
                    if(!$approved&&(int)$ad['data']['content_revision']===$revision&&HPADS_Workflow::approved($ad,(int)$p['parent_id']))$approved=$ad;
                    if(isset($in['orientation'])&&(!$approved||!HPADS_Menu_Manager::fits($approved,$in['orientation'])))return HPADS_Core::error('Choose an approved ad with a matching output.',403);
                    foreach($entries as $n=>$entry)if($n!==$index&&((int)($entry['creative_id']??0)===(int)$ad['id']||(int)($entry['pending_id']??0)===(int)$ad['id']))return HPADS_Core::error('This ad is already selected elsewhere in this playlist.');
                    if($approved){$item=self::snapshot($approved,$p);if(is_wp_error($item))return $item;$entries[$index]=['creative_id'=>(int)$ad['id'],'snapshot'=>$item,'inactive'=>empty($approved['data']['active'])];}
                    else{
                        if((int)$ad['data']['content_revision']!==$revision)return HPADS_Core::error('Ad changed. Reload the picker.',409);
                        if(!HPADS_Ad_Slots::library($ad)||!HPADS_Workflow::can_ad($ad,true))return HPADS_Core::error('Submit this ad through its separate ad editor first.',403);
                        $d=$ad['data'];if(!in_array((int)$p['parent_id'],$d['locations']??[],true)){$d['locations'][]=(int)$p['parent_id'];$saved=HPADS_Core::put('creative',$ad['title'],$ad['parent_id'],$d,$ad['id'],$ad['revision']);if(is_wp_error($saved))return $saved;$ad=HPADS_Core::get($ad['id'],'creative');}
                        if(HPADS_Approvals::context($ad,(int)$p['parent_id'])['status']!=='pending'){$saved=HPADS_Approvals::submit($ad);if(is_wp_error($saved))return $saved;}
                        $entries[$index]=array_merge($entries[$index],['pending_id'=>(int)$ad['id'],'pending_revision'=>(int)$ad['data']['content_revision'],'pending_by'=>get_current_user_id()]);
                    }
                }else return HPADS_Core::error('Unknown playlist action.');
            }
            $saved=self::save($p,$entries);if(is_wp_error($saved))return $saved;
            // Initial selection remains a draft until native Publish; existing live
            // playlists publish management changes without ever publishing drafts.
            if(!empty($p['data']['published_version'])){$result=self::publish($p['id']);if(is_wp_error($result)){$new=HPADS_Core::get($p['id'],'playlist');HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$p['data'],$p['id'],$new['revision']);return $result;}}
            return true;
        });
        // Approval may complete during submit, before the pending intent is saved.
        if(!is_wp_error($result)&&($in['operation']??'')==='choose')self::activate_pending(absint($in['ad']??0));
        return $result;
    }
    static function publish($id,$apply_approved_revisions=false){return HPADS_Playlist_Limits::locked($id,function()use($id,$apply_approved_revisions){
        global $wpdb;$p=HPADS_Playlist_Limits::fresh($id,'playlist');if(!self::can_manage($p))return HPADS_Core::error('Publishing access required.',403);$items=[];$l=HPADS_Core::get($p['parent_id'],'location');if(!$l)return HPADS_Core::error('Location missing.');
        $entries=self::entries($p);
        foreach($entries as $index=>$entry){$ad=HPADS_Core::get($entry['creative_id']??0,'creative');if(!$ad||!HPADS_Ad_Trash::available($ad)||!empty($ad['data']['archived']))continue;$item=$entry['snapshot']??null;
            if($item&&(int)($item['placement_id']??0)!==(int)$ad['id'])return HPADS_Core::error('Approved snapshot does not match its ad.');
            [$type,$owner]=HPADS_Workflow::owner_ref($ad);if($type==='advertiser'&&!HPADS_Ad_Slots::location_allowed($owner,$l['id'])||$type==='company'&&(int)$owner!==(int)$l['parent_id'])continue;
            if($item&&(($item['owner_type']??$type)!==$type||(int)($item['owner_id']??$owner)!==(int)$owner))continue;
            $approved=HPADS_Approvals::approved_version($ad,(int)$l['id']);
            if(!$approved&&empty($ad['data']['workflow'])&&HPADS_Workflow::approved($ad,(int)$l['id']))$approved=$ad;
            $newer=$approved&&(int)($approved['data']['content_revision']??0)>(int)($item['placement_revision']??0);
            if($approved&&(!$item||($apply_approved_revisions&&$newer&&empty($entry['pending_id'])&&($approved['data']['orientation']??'')===($item['orientation']??'')))){
                $item=self::snapshot($approved,$p);if(is_wp_error($item))return $item;
                $entries[$index]['snapshot']=$item;
                $entries[$index]['inactive']=empty($approved['data']['active']);
            }
            if($item&&empty($entries[$index]['inactive']))$items[]=$item;
        }if(count($items)>HPADS_Playlist_Limits::cap($p))return HPADS_Core::error('Playlist exceeds its active capacity.');
        if(class_exists('HPADS_Community_Sections')){
            $items=HPADS_Community_Sections::merge($p,$items);
            if(is_wp_error($items))return $items;
        }
        $source_ids=HPADS_Playlist_Limits::sources($p['id'],$l['id'],$p['data']['sources']??[]);
        if(is_wp_error($source_ids))return $source_ids;
        foreach($source_ids as $source_id){
            $source=HPADS_Core::get($source_id,'playlist');$source_version=(int)($source['data']['published_version']??0);
            $source_manifest=$source_version?HPADS_Core::version($source_version):null;
            if(!$source_manifest||(int)($source_manifest['playlist_id']??0)!==$source_id||(int)($source_manifest['location_id']??0)!==(int)$l['id'])return HPADS_Core::error('An included playlist has no valid published version. Publish it again, then update this playlist.');
            foreach($source_manifest['items']??[] as $included){
                $included_ad=HPADS_Core::get((int)($included['placement_id']??0),'creative');
                if (!empty($included_ad['data']['archived'])) { continue; }
                $included['source_playlist_id']=$source_id;$included['source_version_id']=$source_version;$included['source_playlist_title']=$source['title'];
                $items[]=$included;
                if(count($items)>HPADS_Playlist_Limits::TOTAL)return HPADS_Core::error('Included playlists exceed the 100-placement maximum. Remove a source playlist or reduce its contents.');
            }
        }
        if(count($items)>HPADS_Playlist_Limits::cap($p))return HPADS_Core::error('The included playlists exceed this playlist’s active placement limit. Raise the limit or remove a source playlist.');
        $manifest=['schema'=>1,'playlist_id'=>(int)$id,'location_id'=>(int)$l['id'],'purpose'=>$p['data']['purpose'],'published_at'=>gmdate('c'),'timezone'=>'UTC','site_timezone'=>wp_timezone_string(),'items'=>$items];
        $wpdb->query('START TRANSACTION');if(!$wpdb->insert(HPADS_Core::table(true),['playlist_id'=>$id,'manifest'=>wp_json_encode($manifest),'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>get_current_user_id()])){$wpdb->query('ROLLBACK');return HPADS_Core::error('Could not publish playlist.',503);}
        $version=(int)$wpdb->insert_id;$d=$p['data'];$d['published_version']=$version;$d['managed_editor']=1;if($apply_approved_revisions)$d['items']=$entries;$saved=HPADS_Core::put('playlist',$p['title'],$p['parent_id'],$d,$id,$p['revision']);if(is_wp_error($saved)){$wpdb->query('ROLLBACK');return $saved;}$wpdb->query('COMMIT');$writing=HPADS_Native_Editor::$writing;HPADS_Native_Editor::$writing=true;try{HPADS_Storage::mark_published($id);}finally{HPADS_Native_Editor::$writing=$writing;}return $version;
    });}
    static function activate_pending($adid){
        if(self::$activating)return;self::$activating=true;$actor=get_current_user_id();
        try{foreach(HPADS_Core::entity_ids('playlist') as $id){$p=HPADS_Core::get($id,'playlist');if(!self::applies($p))continue;foreach(self::entries($p) as $index=>$entry){if((int)($entry['pending_id']??0)!==(int)$adid)continue;wp_set_current_user((int)$entry['pending_by']);$p=HPADS_Core::get($id,'playlist');$ad=HPADS_Core::get($adid,'creative');if(!$ad||!HPADS_Approvals::approved_version($ad,(int)$p['parent_id'],(int)$entry['pending_revision']))continue;self::update($p,['operation'=>'choose','reservation'=>$index+1,'token'=>$p['revision'],'ad'=>$adid,'revision'=>$entry['pending_revision'],'record_revision'=>$ad['revision']]);}}
        }finally{wp_set_current_user($actor);self::$activating=false;}
    }
    static function ajax(){
        check_ajax_referer('hwads_slot_editor','nonce');$in=wp_unslash($_POST);$in['orientation']=HPADS_Menu_Manager::orientation($in['orientation']??'');$p=HPADS_Core::get(absint($in['playlist']??0),'playlist');
        if(!self::applies($p)||!HPADS_Core::can($p))wp_send_json_error(['message'=>'Playlist unavailable.'],403);
        $op=$in['operation']??'load';if($op==='load'&&!HPADS_View_As::state()){foreach(self::entries($p) as $entry)if(!empty($entry['pending_id']))self::activate_pending((int)$entry['pending_id']);$p=HPADS_Core::get($p['id'],'playlist');}if($op==='choices')$result=self::can_manage($p)?self::choices($p,$in['orientation']):HPADS_Core::error('Management access required.',403);else{$result=$op==='load'?true:self::update($p,$in);if(!is_wp_error($result))$result=self::payload(HPADS_Core::get($p['id'],'playlist'));}
        if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],$result->get_error_data()['status']??400);wp_send_json_success($result);
    }
}
