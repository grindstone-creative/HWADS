<?php

defined('ABSPATH') || exit;

const HPM_TRANSFER_MAX_BYTES = 24 * 1024 * 1024;
const HPM_TRANSFER_IMAGE_BYTES = 16 * 1024 * 1024;

function hpm_export_url($id) {
    return wp_nonce_url(add_query_arg(['action' => 'hpm_export_menu', 'menu' => $id], admin_url('admin-post.php')), 'hpm_export_' . $id);
}

add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=' . HPM_POST, 'Import Menu', 'Import Menu', 'manage_options',
        'hpm-import-menu', function () {
            ?>
            <div class="wrap">
                <h1>Import Menu</h1>
                <p>Choose a Menu Manager export. It will open as a new draft with its Print and TV settings.</p>
                <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="hpm_import_menu">
                    <?php wp_nonce_field('hpm_import_menu'); ?>
                    <label for="hpm-package">Menu Manager JSON file</label>
                    <input type="file" id="hpm-package" name="hpm_package" accept=".json,application/json" required>
                    <?php submit_button('Import menu'); ?>
                </form>
            </div>
            <?php
        });
});

function hpm_transfer_check_image($bytes) {
    $info = @getimagesizefromstring($bytes);
    $allowed = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'], IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_GIF => ['gif', 'image/gif'], IMAGETYPE_WEBP => ['webp', 'image/webp'],
        IMAGETYPE_AVIF => ['avif', 'image/avif'],
    ];
    if (!$info || !$info[0] || !$info[1] || !isset($allowed[$info[2]])) {
        throw new InvalidArgumentException('Backgrounds must be JPEG, PNG, GIF, WebP, or AVIF images.');
    }
    return [$allowed[$info[2]][0], $allowed[$info[2]][1], $info[0], $info[1]];
}

function hpm_transfer_designs(&$menu) {
    $designs=[];foreach($menu['templates'] as $key=>&$template)$designs['template:'.$key]=&$template;unset($template);
    if(isset($menu['pages']))foreach($menu['pages'] as $key=>&$page)$designs['page:'.$key]=&$page;unset($page);return $designs;
}
function hpm_make_package($menu) {
    $assets = [];
    $references = [];
    $bytesLeft = HPM_TRANSFER_IMAGE_BYTES;
    $uploads = realpath(wp_get_upload_dir()['basedir']);
    $designs=hpm_transfer_designs($menu);
    foreach ($designs as &$template) {
        $id = $template['image']['id'] ?? 0;
        if ($id && !isset($references[$id])) {
            $file = realpath(get_attached_file($id, true) ?: '');
            if (!$uploads || !$file || !str_starts_with($file, trailingslashit($uploads)) || !is_file($file) || !is_readable($file)) {
                throw new InvalidArgumentException('A background image is unavailable in this site’s uploads. Restore or replace it before exporting.');
            }
            $length = filesize($file);
            if (!$length || $length > $bytesLeft) {
                throw new InvalidArgumentException('The combined background images must be 16 MB or smaller.');
            }
            $bytes = file_get_contents($file, false, null, 0, $bytesLeft + 1);
            if ($bytes === false || strlen($bytes) > $bytesLeft) {
                throw new RuntimeException('A background image could not be read for export.');
            }
            hpm_transfer_check_image($bytes);
            $bytesLeft -= strlen($bytes);
            $key = 'image-' . (count($assets) + 1);
            $references[$id] = $key;
            $assets[$key] = base64_encode($bytes);
        }
        $template['image']['asset'] = $id ? $references[$id] : '';
        unset($template['image']['id'], $template['image']['url']);
    }
    unset($template, $menu['id']);
    return ['format' => 'high-pockets-menu', 'version' => 1, 'menu' => $menu, 'images' => (object) $assets];
}

add_action('admin_post_hpm_export_menu', function () {
    if (!hpm_can_manage()) wp_die('You do not have permission to export menus.', '', ['response' => 403]);
    $id = sanitize_key(is_string($_GET['menu'] ?? null) ? wp_unslash($_GET['menu']) : '');
    check_admin_referer('hpm_export_' . $id);
    try {
        $state = hpm_upgrade(maybe_unserialize(hpm_raw_state()));
        $menu = array_column($state['menus'] ?? [], null, 'id')[$id] ?? null;
        if (!$menu) throw new InvalidArgumentException('The menu could not be found.');
        $json = wp_json_encode(hpm_make_package($menu), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > HPM_TRANSFER_MAX_BYTES) {
            throw new RuntimeException('WordPress could not create the menu export.');
        }
        $filename = (sanitize_title($menu['name']) ?: 'menu') . '-menu-manager.json';
        nocache_headers();
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $json;
        exit;
    } catch (InvalidArgumentException | RuntimeException $error) {
        wp_die(esc_html($error->getMessage()), 'Export Menu', ['response' => 400, 'back_link' => true]);
    }
});

