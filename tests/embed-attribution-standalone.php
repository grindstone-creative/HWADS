<?php
/** Real embed/grant/click classes with isolated WordPress/DB host adapters. */
define('ABSPATH',1);define('ARRAY_A','ARRAY_A');define('PHP_FIXTURE',true);define('HPADS_FILE',__FILE__);define('HPADS_VERSION','0.15.28');
$mode=$argv[1]??'unit';$allowed=true;$limited=false;$web=[];$visits=[];$visitRows=[];$visitIds=[];$target=null;$safe=null;$status=null;$rendered=null;$n=0;
$_SERVER['REQUEST_METHOD']='GET';if(getenv('HIVE_TEST_UA')!==false)$_SERVER['HTTP_USER_AGENT']=getenv('HIVE_TEST_UA');if(getenv('HIVE_TEST_PREFETCH'))$_SERVER['HTTP_SEC_PURPOSE']='prefetch';
$item=['placement_id'=>9,'placement_revision'=>2,'title'=>'Comedy','url'=>'https://example.test/ad.png','mime'=>'image/png','orientation'=>'horizontal','duration_seconds'=>10,'qr_enabled'=>true,'landing'=>['external_url'=>'https://tickets.example/event?ref=hwsite']];
$item['sha256']=hash('sha256','fixture-media');$item['bytes']=strlen('fixture-media');
$manifest=['schema'=>1,'playlist_id'=>22,'location_id'=>3,'version_id'=>41,'items'=>[$item]];
class WP_Error{function __construct(public $message,public $status=400){}}
class WP_REST_Response{public $headers=[];function __construct(public $data,public $status=200){}function header($key,$value){$this->headers[$key]=$value;}}
class HPADS_Workflow{static function advertiser_member(){return !empty($GLOBALS['advertiser_view']);}static function global_staff(){return empty($GLOBALS['advertiser_view']);}static function venue_member(){return false;}}
class HPADS_Core{
 static function all($kind){return [];}
 static function version($id){return $id===41?$GLOBALS['manifest']:null;}
 static function table($v=false){return 'versions';}
 static function interval(){return 300;}
 static function selected($d,$all=false){return $all?['primary'=>41,'house'=>41,'mix:22'=>41,'mix:fallback'=>41]:['primary'=>41,'house'=>41];}
 static function get($id,$kind=null){if($id===7)return ['id'=>7,'kind'=>'device','parent_id'=>3,'data'=>['enabled'=>true,'orientation'=>'horizontal']];if($id===3)return ['id'=>3,'kind'=>'location','parent_id'=>1,'data'=>['playback_mix'=>['enabled'=>!empty($GLOBALS['mix_enabled']),'groups'=>[['playlist_id'=>22,'weight'=>100]],'fallback_id'=>22]]];if($id===9)return ['id'=>9,'title'=>'Comedy','kind'=>'creative','data'=>['record_type'=>'placement','rotation_id'=>22]];if($id===22)return ['id'=>22,'parent_id'=>3,'kind'=>'playlist','data'=>['published_version'=>41]];return null;}
 static function can($r){return $GLOBALS['allowed'];}
 static function error($m,$status=400){return new WP_Error($m,$status);}
}
class HPADS_Branding{static function payload(...$args){return ['source'=>'default'];}}
class HPADS_Analytics{static function grant(...$args){return 'fixture-grant';}static function can_report($kind,$id){return $GLOBALS['allowed']&&in_array($kind,['placement','playlist'],true)&&in_array($id,[9,22],true);}}
class HIVE_Device_Delivery{static function version($device){return 'fixture-content-version';}}
class HPADS_Post_Types{static function record($id){return HPADS_Core::get($id);}}
class HPADS_Visuals{static function qr($a){return [];}}
class HPADS_Divi{static function render($html){return $html;}}
class HPADS_Native_Landing{
 static $native_request=false;
 static function builder_request(){return false;}
 static function url($id){return home_url('/');}
 static function public_context($item){$GLOBALS['rendered']=$item;return true;}
}
class HPADS_Landing_Layout{static function text($d){return $d['main_text']??$d['description']??'';}static $context=null;static function render_body($html){return $html;}}
class DB{
 public $prefix='wp_';public $last=[];
 function prepare($sql,...$args){if(count($args)===1&&is_array($args[0]))$args=$args[0];$this->last=[$sql,$args];return $sql;}
 function query($sql){if(!empty($GLOBALS['visit_store_failure'])&&str_starts_with($sql,'INSERT IGNORE INTO wp_hwads_visit_events'))return false;if(!empty($GLOBALS['store_failure'])&&str_starts_with($sql,'INSERT IGNORE INTO wp_hwads_web_events'))return false;if(preg_match('/^INSERT IGNORE INTO (wp_hwads_web_events|wp_hwads_visit_events) \(([^)]+)\)/',$sql,$match)){$row=array_combine(explode(',',$match[2]),$this->last[1]);$id=$row['event_id'];if($match[1]==='wp_hwads_web_events'){if(isset($GLOBALS['web'][$id]))return 0;$GLOBALS['web'][$id]=$row;}else{if(isset($GLOBALS['visitIds'][$id]))return 0;$GLOBALS['visitIds'][$id]=true;$GLOBALS['visits'][]=$row['channel'];$GLOBALS['visitRows'][]=$row;}return 1;}return 1;}

