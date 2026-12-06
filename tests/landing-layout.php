<?php
// Run within a temporary WordPress site with Hivertise active.
require_once '/wordpress/wp-load.php';
wp_set_current_user(1);
function layout_ok($ok,$name) {
    if (!$ok) { throw new RuntimeException('FAIL: '.$name); }
    if (!isset($_GET['case'])&&!isset($_GET['classic'])) { echo "PASS: $name\n"; }
}
// Stand in for Divi's container modules while running real WordPress shortcode handlers.
foreach (['section','row','column','text'] as $type) {
    add_shortcode('et_pb_'.$type,static function($attrs,$body='') {
        $class=$attrs['module_class'] ?? '';
        $style=$class==='shared-media'?' style="width:88%;max-width:760px;margin:auto"':'';
        return '<div class="'.esc_attr($class).'"'.$style.'>'.do_shortcode($body).'</div>';
    });
}
$wrap=static function($class,$content) {
    return '[et_pb_row module_class="'.$class.'"][et_pb_column type="4_4"][et_pb_text]'.$content.'[/et_pb_text][/et_pb_column][/et_pb_row]';
};
$shared='[et_pb_section module_class="shared-shell"]'
    .$wrap('shared-title','[hive_ad_title heading="1"]')
    .$wrap('shared-media','[hwads_ad_media]')
    .$wrap('old-content-row','[hive_ad_content]').'[/et_pb_section]';
$base=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Shared ad layout','post_content'=>$shared]);
$settings=get_option('hpads_settings',[]);
update_option('hpads_settings',array_merge($settings,['landing_page_id'=>$base]));
$r=HPADS_Core::put('creative','Draft title',0,['record_type'=>'placement','description'=>'Draft body']);
if (is_wp_error($r)) { throw new RuntimeException($r->get_error_message()); }
$ad_id=(int)$r;
$fixture='[et_pb_section module_class="ad-body"]'
    .$wrap('old-title','<h1>[hwads_ad_title]</h1>')
    .$wrap('old-media','[hive_ad_media]')
    .$wrap('ad-copy','<h2>Frozen Divi body</h2>').'[/et_pb_section]';
$item=['placement_id'=>$ad_id,'title'=>'Frozen ad title','mime'=>'image/svg+xml','url'=>home_url('/creative.svg'),
       'landing'=>['description'=>$fixture,'divi_builder'=>true,'custom_layout'=>true,'alt'=>'Ad creative']];
$render=static function ($item) {
    ob_start();
    $ok=HPADS_Landing_Layout::render($item);
    $html=ob_get_clean();
    if (!$ok) { throw new RuntimeException('Landing renderer declined fixture'); }
    return $html;
};
foreach ([[true,true],[true,false],[false,true],[false,false]] as [$title,$media]) {
    $item['landing']['show_title']=$title;
    $item['landing']['show_ad']=$media;
    $html=$render($item);
    $cases[(int)$title.''.(int)$media]=$html;
    layout_ok(str_contains($html,'class="shared-title"')===$title && str_contains($html,'class="shared-media"')===$media,'visibility removes entire Divi rows');
    layout_ok(str_contains($html,'class="shared-shell"')===($title||$media),'empty shared section leaves no gap');
    layout_ok(substr_count($html,'<h1>Frozen ad title</h1>')===(int)$title
        && substr_count($html,'alt="Ad creative"')===(int)$media,'title and media each render at most once');
    layout_ok(substr_count($html,'Frozen Divi body')===1 && !str_contains($html,'Draft body')
        && !str_contains($html,'old-title') && !str_contains($html,'old-media') && !str_contains($html,'old-content-row'),'only frozen body remains below shared slots');
}
layout_ok(get_post($base)->post_content===$shared,'stored shared template retains its shortcodes');
$item['landing']['show_title']=true;
$item['landing']['show_ad']=true;
$item['landing']['description']='<p>Saved Classic body</p>';
$item['landing']['main_text']='';
$item['landing']['main_text_explicit']=true;
$item['landing']['divi_builder']=false;
$item['landing']['custom_layout']=false;
$html=$render($item);
layout_ok(strpos($html,'Frozen ad title</h1>')<strpos($html,'alt="Ad creative"') && strpos($html,'alt="Ad creative"')<strpos($html,'Saved Classic body'),'new Classic saves keep title, media and saved body in order');
$classic_html=$html;
$item['landing']['description']='[et_pb_section]'.$wrap('old-copy','[hive_ad_content]').'[/et_pb_section]';
$item['landing']['main_text']='<p>Legacy saved copy</p>';
layout_ok(substr_count($render($item),'Legacy saved copy')===1,'legacy body placeholder resolves saved copy once');
update_option('hpads_settings',$settings);
if (isset($_GET['classic'])) { echo $classic_html; return; }
if (isset($_GET['case'])) { echo $cases[$_GET['case']] ?? ''; return; }
$html=$render($item);
layout_ok(str_contains($html,'class="hivertise-landing-title"') && str_contains($html,'class="hivertise-landing-media"')
    && str_contains($html,'Legacy saved copy'),'built-in header preserves title and media for authored bodies');
