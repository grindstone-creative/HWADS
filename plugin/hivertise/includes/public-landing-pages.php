<?php
if (!defined('ABSPATH')) { exit; }
/** Public company, location and advertiser pages reached from an ad landing logo. */
final class HPADS_Public_Landing_Pages {
    static function init() { add_action('template_redirect',[__CLASS__,'route'],0); }
    static function fields($kind,$data) {
        echo '<hr><h3>Public landing page</h3><p class="description">These details appear on the Hivertise page opened from an ad landing page logo. Contact email is never shown publicly.</p>';
        echo '<p><label><strong>Public description</strong><br><textarea class="large-text" rows="5" name="public_description">'.esc_textarea($data['public_description']??'').'</textarea></label></p>';
        HPADS_Admin::field('Logo link to a third-party website (optional)','landing_website_url',$data['landing_website_url']??'','url','When set, clicking this logo opens your website instead of its Hivertise page. Leave blank to use the Hivertise page below.');
        if($kind==='location'){
            echo '<input type="hidden" name="show_public_address" value="0">';
            HPADS_Admin::check('Show this location address on its public page','show_public_address',$data['show_public_address']??false);
            echo '<p><label><strong>When someone clicks the logo</strong><br><select name="landing_page_scope">';
            foreach(['location'=>"This location's Hivertise page",'company'=>"Parent company's Hivertise page"] as $value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($data['landing_page_scope']??'location',$value,false).'>'.esc_html($label).'</option>';
            echo '</select></label><br><span class="description">The third-party website above takes priority when set.</span></p>';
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
    static function route() {
        $found=[];foreach(['company','location','advertiser'] as $kind){$key='adpoc_'.$kind.'_page';if(isset($_GET[$key]))$found[]=[$kind,absint($_GET[$key])];}
        if(count($found)!==1||!$found[0][1])return;
        [$kind,$id]=$found[0];$record=HPADS_Core::get($id,$kind);$post_id=HPADS_Storage::post_id($id);$post_status=$post_id?get_post_status($post_id):false;
        if(!$record||!$post_id||$post_status!=='publish'){status_header(404);nocache_headers();wp_die('This page is unavailable.','Hivertise',['response'=>404]);}
        nocache_headers();header('X-Robots-Tag: noindex, follow');status_header(200);
        $logo='';if($kind==='advertiser'&&HPADS_Branding::mode($record['data'],'branding_attachment_id')==='custom')$logo=HPADS_Branding::image((int)($record['data']['branding_attachment_id']??0),'advertiser',$record['title']);
        if($kind==='location'){$company=HPADS_Core::get($record['parent_id'],'company');$brand=HPADS_Branding::payload($record);$logo=!empty($brand['url'])?$brand:null;}
        if($kind==='company'){
            if(HPADS_Branding::mode($record['data'],'branding_attachment_id')==='custom')$logo=HPADS_Branding::image((int)($record['data']['branding_attachment_id']??0),'company',$record['title']);
            if(!$logo){foreach(HPADS_Core::entity_ids('location') as $location_id){$candidate=HPADS_Core::get($location_id,'location');if($candidate&&(int)$candidate['parent_id']===$id&&get_post_status(HPADS_Storage::post_id($candidate['id']))==='publish'){$brand=HPADS_Branding::payload($candidate);if(!empty($brand['url'])){$logo=$brand;break;}}}}
        }
        get_header();echo '<main class="hpads-public-profile" style="max-width:960px;margin:3rem auto;padding:0 1.25rem;font:18px/1.6 system-ui,sans-serif">';
        if($logo&& !empty($logo['url']))echo '<img src="'.esc_url($logo['url']).'" alt="'.esc_attr($record['title']).'" style="display:block;max-width:min(100%,360px);max-height:150px;width:auto;height:auto;margin:0 auto 2rem">';
        echo '<h1>'.esc_html($record['title']).'</h1>';
        if($kind==='location'&&!empty($record['data']['show_public_address'])&&!empty($record['data']['address']))echo '<p>'.nl2br(esc_html($record['data']['address'])).'</p>';
        if(!empty($record['data']['public_description']))echo '<div class="hpads-public-description">'.wpautop(wp_kses_post($record['data']['public_description'])).'</div>';
        if($kind==='location'&&!empty($company))echo '<p><a href="'.esc_url(self::entity_url('company',$company['id'])).'">'.esc_html($company['title']).'</a></p>';
        if($kind==='company'){$locations=[];foreach(HPADS_Core::entity_ids('location') as $location_id){$candidate=HPADS_Core::get($location_id,'location');if($candidate&&(int)$candidate['parent_id']===$id&&get_post_status(HPADS_Storage::post_id($candidate['id']))==='publish')$locations[]=$candidate;}if($locations){echo '<h2>Locations</h2><ul>';foreach($locations as $l)echo '<li><a href="'.esc_url(self::entity_url('location',$l['id'])).'">'.esc_html($l['title']).'</a></li>';echo '</ul>';}}
        echo '</main>';get_footer();exit;
    }
}
