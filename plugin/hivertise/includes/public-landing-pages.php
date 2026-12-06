<?php
if (!defined('ABSPATH')) { exit; }
/** Public company, location and advertiser pages reached from an ad landing logo. */
final class HPADS_Public_Landing_Pages {
    static function init() {
        add_filter('query_vars',[__CLASS__,'query_vars']);
        add_filter('request',[__CLASS__,'resolve_request'],1);
        add_filter('the_content',[__CLASS__,'filter_content'],20);
        add_filter('get_sample_permalink_html',[__CLASS__,'hide_internal_permalink'],10,5);
        add_action('template_redirect',[__CLASS__,'route'],0);
        add_shortcode('hivertise_profile_content',[__CLASS__,'shortcode_content']);
        add_shortcode('hivertise_profile_logo',[__CLASS__,'shortcode_logo']);
        add_shortcode('hivertise_profile_title',[__CLASS__,'shortcode_title']);
        add_shortcode('hivertise_profile_description',[__CLASS__,'shortcode_description']);
        add_shortcode('hivertise_profile_address',[__CLASS__,'shortcode_address']);
        add_shortcode('hivertise_profile_locations',[__CLASS__,'shortcode_locations']);
    }
    static function query_vars($vars) { return array_values(array_unique(array_merge($vars,['adpoc_company_page','adpoc_location_page','adpoc_advertiser_page']))); }
    static function hide_internal_permalink($html,$post_id,$new_title=null,$new_slug=null,$post=null) { return in_array(get_post_type($post_id),['hpads_venue','hpads_location'],true)?'':$html; }
    static function fields($kind,$data,$id=0) {
        echo '<hr><h3>Public landing page</h3><p class="description">These details appear on the Hivertise page opened from an ad landing page logo. Contact email is never shown publicly.</p>';
        if(in_array($kind,['company','location'],true)&&$id)echo '<p><a class="button" href="'.esc_url(self::entity_url($kind,$id)).'" target="_blank" rel="noopener">View Hivertise page</a></p>';
        echo '<p><label><strong>Public description</strong><br><textarea class="large-text" rows="5" name="public_description">'.esc_textarea($data['public_description']??'').'</textarea></label></p>';
        HPADS_Admin::field('Logo link to a third-party website (optional)','landing_website_url',$data['landing_website_url']??'','url','When set, clicking this logo opens your website instead of its Hivertise page. Leave blank to use the Hivertise page below.');
        if($kind==='location'){
            echo '<input type="hidden" name="show_public_address" value="0">';
            HPADS_Admin::check('Show this location address on its public page','show_public_address',$data['show_public_address']??false);
            echo '<p><label><strong>When someone clicks the logo</strong><br><select name="landing_page_scope">';
            foreach(['location'=>"This location's Hivertise page",'company'=>"Parent company's Hivertise page"] as $value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($data['landing_page_scope']??'location',$value,false).'>'.esc_html($label).'</option>';
            echo '</select></label><br><span class="description">The third-party website above takes priority when set.</span></p>';
        }
        if(in_array($kind,['company','location'],true)){
            echo '<div class="notice notice-info inline"><p><strong>Design this page with Divi</strong><br>In Divi → Theme Builder, create a template for the Hivertise '.($kind==='company'?'Venues':'Locations').' post type. Add a Post Title and Post Content module. The content includes the logo, public description, any address allowed to show publicly, and (for companies) their locations. For a custom layout, use Text modules with <code>[hivertise_profile_logo]</code>, <code>[hivertise_profile_title]</code>, and <code>[hivertise_profile_description]</code>'.($kind==='location'?' plus <code>[hivertise_profile_address]</code>':' plus <code>[hivertise_profile_locations]</code> for the company’s locations').'. Or use <code>[hivertise_profile_content]</code> by itself for the complete profile in one module.</p></div>';
        }
    }
    static function save_fields($kind,$in,$data) {
        if(!in_array($kind,['company','location','advertiser'],true))return $data;
        if(array_key_exists('public_description',$in))$data['public_description']=wp_kses_post((string)$in['public_description']);
        if(array_key_exists('landing_website_url',$in)){
            $raw=trim((string)$in['landing_website_url']);$url=$raw===''?'':esc_url_raw($raw,['http','https']);
            $parts=$url?wp_parse_url($url):false;
            if($raw!==''&&(!$url||!is_array($parts)||empty($parts['scheme'])||empty($parts['host'])||!in_array(strtolower($parts['scheme']),['http','https'],true)))return HPADS_Core::error('Enter a complete http or https website URL for the logo link.');
            $data['landing_website_url']=$url;
        }
        if($kind==='location'&&array_key_exists('landing_page_scope',$in)){
            $scope=sanitize_key($in['landing_page_scope']);if(!in_array($scope,['location','company'],true))return HPADS_Core::error('Choose the company page or this location page.');$data['landing_page_scope']=$scope;
        }
        if($kind==='location'&&array_key_exists('show_public_address',$in))$data['show_public_address']=!empty($in['show_public_address']);
        return $data;
    }
    static function logo($item) {
        $landing=$item['landing']??[];if(!($landing['show_logo']??true))return '';
        $owner_type=sanitize_key($item['owner_type']??'');$owner_id=absint($item['owner_id']??0);$location=HPADS_Core::get(absint($item['location_id']??0),'location');
        if((!$owner_type||!$owner_id||!$location)&&!empty($item['placement_id'])){
            $placement=HPADS_Core::get(absint($item['placement_id']),'creative');
            if($placement){[$fallback_type,$fallback_owner]=HPADS_Workflow::owner_ref($placement);$owner_type=$owner_type?:$fallback_type;$owner_id=$owner_id?:$fallback_owner;$playlist=HPADS_Core::get($placement['data']['rotation_id']??0,'playlist');$location=$location?:HPADS_Core::get($playlist['parent_id']??($placement['data']['locations'][0]??0),'location');}
        }
        $owner=$owner_id?HPADS_Core::get($owner_id,$owner_type):null;if(!$owner||!in_array($owner_type,['company','advertiser'],true))return '';
        $image=null;$target='';
        if($owner_type==='advertiser'){
            if(HPADS_Branding::mode($owner['data'],'branding_attachment_id')==='custom')$image=HPADS_Branding::image((int)($owner['data']['branding_attachment_id']??0),'advertiser',$owner['title']);
            $target=self::entity_url('advertiser',$owner_id);
            $external=$owner['data']['landing_website_url']??'';$target=$external?:$target;
        }else{
            if(!$location||HPADS_Core::company($location)!==$owner_id)return '';
            $resolved=HPADS_Branding::payload($location);$image=!empty($resolved['url'])?$resolved:null;
            $company_url=$owner['data']['landing_website_url']??'';$location_url=$location['data']['landing_website_url']??'';
            $target=$location_url?:$company_url;
            if(!$target){$scope=($location['data']['landing_page_scope']??'location')==='company'?'company':'location';$target=self::entity_url($scope,$scope==='company'?$owner_id:(int)$location['id']);}
        }
        if(!$image||empty($image['url'])||!$target)return '';
        return '<div class="hpads-landing-brand"><a href="'.esc_url($target).'" aria-label="Visit '.esc_attr($owner['title']).'"><img src="'.esc_url($image['url']).'" alt="'.esc_attr($owner['title']).'" style="display:block;max-width:min(100%,320px);max-height:120px;width:auto;height:auto;margin:0 auto 1.25rem"></a></div>';
    }
    static function entity_url($kind,$id) { return HIVE_URLs::query(['adpoc_'.$kind.'_page'=>(int)$id],home_url('/')); }
    static function requested_profile() {
        $found=[];foreach(['company','location','advertiser'] as $kind){$key='adpoc_'.$kind.'_page';if(isset($_GET[$key]))$found[]=[$kind,absint($_GET[$key])];}
        return count($found)===1&&$found[0][1]?[$found[0][0],$found[0][1]]:null;
    }
    static function resolve_request($vars) {
        $requested=self::requested_profile();if(!$requested)return $vars;
        [$kind,$id]=$requested;if(!in_array($kind,['company','location'],true))return $vars;
        $record=HPADS_Core::get($id,$kind);$post_id=HPADS_Storage::post_id($id);
        if(!$record||!$post_id||get_post_status($post_id)!=='publish')return $vars;
        $post=get_post($post_id);if(!$post||!in_array($post->post_type,['hpads_venue','hpads_location','hpads_advertiser'],true))return $vars;
        $vars['p']=$post_id;$vars['post_type']=$post->post_type;unset($vars['name'],$vars['pagename'],$vars['page_id']);
        return $vars;
    }
    static function route() {
        $requested=self::requested_profile();if(!$requested)return;
        [$kind,$id]=$requested;$record=HPADS_Core::get($id,$kind);$post_id=HPADS_Storage::post_id($id);
        if(!$record||!$post_id||get_post_status($post_id)!=='publish'){status_header(404);nocache_headers();wp_die('This page is unavailable.','Hivertise',['response'=>404]);}
        if($kind==='advertiser'){
            nocache_headers();header('X-Robots-Tag: noindex, follow');status_header(200);
            $logo=HPADS_Branding::mode($record['data'],'branding_attachment_id')==='custom'?HPADS_Branding::image((int)($record['data']['branding_attachment_id']??0),'advertiser',$record['title']):null;
            get_header();echo '<main class="hpads-public-profile" style="max-width:960px;margin:3rem auto;padding:0 1.25rem;font:18px/1.6 system-ui,sans-serif">';
            if($logo&&!empty($logo['url']))echo '<img src="'.esc_url($logo['url']).'" alt="'.esc_attr($record['title']).'" style="display:block;max-width:min(100%,360px);max-height:150px;width:auto;height:auto;margin:0 auto 2rem">';
            echo '<h1>'.esc_html($record['title']).'</h1>';if(!empty($record['data']['public_description']))echo '<div class="hpads-public-description">'.wpautop(wp_kses_post($record['data']['public_description'])).'</div>';echo '</main>';get_footer();exit;
        }
        nocache_headers();header('X-Robots-Tag: noindex, follow');
    }
    static function current_record($post=null) {
        $post_id=0;
        if(class_exists('ET_Post_Stack')&&is_callable(['ET_Post_Stack','get_main_post_id']))$post_id=absint(ET_Post_Stack::get_main_post_id());
        if(!$post_id&&function_exists('get_queried_object_id'))$post_id=absint(get_queried_object_id());
        $post=$post_id?get_post($post_id):($post?:($GLOBALS['post']??null));if(!$post||!in_array($post->post_type??'', ['hpads_venue','hpads_location'],true))return null;
        $record=HPADS_Post_Types::record((int)$post->ID);if(!$record||!in_array($record['kind'],['company','location'],true)||get_post_status($post->ID)!=='publish')return null;
        return $record;
    }
    static function filter_content($content) {
        if(is_admin())return $content;$record=self::current_record();
        return $record?self::profile_content($record):$content;
    }
    static function shortcode_record() {
        return self::current_record();
    }
    static function shortcode_content() { $r=self::shortcode_record();return $r?self::profile_content($r,true):''; }
    static function shortcode_title() { $r=self::shortcode_record();return $r?esc_html($r['title']):''; }
    static function shortcode_description() { $r=self::shortcode_record();return $r&&!empty($r['data']['public_description'])?wpautop(wp_kses_post($r['data']['public_description'])):''; }
    static function shortcode_address() { $r=self::shortcode_record();return $r&&$r['kind']==='location'&&!empty($r['data']['show_public_address'])&&!empty($r['data']['address'])?'<div class="hpads-public-address">'.nl2br(esc_html($r['data']['address'])).'</div>':''; }
    static function shortcode_logo() { $r=self::shortcode_record();$logo=$r?self::profile_logo($r):null;return $logo?'<img class="hpads-profile-logo" src="'.esc_url($logo['url']).'" alt="'.esc_attr($r['title']).'" style="display:block;max-width:100%;max-height:150px;width:auto;height:auto">':''; }
    static function shortcode_locations() { $r=self::shortcode_record();return $r&&$r['kind']==='company'?self::company_locations($r):''; }
    static function profile_content($record,$include_title=false) {
        $logo=self::profile_logo($record);$html='<div class="hpads-public-profile">';
        if($logo)$html.='<div class="hpads-public-profile-logo">'.self::shortcode_logo_for($record,$logo).'</div>';
        if($include_title)$html.='<h1 class="hpads-public-profile-title">'.esc_html($record['title']).'</h1>';
        if($record['kind']==='location'&&!empty($record['data']['show_public_address'])&&!empty($record['data']['address']))$html.=self::shortcode_address_for($record);
        if(!empty($record['data']['public_description']))$html.='<div class="hpads-public-description">'.wpautop(wp_kses_post($record['data']['public_description'])).'</div>';
        if($record['kind']==='location'){$company=HPADS_Core::get($record['parent_id'],'company');if($company)$html.='<p class="hpads-public-company"><a href="'.esc_url(self::entity_url('company',$company['id'])).'">'.esc_html($company['title']).'</a></p>';}
        if($record['kind']==='company')$html.=self::company_locations($record);
        return $html.'</div>';
    }
    static function shortcode_logo_for($record,$logo) { return '<img class="hpads-profile-logo" src="'.esc_url($logo['url']).'" alt="'.esc_attr($record['title']).'">'; }
    static function shortcode_address_for($record) { return '<div class="hpads-public-address">'.nl2br(esc_html($record['data']['address'])).'</div>'; }
    static function profile_logo($record) {
        $id=(int)$record['id'];$kind=$record['kind'];$logo=null;
        if($kind==='location'){$brand=HPADS_Branding::payload($record);$logo=!empty($brand['url'])?$brand:null;}
        if($kind==='company'){
            if(HPADS_Branding::mode($record['data'],'branding_attachment_id')==='custom')$logo=HPADS_Branding::image((int)($record['data']['branding_attachment_id']??0),'company',$record['title']);
            if(!$logo){foreach(HPADS_Core::entity_ids('location') as $location_id){$candidate=HPADS_Core::get($location_id,'location');if($candidate&&(int)$candidate['parent_id']===$id&&get_post_status(HPADS_Storage::post_id($candidate['id']))==='publish'){$brand=HPADS_Branding::payload($candidate);if(!empty($brand['url'])){$logo=$brand;break;}}}}
        }
        return $logo;
    }
    static function company_locations($record) {
        $locations=[];foreach(HPADS_Core::entity_ids('location') as $location_id){$candidate=HPADS_Core::get($location_id,'location');if($candidate&&(int)$candidate['parent_id']===(int)$record['id']&&get_post_status(HPADS_Storage::post_id($candidate['id']))==='publish')$locations[]=$candidate;}
        if(!$locations)return '';$html='<div class="hpads-public-locations"><h2>Locations</h2><ul>';foreach($locations as $l)$html.='<li><a href="'.esc_url(self::entity_url('location',$l['id'])).'">'.esc_html($l['title']).'</a></li>';return $html.'</ul></div>';
    }
}
