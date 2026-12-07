<?php
require __DIR__.'/wp-load.php';
if(!current_user_can('manage_options'))wp_die('Fixture requires the local test administrator.','Fixture',['response'=>403]);
if(isset($_GET['theme'])){
    $theme=sanitize_key($_GET['theme']);
    if(!wp_get_theme($theme)->exists())wp_die('Test theme missing: '.$theme);
    switch_theme($theme);
    flush_rewrite_rules(false);
    echo get_stylesheet();
    exit;
}
global $wpdb;
update_option('permalink_structure','/%postname%/');
switch_theme('hwads-base');
flush_rewrite_rules(false);
$venue=HPADS_Core::put('company','Venue',0,[]);
$location=HPADS_Core::put('location','Location',$venue,[]);
$playlist=HPADS_Core::put('playlist','Vendor Ads',$location,['purpose'=>'primary']);
$data=['record_type'=>'placement','rotation_id'=>$playlist,'description'=>'<p>PRIVATE WORKING COPY</p>'];
$placement=HPADS_Core::put('creative','Public Placement',0,$data);
$draft=HPADS_Core::put('creative','Never Published',0,$data);
$item=[
    'placement_id'=>$placement,'title'=>'Public Placement',
    'url'=>home_url('/test-creative.svg'),'mime'=>'image/svg+xml',
    'qr_enabled'=>true,'placement_revision'=>1,
];
$freeze=static function($landing)use($wpdb,$location,$playlist,$item){
    $manifest=['playlist_id'=>$playlist,'location_id'=>$location,'purpose'=>'primary','items'=>[$item+['landing'=>$landing]]];
    $wpdb->insert(HPADS_Core::table(true),[
        'playlist_id'=>$playlist,'manifest'=>wp_json_encode($manifest),
        'created_at'=>gmdate('Y-m-d H:i:s'),'created_by'=>get_current_user_id(),
    ]);
    return (int)$wpdb->insert_id;
};
$historical=$freeze([
    'description'=>'[et_pb_section]<p>Published Divi editor text</p>[/et_pb_section]',
    'divi_builder'=>true,'show_ad'=>true,'show_title'=>true,'alt'=>'Frozen ad media',
]);
$block=$freeze([
    'description'=>"<!-- wp:paragraph -->\n<p>Published WordPress block text</p>\n<!-- /wp:paragraph -->",
    'show_ad'=>false,'show_title'=>false,
]);
$current=$freeze([
    'description'=>'<p>Published Classic editor text</p><p><a href="'.esc_url(home_url('/fixture-info/')).'">Read more</a> <a href="'.esc_url(home_url('/fixture-prices/')).'">See prices</a></p>',
    'main_text'=>'','show_ad'=>false,'show_title'=>false,
]);
$record=HPADS_Core::get($playlist,'playlist');
$updated=HPADS_Core::put('playlist',$record['title'],$location,['purpose'=>'primary','published_version'=>$current],$playlist,$record['revision']);
if(is_wp_error($updated))wp_die($updated);
$location_record=HPADS_Core::get($location,'location');
$location_data=$location_record['data'];
$location_data['primary_playlist']=$playlist;
$updated=HPADS_Core::put('location',$location_record['title'],$venue,$location_data,$location,$location_record['revision']);
if(is_wp_error($updated))wp_die($updated);
$website=(int)(get_option('hive_location_defaults_'.$location)['website']??0);
if(!$website)wp_die('Website playlist missing from fixture.');
// Populate native editor fields too, so the fixture catches a theme reading by post ID.
$pid=HPADS_Storage::post_id($placement);
HPADS_Native_Editor::$writing=true;
wp_update_post(['ID'=>$pid,'post_content'=>'<p>PRIVATE WORKING COPY</p>']);
HPADS_Native_Editor::$writing=false;
update_post_meta($pid,'_et_pb_use_builder','on');
header('Content-Type: application/json');
echo wp_json_encode([
    'placement'=>$placement,'currentVersion'=>$current,
    'url'=>HPADS_Placements::public_url($placement),'draft'=>HPADS_Placements::public_url($draft),
    'historical'=>HPADS_Visit_Metrics::landing_url($placement,$historical),
    'block'=>HPADS_Visit_Metrics::landing_url($placement,$block),
    'qr'=>HPADS_Visit_Metrics::qr_url($item,$current,$playlist,['source'=>'unknown']),
    'iframe'=>HPADS_Website_Playlists::frame($website,['source'=>'client']),
]);