 function get_var($sql){if(str_contains($sql,'SELECT manifest'))return json_encode($GLOBALS['manifest']);return $GLOBALS['limited']?999999:1;}
 function insert($table,$row){if($table==='wp_hwads_web_events')$GLOBALS['web'][$row['event_id']]=$row;else{$GLOBALS['visits'][]=$row['channel'];$GLOBALS['visitRows'][]=$row;}return 1;}
 function get_results($sql,$mode){if(str_contains($sql,'wp_hwads_visit_events')){$rows=[];foreach($GLOBALS['visitRows'] as $r){if(str_contains($sql,'SELECT channel,')){$key=$r['channel'];if(!isset($rows[$key]))$rows[$key]=['channel'=>$key,'visits'=>0];$rows[$key]['visits']++;continue;}if(!in_array($r['channel'],['qr','qr_legacy'],true))continue;$partners=str_contains($sql,"partner<>''");if($partners&&($r['source']!=='third_party'||$r['partner']===''))continue;$key=$r['source'].($partners?':'.$r['partner']:'');if(!isset($rows[$key]))$rows[$key]=['source'=>$r['source'],'partner'=>$r['partner'],'scans'=>0];$rows[$key]['scans']++;}return array_values($rows);}$rows=[];foreach($GLOBALS['web'] as $r){$partners=str_contains($sql,"partner<>''");if($partners&&($r['source']!=='third_party'||$r['partner']===''))continue;$key=$r['source'].':'.$r['event_kind'].($partners?':'.$r['partner']:'');if(!isset($rows[$key]))$rows[$key]=['source'=>$r['source'],'event_kind'=>$r['event_kind'],'partner'=>$r['partner'],'event_count'=>0];$rows[$key]['event_count']++;}return array_values($rows);}
}
$wpdb=new DB();
function wp_json_encode($x){return json_encode($x);}
function absint($x){return abs((int)$x);}
function is_wp_error($x){return $x instanceof WP_Error;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function wp_unslash($s){return $s;}
class HPADS_Teams{static function visible($u){return true;}}
function get_current_user_id(){return 7;}
function get_user_by($key,$id){return $id===7?(object)['ID'=>7,'display_name'=>'Advertiser account']:false;}
function get_users($args=[]){return [];}
function add_option($key,$value,...$args){if(isset($GLOBALS['fixture_options'][$key]))return false;$GLOBALS['fixture_options'][$key]=$value;return true;}
function delete_option($key){unset($GLOBALS['fixture_options'][$key]);}
function get_option($key,$default=null){if(isset($GLOBALS['fixture_options'][$key]))return $GLOBALS['fixture_options'][$key];return $key==='hwads_web_metrics_schema'?'4':($key==='hwads_visit_schema'?'5':$default);}
function update_option($key,$value,...$args){$GLOBALS['health_options'][$key]=$value;}
function wp_salt($x){return 'fixture-salt';}
function home_url($p){return 'https://hwads.example/';}
function admin_url($p){return 'https://hwads.example/wp-admin/'.$p;}
function rest_url($p){return 'https://hwads.example/wp-json/'.$p;}
function add_query_arg($a,$b=null,$c=null){if(is_array($a)){$q=$a;$url=$b;}else{$q=[$a=>$b];$url=$c;}return $url.(str_contains($url,'?')?'&':'?').http_build_query($q);}
function wp_parse_url($s,$component=-1){return parse_url($s,$component);}
function esc_url_raw($s,...$args){return $s;}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return esc_attr($s);}
function esc_url($s){return esc_attr($s);}
function esc_textarea($s){return esc_attr($s);}
function wp_date($f){return gmdate($f);}
function number_format_i18n($n){return number_format($n);}
function shortcode_atts($defaults,$a,...$args){return array_merge($defaults,$a);}
function plugins_url($s,...$args){return 'https://hwads.example/plugin/'.$s;}
function wp_enqueue_script(...$a){}
function wp_localize_script(...$a){}
function wp_create_nonce($s){return 'nonce';}
function wp_generate_uuid4(){return bin2hex(random_bytes(4)).'-1234-4123-8123-'.bin2hex(random_bytes(6));}
function nocache_headers(){}
function status_header($s){$GLOBALS['status']=$s;}
function wp_safe_redirect($url,$s){$GLOBALS['target']=$url;$GLOBALS['safe']=true;$GLOBALS['status']=$s;}
function wp_redirect($url,$s,...$a){$GLOBALS['target']=$url;$GLOBALS['safe']=false;$GLOBALS['status']=$s;}
function wp_die($m,$t,$a){$GLOBALS['status']=$a['response'];exit;}
class Request{function __construct(public $data){}function get_body(){return json_encode($this->data);}function get_json_params(){return $this->data;}function get_param($key){return $this->data[$key]??null;}function get_header($key){return '';}}
require __DIR__.'/fixtures/wp-html.php';
require __DIR__.'/../plugin/hivertise/includes/urls.php';
require __DIR__.'/../plugin/hivertise/includes/visit-metrics.php';
require __DIR__.'/../plugin/hivertise/includes/web-metrics.php';
require __DIR__.'/../plugin/hivertise/includes/embeds.php';
require __DIR__.'/../plugin/hivertise/includes/placements.php';
require __DIR__.'/../plugin/hivertise/includes/api.php';
require __DIR__.'/../plugin/hivertise/includes/playback-mix.php';
function check($ok,$message){if(!$ok)throw new Exception($message);$GLOBALS['n']++;echo "PASS $message\n";}
if(str_starts_with($mode,'code-')){
 function check_ajax_referer(...$args){$GLOBALS['nonce_checked']=true;if(($_POST['nonce']??'')!=='nonce')wp_send_json_error(['message'=>'bad nonce'],403);}
 function wp_send_json_error($data,$status){echo json_encode(['success'=>false,'data'=>$data,'status'=>$status,'nonce_checked'=>$GLOBALS['nonce_checked']??false]);exit;}
 function wp_send_json_success($data){echo json_encode(['success'=>true,'data'=>$data,'nonce_checked'=>$GLOBALS['nonce_checked']??false]);exit;}
 $_POST=['type'=>'placement','id'=>9,'partner'=>$mode==='code-invalid'?'bad/path':'comedy-blog','nonce'=>$mode==='code-bad-nonce'?'bad':'nonce'];
 if($mode==='code-denied')$allowed=false;
 HPADS_Web_Metrics::code_ajax();
}
if(in_array($mode,['wire-tv','wire-tv-mix'],true)){$GLOBALS['mix_enabled']=$mode==='wire-tv-mix';echo json_encode(HPADS_API::playlist(new Request(['_hpads_authenticated_device'=>7]))->data);exit;}
if(str_starts_with($mode,'payload-')){echo json_encode(HPADS_Embeds::payload('placement',9,['source'=>$mode==='payload-client'?'client':'third_party','partner'=>$mode==='payload-client'?'':'comedy-blog']));exit;}
if($mode==='unit'){
 $query=HPADS_Web_Metrics::embed_query('placement',9,'client');$context=HPADS_Web_Metrics::embed_context('placement',9,$query);
 check($context===['source'=>'client','partner'=>''],'client embed identity verifies without any referrer');
 $partner=HPADS_Web_Metrics::embed_query('placement',9,'third_party','comedy-blog');
 check(HPADS_Web_Metrics::embed_context('placement',9,$partner)['partner']==='comedy-blog','partner embed identity verifies');
 $bad=$query;$bad['embed_source']='third_party';check(HPADS_Web_Metrics::embed_context('placement',9,$bad)===null,'source tampering rejected');
 $bad=$partner;$bad['partner']='other-blog';check(HPADS_Web_Metrics::embed_context('placement',9,$bad)===null,'partner tampering rejected');
 check(HPADS_Web_Metrics::embed_context('placement',99,$query)===null,'embed identity bound to its placement');
 check(HPADS_Web_Metrics::embed_context('playlist',9,$query)===null,'embed identity bound to its type');
 check(HPADS_Web_Metrics::embed_context('placement',9,[])===[],'untagged legacy embed remains available');
 check(!HPADS_Web_Metrics::valid_context('third_party','../bad')&&!HPADS_Web_Metrics::valid_context('client','partner'),'invalid partner identifiers rejected');
 $cfg=HPADS_Web_Metrics::config('placement',9,41,$context);
 $event=array_merge($cfg,['placement_id'=>9,'revision'=>2,'event_id'=>'12345678-1234-4123-8123-000000000001','source'=>'client']);
 check(!is_wp_error(HPADS_Web_Metrics::receive(new Request($event))),'client impression accepted');
 check(reset($web)['source']==='client'&&reset($web)['event_kind']==='impression','impression source retained separately from clicks');
 HPADS_Web_Metrics::receive(new Request($event));check(count($web)===1,'impression retry remains idempotent');
 $bad=$event;$bad['source']='third_party';check(is_wp_error(HPADS_Web_Metrics::receive(new Request($bad))),'claimed source cannot contradict signed source');
 $bad=$event;$bad['embed_source']='third_party';$bad['source']='third_party';check(is_wp_error(HPADS_Web_Metrics::receive(new Request($bad))),'signed impression cannot be relabeled');
 $cfg=HPADS_Web_Metrics::config('playlist',22,41,['source'=>'third_party','partner'=>'comedy-blog']);
 $event=array_merge($cfg,['placement_id'=>9,'revision'=>2,'event_id'=>'12345678-1234-4123-8123-000000000002','source'=>'third_party']);
 check(!is_wp_error(HPADS_Web_Metrics::receive(new Request($event))),'partner playlist impression accepted');
 check(end($web)['partner']==='comedy-blog','partner preserved on event');
 $old=HPADS_Web_Metrics::config('placement',9,41);$old=array_merge($old,['placement_id'=>9,'revision'=>2,'event_id'=>'12345678-1234-4123-8123-000000000003','source'=>'remote']);
 check(!is_wp_error(HPADS_Web_Metrics::receive(new Request($old))),'legacy impression grant remains compatible');
 $forged=$old;$forged['source']='client';check(is_wp_error(HPADS_Web_Metrics::receive(new Request($forged))),'legacy grant cannot claim client classification');
 $payload=HPADS_Embeds::payload('placement',9,['source'=>'third_party','partner'=>'comedy-blog']);
 check(str_contains($payload['items'][0]['href'],'adpoc_embed_click=1')&&str_contains($payload['items'][0]['href'],'partner=comedy-blog'),'actual public payload uses source-aware ad click URL');
 check(str_contains($payload['items'][0]['qr_url'],'adpoc_visit=qr'),'embed QR remains a separate QR route');
 check($payload['metrics']['embed_source']==='third_party','actual public payload carries signed impression source');
 $frame=HPADS_Embeds::frame('placement',9,'16/9',['embed_source'=>'client']);check(str_contains($frame,'embed_sig=')&&str_contains($frame,'embed_source=client'),'iframe code contains explicit signed source');
 $shortcode=HPADS_Embeds::shortcode('placement',['id'=>9,'source'=>'third_party','partner'=>'comedy-blog']);check(str_contains($shortcode,'partner=comedy-blog')&&str_contains($shortcode,'embed_sig='),'shortcode produces the same signed context');
 check(HPADS_Embeds::shortcode('placement',['id'=>9,'source'=>'third_party','partner'=>'bad/path'])==='','invalid shortcode context rejected');
 ob_start();HPADS_Embeds::box((object)['ID'=>9,'post_type'=>'hpads_placement']);$html=ob_get_clean();
 check(str_contains($html,'Venue website')&&str_contains($html,'Third-party website')&&str_contains($html,'Generate partner code'),'editor supplies both embed types and optional partner generator');
 ob_start();HPADS_Web_Metrics::report('placement',9,'2026-01-01','2027-01-01');$report=ob_get_clean();
 check(str_contains($report,'Venue website')&&str_contains($report,'Ad clicks')&&str_contains($report,'Third-party partners')&&str_contains($report,'comedy-blog'),'report separates source and partner impression/click counts');
 $allowed=false;check(HPADS_Web_Metrics::totals('placement',9,'2026-01-01','2027-01-01')===[],'report access remains enforced');
 foreach(['box','client','third_party','unknown'] as $source){
  $context=['source'=>$source,'partner'=>$source==='third_party'?'comedy-blog':''];
  parse_str(parse_url(HPADS_Visit_Metrics::url('qr',9,41,$context),PHP_URL_QUERY),$q);
  $resolved=HPADS_Visit_Metrics::resolve('qr',9,41,$q['grant'],$context);
  check($resolved&&$resolved['qr_source']===$source&&$resolved['qr_partner']===$context['partner'],'QR grant resolves '.$source.' origin');
 }
 $legacy=HPADS_Visit_Metrics::resolve('qr',9,41,HPADS_Visit_Metrics::token('qr',9,41));check($legacy['qr_source']==='unknown','old signed QR does not invent a TV source');
 $boxUrl=HPADS_Visit_Metrics::url('qr',9,41,['source'=>'box']);parse_str(parse_url($boxUrl,PHP_URL_QUERY),$q);
 check(!HPADS_Visit_Metrics::resolve('qr',9,41,$q['grant'],['source'=>'client']),'QR source cannot be relabeled');
 check(!HPADS_Visit_Metrics::resolve('qr',9,41,$q['grant']),'new QR attribution cannot be stripped while retaining the grant');
 check(HPADS_Visit_Metrics::url('qr',9,41,['source'=>'box','partner'=>'bad'])==='','TV QR cannot carry a web partner');
 $request=new Request(['_hpads_authenticated_device'=>7]);$wire=HPADS_API::playlist($request)->data;
 check(str_contains($wire['primary']['items'][0]['qr_url'],'qr_source=box')&&str_contains($wire['house']['items'][0]['qr_url'],'qr_source=box'),'authenticated primary and house API tag TV QR links');
 $GLOBALS['mix_enabled']=true;$wire=HPADS_API::playlist($request)->data;
 check(str_contains($wire['playback_mix']['groups'][0]['manifest']['items'][0]['qr_url'],'qr_source=box')&&str_contains($wire['playback_mix']['fallback']['items'][0]['qr_url'],'qr_source=box'),'authenticated weighted and fallback API tag TV QR links');$GLOBALS['mix_enabled']=false;
 foreach(['client','third_party'] as $source){$public=HPADS_Embeds::payload('placement',9,['source'=>$source,'partner'=>$source==='third_party'?'comedy-blog':'']);check(str_contains($public['items'][0]['qr_url'],'qr_source='.$source),'public embed QR inherits '.$source.' code identity');}
 $public=HPADS_Embeds::payload('placement',9);check(str_contains($public['items'][0]['qr_url'],'qr_source=unknown'),'untagged web embed does not pretend to be a TV');
 $preview=HPADS_Embeds::payload('device',7);check(!str_contains($preview['primary'][0]['qr_url'],'qr_source=box'),'public device preview does not claim a physical TV source');
 $partnerPlaylist=HPADS_Embeds::payload('playlist',22,['source'=>'third_party','partner'=>'comedy-blog']);check(str_contains($partnerPlaylist['items'][0]['qr_url'],'qr_source=third_party')&&str_contains($partnerPlaylist['items'][0]['qr_url'],'qr_partner=comedy-blog'),'playlist embed QR carries the partner source');
 $allowed=true;
 foreach(['box','client','third_party','unknown'] as $source){$context=['source'=>$source,'partner'=>$source==='third_party'?'comedy-blog':''];$resolved=HPADS_Visit_Metrics::resolve('qr',9,41,HPADS_Visit_Metrics::token('qr',9,41,$source,$context['partner']),$context);HPADS_Visit_Metrics::record('qr',$resolved);}
 HPADS_Visit_Metrics::record('qr_legacy',['placement_id'=>9]);
 ob_start();HPADS_Visit_Metrics::report('placement',9,'2026-01-01','2027-01-01');$report=ob_get_clean();
 check(str_contains($report,'Hive device / TV')&&str_contains($report,'Venue website embed')&&str_contains($report,'Third-party embed')&&str_contains($report,'Unknown / legacy'),'QR report displays all four origins');
 check(str_contains($report,'Third-party QR partners')&&str_contains($report,'comedy-blog'),'QR report includes partner detail');
 check(str_contains($report,'<td>5</td>')&&str_contains($report,'<td>1</td><td>1</td><td>1</td><td>2</td>'),'QR total and source breakdown preserve unknown historical events');
 $editorQR=HPADS_Placements::qr_url(9);
 parse_str(parse_url($editorQR,PHP_URL_QUERY),$editorQuery);
 check(($editorQuery['adpoc_visit']??'')==='qr'&&($editorQuery['publication']??0)==41&&($editorQuery['qr_source']??'')==='unknown','editor QR uses signed published tracking route');
 check(HPADS_Placements::qr_url(999)==='','unpublished editor placement has no live QR');
 $manifest['items'][0]['qr_enabled']=false;
 check(HPADS_Placements::qr_url(9)==='','published QR-disabled placement has no live editor QR');
 $manifest['items'][0]['qr_enabled']=true;
 $previewItems=HPADS_Embeds::public_items($manifest['items'],41);
 check(str_contains($previewItems[0]['href'],'adpoc_embed_click=1'),'shared published preview uses tracked click for external destination');
 $manifest['items'][0]['landing']['external_url']='';
 $previewItems=HPADS_Embeds::public_items($manifest['items'],41);
 check(str_contains($previewItems[0]['href'],'adpoc_embed_click=1'),'shared published preview uses tracked click for internal destination');
 $context=['source'=>'third_party','partner'=>'comedy-blog','origin'=>'embed','journey'=>wp_generate_uuid4()];
 $landingUrl=HPADS_Visit_Metrics::landing_url(9,41,$context);parse_str(parse_url($landingUrl,PHP_URL_QUERY),$landingQuery);
 $resolved=HPADS_Visit_Metrics::resolve('landing',9,41,$landingQuery['lan'],HPADS_Visit_Metrics::query_context($landingQuery));
 check($resolved['tracking_context']===$context,'signed landing preserves embed source partner and journey');
 $tampered=$context;$tampered['partner']='other';check(!HPADS_Visit_Metrics::resolve('landing',9,41,$landingQuery['lan'],$tampered),'landing partner substitution rejected');
 check(!HPADS_Visit_Metrics::resolve('landing',9,41,$landingQuery['lan']),'landing attribution cannot be stripped');
 $button=HPADS_Visit_Metrics::url('landing_link',9,41,$context);parse_str(parse_url($button,PHP_URL_QUERY),$buttonQuery);
 $buttonItem=HPADS_Visit_Metrics::resolve('landing_link',9,41,$buttonQuery['grant'],HPADS_Visit_Metrics::query_context($buttonQuery));check($buttonItem['tracking_context']===$context,'website button retains original attribution');
 $before=count($visitRows);$action=wp_generate_uuid4();
 HPADS_Visit_Metrics::record('landing_link',$buttonItem,$action);HPADS_Visit_Metrics::record('landing_link',$buttonItem,$action);
 check(count($visitRows)===$before+1,'same website-button action retry is idempotent');
 HPADS_Visit_Metrics::record('landing_link',$buttonItem,wp_generate_uuid4());check(count($visitRows)===$before+2,'a separate website-button activation counts again');
 HPADS_Visit_Metrics::record('landing',$resolved,$action);check(count($visitRows)===$before+3,'same token cannot collapse distinct event kinds');
 $last=end($visitRows);check($last['source']==='third_party'&&$last['partner']==='comedy-blog'&&$last['journey_id']===$context['journey'],'stored landing row retains original context');
 $_SERVER['HTTP_SEC_PURPOSE']='prefetch';HPADS_Visit_Metrics::record('landing',$resolved);check(count($visitRows)===$before+3,'prefetch does not count a landing action');unset($_SERVER['HTTP_SEC_PURPOSE']);
 $_GET=['adpoc_event_id'=>['malformed']];check(HPADS_Event_Ledger::uuid(HPADS_Event_Ledger::request_id()),'malformed action ID safely receives fresh UUID');$_GET=[];
 $content='<p><a href="https://example.test/tickets?a=1&amp;b=2">Buy <strong>tickets</strong></a> <a href="/menu">Menu</a> <a href="#top">Top</a> <a href="mailto:hi@example.test">Email</a> <a href="javascript:alert(1)">Bad</a></p>';
 $landingItem=$item;$landingItem['version_id']=41;$landingItem['playlist_id']=22;$landingItem['landing']['main_text']=$content;
 $snapshot=HPADS_Landing_Links::snapshot($landingItem);$landingItem['landing']['links']=$snapshot;
 check(count($snapshot['items'])===3,'publication freezes eligible editor links plus button only');
 $ids=array_keys($snapshot['items']);$linkId=$ids[0];
 check($snapshot['items'][$linkId]['label']==='Buy tickets','visible nested link label is captured');
 check($snapshot['items'][$linkId]['url']==='https://example.test/tickets?a=1&b=2','HTML-encoded destination is frozen correctly');
 check(HPADS_Landing_Links::snapshot($landingItem)===$snapshot,'identical publications preserve stable link identities');
 $landingItem['tracking_context']=$context;
 $html=HPADS_Landing_Links::rewrite($content,$landingItem);
 check(substr_count($html,'adpoc_landing_click')===2,'only eligible published editor anchors are rewritten');
 check(str_contains($html,'href="#top"')&&str_contains($html,'mailto:hi@example.test'),'fragment and non-HTTP links remain unchanged');
 $changed=HPADS_Landing_Links::rewrite('<a href="https://unpublished.example/">New dynamic URL</a>',$landingItem);
 check(!str_contains($changed,'adpoc_landing_click'),'unpublished destinations are never granted a redirect');
 $catalog=$snapshot['items'];$landingItem['landing']['external_url']='https://changed-draft.example/';
 check(HPADS_Landing_Links::catalog($landingItem)===$catalog,'frozen destinations survive draft changes');
 $before=count($visitRows);$landingItem['link_id']=$linkId;$action=wp_generate_uuid4();
 HPADS_Visit_Metrics::record('landing_content',$landingItem,$action);HPADS_Visit_Metrics::record('landing_content',$landingItem,$action);
 check(count($visitRows)===$before+1&&end($visitRows)['link_id']===$linkId,'editor-link retry stores stable identity once');
 HPADS_Visit_Metrics::record('landing_content',$landingItem,wp_generate_uuid4());check(count($visitRows)===$before+2,'separate editor-link activation counts again');
 $boxContext=HPADS_Box_Attribution::context(['id'=>7]);$otherContext=HPADS_Box_Attribution::context(['id'=>8]);
 check($boxContext===HPADS_Box_Attribution::context(['id'=>7])&&$boxContext['box_ref']!==$otherContext['box_ref'],'Box reference is stable and distinct for each authenticated device');
 $qr=HPADS_Visit_Metrics::url('qr',9,41,$boxContext);parse_str(parse_url($qr,PHP_URL_QUERY),$q);
 $boxItem=HPADS_Visit_Metrics::resolve('qr',9,41,$q['grant'],$boxContext);check($boxItem&&HPADS_Box_Attribution::device($boxItem['tracking_context'])===7,'signed Box QR resolves its own device');
 check(!HPADS_Visit_Metrics::resolve('qr',9,41,$q['grant'],$otherContext),'Box substitution invalidates QR signature');
 check(!HPADS_Visit_Metrics::resolve('qr',9,41,$q['grant'],['source'=>'box']),'Box identity cannot be stripped from signed QR');
 $boxItem['tracking_context']=HPADS_Event_Ledger::journey($boxItem);$page=HPADS_Visit_Metrics::landing_url(9,41,$boxItem['tracking_context']);parse_str(parse_url($page,PHP_URL_QUERY),$q);
 $arrived=HPADS_Visit_Metrics::resolve('landing',9,41,$q['lan'],HPADS_Visit_Metrics::query_context($q));check(HPADS_Box_Attribution::device($arrived['tracking_context'])===7,'Box identity survives signed internal landing');
 HPADS_Visit_Metrics::record('qr',$boxItem);$last=end($visitRows);check($last['device_id']===7,'event stores Box identity without a parallel counter');
 check(HPADS_Visit_Metrics::url('qr',9,41,['source'=>'client','box_ref'=>$boxContext['box_ref']])==='','website embed cannot claim a Box identity');
 $GLOBALS['advertiser_view']=true;ob_start();HPADS_Embeds::box((object)['ID'=>9,'post_type'=>'hpads_placement']);$advertiserCodes=ob_get_clean();
 check(!str_contains($advertiserCodes,'<h3>Venue website</h3>')&&str_contains($advertiserCodes,'<h3>Third-party website</h3>'),'advertiser sees only third-party embed controls');
 check(str_contains($advertiserCodes,'Your account: Advertiser account')&&str_contains($advertiserCodes,'partner=acct-'),'advertiser initial iframe defaults to their account attribution');
 check(str_contains($advertiserCodes,'Miscellaneous partner identifier')&&str_contains($advertiserCodes,'hwads-embed-partner'),'advertiser can choose another permitted account or miscellaneous code');unset($GLOBALS['advertiser_view']);
 echo 'EMBED ATTRIBUTION CHECKS PASSED: '.$n."\n";exit;
}
register_shutdown_function(function(){echo json_encode(['target'=>$GLOBALS['target'],'safe'=>$GLOBALS['safe'],'status'=>$GLOBALS['status'],'web'=>array_values($GLOBALS['web']),'visits'=>$GLOBALS['visits'],'visit_rows'=>$GLOBALS['visitRows'],'rendered'=>$GLOBALS['rendered']]);});
if($mode==='follow-internal-landing'){$manifest['items'][0]['landing']['external_url']='';parse_str(parse_url($argv[2],PHP_URL_QUERY),$_GET);HPADS_Placements::public_page();exit;}
if(str_starts_with($mode,'content-')){
 $manifest['items'][0]['landing']['main_text']='<a href="https://example.test/tickets?a=1&amp;b=2">Buy tickets</a>';
 $manifest['items'][0]['landing']['links']=HPADS_Landing_Links::snapshot($manifest['items'][0]);
 $entry=array_values($manifest['items'][0]['landing']['links']['items'])[0];
 $context=['source'=>'third_party','partner'=>'partner-a','origin'=>'qr','journey'=>wp_generate_uuid4()];
 $published=HPADS_Visit_Metrics::item(9,41);parse_str(parse_url(HPADS_Landing_Links::url($published,$entry['id'],$context),PHP_URL_QUERY),$_GET);
 if($mode==='content-bad-grant')$_GET['link_grant']='bad';
 if($mode==='content-bad-id')$_GET['adpoc_landing_click']='content_'.str_repeat('0',32);
 if($mode==='content-tamper-source')$_GET['visit_source']='client';
 if($mode==='content-external-injection')$_GET['redirect']='https://evil.example/';
 if($mode==='content-store-failure')$GLOBALS['visit_store_failure']=true;
 if($mode==='content-head')$_SERVER['REQUEST_METHOD']='HEAD';
 if($mode==='content-prefetch')$_SERVER['HTTP_SEC_PURPOSE']='prefetch';
 if($mode==='content-follow'){parse_str(parse_url($argv[2],PHP_URL_QUERY),$_GET);}
 HPADS_Landing_Links::route();
}
if(in_array($mode,['legacy-qr','legacy-qr-tamper'],true)){$_GET=['adpoc_ad'=>9,'adpoc_source'=>'qr'];if($mode==='legacy-qr-tamper')$_GET['qr_source']='box';HPADS_Placements::public_page();}
if(in_array($mode,['editor-qr-external','editor-qr-internal'],true)){if($mode==='editor-qr-internal')$manifest['items'][0]['landing']['external_url']='';parse_str(parse_url(HPADS_Placements::qr_url(9),PHP_URL_QUERY),$_GET);HPADS_Visit_Metrics::route();}
if(str_starts_with($mode,'qr-')){
 $source=match($mode){'qr-tv','qr-tamper','qr-strip','qr-head'=>'box','qr-client'=>'client','qr-partner','qr-partner-tamper'=>'third_party',default=>'unknown'};
 $partner=$source==='third_party'?'comedy-blog':'';
 $queryUrl=$mode==='qr-old-signed'?HPADS_Visit_Metrics::url('qr',9,41):HPADS_Visit_Metrics::url('qr',9,41,['source'=>$source,'partner'=>$partner]);parse_str(parse_url($queryUrl,PHP_URL_QUERY),$_GET);
 if($mode==='qr-tamper')$_GET['qr_source']='client';
 if($mode==='qr-strip')unset($_GET['qr_source'],$_GET['qr_partner']);
 if($mode==='qr-partner-tamper')$_GET['qr_partner']='other-blog';
 if($mode==='qr-head')$_SERVER['REQUEST_METHOD']='HEAD';
 HPADS_Visit_Metrics::route();
}
$source=$mode==='click-client'?'client':($mode==='click-unknown'?'unknown':'third_party');$partner=$source==='third_party'?'comedy-blog':'';
if($mode==='click-store-failure')$GLOBALS['store_failure']=true;
if($mode==='click-head')$_SERVER['REQUEST_METHOD']='HEAD';
if($mode==='click-expired')$manifest['items'][0]['end_utc']='2000-01-01T00:00:00Z';
if($mode==='click-limited')$limited=true;
if($mode==='click-internal')$manifest['items'][0]['landing']['external_url']='';
if($mode==='qr-scan'){
 $_GET=['adpoc_visit'=>'qr','placement'=>9,'publication'=>41,'grant'=>HPADS_Visit_Metrics::token('qr',9,41)];HPADS_Visit_Metrics::route();
}elseif($mode==='landing-button'){
 $_GET=['adpoc_visit'=>'landing_link','placement'=>9,'publication'=>41,'grant'=>HPADS_Visit_Metrics::token('landing_link',9,41)];HPADS_Visit_Metrics::route();
}elseif($mode==='landing-page'){
 $_GET=['adpoc_ad'=>9,'adpoc_publication'=>41,'adpoc_landing'=>HPADS_Visit_Metrics::token('landing',9,41)];HPADS_Placements::public_page();
}else{
 $_GET=['adpoc_embed_click'=>1,'placement'=>9,'publication'=>41,'embed_source'=>$source,'partner'=>$partner,'click_grant'=>$mode==='click-bad'?'bad':HPADS_Web_Metrics::click_token(9,41,$source,$partner)];HPADS_Web_Metrics::click_route();
}
