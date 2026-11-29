"""Disposable WordPress fixture with official WooCommerce and real scoped/customer accounts."""
import json,subprocess,sys,tempfile
from pathlib import Path
root=Path(__file__).resolve().parent
with tempfile.TemporaryDirectory() as folder:
    path=Path(folder)/'credit.json'
    subprocess.run([sys.executable,str(root/'credit-pilot-prepare.py'),str(path)],check=True)
    b=json.loads(path.read_text())
b['steps'].insert(0,{'step':'installPlugin','pluginData':{'resource':'url','url':'https://downloads.wordpress.org/plugin/woocommerce.11.3.1.zip'},'options':{'activate':True}})
b['steps'].append({'step':'runPHP','code':'''<?php require '/wordpress/wp-load.php';$id=wp_insert_post(['post_title'=>'My account','post_name'=>'my-account','post_status'=>'publish','post_type'=>'page','post_content'=>'[woocommerce_my_account]']);update_option('woocommerce_myaccount_page_id',$id);update_option('permalink_structure','/%postname%/');flush_rewrite_rules();$id=wp_insert_user(['user_login'=>'ordinary-customer','user_pass'=>wp_generate_password(),'role'=>'customer']);if(is_wp_error($id))throw new Exception($id->get_error_message());update_option('woo_panel_customer',$id);'''})
b['steps'].append({'step':'writeFile','path':'/wordpress/woo-panel-test.php','data':'''<?php require '/wordpress/wp-load.php';if(!current_user_can('hpads_owner'))wp_die('Denied','',['response'=>403]);$id=get_option('woo_panel_customer');header('Content-Type: application/json');echo wp_json_encode(['woocommerce'=>WC_VERSION,'cookies'=>[AUTH_COOKIE=>wp_generate_auth_cookie($id,time()+3600,'auth'),SECURE_AUTH_COOKIE=>wp_generate_auth_cookie($id,time()+3600,'secure_auth'),LOGGED_IN_COOKIE=>wp_generate_auth_cookie($id,time()+3600,'logged_in')]]);'''})
Path(sys.argv[1]).write_text(json.dumps(b))
