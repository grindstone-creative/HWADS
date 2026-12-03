"""Build a temporary WordPress fixture. Payment confirmation is simulated by WooCommerce."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parent
with tempfile.TemporaryDirectory() as folder:
    path = Path(folder) / 'credit.json'
    subprocess.run([sys.executable, str(root / 'credit-pilot-prepare.py'), str(path)], check=True)
    blueprint = json.loads(path.read_text())

blueprint['steps'][:0] = [
    {'step':'defineWpConfigConsts','consts':{'DISABLE_WP_CRON':True,'WP_HTTP_BLOCK_EXTERNAL':True}},
    {'step':'activatePlugin','pluginPath':'woocommerce/woocommerce.php'},
]
blueprint['steps'].append({'step':'runPHP','code':'''<?php
require '/wordpress/wp-load.php';
wp_set_current_user(1);
update_option('woocommerce_currency','USD');
update_option('woocommerce_coming_soon','no');
update_option('woocommerce_bacs_settings',['enabled'=>'yes','title'=>'Local test transfer']);
update_option('woocommerce_default_country','US:TN');
update_option('woocommerce_enable_guest_checkout','yes');
update_option('permalink_structure','/%postname%/');
foreach (['cart'=>'[woocommerce_cart]','checkout'=>'[woocommerce_checkout]','myaccount'=>'[woocommerce_my_account]'] as $key=>$content) {
    $id=wp_insert_post(['post_title'=>ucfirst($key),'post_name'=>'credit-fixture-'.$key,'post_type'=>'page','post_status'=>'publish','post_content'=>$content]);
    update_option('woocommerce_'.$key.'_page_id',$id);
}
$fixture=get_option('credit_pilot_fixture');
$multi=wp_insert_user(['user_login'=>'multi-credit-buyer','user_pass'=>wp_generate_password(),'role'=>'hpads_advertiser_admin','user_email'=>'multi@example.test']);
if(is_wp_error($multi))throw new RuntimeException($multi->get_error_message());
update_user_meta($multi,'hpads_advertisers',[$fixture['advertiser'],$fixture['other']]);
update_option('woo_credit_multi',$multi);
update_option('hivertise_credit_sales_enabled','1');
flush_rewrite_rules();
'''})
blueprint['steps'].append({'step':'writeFile','path':'/wordpress/woo-credits-fixture.php',
                           'data':(root / 'woo-credits-fixture.php').read_text()})
Path(sys.argv[1]).write_text(json.dumps(blueprint))
