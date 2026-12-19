<?php
if (!defined('ABSPATH')) { exit; }

final class HPADS_Placement_Photos {
    const MIMES = ['image/jpeg','image/png','image/webp'];
    const SIZING = ['fit','fill','none'];

    /** Older album publications have media in order but no attachment IDs. */
    static function published_photos($item) {
        $photos=$item['photos']??[];
        if (empty($item['gallery']) || !$photos || isset($photos[0]['variant_id'])) { return $photos; }
        foreach ($photos as $index=>&$photo) {
            $photo['variant_id']=$index+1;
            $photo['variant_title']='Photo '.($index+1);
            $photo['legacy_photo']=true;
        }
        unset($photo);
        return $photos;
    }

    /** Select an immutable published creative, keeping placement-level context. */
    static function variant($item,$id) {
        if (!$id || !$item) { return $item; }
        foreach ($item['photos']??[] as $photo) {
            if (($photo['variant_id']??0)===$id) { return array_replace($item,$photo); }
        }
        return null;
    }

    static function dimensions($orientation) {
        return $orientation==='vertical' ? [1080,1920] : [1920,1080];
    }

    static function ids($value) {
        if (is_string($value)) { $value=json_decode($value,true); }
        if (!is_array($value)) { return HPADS_Core::error('Choose photos using the Media Library.'); }
        if (array_filter($value,static function($id){
            return !(is_int($id) || (is_string($id) && ctype_digit($id))) || (int)$id<=0;
        })) { return HPADS_Core::error('Choose valid photos from the Media Library.'); }
        return array_values(array_unique(array_map('intval',$value)));
    }

    static function gallery_info($id,$url=null) {
        $path=get_attached_file($id);
        $mime=get_post_mime_type($id);
        $size=$path&&is_readable($path)?wp_getimagesize($path):false;
        $url=$url?:wp_get_attachment_url($id);
        if (!$size || !$url || !in_array($mime,self::MIMES,true) || ($size['mime']??'')!==$mime) {
            return HPADS_Core::error('Photo #'.$id.' must be an available JPG, PNG or WebP in the Media Library.');
        }
        return ['url'=>$url,'width'=>$size[0],'height'=>$size[1],'alt'=>get_post_meta($id,'_wp_attachment_image_alt',true)];
    }

    static function media_hashes($ids) {
        $hashes=[];
        foreach ($ids as $id) {
            $path=get_attached_file($id);
            $hash=$path&&is_readable($path)?hash_file('sha256',$path):false;
            if (!$hash) { return HPADS_Core::error('Photo #'.$id.' could not be read. Re-upload it before submitting.'); }
            $hashes[$id]=$hash;
        }
        return $hashes;
    }

    static function rendition($id,$orientation,$mode,$gallery=false,$expected_hash='') {
        $info=self::gallery_info($id);
        if (is_wp_error($info)) { return $info; }
        $path=get_attached_file($id);
        $mime=get_post_mime_type($id);
        $hash=hash_file('sha256',$path);
        if (!$hash || ($expected_hash && !hash_equals($expected_hash,$hash))) {
            return HPADS_Core::error('Submitted photo #'.$id.' changed. Save a new draft and submit it for review.');
        }
        [$width,$height]=self::dimensions($orientation);
        $original=null;
        if ($gallery || ($mime==='image/jpeg' && $info['width']===$width && $info['height']===$height)) {
            $original=HPADS_Core::snapshot($path,$mime,$hash);
            if (is_wp_error($original)) { return $original; }
        }
        $exif_orientation=1;
        if ($mime==='image/jpeg' && function_exists('exif_read_data')) {
            $exif_orientation=(int)(@exif_read_data($path)['Orientation']??1);
        }
        if ($mime==='image/jpeg' && $exif_orientation===1 && $info['width']===$width && $info['height']===$height) {
            $media=['url'=>$original,'sha256'=>$hash,'bytes'=>filesize($path),'mime'=>$mime,'width'=>$width,'height'=>$height];
        } else {
            $media=self::framed($path,$mime,$hash,$width,$height,$mode,$exif_orientation);
            if (is_wp_error($media)) { return $media; }
        }
        if ($gallery) { $info['url']=$original; }
        return ['media'=>$media,'gallery'=>$info];
    }

