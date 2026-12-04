<?php
if (!defined('ABSPATH')) { exit; }

final class HPADS_Community_Sections {
    const TYPE='hpads_comm_flyer';
    const MENU='hive-community';
    const META='_hive_community_flyer';
    const SECTIONS='_hive_community_sections';
    const MAX_IMAGE=4194304;

    static function init() {
        add_action('init',function () { register_post_type(self::TYPE,['public'=>false,'show_ui'=>false]); });
        add_action('template_redirect',[self::class,'front'],0);
        add_action('admin_menu',[self::class,'menu'],33);
        add_action('admin_post_hive_community_manage',[self::class,'manage_post']);
    }

    static function playlist($id) {
        $p=HPADS_Core::get($id,'playlist');
        return $p && HPADS_Playlist_Limits::category($p)==='community' &&
            (!HPADS_Storage::active() || get_post_status(HPADS_Storage::post_id($id))!=='trash') ? $p : null;
    }

    static function manage($p) {
        return $p && !HPADS_View_As::state() && HPADS_Core::can($p,true);
    }

    static function playlists() {
        return array_filter(HPADS_Core::all('playlist'),fn($p)=>self::manage(self::playlist($p['id'])));
    }

    static function sections($playlist) {
        $sections=get_post_meta(HPADS_Storage::post_id($playlist),self::SECTIONS,true);
        return is_array($sections)?$sections:[];
    }

    static function assigned($playlist,$user) {
        if (!$user || HPADS_View_As::state()) { return []; }
        return array_filter(self::sections($playlist),fn($s)=>in_array((int)$user,$s['users'],true));
    }

    static function manager_url($playlist=0,$args=[]) {
        return HIVE_URLs::query($args+['page'=>self::MENU,'playlist'=>(int)$playlist],admin_url('admin.php'));
    }

    static function submission_url($playlist,$args=[]) {
        return HIVE_URLs::query($args+['hive_community'=>(int)$playlist],home_url('/'));
    }

    static function menu() {
        if (self::playlists()) {
            // Keep the editor route available to row actions and playlist edit screens,
            // but do not create a second, separate Community playlist destination.
            add_submenu_page(null,'Community sections','Community sections','hpads_access',self::MENU,[self::class,'page']);
        }
    }

