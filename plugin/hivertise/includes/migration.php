<?php
if (!defined('ABSPATH')) { exit; }
/** Portable, create-only content bundles. No device credentials, users or publications. */
final class HPADS_Migration {
    const KINDS=['company','advertiser','location','playlist','creative'];
    const FIELDS='video_play_percent branding_attachment_id_mode startup_branding_attachment_id_mode startup_branding_attachment_id branding_attachment_id active address allow_house approval_required attachment_id caption category active_limit custom_type description duration email end height house_playlist house_rotation items landing_layout_custom landing_text landing_website_url landing_page_scope link_url location_id locations media_alt orientation overlays owner_id owner_type placement_type playback_mix primary_playlist public_description purpose qr_enabled qr_layout record_type rotation_id show_ad_on_page show_page_title show_logo_on_page show_public_address source_template_id start target_mode template_location template_scope template_venue thumbnail_time transition_in transition_out venues width workflow approved_placements photo_ids image_sizing photo_mode';
    const REFS=['location_id'=>'location','template_location'=>'location','template_venue'=>'company','rotation_id'=>'playlist','source_template_id'=>'creative','primary_playlist'=>'playlist','house_playlist'=>'playlist','playlist_id'=>'playlist','fallback_id'=>'playlist','creative_id'=>'creative'];
    static function allowed() { return HPADS_Workflow::global_admin() && !HPADS_View_As::state(); }
    static function init() {
        add_action('admin_menu',function(){if(self::allowed())add_submenu_page('hpads-dashboard','Import / Export','Import / Export','hpads_access','hwads-migration',[__CLASS__,'page']);},30);
        add_action('admin_post_hwads_export',[__CLASS__,'download']);
        add_action('admin_post_hwads_export_preview',[__CLASS__,'export_preview']);
        add_action('admin_post_hwads_import',[__CLASS__,'handle']);
    }
    static function clean($data) { return array_intersect_key($data,array_flip(explode(' ',self::FIELDS))); }
    static function media_ids($data) {
        $ids=[];foreach($data as $key=>$value){if($key==='photo_ids'){if(!is_array($value)||array_filter($value,static function($id){return !is_int($id)||$id<=0;}))throw new RuntimeException('Invalid album relationship.');$ids=array_merge($ids,$value);}elseif(in_array($key,['attachment_id','branding_attachment_id','startup_branding_attachment_id'],true)){if(!is_int($value) || $value<0)throw new RuntimeException('Invalid media relationship.');if($value)$ids[]=$value;}elseif(is_array($value)){$ids=array_merge($ids,self::media_ids($value));}}return array_values(array_unique($ids));
    }
    static function content_media($data) {
        $found=[];
        foreach($data as $value){
            if(is_array($value)){foreach(self::content_media($value) as $id=>$urls)$found[$id]=array_merge($found[$id] ?? [],$urls);}
            elseif(is_string($value) && preg_match_all('~https?://[^\s\x22\x27<>\[\]]+~',$value,$matches)){
                foreach($matches[0] as $url){$url=html_entity_decode($url,ENT_QUOTES);$id=attachment_url_to_postid($url);if(!$id)$id=attachment_url_to_postid(preg_replace('/-[0-9]+x[0-9]+(?=\.[a-z]+$)/i','',$url));if($id)$found[$id][]=$url;}
            }
        }
        return $found;
    }
    static function records() {
        $records=[];foreach(self::KINDS as $kind)foreach(HPADS_Core::all($kind) as $r){$meta=[];foreach(['_et_pb_use_builder','_et_pb_page_layout','_et_pb_side_nav','_hwads_divi_starter'] as $key)$meta[$key]=HPADS_Divi::stored_meta(HPADS_Storage::post_id($r['id']),$key);$records[]=['id'=>(int)$r['id'],'kind'=>$kind,'title'=>$r['title'],'parent_id'=>(int)$r['parent_id'],'data'=>self::clean($r['data']),'divi'=>$meta];}return $records;
    }
    static function export_plan($roots=null) {
        $records=self::records();if($roots===null)return ['records'=>$records,'roots'=>array_column($records,'id'),'contexts'=>[]];return HPADS_Migration_Selection::plan($records,$roots);
    }
    static function bundle($roots=null) {
        $plan=self::export_plan($roots);$records=$plan['records'];$media=[];
        foreach($records as $r){$d=$r['data'];$content_media=self::content_media($d);
            foreach(array_unique(array_merge(self::media_ids($d),array_keys($content_media))) as $aid){if(!isset($media[$aid])){$file=get_attached_file($aid);if(!$file||!is_readable($file))throw new RuntimeException('A media file is missing; export stopped.');$raw=file_get_contents($file);$media[$aid]=['name'=>basename($file),'url'=>wp_get_attachment_url($aid),'sha256'=>hash('sha256',$raw),'bytes'=>base64_encode($raw),'aliases'=>[]];}$media[$aid]['aliases']=array_values(array_unique(array_merge($media[$aid]['aliases'],$content_media[$aid]??[])));}
        }
        return ['schema'=>1,'origin'=>home_url('/'),'records'=>$records,'media'=>$media,'selection'=>['roots'=>$plan['roots'],'contexts'=>$plan['contexts']]];
    }
    static function validate($b) {
        if (!is_array($b) || ($b['schema'] ?? null)!==1 || !is_string($b['origin'] ?? null) || !is_array($b['records'] ?? null) || count($b['records'])>2000 || !is_array($b['media'] ?? null)) { throw new RuntimeException('Invalid bundle schema or record limit (2000).'); }
        $by=[];foreach ($b['records'] as $r) {
            if (!is_array($r) || !is_int($r['id'] ?? null) || $r['id']<1 || isset($by[$r['id']]) || !in_array($r['kind'] ?? '',self::KINDS,true) || !is_int($r['parent_id'] ?? null) || !is_string($r['title'] ?? null) || !$r['title'] || strlen($r['title'])>200 || !is_array($r['data'] ?? null)) { throw new RuntimeException('Invalid or duplicate record.'); }
            $by[$r['id']]=$r;
        }
        $ref=function($id,$kind)use($by){if (!is_int($id) || $id<0 || ($id && (!isset($by[$id]) || $by[$id]['kind']!==$kind)))throw new RuntimeException('Missing or invalid '.$kind.' relationship.');};
        foreach ($by as $r) {
            $parent=['location'=>'company','playlist'=>'location','creative'=>'advertiser'][$r['kind']] ?? null;
            if ($parent) { $ref($r['parent_id'],$parent);if ($r['kind']!=='creative' && !$r['parent_id'])throw new RuntimeException('Parent required.'); }elseif($r['parent_id'])throw new RuntimeException('Unexpected parent.');
            self::walk(self::clean($r['data']),$ref);
            foreach(array_unique(array_merge(self::media_ids(self::clean($r['data'])),array_keys(self::content_media(self::clean($r['data']))))) as $aid) { if (!isset($b['media'][$aid]))throw new RuntimeException('Missing media.'); }
            if ($r['kind']==='creative' && !in_array($r['data']['record_type'] ?? '',['template','placement'],true))throw new RuntimeException('Unsupported legacy creative: migrate it to a template or placement first.');
        }
        if(isset($b['selection'])){if(!is_array($b['selection'])||!is_array($b['selection']['roots']??null)||!is_array($b['selection']['contexts']??null))throw new RuntimeException('Invalid selection metadata.');foreach(array_merge($b['selection']['roots'],$b['selection']['contexts']) as $id)if(!is_int($id)||!isset($by[$id]))throw new RuntimeException('Invalid selected record.');}
        foreach ($b['media'] as $aid=>$m) {
            if (!ctype_digit((string)$aid) || !is_array($m) || !is_string($m['name'] ?? null) || !is_string($m['url'] ?? null) || !is_string($m['bytes'] ?? null) || !is_string($m['sha256'] ?? null))throw new RuntimeException('Invalid media entry.');
            if(!is_array($m['aliases'] ?? []) || count($m['aliases'] ?? [])>100)throw new RuntimeException('Invalid media aliases.');foreach($m['aliases'] ?? [] as $alias){if(!is_string($alias))throw new RuntimeException('Invalid media alias.');}
            $raw=base64_decode($m['bytes'],true);if ($raw===false || strlen($raw)>wp_max_upload_size() || !hash_equals(hash('sha256',$raw),$m['sha256']))throw new RuntimeException('Media checksum or size failed.');
            $ext=strtolower(pathinfo($m['name'],PATHINFO_EXTENSION));if (!in_array($ext,['jpg','jpeg','png','webp','mp4','webm'],true))throw new RuntimeException('Unsupported media type.');
        }
        return $b;
    }
    static function walk($d,$ref) {
        foreach ($d as $key=>$v) {
            if (isset(self::REFS[$key])) { $ref($v,self::REFS[$key]); }
            elseif ($key==='owner_id') { $ref($v,($d['owner_type'] ?? '')==='company'?'company':'advertiser'); }
            elseif (in_array($key,['locations','approved_placements','venues'],true)) { if(!is_array($v))throw new RuntimeException('Invalid relationship list.');foreach($v as $id)$ref($id,$key==='venues'?'company':'location'); }
            elseif (is_array($v)) { self::walk($v,$ref); }
        }
    }
    static function remap($d,$map,$assets,$urls) {
        $out=[];foreach (self::clean($d) as $key=>$v) { $out[$key]=self::value($key,$v,$map,$assets,$urls); }return $out;
    }
    static function value($key,$v,$map,$assets,$urls) {
        if ($key==='photo_ids')return array_values(array_filter(array_map(static function($id)use($assets){return $assets[$id]??0;},$v)));
        if (in_array($key,['attachment_id','branding_attachment_id','startup_branding_attachment_id'],true))return $v?($assets[$v] ?? 0):0;
        if (isset(self::REFS[$key]) || $key==='owner_id')return $v?($map[$v] ?? 0):0;
        if (in_array($key,['locations','approved_placements','venues'],true))return array_map(function($id)use($map){return $map[$id];},$v);
        if (is_array($v)) { $out=[];foreach($v as $k=>$x)$out[$k]=self::value($k,$x,$map,$assets,$urls);return $out; }
        if (is_string($v)) {
            $v=strtr($v,$urls);
            return preg_replace_callback('/(\[(?:hwads|hive)_(?:playlist|placement)\b[^\]]*\bid\s*=\s*[\x22\x27]?)([0-9]+)/',function($m)use($map){return $m[1].($map[(int)$m[2]] ?? $m[2]);},$v);
        }
        return $v;
    }
    static function import($b,$mode='skip',$reuse=[],$expected=[],$expected_actions='') {
        if (!self::allowed() || !HPADS_Storage::active())throw new RuntimeException('Global administrator and native storage required.');
        $b=self::validate($b);$reuse=HPADS_Migration_Selection::destinations($b,$reuse);foreach(HPADS_Migration_Selection::destination_revisions($b,$reuse) as $source=>$revision){if(isset($expected[$source]) && (int)$expected[$source]!==$revision)throw new RuntimeException('A destination changed. Preview the import again.');}if(!in_array($mode,['skip','duplicate'],true))throw new RuntimeException('Invalid import mode.');
        if($expected_actions!==''&&!hash_equals($expected_actions,self::action_fingerprint($b,$mode,$reuse)))throw new RuntimeException('A previous import or destination changed. Review the import again.');
        if (!add_option('hwads_import_lock',time(),'','no'))throw new RuntimeException('An import is already running.');
        $created=[];$assets=[];$media_created=[];$map=[];$urls=[];$prior=get_option('hwads_import_map',[]);$origin=self::import_profile($b,$reuse);
        try {
            foreach($b['records'] as $r) {
                if(isset($reuse[$r['id']])){$map[$r['id']]=$reuse[$r['id']];continue;}
                $old=$prior[$origin][$r['id']] ?? 0;$existing=$old?HPADS_Core::get($old,$r['kind']):null;
                if($mode==='skip' && $existing) { $map[$r['id']]=$old;continue; }
                $id=HPADS_Core::put($r['kind'],sanitize_text_field($r['title']),0,[]);if(is_wp_error($id))throw new RuntimeException($id->get_error_message());$map[$r['id']]=$id;$created[]=$id;
            }
            require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
            $new_records=array_values(array_filter($b['records'],function($r)use($map,$created){return in_array($map[$r['id']],$created,true);}));$needed=self::needed_media($new_records,$b['media']);
            foreach(array_keys($needed) as $aid) {
                $m=$b['media'][$aid];$temp=wp_tempnam($m['name']);if(!$temp || file_put_contents($temp,base64_decode($m['bytes'],true))===false)throw new RuntimeException('Cannot stage media.');
                $file=['name'=>sanitize_file_name($m['name']),'tmp_name'=>$temp];$new=media_handle_sideload($file,0);@unlink($temp);if(is_wp_error($new))throw new RuntimeException($new->get_error_message());$assets[$aid]=$new;$media_created[]=$new;$urls[$m['url']]=wp_get_attachment_url($new);foreach($m['aliases'] ?? [] as $alias)$urls[$alias]=wp_get_attachment_url($new);
            }
            foreach($b['records'] as $r) {
                $id=$map[$r['id']];if(!in_array($id,$created,true))continue;
                $d=self::remap($r['data'],$map,$assets,$urls);
                if($r['kind']==='creative') { $d['template_user']=get_current_user_id();$d['state']='draft';$d['content_revision']=1;$d['reviews']=[];$d['manager_review']=[];$d['approved_locations']=[];$d['submission_revision']=0; }
                $old=HPADS_Core::get($id);$saved=HPADS_Core::put($r['kind'],sanitize_text_field($r['title']),$r['parent_id']?$map[$r['parent_id']]:0,$d,$id,$old['revision']);if(is_wp_error($saved))throw new RuntimeException($saved->get_error_message());
                foreach (['_et_pb_use_builder','_et_pb_page_layout','_et_pb_side_nav','_hwads_divi_starter'] as $key) { $v=$r['divi'][$key] ?? '';if(is_scalar($v))update_post_meta(HPADS_Storage::post_id($id),$key,sanitize_text_field((string)$v)); }
            }
            if($reuse){foreach($created as $created_id){$entry=HPADS_Core::get($created_id);if($entry['kind']!=='creative'||($entry['data']['record_type']??'')!=='placement')continue;$rotation=HPADS_Core::get($entry['data']['rotation_id']??0,'playlist');[$type,$owner]=HPADS_Workflow::owner_ref($entry);if(!$rotation)throw new RuntimeException('Imported placement has no destination playlist.');$venue=HPADS_Core::company($rotation);if($type==='company' && $owner!==$venue)throw new RuntimeException('Placement owner must match its destination venue.');if($type==='advertiser'){$advertiser=HPADS_Core::get($owner,'advertiser');if(!in_array($venue,HPADS_Core::ids($advertiser['data']['venues']??[]),true))throw new RuntimeException('The selected advertiser is not connected to the destination venue.');}}}
            $prior[$origin]=array_replace($prior[$origin]??[],$map);update_option('hwads_import_map',$prior,false);
            return ['created'=>count($created),'reused'=>count($reuse),'skipped'=>count($map)-count($created)-count($reuse),'media'=>count($media_created)];
        } catch(Throwable $e) {
            foreach(array_reverse($created) as $id)wp_delete_post(HPADS_Storage::post_id($id),true);
            foreach($media_created as $aid)wp_delete_attachment($aid,true);
            throw $e;
        } finally { delete_option('hwads_import_lock'); }
    }
    static function types() {return ['all'=>'All content','company'=>'Venues','location'=>'Locations','advertiser'=>'Advertisers','playlist'=>'Playlists','template'=>'Ad templates','placement'=>'Placements'];}
    static function kind_label($r) {return self::types()[($r['kind']==='creative'?($r['data']['record_type']??'placement'):$r['kind'])]??$r['kind'];}
    static function matches_type($r,$type){return $type==='all'||($r['kind']==='creative'?($r['data']['record_type']??'placement'):$r['kind'])===$type;}
    static function fingerprint($plan){return hash('sha256',wp_json_encode($plan['records']));}
    static function export_preview() {
        if(!self::allowed())wp_die('Access denied.','HIVE',['response'=>403]);check_admin_referer('hwads_export');
        try{$type=sanitize_key($_POST['export_type']??'');if(!isset(self::types()[$type]))throw new RuntimeException('Choose an export type.');$roots=$type==='all'?null:HPADS_Core::ids($_POST['export_ids']??[]);if($roots!==null){$by=[];foreach(self::records() as $r)$by[$r['id']]=$r;foreach($roots as $id)if(!isset($by[$id])||!self::matches_type($by[$id],$type))throw new RuntimeException('Choose records of the selected export type.');}$plan=self::export_plan($roots);if(count($plan['records'])>2000)throw new RuntimeException('Selection exceeds 2000 records.');set_transient('hwads_export_preview_'.get_current_user_id(),['roots'=>$roots,'plan'=>$plan,'fingerprint'=>self::fingerprint($plan),'token'=>wp_generate_uuid4()],600);wp_safe_redirect(admin_url('admin.php?page=hwads-migration'));exit;}catch(Throwable $e){wp_die(esc_html($e->getMessage()),'Export',['back_link'=>true]);}
    }
    static function download() {
        if(!self::allowed())wp_die('Access denied.','HIVE',['response'=>403]);check_admin_referer('hwads_export');
        try{$preview=get_transient('hwads_export_preview_'.get_current_user_id());if(!$preview||!hash_equals($preview['token'],(string)($_POST['preview_token']??'')))throw new RuntimeException('Preview expired. Preview the export again.');$plan=self::export_plan($preview['roots']);if(!hash_equals($preview['fingerprint'],self::fingerprint($plan)))throw new RuntimeException('Selected content changed. Preview the export again.');$bundle=self::bundle($preview['roots']);self::validate($bundle);$json=wp_json_encode($bundle,JSON_UNESCAPED_SLASHES);if(strlen($json)>64*1024*1024)throw new RuntimeException('Bundle exceeds 64 MB.');nocache_headers();header('Content-Type: application/json');header('Content-Disposition: attachment; filename="hwads-content.json"');echo $json;}catch(Throwable $e){wp_die(esc_html($e->getMessage()),'Export',['back_link'=>true]);}exit;
    }
    static function handle() {
        if(!self::allowed())wp_die('Access denied.','HIVE',['response'=>403]);check_admin_referer('hwads_import');
        try{$key='hwads_import_preview_'.get_current_user_id();
            if(!empty($_POST['commit'])||!empty($_POST['review_selection'])){
                $preview=get_transient($key);if(!$preview||!hash_equals($preview['token'],(string)($_POST['preview_token']??'')))throw new RuntimeException('Preview expired. Upload again.');
                if(!empty($_POST['commit'])){if(($preview['stage']??'')!=='review')throw new RuntimeException('Review the selected import first.');$b=HPADS_Migration_Selection::subset($preview['bundle'],$preview['selected']);$result=self::import($b,$preview['mode'],$preview['reuse'],$preview['expected'],$preview['action_fingerprint']);delete_transient($key);set_transient('hwads_import_result_'.get_current_user_id(),$result,600);}
                else{$ids=!empty($_POST['import_all'])?array_column($preview['bundle']['records'],'id'):HPADS_Core::ids($_POST['import_ids']??[]);$b=self::validate(HPADS_Migration_Selection::subset($preview['bundle'],$ids));$reuse=HPADS_Migration_Selection::destinations($b,(array)($_POST['reuse']??[]));$preview['selected']=$ids;$preview['reuse']=$reuse;$preview['expected']=HPADS_Migration_Selection::destination_revisions($b,$reuse);$preview['stage']='review';$preview['mode']=($_POST['mode']??'')==='duplicate'?'duplicate':'skip';$preview['action_fingerprint']=self::action_fingerprint($b,$preview['mode'],$reuse);$preview['token']=wp_generate_uuid4();set_transient($key,$preview,600);}
            }else{$f=$_FILES['bundle']??[];if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>min(wp_max_upload_size(),64*1024*1024))throw new RuntimeException('Upload failed or exceeds allowed size.');$b=self::validate(json_decode(file_get_contents($f['tmp_name']),true,64,JSON_THROW_ON_ERROR));set_transient($key,['bundle'=>$b,'mode'=>'skip','token'=>wp_generate_uuid4(),'stage'=>'choose'],600);}
            wp_safe_redirect(admin_url('admin.php?page=hwads-migration'));exit;
        }catch(Throwable $e){wp_die(esc_html($e->getMessage()),'Import / Export',['back_link'=>true]);}
    }
    static function choose_rows($records,$name,$selected=[]) {
        echo '<table class="widefat striped"><thead><tr><th>Select</th><th>Name</th><th>Type</th></tr></thead><tbody>';foreach($records as $r){echo '<tr><td><input aria-label="'.esc_attr('Select '.$r['title']).'" type="checkbox" name="'.esc_attr($name).'[]" value="'.(int)$r['id'].'" '.checked(in_array($r['id'],$selected,true),true,false).'></td><td>'.esc_html($r['title']).'</td><td>'.esc_html(self::kind_label($r)).'</td></tr>';}if(!$records)echo '<tr><td colspan="3">No matching records.</td></tr>';echo '</tbody></table>';
    }
    static function plan_rows($plan,$reuse=[],$mode='duplicate',$bundle=null) {
        $prior=$bundle?(get_option('hwads_import_map',[])[self::import_profile($bundle,$reuse)]??[]):[];
        echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Type</th><th>Included as</th><th>Import action</th></tr></thead><tbody>';
        foreach($plan['records'] as $r){$role=in_array($r['id'],$plan['roots'],true)?'Selected':(in_array($r['id'],$plan['contexts'],true)?'Required owner / location':'Related content');$action='New draft / record';if(isset($reuse[$r['id']])){$dest=HPADS_Core::get($reuse[$r['id']],$r['kind']);$action='Use existing: '.($dest['title']??'Unavailable');}elseif($mode==='skip' && !empty($prior[$r['id']]) && HPADS_Core::get($prior[$r['id']],$r['kind']))$action='Skip previously imported';echo '<tr><td>'.esc_html($r['title']).'</td><td>'.esc_html(self::kind_label($r)).'</td><td>'.esc_html($role).'</td><td>'.esc_html($bundle?$action:'—').'</td></tr>';}echo '</tbody></table>';
    }
    static function import_profile($bundle,$reuse){ksort($reuse,SORT_NUMERIC);return hash('sha256',$bundle['origin']).($reuse?':'.hash('sha256',wp_json_encode($reuse)):'');}
    static function action_fingerprint($bundle,$mode,$reuse){$prior=get_option('hwads_import_map',[])[self::import_profile($bundle,$reuse)]??[];$actions=[];foreach($bundle['records'] as $r){$id=$reuse[$r['id']]??($mode==='skip'?($prior[$r['id']]??0):0);$dest=$id?HPADS_Core::get($id,$r['kind']):null;$actions[$r['id']]=$dest?[$id,$dest['revision']]:[0,0];}return hash('sha256',wp_json_encode($actions));}
    static function needed_media($records,$media){$needed=[];foreach($records as $r)foreach(self::media_ids($r['data']) as $id)$needed[$id]=true;$strings=html_entity_decode(wp_json_encode(array_column($records,'data'),JSON_UNESCAPED_SLASHES),ENT_QUOTES);foreach($media as $id=>$m)foreach(array_merge([$m['url']],$m['aliases']??[]) as $url)if($url!==''&&strpos($strings,$url)!==false){$needed[$id]=true;break;}return $needed;}
    static function page() {
        if(!self::allowed())wp_die('Access denied.','HIVE',['response'=>403]);
        echo '<div class="wrap"><h1>Import / Export</h1><p>Choose individual records or a complete venue, location or playlist. Required owners, relationships and media are included automatically and shown before download. Imports create independent drafts without overwriting existing content.</p><p>Content only: no devices, credentials, users, sharing, approval history, analytics or published versions. Maximum 2000 records / 64 MB, subject to hosting upload limits.</p>';
        $result=get_transient('hwads_import_result_'.get_current_user_id());if($result)echo '<div class="notice notice-success"><p>Created '.(int)$result['created'].' records; reused '.(int)($result['reused']??0).' destinations; skipped '.(int)$result['skipped'].' prior imports; copied '.(int)$result['media'].' media files.</p></div>';
        $type=sanitize_key($_GET['export_type']??'all');if(!isset(self::types()[$type]))$type='all';
        echo '<h2>Export</h2><form method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="hwads-migration">';HPADS_Admin::select('Export type','export_type',self::types(),$type);submit_button('Show records','secondary');echo '</form><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hwads_export_preview"><input type="hidden" name="export_type" value="'.esc_attr($type).'">';wp_nonce_field('hwads_export');if($type!=='all')self::choose_rows(array_values(array_filter(self::records(),function($r)use($type){return self::matches_type($r,$type);})), 'export_ids');submit_button($type==='all'?'Preview all content':'Preview selected export','secondary');echo '</form>';
        $export=get_transient('hwads_export_preview_'.get_current_user_id());if($export){echo '<h3>Export preview</h3><p>'.count($export['plan']['records']).' records, including required related records.</p>';self::plan_rows($export['plan']);echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hwads_export"><input type="hidden" name="preview_token" value="'.esc_attr($export['token']).'">';wp_nonce_field('hwads_export');submit_button('Download reviewed export');echo '</form>';}
        echo '<hr><h2>Import</h2><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hwads_import">';wp_nonce_field('hwads_import');echo '<p><input aria-label="Content bundle" required type="file" name="bundle" accept="application/json,.json"></p>';submit_button('Upload bundle for selection','secondary');echo '</form>';
        $preview=get_transient('hwads_import_preview_'.get_current_user_id());if($preview){
            echo '<h3>Choose what to import</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hwads_import"><input type="hidden" name="review_selection" value="1"><input type="hidden" name="preview_token" value="'.esc_attr($preview['token']).'">';wp_nonce_field('hwads_import');$defaults=$preview['selected']??$preview['bundle']['selection']['roots']??array_column($preview['bundle']['records'],'id');echo '<p><label><input type="checkbox" name="import_all" value="1"> Import everything in this file</label></p>';self::choose_rows($preview['bundle']['records'],'import_ids',$defaults);
            echo '<h3>Existing destinations (optional)</h3><p>Leave a destination as Create new to import an independent copy. Reusing a venue, location or advertiser keeps its current settings unchanged. Selecting an existing location also uses its venue automatically.</p>';foreach($preview['bundle']['records'] as $r){if(!in_array($r['kind'],['company','location','advertiser'],true))continue;$choices=[0=>'Create new'];foreach(HPADS_Core::all($r['kind']) as $dest)if(HPADS_Core::can($dest,true)){$label=$dest['title'];if($r['kind']==='location'){$parent=HPADS_Core::get($dest['parent_id'],'company');$label=($parent['title']??'Venue').' → '.$label;}$choices[$dest['id']]=$label;}HPADS_Admin::select($r['title'].' — '.self::kind_label($r),'reuse['.$r['id'].']',$choices,$preview['reuse'][$r['id']]??0);}
            HPADS_Admin::select('Previously imported records','mode',['skip'=>'Skip previous imports to the same destination','duplicate'=>'Create another independent copy'],$preview['mode']);submit_button('Review selected import','secondary');echo '</form>';
            if(($preview['stage']??'')==='review'){$b=HPADS_Migration_Selection::subset($preview['bundle'],$preview['selected']);$plan=['records'=>$b['records'],'roots'=>$b['selection']['roots'],'contexts'=>$b['selection']['contexts']];echo '<h3>Final import preview</h3><p>Review the records and destinations below. Existing destination settings and published playback remain unchanged.</p>';self::plan_rows($plan,$preview['reuse'],$preview['mode'],$b);echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="hwads_import"><input type="hidden" name="commit" value="1"><input type="hidden" name="preview_token" value="'.esc_attr($preview['token']).'">';wp_nonce_field('hwads_import');submit_button('Import reviewed selection');echo '</form>';}
        }
        echo '</div>';
    }
}
require_once __DIR__.'/migration-selection.php';
