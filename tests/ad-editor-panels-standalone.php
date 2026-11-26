<?php
define('ABSPATH',1);$hooks=[];$boxes=[];
function add_action($hook,$callback,...$args){$GLOBALS['hooks'][$hook][]=$callback;}
function add_filter(...$args){}
function add_meta_box($id,$title,$callback,$screen,$context,$priority){$GLOBALS['boxes'][$id]=compact('title','callback','screen','context','priority');}
require __DIR__.'/../plugin/hivertise/includes/native-editor.php';
HPADS_Native_Editor::init();
if(isset($hooks['edit_form_after_editor']))throw new Exception('Ad panel must be independent of the content-editor container');
foreach(['hpads_placement','hpads_template'] as $type){HPADS_Native_Editor::boxes($type);$box=$boxes['hwads-ad-editor']??null;if(!$box||$box['context']!=='normal'||$box['callback']!==['HPADS_Native_Editor','preview_top'])throw new Exception('Independent native ad panel missing');}
echo "PASS ads and templates register an independent normal WordPress panel, outside the Classic/Divi content editor\n";
