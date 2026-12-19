<?php
if (!defined('ABSPATH')) { exit; }
/** Local, aggregate-only dashboard presentation. No remote chart libraries or tracking requests. */
final class HPADS_Engagement_Widgets {
    const SOURCES=['box'=>['Hive device / TV','#2271b1'],'client'=>['Venue website','#008a20'],'third_party'=>['Third-party websites','#c27c00'],'unknown'=>['Unknown / unclassified','#787c82'],'local'=>['Legacy: HWADS-site referrer','#7958a5'],'remote'=>['Legacy: other-site referrer','#a63b70']];
    static function value($row,$metric) {
        if($metric==='screen_minutes')return ($row['elapsed_ms']??0)/60000;
        if(in_array($metric,['embed_impressions','embed_clicks'],true)){ $suffix=$metric==='embed_clicks'?'_clicks':'';$n=0;foreach(['client','third_party','unknown','local','remote'] as $source)$n+=$row[$source.$suffix]??0;return $n; }
        return $row[$metric]??0;
    }
    static function delta($current,$previous,$decimals=0) {
        $diff=$current-$previous;$sign=$diff>0?'+':($diff<0?'−':'');$amount=number_format_i18n(abs($diff),$decimals);
        if($previous==0)return $current==0?'No change · 0 vs 0':$sign.$amount.' · no baseline';
        $percent=100*$diff/$previous;return $sign.$amount.' ('.($percent>0?'+':($percent<0?'−':'')).number_format_i18n(abs($percent),1).'%)';
    }
    static function metric($data,$key) { return self::value($data['totals'],$key); }
    static function ready($data,$metric) { return in_array($metric,['plays','screen_minutes'],true)?$data['screen_ready']:(in_array($metric,['embed_impressions','embed_clicks'],true)?$data['web_ready']:$data['visit_ready']); }
    static function box($title,$html,$class='',$header='') {
        return '<section class="postbox hwads-engagement-panel '.$class.'"><div class="hwads-widget-heading"><h2 class="hndle">'.esc_html($title).'</h2>'.$header.'</div><div class="inside">'.$html.'</div></section>';
    }
    static function kpi($title,$key,$data,$compare=null,$decimals=0,$footer='') {
        $ready=self::ready($data,$key);$n=self::metric($data,$key);$html='<div class="hwads-engagement-value">'.esc_html(HPADS_Engagement::metric($n,$ready,$decimals)).'</div>';
        if($compare){$before=self::metric($compare,$key);$html.='<div class="hwads-widget-comparison">'.esc_html(($ready&&self::ready($compare,$key))?self::delta($n,$before,$decimals):'Comparison unavailable').'<span> vs comparison period</span></div>';}
        return self::box($title,$html.$footer,'hwads-widget-kpi');
    }
    static function compact($number) {
        if($number>=1000000)return number_format_i18n($number/1000000,1).'M';
        if($number>=10000)return number_format_i18n($number/1000,1).'k';
        return number_format_i18n($number);
    }
    static function ring($title,$data,$compare,$kind) {
        $ready=$kind==='qr'?$data['visit_ready']:$data['web_ready'];$keys=$kind==='qr'?['box','client','third_party','unknown']:['client','third_party','unknown','local','remote'];$rows=[];$total=0;
        foreach($keys as $source){$key=$kind==='qr'?'qr_'.$source:$source.($kind==='clicks'?'_clicks':'');$n=(int)($data['totals'][$key]??0);$rows[]=['source'=>$source,'key'=>$key,'n'=>$n];$total+=$n;}
        $stops=[];$legend='';$cursor=0;
        foreach($rows as $row){[$label,$color]=self::SOURCES[$row['source']];$percent=$total?100*$row['n']/$total:0;if($row['n']){$stops[]=$color.' '.round($cursor,5).'% '.round($cursor+$percent,5).'%';$cursor+=$percent;}
            $legend.='<li><span class="hwads-widget-swatch" style="background:'.$color.'" aria-hidden="true"></span><div><strong>'.esc_html($ready?number_format_i18n($percent,1).'%':'—').' '.esc_html($label).'</strong><span>'.esc_html(HPADS_Engagement::metric($row['n'],$ready)).' '.esc_html($kind==='qr'?'arrivals':($kind==='clicks'?'ad clicks':'impressions')).'</span>';
            if($compare)$legend.='<span class="hwads-widget-comparison">'.esc_html($ready?self::delta($row['n'],$compare['totals'][$row['key']]??0):'Unavailable').' vs comparison</span>';
            $legend.='</div></li>';
        }
        $fill=$ready&&$total?'conic-gradient('.implode(',',$stops).')':'#dcdcde';$unit=$kind==='qr'?'QR arrivals':($kind==='clicks'?'Embedded-ad clicks':'Embed impressions');
        $html='<div class="hwads-widget-distribution"><div class="hwads-widget-ring" style="background:'.$fill.'" role="img" aria-label="'.esc_attr($ready?$title.': '.number_format_i18n($total).' total. Values appear in the adjacent legend.':$title.' unavailable.').'"><div><strong>'.esc_html($ready?self::compact($total):'—').'</strong><span>'.esc_html($unit).'</span></div></div><ul class="hwads-widget-legend">'.$legend.'</ul></div>';
        if(!$ready)$html.='<p class="description">Storage unavailable; these values are not zero.</p>';elseif(!$total)$html.='<p class="description">No recorded '.esc_html(strtolower($unit)).' in this range.</p>';
        return self::box($title,$html,'hwads-widget-source');
    }
    static function series($data,$bucket) {
        $out=[];foreach($data[$bucket] as $label=>$row){$p=['label'=>(string)$label];foreach(['qr','landing','landing_link','landing_clicks','embed_impressions','embed_clicks','plays','screen_minutes'] as $key)$p[$key]=self::value($row,$key);$out[]=$p;}return $out;
    }
    static function chart($bucket) {
        $hourly=$bucket==='hourly';$title=$hourly?'Activity by time of day':'Activity over time';$options=['qr'=>'Total QR arrivals','landing'=>'Landing-page loads','landing_clicks'=>'Landing-page link clicks','embed_impressions'=>'Embed impressions','embed_clicks'=>'Embedded-ad clicks'];if(!$hourly)$options+=['plays'=>'Plays','screen_minutes'=>'Screen-minutes'];
        $select='<label class="screen-reader-text" for="hwads-chart-'.$bucket.'">Metric for '.esc_html(strtolower($title)).'</label><select id="hwads-chart-'.$bucket.'" data-chart-select aria-label="'.esc_attr('Metric for '.strtolower($title)).'">';foreach($options as $value=>$label)$select.='<option value="'.$value.'">'.esc_html($label).'</option>';$select.='</select>';
        $html='<div data-chart-canvas class="hwads-widget-chart"><p class="description">Charts require JavaScript. Exact values are available below.</p></div><p data-chart-summary class="description" aria-live="polite"></p><details class="hwads-widget-exact"><summary>View exact values</summary><div class="hwads-engagement-tablewrap"><table class="widefat striped"><thead data-chart-head></thead><tbody data-chart-rows></tbody></table></div></details>';
        if($hourly)$html.='<p class="description">Grouped by event time in '.esc_html(wp_timezone_string()).'. All dates in each selected period are included. Hours with no recorded events show zero.</p>';
        else $html.='<p class="description">Playback uses the date the play started; QR and click activity uses the recorded event date. When comparing, days align by position within each period.</p>';
        return '<section class="postbox hwads-engagement-panel hwads-widget-trend" data-engagement-chart="'.$bucket.'"><div class="hwads-widget-heading"><h2 class="hndle">'.esc_html($title).'</h2>'.$select.'</div><div class="inside">'.$html.'</div></section>';
    }
    static function embed_table($data,$compare) {
        $html='<table class="widefat striped"><thead><tr><th>Embed source</th><th>Impressions</th><th>Ad clicks</th><th>CTR</th></tr></thead><tbody>';
        foreach(['client'=>'Venue website','third_party'=>'Third-party websites'] as $key=>$label){$t=$data['totals'];$rate=$data['web_ready']&&$t[$key]>0?number_format_i18n(100*$t[$key.'_clicks']/$t[$key],1).'%':'—';$html.='<tr><td>'.esc_html($label).'</td>';foreach([$key,$key.'_clicks'] as $metric){$html.='<td>'.esc_html(HPADS_Engagement::metric($t[$metric],$data['web_ready']));if($compare)$html.='<small class="hwads-widget-comparison">'.esc_html($data['web_ready']?self::delta($t[$metric],$compare['totals'][$metric]):'Unavailable').'</small>';$html.='</td>';}$html.='<td>'.esc_html($rate).'</td></tr>';}
        return self::box('Website embed activity',$html.'</tbody></table><p class="description">CTR is embedded-ad clicks ÷ impressions. Sources follow issued embed codes, not visitor identity.</p>','hwads-widget-embed-table');
    }
    static function render($data,$f,$compare=null) {
        if (empty($f['placement']) || empty($data['has_album'])) {
            echo '<div class="hwads-engagement-kpis">';foreach(['Plays'=>'plays','Screen-minutes'=>'screen_minutes','Total QR arrivals'=>'qr','Landing-page link clicks'=>'landing_clicks'] as $title=>$metric)echo self::kpi($title,$metric,$data,$compare,$metric==='screen_minutes'?1:0);echo '</div>';
        }
        if($compare){$days=function($a,$b){return (int)(new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days+1;};echo '<p class="hwads-widget-periods"><strong>Current:</strong> '.esc_html($f['from'].' – '.$f['to']).' ('.$days($f['from'],$f['to']).' days) <span>vs</span> <strong>Comparison:</strong> '.esc_html($f['compare_from'].' – '.$f['compare_to']).' ('.$days($f['compare_from'],$f['compare_to']).' days). Changes compare period totals, not daily averages.</p>';}
        $landing=empty($f['placement']) || empty($data['has_album'])?self::kpi('Landing-page loads','landing',$data,$compare):'';
        echo '<div class="hwads-widget-columns"><div class="hwads-widget-column">'.self::ring('QR arrivals by source',$data,$compare,'qr').self::embed_table($data,$compare).'<div class="hwads-widget-landing">'.$landing.'</div></div><div class="hwads-widget-column hwads-widget-center">'.self::chart('daily').self::chart('hourly').'</div><div class="hwads-widget-column">'.self::ring('Embed impressions by source',$data,$compare,'impressions').self::ring('Embedded-ad clicks by source',$data,$compare,'clicks').'</div></div>';
        $payload=['daily'=>self::series($data,'daily'),'hourly'=>self::series($data,'hourly'),'comparison_daily'=>$compare?self::series($compare,'daily'):null,'comparison_hourly'=>$compare?self::series($compare,'hourly'):null,'ready'=>['screen'=>$data['screen_ready'],'web'=>$data['web_ready'],'visit'=>$data['visit_ready']],'timezone'=>wp_timezone_string()];
        echo '<script type="application/json" id="hwads-engagement-charts">'.wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
    }
}
