<?php
define('CREDIT_FIXTURE_ONLY', true);
require __DIR__.'/credits-sql-standalone.php';
final class HPADS_Slot_Commerce {
    static function available() { return false; }
}
function add_action($name, ...$args) { $GLOBALS['hooks'][] = $name; }
function add_filter($name, ...$args) { $GLOBALS['hooks'][] = $name; }
require __DIR__.'/../plugin/hivertise/includes/credit-commerce.php';
$hooks = [];
HPADS_Credit_Commerce::init();
check(in_array('woocommerce_payment_complete', $hooks, true), 'registered confirmed-payment fulfillment');
check(!in_array('woocommerce_order_status_processing', $hooks, true), 'a status change alone does not fulfill');
$test_options['hivertise_credit_sales_enabled'] = '1';
check(!HPADS_Credit_Commerce::enabled(), 'cannot start purchases without WooCommerce');