    static function records($playlist,$author=0) {
        $args=['post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>(int)$playlist,'posts_per_page'=>-1,'orderby'=>'ID','order'=>'DESC'];
        if ($author) { $args['author']=$author; }
        return get_posts($args);
    }

    static function info($id,$playlist=0) {
        $post=get_post($id);
        if (!$post || $post->post_type!==self::TYPE || $post->post_status!=='private' ||
            ($playlist && (int)$post->post_parent!==(int)$playlist)) { return []; }
        $data=get_post_meta($id,self::META,true);
        return is_array($data)?$data+['id'=>(int)$post->ID,'playlist'=>(int)$post->post_parent,
            'author'=>(int)$post->post_author,'title'=>$post->post_title]:[];
    }

    static function state($item) {
        $status=$item['status']??'pending';
        if ($status==='approved' && self::stamp($item['end'])<=time()) { return 'Expired'; }
        return ['approved'=>'Approved','pending'=>'Pending review','changes'=>'Changes requested','removed'=>'Removed'][$status]??'Pending review';
    }

    static function image_key($id) { return 'hive_community_image_'.(int)$id; }

    static function stamp($date) { return (int)strtotime($date.':00Z'); }

    /** Check peak overlapping intervals with an exclusive end. */
    static function within($rows,$limit) {
        $changes=[];
        foreach ($rows as $item) {
            $start=self::stamp($item['start']);$end=self::stamp($item['end']);
            if ($end<=time()) { continue; }
            $changes[$start]=($changes[$start]??0)+1;
            $changes[$end]=($changes[$end]??0)-1;
        }
        ksort($changes,SORT_NUMERIC);
        $count=0;
        foreach ($changes as $change) { $count+=$change;if ($count>$limit) { return false; } }
        return true;
    }

    static function approved($playlist,$section='') {
        $approved=[];
        foreach (self::records($playlist) as $post) {
            $item=self::info($post->ID,$playlist);
            if (($item['status']??'')==='approved' && (!$section || $item['section']===$section) &&
                self::stamp($item['end'])>time()) { $approved[]=$item; }
        }
        return $approved;
    }

    static function merge($playlist,$items) {
        $sections=self::playlist($playlist['id'])?self::sections($playlist['id']):[];
        if (!$sections) { return $items; }
        $capacity=array_sum(array_column($sections,'capacity'));
        if (count($items)+$capacity>HPADS_Playlist_Limits::cap($playlist)) {
            return HPADS_Core::error('Community section limits plus regular playlist ads exceed playlist capacity.');
        }
        $ids=array_fill_keys(array_map('intval',array_column($items,'placement_id')),true);
        foreach (self::approved($playlist['id']) as $flyer) {
            $item=$flyer['item']??null;
            if (!$item || !isset($sections[$flyer['section']]) || isset($ids[(int)$item['placement_id']])) { continue; }
            $ad=HPADS_Core::get((int)$item['placement_id'],'creative');
            if (!$ad || !empty($ad['data']['archived']) || !HPADS_Ad_Trash::available($ad)) { continue; }
            $items[]=$item;$ids[(int)$item['placement_id']]=true;
        }
        if (count($items)>HPADS_Playlist_Limits::TOTAL) { return HPADS_Core::error('Too many upcoming Community flyers in one publication.'); }
        return $items;
    }

    static function section_form($playlist,$id,$section) {
        self::form($playlist,'section');
        echo '<input type="hidden" name="section" value="'.esc_attr($id).'">';
        if ($id) { echo '<input type="hidden" name="revision" value="'.esc_attr(self::revision($section)).'">'; }
        HPADS_Admin::field('Section name','name',$section['name']??'');
        HPADS_Admin::field('Concurrent spots','capacity',$section['capacity']??1,'number');
        $names=[];
        foreach ($section['users']??[] as $user) { $u=get_userdata($user);if ($u) { $names[]=$u->user_login; } }
        HPADS_Admin::field('Contributor usernames','users',implode(', ',$names),'text','Use existing WordPress usernames, separated by commas.');
        submit_button($id?'Save section':'Add section','secondary');echo '</form>';
    }

    static function form($playlist,$operation,$record=0) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="hpads-form">';
        wp_nonce_field('hive_community_manage_'.$playlist);
        if ($record) { echo '<input type="hidden" name="revision" value="'.esc_attr(self::revision(self::info($record,$playlist))).'">'; }
        echo '<input type="hidden" name="action" value="hive_community_manage"><input type="hidden" name="playlist" value="'.(int)$playlist.'"><input type="hidden" name="record" value="'.(int)$record.'"><input type="hidden" name="operation" value="'.esc_attr($operation).'">';
    }

    static function revision($record) { return hash('sha256',wp_json_encode($record)); }

    static function page() {
        $id=absint($_GET['playlist']??0);
        echo '<div class="wrap"><h1>Community sections</h1>';
        if (!$id) {
            wp_safe_redirect(admin_url('edit.php?post_type=hpads_playlist'));
            exit;
        }
        $p=self::playlist($id);
        if (!self::manage($p)) { wp_die('Community playlist unavailable.','',['response'=>403]); }
        echo '<p><a href="'.esc_url(get_edit_post_link(HPADS_Storage::post_id($id),'url') ?: admin_url('edit.php?post_type=hpads_playlist')).'">Back to playlists</a></p><h2>'.esc_html($p['title']).'</h2>';
        if (!empty($_GET['saved'])) { echo '<div class="notice notice-success"><p>Saved.</p></div>'; }
        $error=get_transient(self::review_notice($id));
        if ($error) {
            delete_transient(self::review_notice($id));
            echo '<div class="notice notice-error" role="alert"><p>'.esc_html($error).'</p></div>';
        }
        $sections=self::sections($id);
        echo '<p><label>Submission link<input class="large-text code" readonly value="'.esc_attr(self::submission_url($id)).'" onclick="this.select()"></label></p>';
        echo '<p>Share this link with assigned contributors. The playlist has '.(int)HPADS_Playlist_Limits::cap($p).' active spots.</p>';
        foreach ($sections as $sectionId=>$section) {
            $active=array_filter(self::approved($id,$sectionId),fn($item)=>self::stamp($item['start'])<=time());
            echo '<details><summary>'.esc_html($section['name']).' · '.count($active).' / '.(int)$section['capacity'].' active</summary>';
            if ($active) {
                echo '<p>'.esc_html('Next scheduled end: '.HPADS_Core::display_datetime(min(array_map(fn($item)=>self::stamp($item['end']),$active)))).'</p>';
            }
            self::section_form($id,$sectionId,$section);echo '</details>';
        }
        echo '<details><summary>Add a section</summary>';self::section_form($id,'',[]);echo '</details>';
        echo '<h2>Flyer review</h2>';
        if ($sections) { self::form($id,'publish');submit_button('Publish approved flyers');echo '</form>'; }
        echo '<p>Approving a flyer reserves its spot. Publish the playlist to make approved changes live.</p>';
        foreach (self::records($id) as $post) {
            $item=self::info($post->ID,$id);
            if (!$item) { continue; }
            $user=get_userdata($item['author']);
            echo '<details><summary>'.esc_html($item['title'].' · '.self::state($item).' · '.($sections[$item['section']]['name']??'Section')).'</summary>';
            echo '<p>'.esc_html(($user?$user->display_name:'Contributor').' · '.HPADS_Core::display_datetime(self::stamp($item['start'])).' to '.HPADS_Core::display_datetime(self::stamp($item['end']))).'</p>';
            echo '<img loading="lazy" style="display:block;max-width:min(100%,420px);height:auto" alt="'.esc_attr($item['title']).'" src="'.esc_url(HIVE_URLs::query('hive_flyer_image',$item['id'],home_url('/'))).'">';
            if (($item['status']??'')==='pending') {
                self::form($id,'review',$item['id']);
                echo '<p><label>Notes to contributor<br><textarea name="note" rows="2" maxlength="500" class="large-text"></textarea></label></p><p><button name="decision" value="approved" class="button button-primary">Approve flyer</button> <button name="decision" value="changes" class="button">Request changes</button></p></form>';
            } elseif (($item['status']??'')==='approved' && self::stamp($item['end'])>time()) {
                self::form($id,'review',$item['id']);echo '<p><button name="decision" value="removed" class="button">Remove from next publication</button></p></form>';
            }
            echo '</details>';
        }
        echo '</div>';
    }

