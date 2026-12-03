<?php
// Installed in temporary WordPress only. This endpoint is not packaged.
require '/wordpress/wp-load.php';
if (!current_user_can('manage_options') || !current_user_can('hpads_owner')) {
    wp_die('Denied', '', ['response'=>403]);
}
$f = get_option('credit_pilot_fixture');
$multi = (int)get_option('woo_credit_multi');
$operation = sanitize_key($_POST['op'] ?? '');
$id = absint($_POST['order'] ?? 0);
$order = $id ? wc_get_order($id) : null;
if ($id && (!$order || !in_array((int)$order->get_customer_id(), [(int)$f['user'],$multi], true))) {
    wp_die('Test order required.', '', ['response'=>400]);
}
if ($operation === 'publish') {
    $product = HPADS_Credit_Commerce::product();
    $product->set_status('publish');
    $product->save();
}
if ($order && $operation === 'paid') {
    $order->payment_complete('local-test-capture-'.$id);
    do_action('woocommerce_payment_complete', $id);
    do_action('woocommerce_payment_complete', $id);
}
if ($order && $operation === 'fail') { $order->update_status('failed'); }
if ($order && $operation === 'processing') { $order->update_status('processing'); }
if ($order && $operation === 'retry') {
    // Simulate a separate request holding the shared credit and placement lock.
    $lock = 'hwads_playlist_lock_-9001';
    if (!add_option($lock, ['id'=>'local-credit-test','at'=>time()], '', false)) {
        wp_die('Could not reserve the temporary credit ledger lock.');
    }
    try {
        $order->payment_complete('local-test-capture-'.$id);
    } finally {
        delete_option($lock);
    }
}
if ($order && $operation === 'retry_worker') { do_action(HPADS_Credit_Commerce::RETRY, $id, 1); }
if ($order && $operation === 'refund') {
    $refund = wc_create_refund(['order_id'=>$id,'amount'=>15,'reason'=>'Local refund review test']);
    if (is_wp_error($refund)) { wp_die($refund->get_error_message()); }
}
if ($order) { $order = wc_get_order($id); }
function credit_fixture_cookies($id) {
    return [
        AUTH_COOKIE=>wp_generate_auth_cookie($id,time()+3600,'auth'),
        SECURE_AUTH_COOKIE=>wp_generate_auth_cookie($id,time()+3600,'secure_auth'),
        LOGGED_IN_COOKIE=>wp_generate_auth_cookie($id,time()+3600,'logged_in'),
    ];
}
$product = HPADS_Credit_Commerce::product();
$packs = [];
if ($product) {
    foreach ($product->get_children() as $pack_id) {
        $pack = wc_get_product($pack_id);
        $packs[$pack->get_meta(HPADS_Credit_Commerce::UNITS)] = [
            'id'=>$pack_id,'price'=>$pack->get_price(),'attribute'=>$pack->get_attribute('Credit pack'),
        ];
    }
}
wp_send_json([
    'product'=>$product ? ['id'=>$product->get_id(),'name'=>$product->get_name(),'status'=>$product->get_status(),'url'=>$product->get_permalink()] : null,
    'packs'=>$packs,'woo'=>WC_VERSION,'enabled'=>HPADS_Credit_Commerce::enabled(),
    'billing'=>HPADS_Admin::url('billing'),'checkout'=>wc_get_checkout_url(),
    'advertiser'=>$f['advertiser'],'other'=>$f['other'],'buyer'=>$f['user'],'multi'=>$multi,
    'cookies'=>['single'=>credit_fixture_cookies($f['user']),'multi'=>credit_fixture_cookies($multi)],
    'balance'=>HIVE_Credit_Pilot::wallet($f['advertiser']),'other_balance'=>HIVE_Credit_Pilot::wallet($f['other']),
    'entries'=>HIVE_Credit_Pilot::entries($f['advertiser']),
    'order'=>$order ? ['id'=>$id,'status'=>$order->get_status(),'proof'=>$order->get_meta(HPADS_Credit_Commerce::PROOF),
       'review'=>$order->get_meta(HPADS_Credit_Commerce::REVIEW),'scheduled'=>as_has_scheduled_action(HPADS_Credit_Commerce::RETRY,[$id,1],HPADS_Credit_Commerce::GROUP),
       'lines'=>array_values(array_map(fn($item)=>$item->get_meta(HPADS_Credit_Commerce::LINE),$order->get_items()))] : null,
]);
