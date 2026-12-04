<?php
define('ABSPATH',1);
class WP_Error{function __construct(public $message){} }
class HPADS_Core{static function error($message,...$args){return new WP_Error($message);}}
require __DIR__.'/../plugin/hivertise/includes/featured-image.php';
$png='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
if(!is_string(HPADS_Featured_Image::decode($png)))throw new Exception('Valid PNG rejected');
$image=imagecreatetruecolor(2,2);ob_start();imagejpeg($image,null,85);$jpeg_bytes=ob_get_clean();imagedestroy($image);
$jpeg='data:image/jpeg;base64,'.base64_encode($jpeg_bytes);if(!is_string(HPADS_Featured_Image::decode($jpeg)))throw new Exception('Valid JPEG rejected');
foreach(['data:text/html;base64,PHNjcmlwdD4=',[],str_repeat('x',6000001),'data:image/png;base64,AAAA','data:image/jpeg;base64,AAAA'] as $bad)if(!(HPADS_Featured_Image::decode($bad) instanceof WP_Error))throw new Exception('Invalid input accepted');
function current_user_can(...$args){return false;}
if(!(HPADS_Featured_Image::save(1,$png) instanceof WP_Error))throw new Exception('Unauthorized save accepted');
echo "PASS PNG validation, malformed/non-image/oversized payload rejection and unauthorized save rejection\n";