    static function review_notice($id) { return 'hive_community_notice_'.get_current_user_id().'_'.(int)$id; }

    static function manage_post() {
        $id=absint($_POST['playlist']??0);
        check_admin_referer('hive_community_manage_'.$id);
        if (!self::manage(self::playlist($id))) { wp_die('Community playlist unavailable.','',['response'=>403]); }
        $input=wp_unslash($_POST);
        foreach (['operation','name','users','note','section','decision','revision'] as $field) {
            if (isset($input[$field]) && !is_string($input[$field])) { wp_die('Check the submitted fields.','',['response'=>400]); }
        }
        $result=HPADS_Playlist_Limits::locked($id,function () use ($id,$input) {
            $p=self::playlist($id);
            if (!self::manage($p)) { return HPADS_Core::error('Community playlist unavailable.',403); }
            switch ($input['operation']??'') {
                case 'section': return self::save_section($p,$input);
                case 'review': return self::review($p,$input);
                case 'publish': return HPADS_Core::publish($id);
                default: return HPADS_Core::error('Choose an available action.');
            }
        });
        if (is_wp_error($result)) {
            set_transient(self::review_notice($id),$result->get_error_message(),180);
            wp_safe_redirect(self::manager_url($id));
        } else {
            wp_safe_redirect(self::manager_url($id,['saved'=>1]));
        }
        exit;
    }

    static function save_section($p,$input) {
        $id=$p['id'];$sections=self::sections($id);
        $section=sanitize_key($input['section']??'');
        if ($section && (!isset($sections[$section]) || !hash_equals(self::revision($sections[$section]),$input['revision']??''))) {
            return HPADS_Core::error('The section changed. Reload before saving.',409);
        }
        if (!$section && count($sections)>=12) { return HPADS_Core::error('A Community playlist supports up to twelve sections.'); }
        $name=sanitize_text_field($input['name']??'');
        $capacity=absint($input['capacity']??0);
        if (!$name || strlen($name)>100 || !$capacity || $capacity>HPADS_Playlist_Limits::cap($p)) { return HPADS_Core::error('Enter a section name and a valid number of spots.'); }
        $users=[];
        foreach (preg_split('/[,\s]+/',trim($input['users']??''),-1,PREG_SPLIT_NO_EMPTY) as $login) {
            $user=get_user_by('login',$login);
            if (!$user) { return HPADS_Core::error('Unknown contributor username: '.$login); }
            $users[$user->ID]=(int)$user->ID;
        }
        if ($section && !self::within(self::approved($id,$section),$capacity)) { return HPADS_Core::error('Approved flyers already reserve more overlapping spots.'); }
        $sections[$section?:wp_generate_uuid4()]=['name'=>$name,'capacity'=>$capacity,'users'=>array_values($users)];
        $regular=count(array_filter(HPADS_Playlist_Manager::entries($p),fn($entry)=>!empty($entry['creative_id'])&&($entry['active']??true)));
        if (array_sum(array_column($sections,'capacity'))+$regular>HPADS_Playlist_Limits::cap($p)) {
            return HPADS_Core::error('Sections plus existing ads exceed the playlist’s active capacity.');
        }
        update_post_meta(HPADS_Storage::post_id($id),self::SECTIONS,$sections);
        return true;
    }