    private static function framed($source,$mime,$hash,$width,$height,$mode,$exif_orientation) {
        $uploads=wp_upload_dir();
        $dir=$uploads['basedir'].'/hpads-framed';
        if (!empty($uploads['error']) || !wp_mkdir_p($dir)) { return HPADS_Core::error('Cannot create the photo rendering directory.'); }
        $path=$dir.'/'.$hash.'-'.$width.'x'.$height.'-'.$mode.'-v1.jpg';
        if (!is_readable($path)) {
            $temporary=tempnam($dir,'photo-');
            if (!$temporary) { return HPADS_Core::error('Cannot create a temporary framed photo.'); }
            try {
                if (!self::render($source,$mime,$temporary,$width,$height,$mode,$exif_orientation) || !rename($temporary,$path)) {
                    return HPADS_Core::error('Could not render this photo. Check that WordPress can process its image format.');
                }
                chmod($path,0644);
            } finally {
                if (is_file($temporary)) { wp_delete_file($temporary); }
            }
        }
        $digest=hash_file('sha256',$path);
        if (!$digest) { return HPADS_Core::error('Could not checksum the framed photo.'); }
        $url=HPADS_Core::snapshot($path,'image/jpeg',$digest);
        return is_wp_error($url)?$url:['url'=>$url,'sha256'=>$digest,'bytes'=>filesize($path),'mime'=>'image/jpeg','width'=>$width,'height'=>$height];
    }

    private static function rectangle($source_width,$source_height,$width,$height,$mode) {
        if ($mode==='fill') {
            $crop_width=max(1,min($source_width,(int)round($source_height*$width/$height)));
            $crop_height=max(1,min($source_height,(int)round($source_width*$height/$width)));
            return [0,0,$width,$height,(int)floor(($source_width-$crop_width)/2),(int)floor(($source_height-$crop_height)/2),$crop_width,$crop_height];
        }
        if ($mode==='none') {
            $w=min($width,$source_width);
            $h=min($height,$source_height);
            return [(int)floor(($width-$w)/2),(int)floor(($height-$h)/2),$w,$h,
                (int)floor(($source_width-$w)/2),(int)floor(($source_height-$h)/2),$w,$h];
        }
        $scale=min($width/$source_width,$height/$source_height);
        $w=max(1,(int)round($source_width*$scale));
        $h=max(1,(int)round($source_height*$scale));
        return [(int)floor(($width-$w)/2),(int)floor(($height-$h)/2),$w,$h,0,0,$source_width,$source_height];
    }

    private static function render($source,$mime,$output,$width,$height,$mode,$orientation) {
        $loader=['image/jpeg'=>'imagecreatefromjpeg','image/png'=>'imagecreatefrompng','image/webp'=>'imagecreatefromwebp'][$mime];
        if (function_exists($loader)) {
            $image=@$loader($source);
            if (!$image) { return false; }
            if (in_array($orientation,[2,4,5,7],true)) { imageflip($image,IMG_FLIP_HORIZONTAL); }
            $angle=[3=>180,4=>180,5=>90,6=>270,7=>270,8=>90][$orientation]??0;
            if ($angle) { $image=imagerotate($image,$angle,0); }
            if (!$image) { return false; }
            $canvas=imagecreatetruecolor($width,$height);
            if (!$canvas) { return false; }
            [$x,$y,$w,$h,$sx,$sy,$sw,$sh]=self::rectangle(imagesx($image),imagesy($image),$width,$height,$mode);
            return imagecopyresampled($canvas,$image,$x,$y,$sx,$sy,$w,$h,$sw,$sh) && imagejpeg($canvas,$output,92);
        }
        if (class_exists('Imagick')) {
            try {
                $image=new Imagick($source);
                $image->setIteratorIndex(0);
                if (method_exists($image,'autoOrientImage')) { $image->autoOrientImage(); }
                [$x,$y,$w,$h,$sx,$sy,$sw,$sh]=self::rectangle($image->getImageWidth(),$image->getImageHeight(),$width,$height,$mode);
                if ($sw!==$image->getImageWidth() || $sh!==$image->getImageHeight()) {
                    $image->cropImage($sw,$sh,$sx,$sy);
                    $image->setImagePage(0,0,0,0);
                }
                if ($w!==$sw || $h!==$sh) { $image->resizeImage($w,$h,Imagick::FILTER_LANCZOS,1); }
                $canvas=new Imagick();
                $canvas->newImage($width,$height,new ImagickPixel('black'),'jpeg');
                $canvas->compositeImage($image,Imagick::COMPOSITE_OVER,$x,$y);
                $canvas->setImageCompressionQuality(92);
                return $canvas->writeImage($output);
            } catch (ImagickException $e) { return false; }
        }
        return false;
    }
}
