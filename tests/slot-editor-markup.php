<?php
ob_start();require __DIR__.'/slot-replacements-standalone.php';ob_end_clean();$denied=[];$preview=false;
define('HPADS_FILE',__FILE__);define('HPADS_VERSION','test');
function wp_enqueue_script(...$args){}function wp_enqueue_style(...$args){}function wp_localize_script(...$args){}function plugins_url(...$args){return 'https://test.invalid/';}function admin_url($x){return 'https://hivertise.test/'.$x;}function wp_create_nonce($x){return 'test';}function wp_date($x){return date($x);}function esc_attr($x){return htmlspecialchars((string)$x,ENT_QUOTES);}
class HPADS_Slot_Commerce{static function playlist_panel($p){}}
HPADS_Slot_Editor::render($records[40]);
