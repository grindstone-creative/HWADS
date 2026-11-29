<?php
require '/wordpress/wp-load.php';
$_SERVER['DOCUMENT_ROOT'] = '/wordpress';
wp_set_current_user(1);
$property = HPADS_Core::put('company', 'Writer test property', 0, ['active'=>true]);
$location = HPADS_Core::put('location', 'Writer test location', $property, []);
HPADS_Core::put('device', 'Writer test station', $location, ['type'=>'usb_writer', 'enabled'=>true, 'usb_locations'=>[$location]]);
$a=HPADS_Core::put('device', 'Writer test TV A', $location, ['type'=>'mixed', 'enabled'=>true]);
$b=HPADS_Core::put('device', 'Writer test TV B', $location, ['type'=>'mixed', 'enabled'=>true]);
$source=tempnam(sys_get_temp_dir(), 'fixture');
file_put_contents($source, base64_decode('UEsDBBQAAAAAAMR7fV1mUDW7CAAAAAgAAAANAAAAVFYtMDEvMDAxLmpwZ2ZpcnN0IHR2UEsDBBQAAAAAAMR7fV31Ke6sCQAAAAkAAAANAAAAVFYtMDIvMDAxLmpwZ3NlY29uZCB0dlBLAQIUAxQAAAAAAMR7fV1mUDW7CAAAAAgAAAANAAAAAAAAAAAAAACAAQAAAABUVi0wMS8wMDEuanBnUEsBAhQDFAAAAAAAxHt9XfUp7qwJAAAACQAAAA0AAAAAAAAAAAAAAIABMwAAAFRWLTAyLzAwMS5qcGdQSwUGAAAAAAIAAgB2AAAAZwAAAAAA'));
HPADS_USB_Batches::store($location,$source,filesize($source),'rename',[$a=>'TV-01',$b=>'TV-02']);
