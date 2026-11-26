<?php
define('ABSPATH',1);$published=true;$allowed=true;
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES);}function esc_url($v){return esc_html($v);}
function get_post_meta(...$args){return 2098;}
class HPADS_Core {static function get($id){return ['id'=>$id];}static function can($r){return $GLOBALS['allowed'];}}
class HPADS_Placements {static function published_item($id){return $GLOBALS['published']?['placement_id'=>$id]:null;}static function public_url($id){return 'https://example.test/?hpads_ad='.$id;}static function preview_url($id){return 'https://example.test/?hwads_landing_preview='.$id;}}
require __DIR__.'/../plugin/hivertise/includes/post-types.php';
function check($ok,$label){if(!$ok)throw new Exception($label);echo "PASS $label\n";}
$post=(object)['post_type'=>'hpads_placement'];$html=HPADS_Post_Types::landing_permalink('native slug',42,null,null,$post);
check($html==='native slug','published editor retains native WordPress permalink and slug controls');
$published=false;check(HPADS_Post_Types::landing_permalink('native draft slug',42,null,null,$post)==='native draft slug','unpublished editor keeps native permalink instead of replacing it with a preview');
check(HPADS_Post_Types::landing_permalink('native slug',42,null,null,(object)['post_type'=>'page'])==='native slug','ordinary WordPress permalinks unchanged');
