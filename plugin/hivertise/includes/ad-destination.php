<?php
if(!defined('ABSPATH'))exit;
/** Resolve new-ad destinations from authorized context, never from company ownership alone. */
final class HPADS_Ad_Destination {
    static function choices($type,$owner){
        $out=[];foreach(HPADS_Workflow::eligible_locations($type,(int)$owner) as $l){
            if(HPADS_Core::can($l)&&HPADS_Ad_Slots::owner_location_allowed($type,(int)$owner,(int)$l['id']))$out[(int)$l['id']]=$l['title'];
        }return $out;
    }
    static function resolve($type,$owner,$ids=[],$context=[]){
        $choices=self::choices($type,$owner);$ids=HPADS_Core::ids($ids);
        if(!$ids&&!empty($context['rotation_id'])){
            $p=HPADS_Core::get(absint($context['rotation_id']),'playlist');
            if(!$p||!HPADS_Core::can($p))return HPADS_Core::error('Choose an accessible playlist destination.',403);
            $ids=[(int)$p['parent_id']];
        }
        if(!$ids&&!empty($context['location_id']))$ids=[absint($context['location_id'])];
        if(!$ids&&count($choices)===1)$ids=[(int)array_key_first($choices)];
        if(!$ids)return HPADS_Core::error('Choose a destination location before creating this ad.');
        foreach($ids as $id)if(!isset($choices[$id]))return HPADS_Core::error('This owner is not authorized for the selected location.',403);
        return $ids;
    }
    static function upload_choices(){
        $out=[];foreach(HPADS_Ads::owners(true) as $ref=>$label){[$type,$id]=explode(':',$ref);$out[$ref]=self::choices($type,(int)$id);}return $out;
    }
}
