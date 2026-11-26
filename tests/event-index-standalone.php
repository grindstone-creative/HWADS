<?php
define('ABSPATH',1);define('ARRAY_A','ARRAY_A');
require __DIR__.'/../plugin/hivertise/includes/event-ledger.php';
class IndexDB {public $rows=[];function get_results($sql,$mode){return $this->rows;}}
$wpdb=new IndexDB();
$base=['Key_name'=>'PRIMARY','Non_unique'=>0,'Column_name'=>'event_id','Sub_part'=>null];
$cases=[
 'primary'=>[[$base],true],
 'named unique'=>[[array_merge($base,['Key_name'=>'event_id'])],true],
 'nonunique'=>[[array_merge($base,['Non_unique'=>1])],false],
 'composite'=>[[$base,array_merge($base,['Column_name'=>'source'])],false],
 'prefix'=>[[array_merge($base,['Sub_part'=>12])],false],
 'missing'=>[[],false],
 'query failure'=>[null,false],
];
foreach($cases as $name=>[$rows,$expected]){$wpdb->rows=$rows;if(HPADS_Event_Ledger::unique_index('events')!==$expected)throw new Exception($name);echo "PASS $name\n";}
