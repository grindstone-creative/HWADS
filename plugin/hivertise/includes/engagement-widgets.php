<?php
if (!defined('ABSPATH')) { exit; }
/** Local, aggregate-only dashboard presentation. No remote chart libraries or tracking requests. */
final class HPADS_Engagement_Widgets {
    const RANKS=['plays'=>'Plays','screen_minutes'=>'Screen-minutes','embed_impressions'=>'Website impressions',
        'embed_clicks'=>'Website ad clicks','qr'=>'QR arrivals','landing'=>'Landing-page loads','landing_clicks'=>'Landing-page link clicks'];
    const SOURCES=['box'=>['Hivertise Box / TV','#2271b1'],'client'=>['Venue website','#008a20'],'third_party'=>['Third-party websites','#c27c00'],'unknown'=>['Unknown / unclassified','#787c82'],'local'=>['Legacy: HWADS-site referrer','#7958a5'],'remote'=>['Legacy: other-site referrer','#a63b70']];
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
            $legend.='<li><span class="hwads-widget-swatch" style="background:'.$color.'" aria-hidden="true"></span><div><strong>'.esc_html($ready?number_format_i18n($percent,1).'%':'—').' '.esc_html($label).'</strong><span>'.esc_html(HPADS_Engagement::metric($row['n'],$ready)).' '.esc_html($kind==='qr'?($row['n']===1?'arrival':'arrivals'):($kind==='clicks'?($row['n']===1?'ad click':'ad clicks'):($row['n']===1?'impression':'impressions'))).'</span>';
            if($compare)$legend.='<span class="hwads-widget-comparison">'.esc_html($ready&&($kind==='qr'?$compare['visit_ready']:$compare['web_ready'])?self::delta($row['n'],$compare['totals'][$row['key']]??0):'Unavailable').' vs comparison</span>';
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
    static function chart($bucket,$default='qr') {
        $hourly=$bucket==='hourly';$title=$hourly?'Activity by time of day':'Activity over time';$options=['qr'=>'Total QR arrivals','landing'=>'Landing-page loads','landing_clicks'=>'Landing-page link clicks','embed_impressions'=>'Embed impressions','embed_clicks'=>'Embedded-ad clicks'];if(!$hourly)$options+=['plays'=>'Plays','screen_minutes'=>'Screen-minutes'];
        $select='<label class="screen-reader-text" for="hwads-chart-'.$bucket.'">Metric for '.esc_html(strtolower($title)).'</label><select id="hwads-chart-'.$bucket.'" data-chart-select aria-label="'.esc_attr('Metric for '.strtolower($title)).'">';foreach($options as $value=>$label)$select.='<option value="'.$value.'" '.selected($default,$value,false).'>'.esc_html($label).'</option>';$select.='</select>';
        $html='<div data-chart-canvas class="hwads-widget-chart"><p class="description">Activity charts require JavaScript.</p></div><p data-chart-summary class="description" aria-live="polite"></p><details class="hwads-widget-exact" hidden><summary>View exact values</summary><div class="hwads-engagement-tablewrap"><table class="widefat striped"><thead data-chart-head></thead><tbody data-chart-rows></tbody></table></div></details>';
        if($hourly)$html.='<p class="description">Grouped by event time in '.esc_html(wp_timezone_string()).'. All dates in each selected period are included. Hours with no recorded events show zero.</p>';
        else $html.='<p class="description">Playback uses the date the play started; QR and click activity uses the recorded event date. When comparing, days align by position within each period.</p>';
        return '<section class="postbox hwads-engagement-panel hwads-widget-trend" data-engagement-chart="'.$bucket.'"><div class="hwads-widget-heading"><h2 class="hndle">'.esc_html($title).'</h2>'.$select.'</div><div class="inside">'.$html.'</div></section>';
    }
    static function embed_table($data,$compare) {
        $html='<table class="widefat striped"><thead><tr><th>Embed source</th><th>Impressions</th><th>Ad clicks</th><th>CTR</th></tr></thead><tbody>';
        foreach(['client'=>'Venue website','third_party'=>'Third-party websites'] as $key=>$label){$t=$data['totals'];$rate=$data['web_ready']&&$t[$key]>0?number_format_i18n(100*$t[$key.'_clicks']/$t[$key],1).'%':'—';$html.='<tr><td>'.esc_html($label).'</td>';foreach([$key,$key.'_clicks'] as $metric){$html.='<td>'.esc_html(HPADS_Engagement::metric($t[$metric],$data['web_ready']));if($compare)$html.='<small class="hwads-widget-comparison">'.esc_html($data['web_ready']&&$compare['web_ready']?self::delta($t[$metric],$compare['totals'][$metric]):'Unavailable').'</small>';$html.='</td>';}$html.='<td>'.esc_html($rate).'</td></tr>';}
        return self::box('Website embed activity',$html.'</tbody></table><p class="description">CTR is embedded-ad clicks ÷ impressions. Sources follow issued embed codes, not visitor identity.</p>','hwads-widget-embed-table');
    }
    static function periods($f) {
        $days=static fn($a,$b)=>(int)(new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days+1;
        echo '<p class="hwads-widget-periods"><strong>Current:</strong> '.esc_html($f['from'].' – '.$f['to']).' ('.$days($f['from'],$f['to']).' days) ';
        echo '<span>vs</span> <strong>Comparison:</strong> '.esc_html($f['compare_from'].' – '.$f['compare_to']).' ('.$days($f['compare_from'],$f['compare_to']).' days). Changes compare period totals.</p>';
    }

    private static function score_rows($rows,$metric) {
        $scores=[];
        foreach ($rows as $row) {
            $score=self::value($row,$metric);
            if ($score>0) { $scores[]=[$score,$row['title'],(int)$row['id']]; }
        }
        usort($scores,static fn($a,$b)=>$b[0]<=>$a[0] ?: strcasecmp($a[1],$b[1]) ?: $a[2]<=>$b[2]);
        return array_slice($scores,0,5);
    }

    static function rankings($data,$f,$compare) {
        $choices=array_filter(self::RANKS,static function($metric)use($data,$f) {
            return self::ready($data,$metric) && (!$f['box'] || !in_array($metric,['embed_impressions','embed_clicks'],true));
        },ARRAY_FILTER_USE_KEY);
        if (!$choices) {
            return self::box('Performance by placement','<p>Reporting data is unavailable for this selection.</p>');
        }
        $metric=isset($choices[$f['rank']])?$f['rank']:array_key_first($choices);
        $header='<form method="get" class="hive-report-rank-filter" action="'.esc_url(admin_url('admin.php')).'">';
        foreach (['page'=>HPADS_Engagement::report_page()]+array_diff_key($f,['rank'=>1,'tab'=>1]) as $key=>$value) {
            $header.='<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
        }
        $header.='<input type="hidden" name="tab" value="overview"><label for="hive-rank-metric" class="screen-reader-text">Rank placements by</label><select name="rank" id="hive-rank-metric">';
        foreach ($choices as $key=>$label) {
            $header.='<option value="'.esc_attr($key).'" '.selected($metric,$key,false).'>'.esc_html($label).'</option>';
        }
        $header.='</select> <button class="button">Rank</button></form>';
        $rows=self::score_rows($data['rows'],$metric);
        $body='<p class="description">Top five placements by '.esc_html(strtolower($choices[$metric])).' in the selected period.</p>';
        if (!$rows) { return self::box('Performance by placement',$body.'<p>No matching activity in this period.</p>','hive-report-ranking',$header); }
        $tab=in_array($metric,['plays','screen_minutes'],true)?'playback':(in_array($metric,['embed_impressions','embed_clicks'],true)?'web':'visits');
        $max=$rows[0][0];
        $body.='<ol class="hive-report-rank-list">';
        foreach ($rows as [$value,$title,$id]) {
            $url=HPADS_Engagement::url($f,['placement'=>$id,'tab'=>$tab]);
            $decimals=$metric==='screen_minutes'?1:0;
            $body.='<li><div><a href="'.esc_url($url).'">'.esc_html($title).'</a><strong>'.esc_html(HPADS_Engagement::metric($value,true,$decimals)).'</strong></div>';
            $body.='<span class="hive-report-rank-bar" aria-hidden="true"><i style="width:'.esc_attr((string)round(100*$value/$max,2)).'%"></i></span>';
            if ($compare && self::ready($compare,$metric)) {
                $body.='<small class="hwads-widget-comparison">'.esc_html(self::delta($value,self::value($compare['rows'][$id]??[],$metric),$decimals)).' vs comparison</small>';
            }
            $body.='</li>';
        }
        return self::box('Performance by placement',$body.'</ol>','hive-report-ranking',$header);
    }

    private static function destinations($data) {
        $counts=[];
        foreach ($data['links'] as $placement=>$links) {
            $row=$data['rows'][$placement]??null;
            if (!$row) { continue; }
            foreach ($links as $detail) {
                $key=$placement."
".$detail['label']."
".$detail['url'];
                $counts[$key]??=['id'=>(int)$placement,'placement'=>$row['title'],'label'=>$detail['label'],'url'=>$detail['url'],'count'=>0];
                $counts[$key]['count']+=(int)$detail['count'];
            }
        }
        return $counts;
    }

    static function top_links($data,$f,$compare) {
        if (!$data['visit_ready']) { return self::box('Most-clicked links','<p>Link reporting is unavailable.</p>'); }
        $links=array_filter(self::destinations($data),static fn($link)=>$link['count']>0);
        if (!$links) { return self::box('Most-clicked links','<p>No landing-page link clicks in this period.</p>'); }
        $prior=$compare && $compare['visit_ready']?self::destinations($compare):null;
        uasort($links,static fn($a,$b)=>$b['count']<=>$a['count'] ?: strcasecmp($a['label'],$b['label']));
        $html='<p class="description">Top five links by clicks. Matching links on the same placement are combined across publications.</p><ol class="hive-report-rank-list hive-report-link-rank">';
        foreach (array_slice($links,0,5,true) as $key=>$link) {
            $url=HPADS_Engagement::url($f,['placement'=>$link['id'],'tab'=>'visits','link_details'=>$link['id']]).'#hwads-links-'.$link['id'];
            $html.='<li><div><a href="'.esc_url($url).'">'.esc_html($link['label']).'</a><strong>'.number_format_i18n($link['count']).'</strong></div>';
            $html.='<small class="hwads-link-destination">'.esc_html($link['placement'].($link['url']?' · '.$link['url']:'')).'</small>';
            if ($prior!==null) { $html.='<small class="hwads-widget-comparison">'.esc_html(self::delta($link['count'],$prior[$key]['count']??0)).' vs comparison</small>'; }
            $html.='</li>';
        }
        return self::box('Most-clicked links',$html.'</ol>','hive-report-ranking');
    }

    static function render($data,$f,$compare=null) {
        $metrics=['Plays'=>'plays','Website impressions'=>'embed_impressions','QR arrivals'=>'qr','Landing-page link clicks'=>'landing_clicks'];
        if ($f['box']) { $metrics=['Plays'=>'plays','Screen-minutes'=>'screen_minutes','QR arrivals'=>'qr','Landing-page link clicks'=>'landing_clicks']; }
        $widgets=[
            'totals'=>['Key totals',static function()use($metrics,$data,$compare) {
                echo '<div class="hwads-engagement-kpis">';
                foreach ($metrics as $title=>$metric) { echo self::kpi($title,$metric,$data,$compare,$metric==='screen_minutes'?1:0); }
                echo '</div>';
            }],
            'trend'=>['Activity over time',static fn()=>print(self::chart('daily',$data['totals']['plays']?'plays':'qr'))],
            'rankings'=>['Performance by placement',static fn()=>print(self::rankings($data,$f,$compare))],
            'top_links'=>['Most-clicked links',static fn()=>print(self::top_links($data,$f,$compare))],
            'hourly'=>['Activity by time of day',static fn()=>print('<details class="hive-report-more-chart"><summary>Activity by time of day</summary>'.self::chart('hourly').'</details>')],
        ];
        $visible=$widgets;
        if (!HPADS_Engagement::snapshot()) {
            $settings=HPADS_Dashboard_Layout::settings('engagement');
            HPADS_Dashboard_Layout::controls('engagement',$widgets,$settings,HPADS_Engagement::url($f,['tab'=>'overview']));
            $visible=HPADS_Dashboard_Layout::visible($widgets,$settings);
        }
        $positions=array_flip(array_keys($visible));
        $paired=isset($positions['rankings'],$positions['top_links']) && abs($positions['rankings']-$positions['top_links'])===1;
        echo '<div class="hive-overview-widgets">';
        foreach ($visible as $id=>[$label,$render]) {
            $half=$paired && in_array($id,['rankings','top_links'],true);
            echo '<div data-hive-widget="'.esc_attr($id).'"'.($half?' class="hive-overview-half"':'').'>';
            $render();
            echo '</div>';
        }
        echo '</div>';
        if (!$visible) { echo '<p class="hive-report-empty">Use Customize widgets to choose what appears in Overview.</p>'; }
        $payload=[
            'daily'=>self::series($data,'daily'),'hourly'=>self::series($data,'hourly'),
            'comparison_daily'=>$compare?self::series($compare,'daily'):null,'comparison_hourly'=>$compare?self::series($compare,'hourly'):null,
            'ready'=>['screen'=>$data['screen_ready'],'web'=>$data['web_ready']&&!$f['box'],'visit'=>$data['visit_ready']],
            'timezone'=>wp_timezone_string(),
        ];
        echo '<script type="application/json" id="hwads-engagement-charts">'.wp_json_encode($payload,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
    }
}
