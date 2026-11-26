<?php
$base=sys_get_temp_dir().'/hwads-schema-'.bin2hex(random_bytes(6));mkdir($base.'/wp-admin/includes',0700,true);
file_put_contents($base.'/wp-admin/includes/upgrade.php','<?php function dbDelta($sql){$GLOBALS["ddl"][]=$sql;}');
define('ABSPATH',$base.'/');define('ARRAY_A',1);$options=['hwads_web_metrics_schema'=>'2'];$columns=false;$ddl=[];
function get_option($k){return $GLOBALS['options'][$k]??null;}
function update_option($k,$v,...$args){$GLOBALS['options'][$k]=$v;}
class DB {public $prefix='wp_';public $args;function get_results($sql,$mode){return $GLOBALS['index_ready']??false?[['Key_name'=>'PRIMARY','Non_unique'=>0,'Column_name'=>'event_id','Sub_part'=>null]]:[];}function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4';}function prepare($sql,...$args){$this->args=$args;return $sql;}function get_var($sql){if(str_starts_with($sql,'SHOW COLUMNS'))return $GLOBALS['columns']?$this->args[0]:null;return $this->args[0];}}
$wpdb=new DB();
require __DIR__.'/../plugin/hivertise/includes/web-metrics.php';
HPADS_Web_Metrics::install();
if($options['hwads_web_metrics_schema']!=='2')throw new Exception('Incomplete schema incorrectly marked current');
if(!str_contains($ddl[0],"event_kind varchar(12) NOT NULL DEFAULT 'impression'")||!str_contains($ddl[0],"partner varchar(64) NOT NULL DEFAULT ''"))throw new Exception('Missing compatible column defaults');
$columns=true;HPADS_Web_Metrics::install();if($options['hwads_web_metrics_schema']!=='2')throw new Exception('Missing unique event index marked current');$index_ready=true;HPADS_Web_Metrics::install();
if($options['hwads_web_metrics_schema']!=='4')throw new Exception('Successful schema not marked current');
$count=count($ddl);HPADS_Web_Metrics::install();if(count($ddl)!==$count)throw new Exception('Current schema not skipped');
unlink($base.'/wp-admin/includes/upgrade.php');rmdir($base.'/wp-admin/includes');rmdir($base.'/wp-admin');rmdir($base);
echo "PASS schema defaults, incomplete-upgrade retry, successful marker and idempotent install\n";
