<?php
if (!defined('ABSPATH')) { exit; }
/** Installed WordPress Font Library faces. No remote fetches or client-supplied URLs. */
final class HPADS_Fonts {
    const MAX_BYTES = 5242880;
    static function path($url) {
        if (!is_string($url) || strpbrk($url, "\r\n")!==false) { return false; }
        $roots=[wp_upload_dir()];
        if (function_exists('wp_get_font_dir')) { $roots[]=wp_get_font_dir(); }
        foreach ($roots as $root) {
            $prefix=trailingslashit($root['baseurl']);
            if (strpos($url,$prefix)!==0) { continue; }
            $base=realpath($root['basedir']);$file=realpath($root['basedir'].'/'.rawurldecode(substr($url,strlen($prefix))));
            if ($base && $file && strpos($file,$base.DIRECTORY_SEPARATOR)===0 && is_file($file) && is_readable($file)) { return $file; }
        }
        return false;
    }
    static function file($url) {
        $path=self::path($url);if (!$path || filesize($path)>self::MAX_BYTES || !filesize($path)) { return false; }
        $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));$types=['woff2'=>['wOF2','font/woff2'],'woff'=>['wOFF','font/woff'],'ttf'=>["\x00\x01\x00\x00",'font/ttf'],'otf'=>['OTTO','font/otf']];
        if (!isset($types[$ext])) { return false; }
        $handle=fopen($path,'rb');if (!$handle) { return false; }$magic=fread($handle,4);fclose($handle);
        return $magic===$types[$ext][0]?['path'=>$path,'mime'=>$types[$ext][1]]:false;
    }
    static function catalog() {
        static $catalog=null;if ($catalog!==null) { return $catalog; }$catalog=[];
        if (!post_type_exists('wp_font_face')) { return $catalog; }
        $faces=get_posts(['post_type'=>'wp_font_face','post_status'=>'publish','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC','no_found_rows'=>true]);
        foreach ($faces as $post) {
            $face=json_decode($post->post_content,true);$parent=get_post($post->post_parent);
            if (!is_array($face) || !$parent || $parent->post_type!=='wp_font_family' || $parent->post_status!=='publish') { continue; }
            $weight=trim((string)($face['fontWeight']??'400'));$weight=['normal'=>'400','bold'=>'700'][$weight]??preg_replace('/\s+/',' ',$weight);$style=(string)($face['fontStyle']??'normal');
            if (!preg_match('/^[1-9][0-9]{0,2}(?: [1-9][0-9]{0,2})?$/D',$weight) || !in_array($style,['normal','italic','oblique'],true)) { continue; }
            $sources=(array)($face['src']??[]);
            foreach ($sources as $url) {
                $file=self::file($url);if (!$file) { continue; }
                $key='wp-font-'.$post->ID;
                $catalog[$key]=['label'=>sanitize_text_field($parent->post_title).' — '.$weight.' '.$style,'url'=>$url,'weight'=>$weight,'style'=>$style,'mime'=>$file['mime']];break;
            }
        }
        return $catalog;
    }
    static function asset($key,$snapshot=false) {
        $entry=self::catalog()[$key]??null;if (!$entry) { return HPADS_Core::error('The selected font is unavailable. Reinstall it in Appearance → Fonts or choose another font.'); }
        if ($snapshot) {
            $file=self::file($entry['url']);if (!$file) { return HPADS_Core::error('The selected font file is missing or exceeds 5 MB.'); }
            $entry['sha256']=hash_file('sha256',$file['path']);$entry['bytes']=filesize($file['path']);
            $entry['url']=HPADS_Core::snapshot($file['path'],$file['mime'],$entry['sha256']);if (is_wp_error($entry['url'])) { return $entry['url']; }
        }
        return $entry;
    }
}
