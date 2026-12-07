<?php
if (!defined('ABSPATH')) { exit; }
/** Keep validation in the editor and retain rejected input per user/post. */
final class HPADS_Editor_Guard {
    private static $recovery=null;
    static function fields($raw){
        $out=[];
        foreach($raw as $key=>$value){
            if(preg_match('/nonce|password|secret|token|rotate_key|device_key/i',(string)$key) || in_array($key,['hwads_revision','hwads_content_revision','revision','action','save','publish','delete','hwads_publish','hwads_copy','post_status','original_post_status','post_ID','post_type','user_ID','_wp_http_referer'],true))continue;
            if(is_array($value))$out[$key]=self::fields($value);
            elseif(is_scalar($value))$out[$key]=(string)$value;
        }
        return $out;
    }
    static function key($pid,$token){return 'hwads_editor_recovery_'.get_current_user_id().'_'.(int)$pid.'_'.$token;}
    static function fail($pid,$error,$raw){
        $token=wp_generate_uuid4();$data=['message'=>$error->get_error_message(),'fields'=>self::fields($raw),'time'=>time()];
        set_transient(self::key($pid,$token),$data,15*MINUTE_IN_SECONDS);
        wp_safe_redirect(HIVE_URLs::query(['post'=>(int)$pid,'action'=>'edit','adpoc_editor_error'=>$token],admin_url('post.php')));exit;
    }
    static function recovery(){
        if(self::$recovery!==null)return self::$recovery;
        self::$recovery=[];$pid=absint($_GET['post']??0);$token=$_GET['adpoc_editor_error']??'';
        if(!is_string($token)||!preg_match('/^[a-f0-9-]{36}$/D',$token)||!$pid||!current_user_can('edit_post',$pid))return self::$recovery;
        $post=get_post($pid);if(!$post||!HPADS_Native_Editor::supports($post->post_type))return self::$recovery;
        $value=get_transient(self::key($pid,$token));if(is_array($value)){$value['fields']=self::fields(is_array($value['fields']??null)?$value['fields']:[]);self::$recovery=$value;}
        // Keep the recovery available briefly if the user reloads the error page.
        return self::$recovery;
    }
    static function notice(){
        $r=self::recovery();if(!$r)return;
        echo '<div class="notice notice-error" role="alert"><p><strong>Changes were not fully saved.</strong> '.esc_html($r['message']).' Your submitted fields have been restored below. Review them against any changes made elsewhere before saving again.</p></div>';
    }
    static function playlist_check($in,$r){
        if(!trim((string)($in['post_title']??'')))return HPADS_Core::error('Enter a playlist name.');
        $lid=absint($in['parent_id']??0);$location=HPADS_Core::get($lid,'location');$purpose=sanitize_key($in['purpose']??'primary');
        $candidate=$r?:['kind'=>'playlist','parent_id'=>$lid,'data'=>[]];$candidate['data']['purpose']=$purpose;
        if(!$location||!in_array($purpose,['primary','house'],true)||!HPADS_Core::can($candidate,true)||(!$r&&!HPADS_Admin::can_add('playlist')))return HPADS_Core::error('Choose an accessible playlist location. Create a location under the venue company first if none are available.',403);
        if($r&&(int)$r['parent_id']!==$lid)return HPADS_Core::error('The playlist location cannot be changed.');
        return HPADS_Playlist_Limits::settings($in,$r['data']??['purpose'=>$purpose]);
    }
}
