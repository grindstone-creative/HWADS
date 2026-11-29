<?php
if(!defined('ABSPATH'))exit;
/** Commerce presentation; WooCommerce purchases credits, Hivertise redeems them. */
final class HPADS_Slot_Commerce {
    static $external_forms=[];
    static function init(){add_action('admin_footer',[__CLASS__,'external_forms']);add_action('admin_post_hwads_slot_product',[__CLASS__,'configure']);}
    static function available(){return class_exists('WC_Product_Simple')&&function_exists('wc_create_order');}
    static function billing(){
        echo '<div class="wrap hive-billing"><header class="hive-credit-page-header"><div><p class="hive-credit-eyebrow">ADVERTISER ACCOUNTS</p><h1>Billing &amp; Credits</h1><p>Manage advertiser balances, credit allocations and placement pricing.</p></div><span class="hive-credit-status">Manual credits</span></header><div class="hive-credit-page-note">One credit has a $1 nominal value. Credits reserve inventory only when a placement is confirmed. Online checkout is not enabled.</div>';HPADS_Credit_Commerce::panel();
        echo '</div>';
    }
    static function external_forms(){foreach(self::$external_forms as $id=>$attributes)echo '<form id="'.esc_attr($id).'" '.$attributes.'></form>';self::$external_forms=[];}
    static function playlist_panel($p){
        ob_start();HPADS_Credits::reservation_form($p);$html=ob_get_clean();
        echo preg_replace_callback('~<form\b([^>]*)>(.*?)</form>~s',function($m){$id='hivertise-commerce-'.(count(self::$external_forms)+1);self::$external_forms[$id]=$m[1];return preg_replace('~<(input|textarea|select|button)\b~','<$1 form="'.$id.'"',$m[2]);},$html);
    }
    static function configure(){wp_die('Credit package references are under Hivertise Billing. WooCommerce purchases are deferred during the manual credit pilot.','Hivertise',['response'=>400]);}
    static function checkout(){wp_die('Credits are allocated manually by a SuperAdmin. View your balance in Billing, then reserve placements in the playlist editor.','Hivertise',['response'=>400]);}
}
