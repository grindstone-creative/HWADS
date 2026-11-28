<?php
if (!defined('ABSPATH')) { exit; }
/** Directed content selection: expand chosen groups, not the siblings of required parents. */
final class HPADS_Migration_Selection {
    static function plan($records,$roots) {
        $by=[];foreach($records as $r)$by[$r['id']]=$r;
        $roots=HPADS_Core::ids($roots);if(!$roots)throw new RuntimeException('Select at least one record.');
        $full=[];$context=[];$queue=[];
        $need=function($id,$content=false)use(&$full,&$context,&$queue,$by){
            $id=(int)$id;if(!$id)return;if(!isset($by[$id]))throw new RuntimeException('A required related record is unavailable.');
            if($content){if(isset($full[$id]))return;$full[$id]=true;unset($context[$id]);}else{if(isset($full[$id])||isset($context[$id]))return;$context[$id]=true;}
            $queue[]=[$id,$content];
        };
        foreach($roots as $id)$need($id,true);
        while($queue){[$id,$content]=array_shift($queue);$r=$by[$id];$d=$r['data'];$kind=$r['kind'];
            if($r['parent_id'])$need($r['parent_id']);
            if($content){
                if($kind==='company')foreach($by as $child){$cd=$child['data'];if($child['kind']==='location' && $child['parent_id']===$id)$need($child['id'],true);if($child['kind']==='creative' && ($cd['owner_type']??'')==='company' && (int)($cd['owner_id']??0)===$id)$need($child['id'],true);}
                if($kind==='location')foreach($by as $child){$cd=$child['data'];if($child['kind']==='playlist' && $child['parent_id']===$id)$need($child['id'],true);if($child['kind']==='creative' && ((int)($cd['template_location']??0)===$id || in_array($id,HPADS_Core::ids($cd['locations']??[]),true)))$need($child['id'],true);}
                if($kind==='advertiser')foreach($by as $child){if($child['kind']==='creative' && (($child['data']['owner_type']??'')==='advertiser' && (int)($child['data']['owner_id']??0)===$id || $child['parent_id']===$id))$need($child['id'],true);}
                if($kind==='playlist')foreach($by as $child){if($child['kind']==='creative' && (int)($child['data']['rotation_id']??0)===$id)$need($child['id'],true);}
                HPADS_Migration::walk($d,function($ref,$type)use($need,$kind){$need($ref,$type==='creative'||($type==='playlist' && $kind!=='creative'));});
                self::shortcodes($d,function($ref,$type)use($need,$by){if(!isset($by[$ref]) || ($type==='playlist'?$by[$ref]['kind']!=='playlist':($by[$ref]['kind']!=='creative'||($by[$ref]['data']['record_type']??'')!=='placement')))throw new RuntimeException('A content shortcode refers to an unavailable or wrong-type record.');$need($ref,true);});
            }else{
                // Context owners/locations must not bring their unrelated assignments or content.
                if($kind==='creative')throw new RuntimeException('Invalid content context.');
            }
        }
        $keep=$full+$context;$out=[];
        foreach($records as $r){if(!isset($keep[$r['id']]))continue;$d=$r['data'];
            if(isset($context[$r['id']]) && $r['kind']==='location'){unset($d['primary_playlist'],$d['house_playlist'],$d['playback_mix']);}
            $d=self::trim($d,$keep);
            $r['data']=$d;$out[]=$r;
        }
        return ['records'=>$out,'roots'=>$roots,'contexts'=>array_map('intval',array_keys($context))];
    }
    static function shortcodes($data,$visit){foreach($data as $v){if(is_array($v))self::shortcodes($v,$visit);elseif(is_string($v)&&preg_match_all('/\[(?:hwads|hive)_(playlist|placement)\b[^\]]*\bid\s*=\s*[\x22\x27]?([0-9]+)/',$v,$m))foreach($m[2] as $i=>$id)$visit((int)$id,$m[1][$i]);}}
    static function trim($data,$keep){
        $out=[];foreach($data as $key=>$v){
            if(isset(HPADS_Migration::REFS[$key])||$key==='owner_id')$v=$v&&isset($keep[$v])?$v:0;
            elseif(in_array($key,['locations','approved_placements','venues'],true))$v=array_values(array_filter($v,function($id)use($keep){return isset($keep[$id]);}));
            elseif(is_array($v))$v=self::trim($v,$keep);
            $out[$key]=$v;
        }
        if(isset($out['items']))$out['items']=array_values(array_filter($out['items'],function($i){return !empty($i['creative_id']);}));
        if(isset($out['groups']))$out['groups']=array_values(array_filter($out['groups'],function($g){return !empty($g['playlist_id']);}));
        return $out;
    }
    static function subset($bundle,$roots){
        $p=self::plan($bundle['records'],$roots);$media=[];$strings=html_entity_decode(wp_json_encode(array_column($p['records'],'data'),JSON_UNESCAPED_SLASHES),ENT_QUOTES);
        foreach($p['records'] as $r)foreach(HPADS_Migration::media_ids($r['data']) as $id){if(!isset($bundle['media'][$id]))throw new RuntimeException('A selected media file is missing.');$media[$id]=$bundle['media'][$id];}
        foreach($bundle['media'] as $id=>$m)foreach(array_merge([$m['url']],$m['aliases']??[]) as $url){if($url!=='' && strpos($strings,$url)!==false){$media[$id]=$m;break;}}
        return ['schema'=>1,'origin'=>$bundle['origin'],'records'=>$p['records'],'media'=>$media,'selection'=>['roots'=>$p['roots'],'contexts'=>$p['contexts']]];
    }
    static function destinations($bundle,$reuse){
        $by=[];foreach($bundle['records'] as $r)$by[$r['id']]=$r;$out=[];
        foreach($reuse as $source=>$target){$source=absint($source);$target=absint($target);if(!$target || !isset($by[$source]))continue;$r=$by[$source];if(!in_array($r['kind'],['company','location','advertiser'],true))throw new RuntimeException('Only venues, locations and advertisers can reuse existing destinations.');$dest=HPADS_Core::get($target,$r['kind']);if(!$dest||!HPADS_Core::can($dest,true))throw new RuntimeException('Destination is unavailable for this account.');$out[$source]=$target;}
        foreach($out as $source=>$target)if($by[$source]['kind']==='location'){$dest=HPADS_Core::get($target,'location');$parent=$by[$source]['parent_id'];if(isset($out[$parent]) && $out[$parent]!==$dest['parent_id'])throw new RuntimeException('Selected locations and venue must belong to the same destination venue.');$out[$parent]=(int)$dest['parent_id'];}
        ksort($out,SORT_NUMERIC);return $out;
    }
    static function destination_revisions($bundle,$reuse){$out=[];foreach($bundle['records'] as $r)if(isset($reuse[$r['id']])){$dest=HPADS_Core::get($reuse[$r['id']],$r['kind']);$out[$r['id']]=$dest['revision'];}return $out;}
}
