<?php
/** Exercise request-local ID batching without caching authorization or record contents. */
define('ABSPATH',1);define('ARRAY_A',1);
class DB {
 public $args=[],$posts='posts',$postmeta='meta',$calls=0,$mapping=[7=>70,8=>80];
 function prepare($sql,...$args){$this->args=$args;return $sql;}
 function get_var($sql){$this->calls++;return $this->mapping[(int)$this->args[0]]??0;}
 function get_results($sql,$mode){$this->calls++;return array_map(fn($id,$pid)=>['ID'=>$pid,'meta_value'=>$id],array_keys($this->mapping),array_values($this->mapping));}
}
$wpdb=new DB();$primed=[];$records=[70=>['kind'=>'creative','title'=>'First'],80=>['kind'=>'creative','title'=>'Second']];
function update_meta_cache($type,$ids){$GLOBALS['primed']=$ids;}
function get_post_meta($pid,$key,$single){return json_encode($GLOBALS['records'][$pid]??null);}
require __DIR__.'/../plugin/hivertise/includes/storage.php';
function check($ok,$label){if(!$ok)throw new Exception($label);echo "PASS $label\n";}
check(HPADS_Storage::ids('creative')===[7,8]&&$primed===[70,80],'list batches logical IDs and primes metadata');
check(HPADS_Storage::post_id(7)===70&&HPADS_Storage::post_id(8)===80&&$wpdb->calls===1,'list lookups need no additional mapping SQL');
$records[70]['title']='Changed';check(HPADS_Storage::get(7)['title']==='Changed','mutable record is read afresh');
HPADS_Storage::clear_ids();$wpdb->mapping[7]=71;check(HPADS_Storage::post_id(7)===71&&$wpdb->calls===2,'cache invalidation rechecks changed mapping');
check(HPADS_Storage::post_id(9)===0,'missing mapping returns zero');$wpdb->mapping[9]=90;check(HPADS_Storage::post_id(9)===90,'missing IDs are not negatively cached');
