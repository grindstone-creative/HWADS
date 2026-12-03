<?php
if (!defined('ABSPATH')) { exit; }

/** WooCommerce takes payment. Hivertise fulfills approved credit packs. */
final class HPADS_Credit_Commerce {
    const PRODUCT = 'hivertise_credit_store_product_v1';
    const ENABLED = 'hivertise_credit_store_enabled_v1';
    const UNITS = '_hivertise_credits_per_unit';
    const CART = 'hivertise_credit_pack';
    const LINE = '_hive_credit_line_v1';
    const PROOF = '_hive_credit_checkout_v1';
    const PAID = '_hive_credit_paid_v1';
    const REVIEW = '_hive_credit_review_v1';
    const RETRY = 'hive_retry_woo_credit_purchase';
    const GROUP = 'hivertise-credits';

    static function init() {
        add_action('admin_post_hivertise_credit_settings', [self::class, 'settings']);
        add_filter('woocommerce_short_description', [self::class, 'store_message']);
        add_filter('render_block_woocommerce/add-to-cart-form', [self::class, 'store_message']);
        add_filter('pre_render_block', [self::class, 'credit_pack_block'], 10, 2);
        add_action('woocommerce_before_add_to_cart_button', [self::class, 'advertiser_field']);
        add_filter('woocommerce_is_purchasable', [self::class, 'purchasable'], 10, 2);
        add_filter('woocommerce_variation_is_purchasable', [self::class, 'purchasable'], 10, 2);
        add_filter('woocommerce_add_to_cart_validation', [self::class, 'validate_add'], 10, 6);
        add_filter('woocommerce_store_api_add_to_cart_data', [self::class, 'store_cart_data'], 10, 2);
        add_filter('woocommerce_add_cart_item_data', [self::class, 'cart_data'], 10, 3);
        add_filter('woocommerce_get_item_data', [self::class, 'display_cart'], 10, 2);
        add_action('woocommerce_check_cart_items', [self::class, 'check_cart']);
        add_action('woocommerce_store_api_cart_errors', [self::class, 'store_cart_errors'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [self::class, 'order_line'], 10, 4);
        add_action('woocommerce_checkout_order_processed', [self::class, 'classic_checkout'], 10, 3);
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'block_checkout']);
        add_action('woocommerce_payment_complete', [self::class, 'paid']);
        add_action(self::RETRY, [self::class, 'fulfill'], 10, 2);
        add_action('woocommerce_order_refunded', [self::class, 'refund'], 10, 2);
        add_action('woocommerce_thankyou', [self::class, 'receipt_link']);
    }

    static function product_id() { return (int)get_option(self::PRODUCT, 0); }

    static function enabled() {
        if (!HPADS_Slot_Commerce::available() || get_option(self::ENABLED) !== '1' || get_woocommerce_currency() !== 'USD') {
            return false;
        }
        $product = wc_get_product(self::product_id());
        return $product && $product->is_type('variable') && $product->get_status() === 'publish';
    }

    static function product_matches($product) {
        $id = self::product_id();
        return $id && $product && ((int)$product->get_id() === $id || (int)$product->get_parent_id() === $id);
    }

    static function units($variation) {
        if (!self::product_matches($variation) || !$variation->is_type('variation') || !$variation->is_virtual()) {
            return 0;
        }
        return self::positive_int($variation->get_meta(self::UNITS), 10000);
    }

    static function positive_int($value, $maximum = PHP_INT_MAX) {
        if (!is_scalar($value)) { return 0; }
        return (int)filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>$maximum]]);
    }

    static function accounts() {
        return is_user_logged_in() && current_user_can('hpads_access') && !HPADS_View_As::state()
            ? HPADS_Credits::owners() : [];
    }

    static function owner($requested = 0) {
        $accounts = self::accounts();
        if (!$requested && count($accounts) === 1) { return (int)$accounts[0]['id']; }
        foreach ($accounts as $account) {
            if ((int)$account['id'] === $requested) { return $requested; }
        }
        return 0;
    }

    static function available_for_buyer() {
        return self::enabled() && HPADS_Credits::ready() && (bool)self::accounts();
    }

    static function product() {
        return HPADS_Slot_Commerce::available() && self::product_id() ? wc_get_product(self::product_id()) : false;
    }

    static function create_product() {
        if (!HIVE_Credit_Pilot::admin() || !HPADS_Slot_Commerce::available() || get_woocommerce_currency() !== 'USD') {
            return HPADS_Core::error('A SuperAdmin must configure WooCommerce in USD before creating credit packs.');
        }
        return HPADS_Ad_Slots::locked(function () {
            $existing = self::product();
            if ($existing) {
                return $existing->get_status() === 'trash'
                    ? HPADS_Core::error('Restore the Advertising Credits product from the WooCommerce trash first.')
                    : $existing->get_id();
            }

            $prices = [];
            foreach (HIVE_Credit_Pilot::packages() as $pack) {
                $units = self::positive_int($pack['credits'] ?? null, 10000);
                $price = self::positive_int($pack['paid_cents'] ?? null, 100000000);
                if (!$units || !$price || isset($prices[$units])) {
                    return HPADS_Core::error('Save three different credit pack sizes with positive prices in Billing first.');
                }
                $prices[$units] = $price;
            }
            $product = new WC_Product_Variable();
            $variation_ids = [];
            try {
                $attribute = new WC_Product_Attribute();
                $attribute->set_name('Credit pack');
                $attribute->set_options(array_map(fn($units) => $units.' credits', array_keys($prices)));
                $attribute->set_visible(true);
                $attribute->set_variation(true);
                $product->set_name('Advertising Credits');
                $product->set_status('draft');
                $product->set_catalog_visibility('visible');
                $product->set_short_description('Choose a credit pack for an advertiser account you manage. Credits are added to that account after payment. Use them in Hivertise to reserve available placements.');
                $product->set_attributes([$attribute]);
                $product->set_default_attributes(['credit-pack'=>array_key_first($prices).' credits']);
                $id = $product->save();
                if (!$id) { throw new RuntimeException('The credit product could not be saved.'); }
                foreach ($prices as $units => $price) {
                    $variation = new WC_Product_Variation();
                    $variation->set_parent_id($id);
                    $variation->set_attributes(['credit-pack'=>$units.' credits']);
                    $variation->set_status('publish');
                    $variation->set_virtual(true);
                    $variation->set_regular_price(number_format($price / 100, 2, '.', ''));
                    $variation->update_meta_data(self::UNITS, $units);
                    $variation_id = $variation->save();
                    if (!$variation_id) { throw new RuntimeException('A credit pack could not be saved.'); }
                    $variation_ids[] = $variation_id;
                }
                WC_Product_Variable::sync($id);
                if (!update_option(self::PRODUCT, $id, false)) { throw new RuntimeException('The credit product could not be linked.'); }
                return $id;
            } catch (Exception $error) {
                foreach ($variation_ids as $variation_id) {
                    $created = wc_get_product($variation_id);
                    if ($created) { $created->delete(true); }
                }
                if ($product->get_id()) { $product->delete(true); }
                return HPADS_Core::error($error->getMessage());
            }
        });
    }

    static function settings() {
        check_admin_referer('hivertise_credit_settings');
        if (!HIVE_Credit_Pilot::admin()) {
            wp_die('SuperAdmin access is required.', 'Hivertise', ['response'=>403]);
        }
        $operation = sanitize_key($_POST['operation'] ?? '');
        if ($operation === 'create') {
            $result = self::create_product();
            if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()), 'Hivertise', ['response'=>400]); }
            wp_safe_redirect(admin_url('post.php?post='.(int)$result.'&action=edit'));
            exit;
        }
        if (!in_array($operation, ['enable','disable'], true)) {
            wp_die('Choose a credit store action.', 'Hivertise', ['response'=>400]);
        }
        if ($operation === 'enable') {
            $product = self::product();
            if (!$product || !$product->is_type('variable') || $product->get_status() !== 'publish' || get_woocommerce_currency() !== 'USD') {
                wp_die('Publish the Advertising Credits product in a USD store before enabling purchases.', 'Hivertise', ['response'=>400]);
            }
        }
        update_option(self::ENABLED, $operation === 'enable' ? '1' : '0', false);
        wp_safe_redirect(HPADS_Admin::url('billing'));
        exit;
    }

    static function panel() {
        $product = self::product();
        if (HIVE_Credit_Pilot::admin() && HPADS_Slot_Commerce::available()) {
            echo '<details class="hive-credit-panel"><summary>Online credit purchases</summary><div class="hive-credit-panel-body">';
            if (!$product) {
                echo '<p>Create an Advertising Credits draft with the three credit package references. Review its prices and publish it in WooCommerce.</p>';
                self::settings_button('create', 'Create Advertising Credits draft');
            } else {
                echo '<p><a href="'.esc_url(admin_url('post.php?post='.$product->get_id().'&action=edit')).'">Edit Advertising Credits in WooCommerce</a></p>';
                if (self::enabled()) {
                    self::settings_button('disable', 'Pause new credit purchases');
                } else {
                    echo '<p>Publish the product and configure your payment gateway before enabling purchases.</p>';
                    if ($product->get_status() === 'publish' && get_woocommerce_currency() === 'USD') {
                        self::settings_button('enable', 'Enable online credit purchases');
                    }
                }
            }
            echo '</div></details>';
        }
        if ($product && self::available_for_buyer()) {
            echo '<p><a class="button button-primary" href="'.esc_url($product->get_permalink()).'">Buy advertising credits</a></p>';
        }
        HIVE_Credit_Pilot::panel();
    }

    static function settings_button($operation, $label) {
        HIVE_Credit_Pilot::start('hivertise_credit_settings');
        echo '<input type="hidden" name="operation" value="'.esc_attr($operation).'">';
        submit_button($label, 'secondary');
        echo '</form>';
    }

    static function store_message($description) {
        if (!is_product() || (int)get_queried_object_id() !== self::product_id() || self::available_for_buyer()) {
            return $description;
        }
        if (!self::enabled()) {
            return $description.'<p>Online credit purchases are currently paused.</p>';
        }
        if (!is_user_logged_in()) {
            return $description.'<p><a href="'.esc_url(wp_login_url(get_permalink(self::product_id()))).'">Sign in to buy advertising credits</a></p>';
        }
        return $description.'<p>Credit purchasing is unavailable for this account.</p>';
    }

    static function credit_pack_block($content, $block) {
        if ($content !== null || ($block['blockName'] ?? '') !== 'woocommerce/add-to-cart-with-options' ||
            !is_product() || (int)get_queried_object_id() !== self::product_id()) {
            return $content;
        }
        if (!self::available_for_buyer()) { return self::store_message(''); }

        // WooCommerce's native variation form submits the advertiser field with the selected pack.
        global $product;
        $previous = $product;
        $product = self::product();
        ob_start();
        try {
            woocommerce_template_single_add_to_cart();
            return ob_get_contents();
        } finally {
            ob_end_clean();
            $product = $previous;
        }
    }

    static function advertiser_field() {
        global $product;
        if (!self::product_matches($product) || !self::available_for_buyer()) { return; }
        $accounts = self::accounts();
        if (count($accounts) === 1) {
            echo '<p>Credits will be added to <strong>'.esc_html($accounts[0]['title']).'</strong>.</p>';
            echo '<input type="hidden" name="hivertise_advertiser" value="'.(int)$accounts[0]['id'].'">';
            return;
        }
        echo '<p><label for="hivertise-advertiser">Advertiser account</label> <select id="hivertise-advertiser" name="hivertise_advertiser" required><option value="">Choose an advertiser account</option>';
        foreach ($accounts as $account) {
            echo '<option value="'.(int)$account['id'].'">'.esc_html($account['title']).'</option>';
        }
        echo '</select></p>';
    }

    static function purchasable($allowed, $product) {
        if (!self::product_matches($product)) { return $allowed; }
        return $allowed && self::available_for_buyer() && (!$product->is_type('variation') || self::units($product) > 0);
    }

    static function store_cart_data($data, $request) {
        $extensions = $request->get_param('extensions');
        if (isset($extensions['hivertise']['advertiser'])) {
            $data['cart_item_data']['hivertise_advertiser'] = self::positive_int($extensions['hivertise']['advertiser']);
        }
        return $data;
    }

    static function requested_owner($data) {
        $requested = $data['hivertise_advertiser'] ?? $data[self::CART]['advertiser'] ?? $_POST['hivertise_advertiser'] ?? null;
        if ($requested === null) { return self::owner(); }
        $id = self::positive_int($requested);
        return $id ? self::owner($id) : 0;
    }

    static function validate_add($passed, $product_id, $quantity, $variation_id = 0, $variation = [], $data = []) {
        if (!self::product_matches(wc_get_product($variation_id ?: $product_id))) { return $passed; }
        if (self::available_for_buyer() && self::units(wc_get_product($variation_id ?: $product_id)) &&
            self::positive_int($quantity, 100) && self::requested_owner($data)) { return $passed; }
        wc_add_notice('Choose a credit pack and an advertiser account you manage.', 'error');
        return false;
    }

    static function sign($values) {
        return hash_hmac('sha256', wp_json_encode($values), wp_salt('auth'));
    }

    static function cart_data($data, $product_id, $variation_id) {
        $product = wc_get_product($variation_id ?: $product_id);
        if (!self::product_matches($product)) { return $data; }
        $units = self::units($product);
        $advertiser = self::requested_owner($data);
        if (!$units || !$advertiser || !self::available_for_buyer()) {
            throw new Exception('Choose an authorized advertiser account and an available credit pack.');
        }
        unset($data['hivertise_advertiser']);
        $data[self::CART] = [
            'advertiser'=>$advertiser,'units'=>$units,
            'signature'=>self::sign(['cart-v1',(int)$product->get_id(),$advertiser,$units,get_current_user_id()]),
        ];
        return $data;
    }

    static function cart_pack($item) {
        $product = $item['data'] ?? false;
        if (!array_key_exists(self::CART, $item) && !self::product_matches($product)) { return null; }
        $pack = $item[self::CART] ?? [];
        $units = self::positive_int($pack['units'] ?? null, 10000);
        $advertiser = self::positive_int($pack['advertiser'] ?? null);
        if (!$units || self::units($product) !== $units || !$advertiser || !self::owner($advertiser) ||
            !self::available_for_buyer() || !self::positive_int($item['quantity'] ?? null, 100) ||
            !hash_equals(self::sign(['cart-v1',(int)$product->get_id(),$advertiser,$units,get_current_user_id()]), (string)($pack['signature'] ?? ''))) {
            return false;
        }
        return ['advertiser'=>$advertiser,'units'=>$units];
    }

    static function display_cart($data, $item) {
        $pack = self::cart_pack($item);
        if ($pack) {
            $account = HPADS_Core::get($pack['advertiser'], 'advertiser');
            $data[] = ['key'=>'Advertiser account','value'=>$account['title']];
            $data[] = ['key'=>'Credits per pack','value'=>$pack['units']];
        }
        return $data;
    }

    static function valid_cart($cart) {
        foreach ($cart->get_cart() as $item) {
            if (self::cart_pack($item) === false) { return false; }
        }
        return true;
    }

    static function check_cart() {
        if (WC()->cart && !self::valid_cart(WC()->cart)) {
            wc_add_notice('Remove the unavailable credit pack and choose it again from the store.', 'error');
        }
    }

    static function store_cart_errors($errors, $cart) {
        if (!self::valid_cart($cart)) {
            $errors->add('hivertise_credit_cart', 'Remove the unavailable credit pack and choose it again from the store.');
        }
    }

    static function order_line($item, $key, $values, $order) {
        $pack = self::cart_pack($values);
        if ($pack === null) { return; }
        if ($pack === false) { throw new Exception('The credit pack or advertiser account is unavailable.'); }
        $account = HPADS_Core::get($pack['advertiser'], 'advertiser');
        $buyer = get_current_user_id();
        $item->add_meta_data(self::LINE, $pack + ['cart_signature'=>$values[self::CART]['signature'],'buyer'=>$buyer], true);
        $item->add_meta_data('Advertiser account', $account['title'], true);
        $item->add_meta_data('Credits per pack', $pack['units'], true);
    }

    static function order_lines($order) {
        return array_filter($order->get_items(), fn($item) => $item->meta_exists(self::LINE));
    }

    static function line_proof($order, $item, $pack) {
        return self::sign(['order-v1',(int)$order->get_id(),(int)$item->get_id(),(int)$order->get_customer_id(),
            (int)$item->get_product_id(),(int)$item->get_variation_id(),(int)$pack['advertiser'],(int)$pack['units'],
            (int)$item->get_quantity(),wc_format_decimal($item->get_total(),2),wc_format_decimal($item->get_total_tax(),2),$order->get_currency()]);
    }

    static function authorize_checkout($order) {
        $lines = self::order_lines($order);
        foreach ($order->get_items() as $item) {
            if (self::product_id() && (int)$item->get_product_id() === self::product_id() && !$item->meta_exists(self::LINE)) {
                throw new Exception('Choose the advertiser account for your credit pack again from the store.');
            }
        }
        if (!$lines) { return; }
        $buyer = (int)$order->get_customer_id();
        if (!self::available_for_buyer() || !$buyer || $buyer !== get_current_user_id() || $order->get_currency() !== 'USD' || (float)$order->get_total() <= 0) {
            throw new Exception('Credit purchases require a signed-in advertiser and a paid USD order.');
        }
        $proofs = [];
        foreach ($lines as $id => $item) {
            $pack = $item->get_meta(self::LINE);
            $variation = wc_get_product($item->get_variation_id());
            if (!is_array($pack) || empty($pack['units']) || empty($pack['advertiser']) || (int)($pack['buyer'] ?? 0) !== $buyer ||
                self::units($variation) !== (int)$pack['units'] || !self::owner((int)$pack['advertiser']) ||
                !self::positive_int($item->get_quantity(), 100) || (float)$item->get_total() <= 0 ||
                !hash_equals(self::sign(['cart-v1',(int)$item->get_variation_id(),(int)$pack['advertiser'],(int)$pack['units'],$buyer]), (string)($pack['cart_signature'] ?? ''))) {
                throw new Exception('Review the credit pack, price and advertiser account before paying.');
            }
            $proofs[$id] = self::line_proof($order, $item, $pack);
        }
        $order->update_meta_data(self::PROOF, $proofs);
        $order->save_meta_data();
    }

    static function classic_checkout($id, $data, $order) {
        self::authorize_checkout($order);
    }

    static function block_checkout($order) {
        try {
            self::authorize_checkout($order);
        } catch (Exception $error) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('hivertise_credit_checkout', $error->getMessage(), 400);
        }
    }

    static function paid($id) {
        $order = wc_get_order($id);
        if (!$order || !self::order_lines($order) || !$order->get_date_paid()) { return; }
        $order->update_meta_data(self::PAID, '1');
        $order->save_meta_data();
        self::schedule($id, 1, 60);
        self::fulfill($id);
    }

    static function schedule($id, $attempt, $delay) {
        if (!function_exists('as_schedule_single_action')) { return false; }
        $args = [(int)$id,$attempt];
        return as_schedule_single_action(time()+$delay, self::RETRY, $args, self::GROUP, true) ||
            (function_exists('as_has_scheduled_action') && as_has_scheduled_action(self::RETRY, $args, self::GROUP));
    }

    static function flag($order, $message) {
        if ($order->get_meta(self::REVIEW) === $message) { return; }
        $order->update_meta_data(self::REVIEW, $message);
        $order->save_meta_data();
        if ($message !== '') { $order->add_order_note('Hivertise credits: '.$message); }
    }

    static function fulfill($id, $attempt = 0) {
        if (!HPADS_Slot_Commerce::available()) { return; }
        $order = wc_get_order($id);
        if (!$order || $order->get_meta(self::PAID) !== '1' || !$order->is_paid()) { return; }
        $lines = self::order_lines($order);
        if (!$lines) { return; }
        if ((float)$order->get_total_refunded() > 0) {
            self::flag($order, 'This order has a refund. Review the advertiser credit ledger before making any adjustment.');
            return;
        }
        $proofs = $order->get_meta(self::PROOF);
        $purchases = [];
        foreach ($lines as $line_id => $item) {
            $pack = $item->get_meta(self::LINE);
            if (!is_array($pack) || empty($pack['advertiser']) || empty($pack['units']) || $order->get_currency() !== 'USD' ||
                !is_array($proofs) || !hash_equals(self::line_proof($order, $item, $pack), (string)($proofs[$line_id] ?? ''))) {
                self::flag($order, 'The saved advertiser or credit pack could not be verified.');
                return;
            }
            $quantity = (int)$item->get_quantity();
            $amount = (int)$pack['units'] * $quantity;
            $paid = (int)round(((float)$item->get_total() + (float)$item->get_total_tax()) * 100);
            if ($paid < 1 || $amount < 1) {
                self::flag($order, 'The saved payment amount or credit quantity is invalid.');
                return;
            }
            $purchases[$line_id] = ['advertiser'=>(int)$pack['advertiser'],'amount'=>$amount,'paid'=>$paid,
                'quantity'=>$quantity,'units'=>(int)$pack['units'],'variation'=>(int)$item->get_variation_id()];
        }

        $retry = false;
        foreach ($purchases as $line_id => $purchase) {
            try {
                $result = HPADS_Credits::grant($purchase['advertiser'], $purchase['amount'], 'woo:'.$id.':'.$line_id, 'purchase', [
                    'credit_model'=>HIVE_Credit_Pilot::MODEL, 'type'=>'recorded_purchase', 'note'=>'WooCommerce order #'.$order->get_order_number(),
                    'paid_cents'=>$purchase['paid'], 'currency'=>'USD', 'item_id'=>(int)$line_id,
                    'variation_id'=>$purchase['variation'], 'quantity'=>$purchase['quantity'], 'credits_per_unit'=>$purchase['units'],
                ], (int)$id, (int)$order->get_customer_id());
            } catch (Throwable $error) {
                $result = HPADS_Core::error('The credit ledger is temporarily unavailable.', 503);
            }
            if (is_wp_error($result)) {
                $retry = true;
                break;
            }
        }
        if (!$retry) {
            if (function_exists('as_unschedule_all_actions')) {
                foreach ([1,2,3,4] as $pending) {
                    as_unschedule_all_actions(self::RETRY, [(int)$id,$pending], self::GROUP);
                }
            }
            self::flag($order, '');
            return;
        }
        $delays = [60,300,1800,7200];
        if (isset($delays[$attempt]) && self::schedule($id, $attempt+1, $delays[$attempt])) {
            self::flag($order, 'Payment was received. Hivertise will retry the credit update automatically.');
            return;
        }
        self::flag($order, 'Payment was received, but credits could not be delivered. Review the advertiser credit ledger.');
    }

    static function refund($id, $refund_id) {
        $order = wc_get_order($id);
        if (!$order || !self::order_lines($order)) { return; }
        self::flag($order, 'WooCommerce refund #'.(int)$refund_id.' requires review of the advertiser credit balance and any reservations.');
    }

    static function receipt_link($id) {
        $order = wc_get_order($id);
        if ($order && is_user_logged_in() && (int)$order->get_customer_id() === get_current_user_id() && self::order_lines($order)) {
            echo '<p><a href="'.esc_url(HPADS_Admin::url('billing')).'">View your advertising credits in Hivertise</a></p>';
        }
    }
}