function hpm_import_package($package) {
    if (!is_array($package) || ($package['format'] ?? null) !== 'high-pockets-menu' || ($package['version'] ?? null) !== 1
        || !is_array($package['menu'] ?? null) || !is_array($package['images'] ?? null) || count($package['images']) > 27) {
        throw new InvalidArgumentException('Choose a compatible Menu Manager export file.');
    }
    $raw = hpm_raw_state();
    $current = hpm_upgrade(maybe_unserialize($raw));
    if (!is_array($current)) throw new RuntimeException('Menu Manager could not load its existing data.');

    $menu = hpm_portrait_defaults(['menus'=>[$package['menu']]])['menus'][0];
    $id = 'menu-' . bin2hex(random_bytes(12));
    $menu['id'] = $id;
    $references = [];
    $designs=hpm_transfer_designs($menu);
    foreach($designs as $format=>&$design){
        if(!is_array($design['image']??null))throw new InvalidArgumentException('The export is missing page image settings.');
        $image=&$design['image'];$key=$image['asset']??'';
        if(!is_string($key)||($key!==''&&(!preg_match('/^image-([1-9]|1[0-9]|2[0-7])$/D',$key)||!isset($package['images'][$key]))))throw new InvalidArgumentException('The export references a missing background image.');
        $references[$format]=$key;$image['id']=0;$image['url']='';unset($image['asset'],$image);
    }unset($design);
    // Validate the complete draft using the same rules as the editor before creating any media.
    $state = hpm_draft(['menus' => [...$current['menus'], $menu]], $current);
    $assets = [];
    $bytesLeft = HPM_TRANSFER_IMAGE_BYTES;
    foreach (array_unique(array_filter($references)) as $key) {
        $encoded = $package['images'][$key];
        $bytes = is_string($encoded) ? base64_decode($encoded, true) : false;
        if (!$bytes || strlen($bytes) > $bytesLeft) {
            throw new InvalidArgumentException('The background image data is invalid or exceeds the combined 16 MB limit.');
        }
        $bytesLeft -= strlen($bytes);
        $assets[$key] = ['bytes' => $bytes, 'info' => hpm_transfer_check_image($bytes)];
    }

    $media = [];
    $files = [];
    $committed = false;
    try {
        foreach ($assets as $key => $asset) {
            [$extension, $mime, $width, $height] = $asset['info'];
            $title = $menu['name'] . ' background ' . substr($key, -1);
            $name = (sanitize_title($title) ?: 'menu-background') . '.' . $extension;
            $upload = wp_upload_bits($name, null, $asset['bytes']);
            if ($upload['error']) throw new RuntimeException('WordPress could not load an image into the Media Library.');
            $file = $upload['file'];
            $files[] = $file;
            $type = wp_check_filetype_and_ext($file, wp_basename($file));
            if ($type['type'] !== $mime || $type['ext'] !== $extension) {
                throw new InvalidArgumentException('This site does not accept an image type in the export.');
            }
            $attachment = wp_insert_attachment(wp_slash(['post_title' => $title, 'post_mime_type' => $mime,
                'guid' => $upload['url'], 'post_status' => 'inherit']), $file, 0, true);
            if (is_wp_error($attachment) || !$attachment) throw new RuntimeException('WordPress could not register an imported image.');
            $media[$key] = $attachment;
            wp_update_attachment_metadata($attachment, ['file' => get_post_meta($attachment, '_wp_attached_file', true),
                'width' => $width, 'height' => $height, 'sizes' => []]);
        }
        $index = count($state['menus']) - 1;
        $designs=hpm_transfer_designs($state['menus'][$index]);
        foreach ($references as $format => $key) {
            if ($key === '') continue;
            $attachment = $media[$key];
            $url = wp_get_attachment_image_url($attachment, 'full');
            if (!$url) throw new RuntimeException('WordPress could not resolve an imported image.');
            $designs[$format]['image']['id'] = $attachment;
            $designs[$format]['image']['url'] = $url;
        }
        if (!hpm_commit_state($state, $raw)) throw new RuntimeException('The menu list changed during import. Try importing again.');
        $committed = true;
        hpm_sync_posts($state);
        return $id;
    } finally {
        if (!$committed) {
            foreach ($media as $attachment) wp_delete_attachment($attachment, true);
            foreach ($files as $file) {
                if (is_file($file)) wp_delete_file($file);
            }
        }
    }
}

add_action('admin_post_hpm_import_menu', function () {
    if (!hpm_can_manage()) wp_die('You do not have permission to import menus.', '', ['response' => 403]);
    check_admin_referer('hpm_import_menu');
    try {
        $file = $_FILES['hpm_package'] ?? [];
        $path = $file['tmp_name'] ?? '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new InvalidArgumentException('The file did not upload. Check your site’s upload limit and try again.');
        }
        $size = filesize($path);
        if (!$size || $size > HPM_TRANSFER_MAX_BYTES) throw new InvalidArgumentException('Choose a Menu Manager export of 24 MB or less.');
        $json = file_get_contents($path);
        $data = $json === false ? null : json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        $id = hpm_import_package($data);
        wp_safe_redirect(hpm_editor_url($id));
        exit;
    } catch (JsonException $error) {
        wp_die('This file is not a valid Menu Manager JSON export.', 'Import Menu', ['response' => 400, 'back_link' => true]);
    } catch (InvalidArgumentException | RuntimeException $error) {
        wp_die(esc_html($error->getMessage()), 'Import Menu', ['response' => 400, 'back_link' => true]);
    }
});