    static function review($p,$input) {
        $record=self::info(absint($input['record']??0),$p['id']);
        if (!$record) { return HPADS_Core::error('Flyer unavailable.',404); }
        if (!hash_equals(self::revision($record),$input['revision']??'')) {
            return HPADS_Core::error('The flyer changed. Refresh the review queue.',409);
        }
        $decision=$input['decision']??'';
        if ($decision==='removed' && $record['status']==='approved') {
            $record['status']='removed';
        } elseif ($record['status']!=='pending' || !in_array($decision,['changes','approved'],true)) {
            return HPADS_Core::error('The flyer has changed. Refresh the review queue.',409);
        } elseif ($decision==='changes') {
            $record['status']='changes';
            $record['note']=substr(sanitize_textarea_field($input['note']??''),0,500);
        } else {
            $section=self::sections($p['id'])[$record['section']]??null;
            if (!$section || self::stamp($record['end'])<=time() ||
                !self::within(array_merge(self::approved($p['id'],$record['section']),[$record]),$section['capacity'])) {
                return HPADS_Core::error('No spot is available for these dates. Request a schedule change.');
            }
            $item=self::snapshot($p,$record);
            if (is_wp_error($item)) { return $item; }
            $record['item']=$item;$record['status']='approved';
        }
        $record['reviewed_by']=get_current_user_id();$record['reviewed_at']=time();
        $id=$record['id'];unset($record['id'],$record['title'],$record['playlist'],$record['author']);
        if (!update_post_meta($id,self::META,wp_slash($record))) { return HPADS_Core::error('Could not save the review.'); }
        if ($decision==='approved') { delete_option(self::image_key($id)); }
        return true;
    }

    static function snapshot($p,$record) {
        $location=HPADS_Core::get($p['parent_id'],'location');
        $owner=(int)$location['parent_id'];
        $raw=base64_decode((string)get_option(self::image_key($record['id']),''),true);
        $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
        $ext=$types[$record['mime']]??'';
        if (!$raw || !$ext) { return HPADS_Core::error('The submitted flyer image is unavailable.'); }
        $upload=wp_upload_bits('community-flyer-'.$record['id'].'-'.wp_generate_password(10,false,false).'.'.$ext,null,$raw);
        if ($upload['error']) { return HPADS_Core::error('Could not publish the flyer image.'); }
        $attachment=wp_insert_attachment(['post_title'=>$record['title'],'post_mime_type'=>$record['mime'],
            'post_status'=>'inherit','guid'=>$upload['url']],$upload['file'],0,true);
        if (is_wp_error($attachment)) { wp_delete_file($upload['file']);return $attachment; }
        wp_update_attachment_metadata($attachment,['width'=>$record['width'],'height'=>$record['height'],'file'=>_wp_relative_upload_path($upload['file'])]);
        $ad=HPADS_Core::put('creative',$record['title'],0,[
            'record_type'=>'placement','placement_type'=>'event','owner_type'=>'company','owner_id'=>$owner,
            'locations'=>[(int)$location['id']],'location_id'=>(int)$location['id'],'rotation_id'=>(int)$p['id'],
            'workflow'=>2,'content_revision'=>1,'state'=>'draft','active'=>true,'qr_enabled'=>false,
            'start'=>$record['start'],'end'=>$record['end'],'attachment_id'=>$attachment,'community_submission'=>$record['id'],
            'orientation'=>$record['height']>$record['width']?'vertical':'horizontal',
        ]);
        if (is_wp_error($ad)) { wp_delete_attachment($attachment,true);return $ad; }
        $saved=HPADS_Core::get($ad,'creative');
        $item=HPADS_Playlist_Manager::snapshot($saved,$p);
        if (is_wp_error($item)) {
            wp_delete_post(HPADS_Storage::post_id($ad),true);
            wp_delete_attachment($attachment,true);
        }
        return $item;
    }

