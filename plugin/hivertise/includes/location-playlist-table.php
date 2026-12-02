<?php
if (!defined('ABSPATH')) { exit; }
/** One WordPress list for screen and website playlists in a venue/location. */
final class HIVE_Location_Playlist_Table extends WP_List_Table {
    private $venue;
    private $location;
    function __construct($venue,$location) { $this->venue=$venue;$this->location=$location;parent::__construct(['singular'=>'playlist','plural'=>'playlists','ajax'=>false]); }
    function get_columns() { return ['name'=>'Name','kind'=>'Type','published'=>'Current version published','owner'=>'Location','state'=>'Hivertise status','date'=>'Created']; }
    protected function get_sortable_columns() { return ['name'=>['title',false],'published'=>['published',true],'date'=>['date',true]]; }
    function prepare_items() {
        $rows=[];
        foreach(HPADS_Core::all('playlist') as $record){
            $l=HPADS_Core::get($record['parent_id'],'location');
            if(!$l || (int)$l['parent_id']!==(int)$this->venue['id'] || ($this->location && (int)$l['id']!==(int)$this->location['id']) || !HPADS_Core::can($record))continue;
            $post=get_post(HPADS_Storage::post_id($record['id']));if(!$post||$post->post_status==='trash')continue;
            $manifest=!empty($record['data']['published_version'])?HPADS_Core::version($record['data']['published_version']):null;
            $rows[]=['record'=>$record,'post'=>$post,'title'=>$record['title'],'kind'=>'Screen','location'=>$l,'published'=>$manifest['published_at']??'','date'=>$post->post_date_gmt];
        }
        foreach(get_posts(['post_type'=>HPADS_Website_Playlists::TYPE,'posts_per_page'=>-1]) as $post){
            $record=HPADS_Website_Playlists::record($post->ID);if(!$record || !HPADS_Website_Playlists::manage($record['location']))continue;
            $l=HPADS_Core::get($record['location'],'location');
            if(!$l || (int)$l['parent_id']!==(int)$this->venue['id'] || ($this->location && (int)$l['id']!==(int)$this->location['id']))continue;
            $rows[]=['record'=>$record,'post'=>$post,'title'=>$record['title'],'kind'=>'Website','location'=>$l,'published'=>$post->post_modified_gmt,'date'=>$post->post_date_gmt];
        }
        $search=sanitize_text_field(wp_unslash($_GET['s']??''));
        if($search!=='')$rows=array_values(array_filter($rows,function($row)use($search){return stripos($row['title'],$search)!==false;}));
        $sort=in_array($_GET['orderby']??'', ['title','published','date'],true)?$_GET['orderby']:'title';$direction=($_GET['order']??'asc')==='desc'?-1:1;
        usort($rows,function($a,$b)use($sort,$direction){return $direction*strnatcasecmp($a[$sort],$b[$sort]);});
        $this->_column_headers=[$this->get_columns(),[],$this->get_sortable_columns(),'name'];
        $total=count($rows);$this->set_pagination_args(['total_items'=>$total,'per_page'=>20]);$this->items=array_slice($rows,($this->get_pagenum()-1)*20,20);
    }
    function column_name($row) {
        $record=$row['record'];$url=$row['kind']==='Website'?HPADS_Website_Playlists::page_url(['id'=>$record['id']]):HPADS_Admin::url('playlist',$record['id']);
        $actions=$row['kind']==='Website'?['edit'=>'<a href="'.esc_url($url).'">Edit</a>']:apply_filters('post_row_actions',[], $row['post']);
        return '<strong><a class="row-title" href="'.esc_url($url).'">'.esc_html($row['title']).'</a></strong>'.$this->row_actions($actions);
    }
    function column_default($row,$column) {
        if($column==='kind')return esc_html($row['kind']);
        if($column==='owner')return esc_html($row['location']['title']);
        if($column==='state')return $row['kind']==='Website'?'Published':(!empty($row['record']['data']['published_version'])?'Published':'Draft');
        if(in_array($column,['published','date'],true))return $row[$column]?esc_html(HPADS_Core::display_datetime(strtotime($row[$column].' UTC'),true)):'Never published';
        return '';
    }
    function no_items() { echo 'No playlists at this location.'; }
}
