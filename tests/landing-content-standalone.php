<?php
/** Regression for legacy blank main_text hiding actual frozen Classic content. */
define('ABSPATH',1);
function is_user_logged_in(){return true;}function current_user_can($cap){return true;}
function esc_attr($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function absint($v){return abs((int)$v);}function esc_url($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function wp_kses_post($v){return $v;}function wpautop($v){return $v;}function shortcode_unautop($v){return $v;}
function has_shortcode($v,$name){return str_contains($v,'['.$name);}
function do_shortcode($v){return str_replace('[hwads_ad_content]',HPADS_Landing_Layout::$rendering_content?'':HPADS_Landing_Layout::content(),$v);}
class HPADS_Divi{static function render($html,$id=0){return '<div class="divi-rendered">'.$html.'</div>';}}
require __DIR__.'/../plugin/hivertise/includes/landing-layout.php';
function check($yes,$label){if(!$yes)throw new Exception('FAIL '.$label);echo "PASS $label\n";}
HPADS_Landing_Layout::$context=['landing'=>['main_text'=>'','description'=>'<p>Frozen test text <a href="https://example.test/">Test link</a></p>']];
check(str_contains(HPADS_Landing_Layout::content(),'Frozen test text'),'legacy blank main_text does not shadow literal frozen content');
check(str_contains(HPADS_Landing_Layout::text(['main_text'=>'','description'=>'<p>Classic editor body</p>']),'Classic editor body'),'simple landing fallback uses the shared legacy Classic text resolver');
check(str_contains(HPADS_Landing_Layout::simple_content(['main_text'=>'','description'=>'<p>Classic editor body</p>']),'Classic editor body'),'built-in landing page displays resolved Classic editor content');
check(str_contains(HPADS_Landing_Layout::simple_content(['main_text'=>'','description'=>'<p>Classic editor body remains visible</p>','main_text_explicit'=>true]),'Classic editor body remains visible'),'empty legacy text field cannot hide the frozen Classic editor body');
check(HPADS_Landing_Layout::simple_content(['main_text'=>'','description'=>'','main_text_explicit'=>true])==='','a truly empty landing body stays empty');
check(HPADS_Landing_Layout::is_layout('[et_pb_section]Divi editor layout[/et_pb_section]'),'Divi editor body is recognized as layout content');
check(HPADS_Landing_Layout::render_body('<p>Plain editor copy</p>')==='<p>Plain editor copy</p>','plain editor copy bypasses Divi builder filters');
check(str_contains(HPADS_Landing_Layout::render_body('[et_pb_section]Divi modules[/et_pb_section]'),'divi-rendered'),'Divi modules still use the Divi renderer');
HPADS_Landing_Layout::$context=['landing'=>['main_text'=>'','main_text_explicit'=>true,'description'=>'<p>Published native editor body</p>']];
check(str_contains(HPADS_Landing_Layout::content(),'Published native editor body'),'shared content shortcode resolves a frozen native editor body');
HPADS_Landing_Layout::$context=['landing'=>['main_text'=>'Published only','description'=>'Other layout']];
check(HPADS_Landing_Layout::content()==='Published only','published main text wins without looking up draft data');
foreach(['[hwads_ad_content]','[et_pb_section]Layout text[/et_pb_section]'] as $body){HPADS_Landing_Layout::$context=['landing'=>['main_text'=>'','description'=>$body]];check(HPADS_Landing_Layout::content()==='','layout is not recursively substituted as main text');}
$old=['description'=>'[hwads_ad_title][hwads_ad_media][hwads_ad_content]','landing_text'=>''];
$in=['landing_options'=>1,'description'=>'<p>Added text and <a href="https://example.test/">link</a></p>','landing_text'=>''];
$fixed=HPADS_Landing_Layout::normalize_input($in,$old);
check($fixed['landing_text']===$in['description']&&$fixed['description']===$old['description'],'plain Classic body edit reaches ad-text field without destroying the layout');
$in['landing_text']='Dedicated text';$fixed=HPADS_Landing_Layout::normalize_input($in,$old);
check($fixed['landing_text']==='Dedicated text','explicit dedicated text edit takes priority');
$old['landing_text']='Previous';$in['landing_text']='';$fixed=HPADS_Landing_Layout::normalize_input($in,$old);
check($fixed['landing_text']==='','explicit dedicated-field clearing is preserved');
$in['description']='[et_pb_section]Builder layout[/et_pb_section]';check(HPADS_Landing_Layout::normalize_input($in,$old,true)===$in,'Divi layout edits never become inferred main text');
$old['landing_layout_custom']=true;check(HPADS_Landing_Layout::normalize_input($in,$old)===$in,'custom layouts retain independent body semantics');

HPADS_Landing_Layout::$context=['title'=>'Frozen title','url'=>'https://example.test/ad.png','mime'=>'image/png','landing'=>['show_title'=>false,'show_ad'=>false,'main_text'=>'Frozen text']];
check(HPADS_Landing_Layout::title()===''&&HPADS_Landing_Layout::media()==='','both unchecked visibility switches hide title and media');
check(HPADS_Landing_Layout::content()==='Frozen text','unchecked title/media do not hide main text');
HPADS_Landing_Layout::$context['landing']['show_title']=true;check(HPADS_Landing_Layout::title()==='Frozen title'&&HPADS_Landing_Layout::media()==='','title switch is independent of media switch');
HPADS_Landing_Layout::$context['landing']['show_title']=false;HPADS_Landing_Layout::$context['landing']['show_ad']=true;check(HPADS_Landing_Layout::title()===''&&str_contains(HPADS_Landing_Layout::media(),'<img'),'media switch is independent of title switch');

check(HPADS_Landing_Layout::editor_body('[hwads_ad_title][hwads_ad_content]<p>Extra</p>',['landing_text'=>'<p>Legacy $1 text</p>'])==='[hwads_ad_title]<p>Legacy $1 text</p><p>Extra</p>','legacy text is inlined literally without dropping layout or extra text');
check(HPADS_Landing_Layout::editor_body('<p>Body</p>',['landing_text'=>'<p>Body</p>'])==='<p>Body</p>','existing same text is not duplicated');
$single=HPADS_Landing_Layout::normalize_input(['single_landing_editor'=>1,'description'=>'<p>Canonical body</p>','landing_text'=>'Old'],['description'=>'Old']);
check($single['description']==='<p>Canonical body</p>'&&$single['landing_text']===''&&!empty($single['_hwads_plain_content']),'single editor keeps plain body and retires separate text');
$singleLayout=HPADS_Landing_Layout::normalize_input(['single_landing_editor'=>1,'description'=>'[et_pb_section]Builder body[/et_pb_section]','landing_text'=>'Old'],['description'=>'Old']);
check(empty($singleLayout['_hwads_plain_content']),'single editor preserves Divi layout classification');
