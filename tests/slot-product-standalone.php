<?php
/** Credit package product configuration replaces the old per-playlist cash-price adapter. */
define('ABSPATH',1);$products=[];
class WP_Error{function __construct(public $message){} }
function is_wp_error($x){return $x instanceof WP_Error;}function wc_format_decimal($x){return number_format((float)$x,2,'.','');}
class HPADS_Core{static function error($m,...$args){return new WP_Error($m);}}
class HPADS_Slot_Commerce{static function available(){return true;}}
class WC_Product_Simple{
 public $id=0,$price='',$virtual=false,$meta=[],$stock=null,$name='',$status='';
 function is_type($type){return $type==='simple';}function is_virtual(){return $this->virtual;}function get_meta($key){return $this->meta[$key]??'';}
 function set_name($v){$this->name=$v;}function set_virtual($v){$this->virtual=$v;}function set_catalog_visibility($v){}function set_status($v){$this->status=$v;}function set_regular_price($v){$this->price=$v;}function set_manage_stock($v){$this->stock=$v;}function set_short_description($v){}function update_meta_data($k,$v){$this->meta[$k]=$v;}function save(){$this->id=count($GLOBALS['products'])+1;$GLOBALS['products'][$this->id]=$this;return $this->id;}
}
require __DIR__.'/../plugin/hivertise/includes/credit-commerce.php';
function check($v,$label){if(!$v)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
$id=HPADS_Credit_Commerce::create_product();$p=$products[$id];check($p->price==='99.00'&&$p->virtual&&HPADS_Credit_Commerce::units($p)===1,'default virtual product grants one credit for 99');check($p->stock===false,'credit purchases do not consume playlist inventory');$bulk=HPADS_Credit_Commerce::create_product(5,'450.00');check($products[$bulk]->price==='450.00'&&HPADS_Credit_Commerce::units($products[$bulk])===5,'bulk package has independently configured units and price');$p->price='125.00';check($p->price==='125.00'&&HPADS_Credit_Commerce::units($p)===1,'product price edits do not alter its credit quantity');foreach([0,10001,1.5,[]] as $n)check(is_wp_error(HPADS_Credit_Commerce::create_product($n)),'invalid package units rejected '.json_encode($n));
