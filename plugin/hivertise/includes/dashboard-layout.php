<?php
if (!defined('ABSPATH')) { exit; }

/** Personal layout preferences for the two Hivertise dashboards. */
final class HPADS_Dashboard_Layout {
    const WIDGETS=[
        'dashboard'=>['approvals','ad_work','sales','schedule','playlists','usb','boxes','updates','attention','ad_engagement','bookings','availability'],
        'engagement'=>['totals','trend','hourly','rankings','top_links'],
    ];

    static function init() {
        add_action('admin_post_hive_save_dashboard_layout',[self::class,'save']);
        add_action('admin_enqueue_scripts',static function() {
            if (!in_array($_GET['page']??'',['hpads-dashboard','hwads-engagement'],true)) { return; }
            wp_enqueue_style('hive-dashboard-layout',plugins_url('assets/dashboard-layout.css',HPADS_FILE),[],HPADS_VERSION);
            wp_enqueue_script('hive-dashboard-layout',plugins_url('assets/dashboard-layout.js',HPADS_FILE),[],HPADS_VERSION,true);
        });
    }

    private static function key($screen) { return 'hive_dashboard_layout_'.$screen; }

    static function settings($screen) {
        $defaults=['order'=>[],'hidden'=>[],'pinned'=>[]];
        if (!get_current_user_id() || HPADS_View_As::state()) { return $defaults; }
        $saved=get_user_meta(get_current_user_id(),self::key($screen),true);
        foreach ($defaults as $field=>$value) {
            if (is_array($saved[$field]??null)) {
                $defaults[$field]=array_values(array_intersect(array_filter($saved[$field],'is_string'),self::WIDGETS[$screen]));
            }
        }
        return $defaults;
    }

    static function visible($widgets,$settings) {
        $ordered=array_intersect_key(array_flip($settings['order']),$widgets);
        $keys=array_diff(array_keys($ordered+$widgets),$settings['hidden']);
        $keys=array_merge(array_intersect($keys,$settings['pinned']),array_diff($keys,$settings['pinned']));
        $visible=[];
        foreach ($keys as $key) { $visible[$key]=$widgets[$key]; }
        return $visible;
    }

    static function controls($screen,$widgets,$settings,$return_url) {
        if (!get_current_user_id() || HPADS_View_As::state() || !$widgets) { return; }
        $order=array_keys(array_intersect_key(array_flip($settings['order']),$widgets)+$widgets);
        echo '<details class="hive-layout-editor"><summary>Customize widgets</summary>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('hive_dashboard_layout_'.$screen);
        echo '<input type="hidden" name="action" value="hive_save_dashboard_layout">';
        echo '<input type="hidden" name="screen" value="'.esc_attr($screen).'"><input type="hidden" name="return_to" value="'.esc_attr($return_url).'">';
        echo '<p>Choose the widgets you see. Pinned widgets appear first in their group.</p>';
        $groups=[];
        foreach ($order as $id) { $groups[$widgets[$id][2]??0][]=$id; }
        ksort($groups);
        foreach ($groups as $column=>$ids) {
            if (count($groups)>1) { echo '<h3>'.($column===0?'Main column':'Side column').'</h3>'; }
            echo '<ul data-hive-widget-order>';
            foreach ($ids as $id) {
                $title=$widgets[$id][0];
                echo '<li><strong>'.esc_html($title).'</strong><input type="hidden" name="order[]" value="'.esc_attr($id).'">';
                echo '<label><input type="checkbox" name="shown[]" value="'.esc_attr($id).'"'.checked(!in_array($id,$settings['hidden'],true),true,false).' aria-label="'.esc_attr('Show '.$title).'"> Show</label>';
                echo '<label><input type="checkbox" name="pinned[]" value="'.esc_attr($id).'"'.checked(in_array($id,$settings['pinned'],true),true,false).' aria-label="'.esc_attr('Pin '.$title).'"> Pin</label>';
                echo '<button type="button" class="button" data-hive-widget-move="up" aria-label="'.esc_attr('Move '.$title.' up').'" hidden>↑</button>';
                echo '<button type="button" class="button" data-hive-widget-move="down" aria-label="'.esc_attr('Move '.$title.' down').'" hidden>↓</button></li>';
            }
            echo '</ul>';
        }
        echo '<button class="button button-primary" type="submit">Save layout</button> <button class="button" type="submit" name="reset" value="1">Restore defaults</button></form></details>';
    }

    private static function ids($key,$allowed) {
        $values=$_POST[$key]??[];
        return is_array($values)?array_values(array_unique(array_intersect(array_filter($values,'is_string'),$allowed))):[];
    }

    static function save() {
        $screen=$_POST['screen']??'';
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($screen) || !isset(self::WIDGETS[$screen]) ||
            !HPADS_Admin::can_section($screen) || HPADS_View_As::state()) {
            wp_die('Widget preferences are unavailable.', 'Hivertise',['response'=>403]);
        }
        check_admin_referer('hive_dashboard_layout_'.$screen);
        $user=get_current_user_id();
        if (!empty($_POST['reset'])) {
            delete_user_meta($user,self::key($screen));
        } else {
            $order=self::ids('order',self::WIDGETS[$screen]);
            $previous=self::settings($screen);
            $updated=[
                'order'=>array_merge($order,array_diff($previous['order'],$order)),
                'hidden'=>array_values(array_merge(array_diff($order,self::ids('shown',$order)),array_diff($previous['hidden'],$order))),
                'pinned'=>array_values(array_merge(self::ids('pinned',$order),array_diff($previous['pinned'],$order))),
            ];
            update_user_meta($user,self::key($screen),$updated);
        }
        $return=$_POST['return_to']??'';
        $fallback=admin_url('admin.php?page='.($screen==='dashboard'?'hpads-dashboard':'hwads-engagement'));
        $url=is_string($return)?wp_validate_redirect(wp_unslash($return),$fallback):$fallback;
        wp_safe_redirect($url);
        exit;
    }
}
