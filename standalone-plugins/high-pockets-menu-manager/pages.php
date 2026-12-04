<?php
defined('ABSPATH') || exit;
/** Additional pages are additive: legacy templates, revision keys and URLs remain untouched. */
function hpm_page_presets() { return ['letter-portrait'=>[2550,3300,'pdf'],'letter-landscape'=>[3300,2550,'pdf'],'tv-portrait'=>[1080,1920,'png'],'tv-landscape'=>[1920,1080,'png']]; }
function hpm_pages_draft($pages,$categories) {
    $out=[];
    foreach(hpm_list($pages,26) as $page){
        $id=hpm_id($page['id']??null);if(isset($out[$id]))throw new InvalidArgumentException('Duplicate page ID.');
        $kind=$page['kind']??'';$preset=hpm_page_presets()[$kind]??null;if(!$preset&&$kind!=='custom')throw new InvalidArgumentException('Choose a page size.');
        $width=$preset[0]??($page['width']??0);$height=$preset[1]??($page['height']??0);
        if(!is_int($width)||!is_int($height)||$width<1||$height<1||$width>32767||$height>32767||$width*$height>16000000)throw new InvalidArgumentException('Page dimensions must be positive whole pixels (up to 32,767 per side and 16 million pixels).');
        $color=$page['background']??'#ffffff';if(!is_string($color)||!sanitize_hex_color($color)||strlen($color)!==7)throw new InvalidArgumentException('Choose a page background color.');
        $image_id=absint($page['image']['id']??0);$url=$image_id?wp_get_attachment_image_url($image_id,'full'):'';$opacity=$page['image']['opacity']??100;$size=$page['image']['size']??100;$blend=$page['image']['blend']??'source-over';if(!is_int($opacity)||$opacity<0||$opacity>100||!is_int($size)||$size<10||$size>200||!in_array($blend,['source-over','multiply','screen','overlay','darken','lighten','soft-light'],true))throw new InvalidArgumentException('Page background image settings are invalid.');
        if($image_id&&(!wp_attachment_is_image($image_id)||!current_user_can('edit_post',$image_id)))throw new InvalidArgumentException('Choose an accessible page background image.');
        $blocks=[];
        foreach(hpm_list($page['blocks']??[],100) as $block){
            $bid=hpm_id($block['id']??null);$section=hpm_id($block['section']??null);if(isset($blocks[$bid])||!isset($categories[$section]))throw new InvalidArgumentException('Each page block needs a unique ID and a master section.');
            $b=['id'=>$bid,'section'=>$section,'end'=>$block['end']??null,'heading'=>!empty($block['heading'])];
            if($b['end']!==null&&(!is_int($b['end'])||$b['end']<1||$b['end']>500))throw new InvalidArgumentException('Split points must be item numbers from 1 to 500, or through the end.');
            foreach(['x','y','width','height','fontSize'] as $key){$v=$block[$key]??null;if(!is_int($v)||abs($v)>32767||in_array($key,['width','height','fontSize'],true)&&$v<1||$key==='fontSize'&&$v>144)throw new InvalidArgumentException('Enter whole pixel block positions, positive dimensions and a font size from 1 to 144.');$b[$key]=$v;}
            $b['styles']=[];$style_map=is_array($block['styles']??null)?$block['styles']:[];foreach($style_map as $role=>$style){if(!in_array($role,['heading','name','description','price','detail'],true)||!is_array($style))continue;$family=substr(preg_replace('/[^a-zA-Z0-9 ,_:\-]/','',(string)($style['family']??'Arial')),0,60);$color=sanitize_hex_color($style['color']??'');$size=$style['size']??$b['fontSize'];$weight=$style['weight']??400;$align=$style['align']??'left';if(!is_numeric($size)||$size<1||$size>144||!in_array((int)$weight,[400,600,700],true)||!in_array($align,['left','center','right'],true))throw new InvalidArgumentException('Text appearance settings are invalid.');$b['styles'][$role]=['family'=>$family?:'Arial','color'=>$color&&strlen($color)===7?$color:'#20242a','size'=>(float)$size,'weight'=>(int)$weight,'italic'=>!empty($style['italic']),'align'=>$align];}
            $blocks[$bid]=$b;
        }
        $out[$id]=['id'=>$id,'name'=>hpm_text($page['name']??'',100,true),'kind'=>$kind,'width'=>$width,'height'=>$height,'background'=>$color,'image'=>['id'=>$image_id,'url'=>$url?:'','opacity'=>$opacity,'size'=>$size,'blend'=>$blend],'blocks'=>array_values($blocks)];
    }
    if(array_sum(array_map(fn($p)=>$p['width']*$p['height'],$out))>96000000)throw new InvalidArgumentException('The combined added pages exceed the 96-million-pixel limit.');
    return array_values($out);
}
function hpm_page_sources($menu,$page) {
    $groups=[];foreach($page['blocks'] as $b)$groups[$b['section']][]=$b;
    $result=[];
    foreach($groups as $section=>$blocks){$items=array_values(array_filter($menu['items'],fn($i)=>$i['category']===$section));$from=0;$count=count($items);$category=array_column($menu['categories'],null,'id')[$section];
        foreach($blocks as $index=>$b){$end=$b['end']??$count;$slice=array_slice($items,$from,max(0,$end-$from));$special=$section==='venue-info'?[$menu['name'],$menu['venue']['contact'],$menu['venue']['website']]:($section==='notice'?[$menu['notice']]:[]);
            $source=[$category['name'],$category['type'],array_map(fn($i)=>[$i['id'],$i['name'],$i['description'],$i['price']],$slice),$special];
            $result[$b['id']]=['source'=>$source,'from'=>$from,'end'=>$end,'count'=>$count,'number'=>$index+1,'last'=>$index===count($blocks)-1,'end_value'=>$b['end']];$from=$end;
        }
    }return $result;
}
function hpm_pages_exports($menu,$exports) {
    $pages=$menu['pages']??[];if(!is_array($exports)||count($exports)!==count($pages))throw new InvalidArgumentException('Reload the editor and render every added page before publishing.');
    $files=[];$metadata=[];$errors=[];$pixels=0;
    foreach($pages as $page){
        $id=$page['id'];$export=$exports[$id]??null;$reports=$export['reports']??null;$sources=hpm_page_sources($menu,$page);$label=$page['name'];$pixels+=$page['width']*$page['height'];
        if(!is_array($export)||!is_array($reports)||count($reports)!==count($page['blocks']))throw new InvalidArgumentException($label.': render all blocks before publishing.');
        $reports=array_column($reports,null,'id');
        foreach($page['blocks'] as $b){$s=$sources[$b['id']];$name=$label.' / '.$s['source'][0].' block '.$s['number'];$r=$reports[$b['id']]??null;
            if(!$r||($r['source']??null)!==$s['source']){$errors[]=$name.': master content changed; render again.';continue;}
            if($s['end']<$s['from']||$s['end']>$s['count']||(!$s['last']&&$s['end_value']===null)||($s['last']&&$s['end_value']!==null))$errors[]=$name.': split points must cover each item once, ending through the end.';
            if($b['x']<0||$b['y']<0||$b['x']+$b['width']>$page['width']||$b['y']+$b['height']>$page['height'])$errors[]=$name.': crosses the page edge.';
            foreach(['requiredWidth','requiredHeight'] as $metric)if(!is_numeric($r[$metric]??null)||!is_finite((float)$r[$metric])||$r[$metric]<0)throw new InvalidArgumentException($name.': invalid rendering measurements.');
            if($r['requiredWidth']>$b['width']+.01||$r['requiredHeight']>$b['height']+.01)$errors[]=$name.': content overflows the block.';
        }
        foreach($page['blocks'] as $i=>$a)foreach(array_slice($page['blocks'],$i+1) as $b)if($a['x']<$b['x']+$b['width']&&$b['x']<$a['x']+$a['width']&&$a['y']<$b['y']+$b['height']&&$b['y']<$a['y']+$a['height'])$errors[]=$label.' / '.$sources[$a['id']]['source'][0].' block '.$sources[$a['id']]['number'].' overlaps '.$sources[$b['id']]['source'][0].' block '.$sources[$b['id']]['number'].'.';
        $is_pdf=isset(hpm_page_presets()[$page['kind']])&&hpm_page_presets()[$page['kind']][2]==='pdf';
        $bytes=hpm_image($export['image']??null,$page['width'],$page['height'],$is_pdf?IMAGETYPE_JPEG:IMAGETYPE_PNG);
        $extension=$is_pdf?'pdf':'png';if($is_pdf)$bytes=hpm_pdf($bytes,$page['width'],$page['height'],$page['kind']==='letter-portrait'?612:792,$page['kind']==='letter-portrait'?792:612);
        $files['page-'.$id.'.'.$extension]=$bytes;$metadata[$id]=array_merge(array_intersect_key($page,array_flip(['id','name','kind','width','height'])),['extension'=>$extension]);
    }
    if($pixels>96000000)throw new InvalidArgumentException('The combined added pages exceed the 96-million-pixel publication limit.');
    if($errors)throw new InvalidArgumentException(implode("; ",$errors));return ['files'=>$files,'metadata'=>$metadata];
}
/** Public read-only published page access; no draft fallback and no changes to old TV bindings. */
function hpm_published_page_asset(string $menu_id,string $page_id): ?array {
    if(sanitize_key($menu_id)!==$menu_id||sanitize_key($page_id)!==$page_id)return null;
    $post=hpm_menu_post($menu_id);if($post&&$post->post_status==='trash')return null;$state=maybe_unserialize(hpm_raw_state());$history=$state['history'][$menu_id]??[];$revision=end($history);$page=$revision['pages'][$page_id]??null;if(!$page)return null;
    $path=trailingslashit(wp_get_upload_dir()['basedir']).'hpm-revisions/'.$revision['key'].'.page-'.$page_id.'.'.$page['extension'];if(!is_readable($path))return null;
    return array_merge($page,['menu_id'=>$menu_id,'revision'=>$revision['id'],'path'=>$path,'mime_type'=>$page['extension']==='pdf'?'application/pdf':'image/png','hivertise_compatible'=>$page['extension']==='png'&&in_array([$page['width'],$page['height']],[[1920,1080],[1080,1920]],true)]);
}
add_action('template_redirect',function(){
    if(!isset($_GET['hpm_menu'],$_GET['hpm_page']))return;$menu=is_string($_GET['hpm_menu'])?sanitize_key(wp_unslash($_GET['hpm_menu'])):'';$id=is_string($_GET['hpm_page'])?sanitize_key(wp_unslash($_GET['hpm_page'])):'';$state=maybe_unserialize(hpm_raw_state());$post=hpm_menu_post($menu);$history=$post&&$post->post_status==='trash'?[]:($state['history'][$menu]??[]);$revision=end($history);
    if(isset($_GET['hpm_revision'])){$wanted=is_string($_GET['hpm_revision'])?wp_unslash($_GET['hpm_revision']):'';$revision=array_column($history,null,'id')[$wanted]??null;}
    $page=$revision['pages'][$id]??null;$path=$page?trailingslashit(wp_get_upload_dir()['basedir']).'hpm-revisions/'.$revision['key'].'.page-'.$id.'.'.$page['extension']:'';nocache_headers();header('X-Content-Type-Options: nosniff');
    if(!$page||!is_readable($path)){status_header(404);exit;}header('Content-Type: '.($page['extension']==='pdf'?'application/pdf':'image/png'));header('Content-Disposition: inline; filename="'.sanitize_file_name($menu.'-'.$id.'-'.$revision['id'].'.'.$page['extension']).'"');header('X-Menu-Revision: '.$revision['id']);header('Content-Length: '.filesize($path));if(($_SERVER['REQUEST_METHOD']??'')!=='HEAD')readfile($path);exit;
},-1);
