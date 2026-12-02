<?php
if (!defined('ABSPATH')) { exit; }
/** URL aliases do not rename capabilities, post types, metadata or signed payloads. */
final class HIVE_URLs {
    static function query(...$args) { return self::url(add_query_arg(...$args)); }
    static function url($url) {
        if (!is_string($url)) { return $url; }
        $host=wp_parse_url($url,PHP_URL_HOST);
        if ($host && !in_array($host,[wp_parse_url((string)get_option('home'),PHP_URL_HOST),wp_parse_url((string)get_option('siteurl'),PHP_URL_HOST)],true)) { return $url; }
        // Apply only to the query and fragment. Site directories and third-party
        // destinations may legitimately contain these words and are not renamed.
        $parts=explode('#',$url,2);$fragment=$parts[1]??null;$base=explode('?',$parts[0],2);
        if (isset($base[1])) {
            $pairs=explode('&',$base[1]);
            foreach ($pairs as &$pair) {
                $kv=explode('=',$pair,2);$key=urldecode($kv[0]);$value=isset($kv[1])?urldecode($kv[1]):'';
                if (preg_match('/^(hwads|hpads)_/',$key)) { $kv[0]=rawurlencode(preg_replace('/^(hwads|hpads)_/','adpoc_',$key)); }
                if (in_array($key,['page','action','post_type','type'],true) && preg_match('/^(hwads|hpads)[_-]/',$value)) {
                    $kv[1]=rawurlencode(preg_replace('/^(hwads|hpads)/','adpoc',$value));
                }
                if ($key==='rest_route') { $kv[1]=rawurlencode(preg_replace('#^/hpads/v1/#','/adpoc/v1/',$value)); }
                $pair=implode('=',$kv);
            }
            unset($pair);$base[1]=implode('&',$pairs);
        }
        if ($fragment!==null) { $fragment=preg_replace('/^(hwads|hpads)(?=[_-])/','adpoc',$fragment); }
        return implode('?',$base).($fragment===null?'':'#'.$fragment);
    }
    static function incoming() {
        // Deliberate WordPress admin aliases resolve to the existing registrations.
        // Public links have no legacy aliases. Request bodies and saved data stay
        // in their established formats.
        global $wp_filter;
        foreach (['page','post_type','type','action'] as $key) {
            if (!isset($_GET[$key]) || !is_string($_GET[$key]) || strpos($_GET[$key],'adpoc')!==0) { continue; }
            $value=$_GET[$key];
            foreach (['hpads','hwads'] as $prefix) {
                $candidate=preg_replace('/^adpoc/',$prefix,$value);
                $known=$key==='page' ? (in_array($candidate,['hwads-native','hwads-engagement','hwads-pending-playback','hpads-usb-export','hpads-device-exports','hpads-metrics-sandbox','hpads-snapshot-report'],true) || (strpos($candidate,'hpads-')===0 && class_exists('HPADS_Admin') && isset(HPADS_Admin::PAGES[substr($candidate,6)]))) :
                    (in_array($key,['post_type','type'],true) ? post_type_exists($candidate) : isset($wp_filter['admin_post_'.$candidate]));
                if ($known) { $_GET[$key]=$candidate;$_REQUEST[$key]=$candidate;break; }
            }
        }
    }
    static function init() {
        foreach (['admin_url','home_url','wp_redirect','rest_url','preview_post_link','post_type_link','get_edit_post_link'] as $filter) { add_filter($filter,[self::class,'url'],100); }
        add_filter('clean_url',function($url){return self::url($url);},100);
        // Old connected clients can keep their authenticated API while receiving
        // new adpoc URLs in manifests. No old public embed/visit routes are added.
        add_filter('rest_endpoints',function($routes){foreach($routes as $path=>$handlers){if(preg_match('#^/adpoc/v1/(devices|locations|venues|usb-writers)(/|$)#',$path)){$routes[str_replace('/adpoc/v1/','/hpads/v1/',$path)]=$handlers;}}return $routes;});
        add_action('init',[self::class,'incoming'],1000);
        add_action('admin_enqueue_scripts',function(){wp_enqueue_script('adpoc-urls',plugins_url('assets/adpoc-urls.js',HPADS_FILE),[],HPADS_VERSION,true);});
    }
}
