<?php
require '/wordpress/wp-load.php';

wp_set_current_user(1);
$property = HPADS_Core::put('company', 'Writer test property', 0, ['active'=>true]);
$location = HPADS_Core::put('location', 'Writer test location', $property, []);
$other = HPADS_Core::put('location', 'Other test location', $property, []);
$key = str_repeat('T', 43);
$writer = HPADS_Core::put('device', 'Writer test station', $location, [
    'type'=>'usb_writer', 'enabled'=>true, 'usb_locations'=>[$location], 'key_hash'=>hash('sha256', $key),
]);
foreach (['Writer test TV A', 'Writer test TV B'] as $name) {
    HPADS_Core::put('device', $name, $location, ['type'=>'mixed', 'enabled'=>true]);
}
$playlist = HPADS_Core::put('playlist', 'Writer test playlist', $location, ['purpose'=>'primary']);
$draft = HPADS_Core::put('playlist', 'Writer test draft', $location, ['purpose'=>'primary']);
global $wpdb;
$publication = ['schema'=>1, 'playlist_id'=>$playlist, 'analytics_grant'=>'must-not-leave-server', 'items'=>[
    ['placement_id'=>45, 'qr_enabled'=>true, 'landing'=>[], 'overlays'=>[]],
    ['placement_id'=>46, 'qr_enabled'=>true, 'landing'=>['external_url'=>'https://example.test/destination'], 'overlays'=>[]],
]];
$wpdb->insert(HPADS_Core::table(true), [
    'playlist_id'=>$playlist, 'manifest'=>wp_json_encode($publication),
    'created_at'=>gmdate('Y-m-d H:i:s'), 'created_by'=>1,
]);
$version = (int)$wpdb->insert_id;
$record = HPADS_Core::get($playlist, 'playlist');
HPADS_Core::put('playlist', $record['title'], $location,
    $record['data'] + ['published_version'=>$version], $playlist, $record['revision']);

$_SERVER['HTTPS'] = 'on';
$base = "/hpads/v1/usb-writers/$writer/locations";
function writer_test_request($path, $key, $expected) {
    $request = new WP_REST_Request('GET', $path);
    $request->set_header('Authorization', "Bearer $key");
    $response = rest_do_request($request);
    if ($response->get_status() !== $expected) {
        throw new RuntimeException("Expected HTTP $expected for $path, got ".$response->get_status());
    }
    return $response->get_data();
}
$list = writer_test_request("$base/$location/screensaver", $key, 200);
if (array_column($list['playlists'], 'id') !== [$playlist]) {
    throw new RuntimeException('Only this location’s published playlist should be listed.');
}
writer_test_request("$base/$other/screensaver", $key, 403);
writer_test_request("$base/$location/screensaver/$draft", $key, 404);
writer_test_request("$base/$location/screensaver/$playlist", str_repeat('X', 43), 401);
$manifest = writer_test_request("$base/$location/screensaver/$playlist", $key, 200);
if (isset($manifest['analytics_grant']) || array_column($manifest['items'], 'placement_id') !== [45, 46]) {
    throw new RuntimeException('Manifest must preserve order and omit analytics grants.');
}
parse_str(wp_parse_url($manifest['items'][0]['qr_url'], PHP_URL_QUERY), $query);
$landing = HPADS_Visit_Metrics::resolve('landing', 45, $version, $query['hwads_landing'],
    HPADS_Visit_Metrics::query_context($query));
if (($landing['tracking_context']['source'] ?? '') !== 'screensaver' ||
    HPADS_Event_Ledger::store('landing', $landing, $landing['tracking_context']) ||
    $manifest['items'][1]['qr_url'] !== 'https://example.test/destination') {
    throw new RuntimeException('Screensaver QR destinations must omit venue attribution.');
}
echo 'PASS Writer playlist scope, manifest order and QR attribution';
