<?php
if (!defined('ABSPATH')) { exit; }
/** Independent branding with explicit inheritance and staff-only startup controls. */
final class HPADS_Branding {
    static function staff(){
        return HPADS_Workflow::global_staff() || current_user_can('hpads_account_manager') || current_user_can('hpads_admin');
    }
    static function mode($data,$key){
        return $data[$key.'_mode'] ?? (!empty($data[$key])?'custom':'inherit');
    }
    static function field($d,$kind){
        $labels=['company'=>'Venue logo','location'=>'Location logo','advertiser'=>'Advertiser logo','device'=>'Venue / desktop logo'];
        foreach(['branding_attachment_id'=>$labels[$kind]??'Venue logo','startup_branding_attachment_id'=>'Startup logo'] as $key=>$label){
            if($kind==='advertiser'&&$key==='startup_branding_attachment_id')continue;
            if($key==='startup_branding_attachment_id' && !self::staff())continue;
            $id=(int)($d[$key]??0);$url=$id?wp_get_attachment_url($id):'';$mode=self::mode($d,$key);
            echo '<section class="hwads-branding"><h3>'.esc_html($label).'</h3>';
            if($kind!=='parent'){
                echo '<p><label>Branding source <select name="'.esc_attr($key.'_mode').'">';
                foreach(['inherit'=>'Inherit from parent (default)','default'=>($key==='startup_branding_attachment_id'?'Use global HIVE startup logo':'Use generic HIVE fallback'),'custom'=>'Use custom logo'] as $value=>$text)echo '<option value="'.$value.'" '.selected($mode,$value,false).'>'.esc_html($text).'</option>';
                echo '</select></label></p>';
            }
            echo '<input type="hidden" name="'.esc_attr($key).'" value="'.$id.'"><img alt="Selected logo" style="max-width:240px;max-height:120px;display:'.($url&&($kind==='parent'||$mode==='custom')?'block':'none').'" src="'.esc_url($url).'"><p><button type="button" class="button" data-branding-choose>Choose / upload PNG logo</button> <button type="button" class="button" data-branding-clear>Clear / inherit</button></p><p class="description">PNG, maximum 8 MB and 4096 × 4096. '.($kind==='parent'?($key==='startup_branding_attachment_id'?'Global HIVE startup logo.':'Generic fallback only; venue branding starts at the venue company.'):'Custom logos apply only when Use custom logo is selected.').'</p></section>';
        }
    }
    static function save($in,$old){
        foreach(['branding_attachment_id','startup_branding_attachment_id'] as $key){
            if(!array_key_exists($key,$in)&&!array_key_exists($key.'_mode',$in))continue;
            if($key==='startup_branding_attachment_id'&&!self::staff()){
                // Reject forged changes; do not clear staff settings during ordinary venue edits.
                if((array_key_exists($key,$in)&&absint($in[$key])!==(int)($old[$key]??0)) || (isset($in[$key.'_mode'])&&$in[$key.'_mode']!==self::mode($old,$key)))return HPADS_Core::error('Startup branding can only be changed by HIVE staff.',403);
                continue;
            }
            $id=array_key_exists($key,$in)?absint($in[$key]):(int)($old[$key]??0);
            $mode=$in[$key.'_mode']??($id?'custom':'inherit');
            if(!in_array($mode,['inherit','default','custom'],true))return HPADS_Core::error('Choose a valid branding source.');
            if($mode==='custom'&&!$id)return HPADS_Core::error('Choose a PNG image for custom branding.');
            $result=self::save_one(['branding_attachment_id'=>$id],['branding_attachment_id'=>$old[$key]??0]);
            if(is_wp_error($result))return $result;
            $old[$key]=$result['branding_attachment_id'];$old[$key.'_mode']=$mode;
        }
        return $old;
    }
    static function save_one($in,$old){
        $id=absint($in['branding_attachment_id']);if(!$id||$id===(int)($old['branding_attachment_id']??0))return ['branding_attachment_id'=>$id];
        $path=get_attached_file($id);$size=$path?@getimagesize($path):false;
        if(get_post_type($id)!=='attachment'||get_post_mime_type($id)!=='image/png'||!$path||!is_readable($path)||filesize($path)>8*1024*1024||!$size||($size['mime']??'')!=='image/png'||$size[0]>4096||$size[1]>4096)return HPADS_Core::error('Choose a PNG logo up to 8 MB and 4096 × 4096.');
        if(!HPADS_Workflow::global_admin()&&(int)get_post_field('post_author',$id)!==get_current_user_id())return HPADS_Core::error('Upload your own logo or keep the current image.',403);
        return ['branding_attachment_id'=>$id];
    }
    static function image($id,$source,$name){
        $path=$id?get_attached_file($id):'';$size=$path&&is_readable($path)?@getimagesize($path):false;
        if(!$size||get_post_mime_type($id)!=='image/png'||($size['mime']??'')!=='image/png'||filesize($path)>8*1024*1024||$size[0]>4096||$size[1]>4096)return null;
        return ['name'=>$name,'source'=>$source,'url'=>wp_get_attachment_url($id),'sha256'=>hash_file('sha256',$path),'bytes'=>filesize($path),'mime'=>'image/png'];
    }
    static function payload($location,$key='branding_attachment_id',$device=null){
        $venue=HPADS_Core::get($location['parent_id'],'company');$settings=get_option('hpads_settings',[]);$name=$location['title'];
        $default=function()use($settings,$key,$name){return self::image((int)($settings[$key]??0),'parent',$name)??['name'=>$name,'source'=>'default'];};
        foreach([$device,$location,$venue] as $r){
            if(!$r)continue;$data=$r['data']??[];$mode=self::mode($data,$key);
            if($mode==='default')return $default();
            if($mode==='custom'){$image=self::image((int)($data[$key]??0),$r['kind'],$name);if($image)return $image;}
        }
        return $default();
    }
}
