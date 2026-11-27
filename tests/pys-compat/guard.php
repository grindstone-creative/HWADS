<?php
// Disposable local test only. Never ship with Hivertise or install on a public site.
add_filter('pre_http_request',function($pre,$args,$url){
    $log=get_option('hivertise_pys_blocked',[]);$log[]=parse_url($url,PHP_URL_HOST);update_option('hivertise_pys_blocked',array_slice($log,-30),false);
    return new WP_Error('local_test_no_external_delivery','External transport disabled by local compatibility fixture.');
},PHP_INT_MAX,3);
// The Meta SDK uses its own HTTP transport; stop it before SDK initialization.
add_filter('pys_disable_server_event_filter','__return_true',PHP_INT_MAX);
if(isset($_GET['pys_consent_test'])){
    add_filter('pys_disable_by_gdpr','__return_true',PHP_INT_MAX);
    add_filter('pys_disable_facebook_by_gdpr','__return_true',PHP_INT_MAX);
    add_filter('pys_disable_analytics_by_gdpr','__return_true',PHP_INT_MAX);
}
// Permit controlled local browser automation; retain the provider's other bot checks.
add_filter('pys_js_bot_detection_options',function($options){$options['webdriver']=false;return $options;});
