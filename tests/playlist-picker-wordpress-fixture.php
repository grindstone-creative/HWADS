<?php
$_GET['mode']='managed';
ob_start();
require __DIR__.'/ad-review-drafts-fixture.php';
$fixture=json_decode(ob_get_clean(),true);
$original=HPADS_Core::get($fixture['id'],'creative');
foreach(range(1,32) as $number){
    review_fixture_check(HPADS_Core::put('creative',sprintf('Picker ad %02d',$number),$original['parent_id'],$original['data']));
}
echo wp_json_encode(['playlist'=>$fixture['playlist'],'pid'=>HPADS_Storage::post_id($fixture['playlist'])]);
