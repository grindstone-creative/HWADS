<?php
// Diagnostics must identify denied actions and upload outcomes without logging credentials or bodies.
define('ABSPATH','/fixture/HWADSTEST/');define('WP_DEBUG',true);define('WP_ADMIN',true);
$_SERVER=['REQUEST_URI'=>'/HWADSTEST/wp-admin/admin-ajax.php?secret=do-not-log','SCRIPT_NAME'=>'/HWADSTEST/wp-admin/admin-ajax.php','REQUEST_METHOD'=>'POST'];
$_POST=['action'=>'example_refresh','password'=>'do-not-log','nonce'=>'do-not-log'];$hooks=[];
function add_action($name,$cb,...$rest){$GLOBALS['hooks'][$name][]=$cb;}
function add_filter($name,$cb,...$rest){$GLOBALS['hooks'][$name][]=$cb;}
require __DIR__.'/../diagnostics/hwads-request-trace.php';
class TraceRequest{function get_route(){return '/hpads/v1/devices/42/events';}}
class TraceResponse{function get_data(){return ['acknowledged'=>[['play_id'=>'do-not-log']],'rejected'=>[['code'=>'do-not-log']],'grant'=>'do-not-log'];}function get_status(){return 200;}}
foreach($hooks['rest_post_dispatch'] as $cb)$cb(new TraceResponse(),null,new TraceRequest());
foreach($hooks['pre_http_request'] as $cb)$cb(false,[], 'https://vendor.example/check?license=do-not-log');
echo "PASS trace fixture completed\n";
