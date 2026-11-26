<?php
if (!defined('ABSPATH')) { exit; }
/** Optional attribution association only; never an authorization grant. */
final class HPADS_Partner_Accounts {
    static function advertiser_view() { return HPADS_Workflow::advertiser_member()&&!HPADS_Workflow::global_staff()&&!HPADS_Workflow::venue_member(); }
    static function target($key) {
        if(!is_string($key)||!preg_match('/^(user|company|advertiser):([1-9][0-9]*)$/D',$key,$m))return null;
        $id=(int)$m[2];
        if($m[1]==='user'){
            $u=get_user_by('id',$id);if(!$u||!HPADS_Teams::visible($u))return null;
            return ['type'=>'user','id'=>$id,'label'=>$u->display_name];
        }
        $r=HPADS_Core::get($id,$m[1]);if(!$r||!HPADS_Core::can($r))return null;
        return ['type'=>$m[1],'id'=>$id,'label'=>$r['title']];
    }
    static function code($key) {
        $target=self::target($key);if(!$target)return '';
        $option='hwads_partner_target_'.$target['type'].'_'.$target['id'];$existing=get_option($option,'');
        if(is_string($existing)&&preg_match('/^acct-[a-f0-9]{32}$/D',$existing))return $existing;
        $code='acct-'.bin2hex(random_bytes(16));
        // Register the reverse mapping first; never overwrite an existing public identity.
        if(!add_option('hwads_partner_code_'.$code,['type'=>$target['type'],'id'=>$target['id']],'','no'))return '';
        if(!add_option($option,$code,'','no')){delete_option('hwads_partner_code_'.$code);return (string)get_option($option,'');}
        return $code;
    }
    static function label($code) {
        if(!is_string($code)||!preg_match('/^acct-[a-f0-9]{32}$/D',$code))return $code;
        $value=get_option('hwads_partner_code_'.$code,[]);
        $target=is_array($value)?self::target(($value['type']??'').':'.($value['id']??0)):null;
        return $target?$target['label'].' · '.$code:$code;
    }
    static function field($selected='') {
        echo '<p><label>Associate partner with an account (optional)<select class="widefat hwads-embed-account"><option value="">Miscellaneous partner identifier</option>';
        if($selected){$target=self::target($selected);if($target)echo '<option selected value="'.esc_attr($selected).'">'.esc_html('Your account: '.$target['label'].' #'.$target['id']).'</option>';}
        foreach(['company'=>'Venue','advertiser'=>'Advertiser'] as $kind=>$label)foreach(HPADS_Core::all($kind) as $r)echo '<option value="'.esc_attr($kind.':'.$r['id']).'">'.esc_html($label.': '.$r['title'].' #'.$r['id']).'</option>';
        foreach(get_users(['number'=>200,'orderby'=>'display_name']) as $u)if('user:'.$u->ID!==$selected&&HPADS_Teams::visible($u))echo '<option value="user:'.(int)$u->ID.'">'.esc_html('Account: '.$u->display_name.' #'.$u->ID).'</option>';
        echo '</select></label></p><p class="description">Account associations use the existing account ID and remain independent of its current role. Only accessible accounts are listed (up to 200 users). Attribution grants no account access. Leave this blank to use a miscellaneous identifier.</p>';
    }
}
