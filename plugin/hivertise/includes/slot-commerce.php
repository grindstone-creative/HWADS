<?php
if(!defined('ABSPATH'))exit;
/** Commerce presentation; WooCommerce purchases credits, Hivertise redeems them. */
final class HPADS_Slot_Commerce {
    static $external_forms=[];
    static function init(){add_action('admin_footer',[__CLASS__,'external_forms']);add_action('admin_post_hwads_slot_product',[__CLASS__,'configure']);}
    static function available(){return class_exists('WC_Product_Simple')&&function_exists('wc_create_order');}
    static function billing(){
        echo '<div class="wrap"><h1>Billing &amp; Credits</h1>';HPADS_Credit_Commerce::panel();
        if(self::available()){echo '<hr><p>WooCommerce manages credit purchases, billing details and receipts. Reservations and credit spending are recorded by Hivertise.</p><p><a class="button" href="'.esc_url(wc_get_page_permalink('myaccount')).'">My billing account</a> <a class="button" href="'.esc_url(wc_get_account_endpoint_url('orders')).'">My orders</a></p>';if(current_user_can('manage_woocommerce'))echo '<p><a href="'.esc_url(admin_url('admin.php?page=wc-orders')).'">Manage store orders</a></p>';}else echo '<p>Install WooCommerce to purchase credits. Sample credits can still be used for demo reservations.</p>';
        echo '</div>';
    }
    static function external_forms(){foreach(self::$external_forms as $id=>$attributes)echo '<form id="'.esc_attr($id).'" '.$attributes.'></form>';self::$external_forms=[];}
    static function playlist_panel($p){
        ob_start();HPADS_Credits::reservation_form($p);$html=ob_get_clean();
        echo preg_replace_callback('~<form\b([^>]*)>(.*?)</form>~s',function($m){$id='hivertise-commerce-'.(count(self::$external_forms)+1);self::$external_forms[$id]=$m[1];return preg_replace('~<(input|textarea|select|button)\b~','<$1 form="'.$id.'"',$m[2]);},$html);
    }
    static function configure(){wp_die('Credit package prices are configured in WooCommerce Products. Credit purchase settings are under Hivertise Billing.','Hivertise',['response'=>400]);}
    static function checkout(){wp_die('Buy credits through Billing, then redeem them in the playlist editor to reserve Ad Slots.','Hivertise',['response'=>400]);}
}
