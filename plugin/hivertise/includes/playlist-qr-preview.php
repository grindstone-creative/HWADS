<?php
if(!defined('ABSPATH'))exit;
/** Add presentation-only QR URLs without changing approval/publication snapshots. */
final class HPADS_Playlist_QR_Preview {
    static function item($item,$published){
        if(!$item||empty($item['qr_enabled']))return $item;
        unset($item['qr_url']);$id=(int)($item['placement_id']??0);
        foreach($published['items']??[] as $live){
            if((int)($live['placement_id']??0)===$id&&(int)($live['placement_revision']??0)===(int)($item['placement_revision']??0)&&($live['sha256']??'')===($item['sha256']??'')&&!empty($live['qr_enabled'])&&!empty($live['qr_url'])){
                $item['qr_url']=$live['qr_url'];$item['qr_preview_only']=false;return $item;
            }
        }
        $item['qr_url']=HPADS_Placements::preview_url($id);$item['qr_preview_only']=true;return $item;
    }
}
