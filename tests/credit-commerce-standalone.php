<?php
define('CREDIT_FIXTURE_ONLY',true);require __DIR__.'/credits-sql-standalone.php';
$hooks=[];function add_action($name,...$args){$GLOBALS['hooks'][]=$name;}function add_filter($name,...$args){$GLOBALS['hooks'][]=$name;}
require __DIR__.'/../plugin/hivertise/includes/credit-commerce.php';
HPADS_Credit_Commerce::init();check(!$hooks,'manual pilot does not register WooCommerce checkout, payment or credit-sales routes');$test_options['hivertise_credit_sales_enabled']='1';check(!HPADS_Credit_Commerce::enabled(),'legacy purchase setting cannot enable checkout during the pilot');