    static function image() {
        $id=absint($_GET['hive_flyer_image']??0);
        $item=self::info($id);
        if (!$item || !is_user_logged_in() || (get_current_user_id()!==$item['author'] && !self::manage(self::playlist($item['playlist'])))) {
            status_header(404);exit;
        }
        $mime=$item['mime']??'';
        if (!in_array($mime,['image/jpeg','image/png','image/webp'],true)) { status_header(404);exit; }
        $image=base64_decode((string)get_option(self::image_key($id),''),true);
        if (!$image && !empty($item['item']['attachment_id'])) {
            $file=get_attached_file($item['item']['attachment_id']);
            if ($file && is_readable($file) && filesize($file)<=self::MAX_IMAGE) { $image=file_get_contents($file); }
        }
        if (!$image) { status_header(404);exit; }
        nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Type: '.$mime);
        echo $image;exit;
    }

    static function submit($p,$user,$sections,$input) {
        $id=$p['id'];$existing=absint($input['record']??0);
        foreach (['title','start','end','section'] as $field) {
            if (isset($input[$field]) && !is_string($input[$field])) { return HPADS_Core::error('Check the flyer fields and try again.'); }
        }
        if ($existing) {
            $prior=self::info($existing,$id);
            if (!$prior || $prior['author']!==$user || ($prior['status']??'')!=='changes') {
                return HPADS_Core::error('Only a flyer returned to you for changes can be resubmitted.',403);
            }
        } else {
            $prior=[];
            $pending=0;
            foreach (self::records($id,$user) as $post) {
                if ((self::info($post->ID)['status']??'')==='pending') { $pending++; }
            }
            if ($pending>=12) { return HPADS_Core::error('Wait for your pending flyers to be reviewed before submitting more.'); }
        }
        $section=count($sections)===1?array_key_first($sections):sanitize_key($input['section']??'');
        $name=sanitize_text_field($input['title']??'');
        $start=HPADS_Core::local_date($input['start']??'');
        $end=HPADS_Core::local_date($input['end']??'');
        if (!isset($sections[$section]) || !$name || strlen($name)>200 || !$start || !$end || is_wp_error($start) || is_wp_error($end) ||
            $start>=$end || self::stamp($end)<=time()) { return HPADS_Core::error('Choose your section and enter a title and a valid start and end time.'); }
        $has_file=($_FILES['flyer']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
        if ($has_file) {
            $file=$_FILES['flyer']['tmp_name']??'';
            if (($_FILES['flyer']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_string($file) || !is_uploaded_file($file) ||
                filesize($file)>self::MAX_IMAGE) { return HPADS_Core::error('Choose a JPEG, PNG or WebP image up to 4 MB.'); }
            $geometry=@getimagesize($file);
            if (!$geometry || !in_array($geometry['mime'],['image/jpeg','image/png','image/webp'],true) ||
                max($geometry[0],$geometry[1])>8000) { return HPADS_Core::error('Choose a supported image under 8,000 pixels on each side.'); }
            $blob=base64_encode(file_get_contents($file));
            $image=['width'=>$geometry[0],'height'=>$geometry[1],'mime'=>$geometry['mime']];
        } elseif ($prior) {
            $image=array_intersect_key($prior,array_flip(['width','height','mime']));
            $blob=null;
        } else { return HPADS_Core::error('Choose a flyer to upload.'); }
        $data=$image+['section'=>$section,'status'=>'pending','start'=>$start,'end'=>$end];
        $post=['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$name,'post_author'=>$user,
            'post_parent'=>$id,'meta_input'=>[self::META=>$data]];
        if ($existing) { $post['ID']=$existing; }
        $saved=wp_insert_post(wp_slash($post),true);
        if (is_wp_error($saved) || $blob===null) { return $saved; }
        $key=self::image_key($saved);
        if (!update_option($key,$blob,false) && get_option($key)!==$blob) {
            if (!$existing) { wp_delete_post($saved,true); }
            else {
                wp_update_post(wp_slash(['ID'=>$existing,'post_title'=>$prior['title']]));
                unset($prior['id'],$prior['playlist'],$prior['title'],$prior['author']);
                update_post_meta($existing,self::META,wp_slash($prior));
            }
            return HPADS_Core::error('Could not save the flyer image. Try again.');
        }
        return $saved;
    }

    static function front() {
        if (isset($_GET['hive_flyer_image'])) { self::image(); }
        if (!isset($_GET['hive_community'])) { return; }
        $id=absint($_GET['hive_community']);
        $url=self::submission_url($id);$p=self::playlist($id);
        nocache_headers();header('X-Robots-Tag: noindex, nofollow');
        if (!is_user_logged_in()) { wp_safe_redirect(wp_login_url($url));exit; }
        $user=get_current_user_id();
        $sections=self::assigned($id,$user);
        if (!$p || !$sections) { wp_die('You are not assigned to a section of this Community playlist.','',['response'=>403]); }
        $notice='';
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'hive_community_'.$id)) {
                wp_die('Reload the page before submitting.','',['response'=>403]);
            }
            $input=wp_unslash($_POST);
            $result=HPADS_Playlist_Limits::locked($id,function () use ($p,$user,$input) {
                return self::submit($p,$user,self::assigned($p['id'],$user),$input);
            });
            if (is_wp_error($result)) { $notice=$result->get_error_message(); }
            else { wp_safe_redirect(self::submission_url($id,['sent'=>1]));exit; }
        }
        $preview=absint($_POST['record']??$_GET['edit']??0);
        $existing=$preview?self::info($preview,$id):[];
        if ($existing && ($existing['author']!==$user || $existing['status']!=='changes')) { $existing=[]; }
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Community flyers</title><style>body{margin:0;background:#f6f7f7;color:#1d2327;font:16px/1.5 system-ui}main{max-width:42rem;margin:auto;padding:1.5rem}label{display:block;margin:1rem 0}input:not([type=hidden]),select{display:block;box-sizing:border-box;width:100%;max-width:100%;min-height:42px;font:inherit}button{background:#2271b1;color:#fff;border:0;padding:.65rem 1rem;font:inherit;border-radius:4px}section,form{margin:1rem 0;background:#fff;padding:1.1rem;border:1px solid #c3c4c7}a{color:#135e96}</style></head><body><main>';
        echo '<h1>'.esc_html($p['title']).'</h1><h2>Submit a flyer</h2>';
        if ($notice) { echo '<p role="alert">'.esc_html($notice).'</p>'; }
        if (isset($_GET['sent'])) { echo '<p role="status">Flyer submitted for review.</p>'; }
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url($url).'">';
        wp_nonce_field('hive_community_'.$id);
        if ($existing) { echo '<input type="hidden" name="record" value="'.(int)$existing['id'].'">'; }
        if (count($sections)>1) {
            echo '<label>Section<select name="section" required><option value="">Choose a section</option>';
            foreach ($sections as $key=>$section) { echo '<option value="'.esc_attr($key).'" '.selected($_POST['section']??$existing['section']??'',$key,false).'>'.esc_html($section['name']).'</option>'; }
            echo '</select></label>';
        } else { echo '<p>Section <strong>'.esc_html(reset($sections)['name']).'</strong></p>'; }
        foreach (['title'=>['Flyer title','text'],'start'=>['Start','datetime-local'],'end'=>['End','datetime-local']] as $field=>[$label,$type]) {
            $value=$existing[$field]??'';
            if ($field!=='title') { $value=HPADS_Core::local_value($value); }
            echo '<label>'.esc_html($label).'<input type="'.$type.'" name="'.$field.'" value="'.esc_attr(wp_unslash($_POST[$field]??$value)).'" required></label>';
        }
        echo '<p>Times use '.esc_html(wp_timezone_string()).'.</p><label>Flyer image<input type="file" name="flyer" accept="image/jpeg,image/png,image/webp" '.($existing?'':'required').'></label><p>JPEG, PNG or WebP, up to 4 MB.</p><button type="submit">Submit for review</button></form><h2>My submissions</h2>';
        $records=self::records($id,$user);
        if (!$records) { echo '<p>You haven’t submitted a flyer yet.</p>'; }
        foreach ($records as $post) {
            $item=self::info($post->ID,$id);if (!$item) { continue; }
            echo '<section><strong>'.esc_html($item['title']).'</strong> · '.esc_html(self::state($item));
            if (!empty($item['note'])) { echo '<p>'.esc_html($item['note']).'</p>'; }
            if ($item['status']==='changes') { echo '<p><a href="'.esc_url(self::submission_url($id,['edit'=>$item['id']])).'">Revise flyer</a></p>'; }
            echo '</section>';
        }
        echo '</main></body></html>';exit;
    }
}
