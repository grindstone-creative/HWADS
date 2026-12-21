<?php
/**
 * Plugin Name: Hivertise
 * Description: Central venue, device, media and playlist management.
 * Version: 0.0.79
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: Hivertise
 * License: GPL-2.0-or-later
 * Text Domain: hpads
 */
if (!defined('ABSPATH')) { exit; }
define('HPADS_VERSION', '0.0.79');
define('HPADS_FILE', __FILE__);
require_once __DIR__.'/includes/urls.php';
HIVE_URLs::init();
require_once __DIR__ . '/includes/post-types.php';
add_action('init',['HPADS_Post_Types','register']);
HPADS_Post_Types::init();
require_once __DIR__ . '/includes/storage.php';
add_action('clean_post_cache',['HPADS_Storage','clear_ids']);
foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hwads_meta_hook)add_action($hwads_meta_hook,['HPADS_Storage','clear_ids']);
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/includes/playlist-limits.php';
require_once __DIR__ . '/includes/workflow.php';
require_once __DIR__ . '/includes/content-access.php';
HPADS_Content_Access::init();
require_once __DIR__ . '/includes/view-as.php';
HPADS_View_As::init();
require_once __DIR__ . '/includes/teams.php';
require_once __DIR__ . '/includes/approvals.php';
require_once __DIR__ . '/includes/ads.php';
require_once __DIR__ . '/includes/placement-photos.php';
require_once __DIR__ . '/includes/fonts.php';
require_once __DIR__ . '/includes/visuals.php';
require_once __DIR__ . '/includes/placements.php';
require_once __DIR__ . '/includes/playback-mix.php';
add_action('wp_ajax_hwads_preview_source',['HPADS_Playback_Mix','preview_source_ajax']);
require_once __DIR__ . '/includes/branding.php';
require_once __DIR__ . '/includes/public-landing-pages.php';
HPADS_Public_Landing_Pages::init();
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/device-duplicate.php';
require_once __DIR__ . '/includes/playlist-management.php';
require_once __DIR__ . '/includes/ad-destination.php';
require_once __DIR__ . '/includes/playlist-qr-preview.php';
require_once __DIR__ . '/includes/ad-library.php';
HPADS_Ad_Library::init();
require_once __DIR__ . '/includes/venue-workspace.php';
require_once __DIR__ . '/includes/venue-editor-dashboard.php';
HPADS_Venue_Editor_Dashboard::init();
HPADS_Venue_Workspace::init();
require_once __DIR__ . '/includes/dashboard-layout.php';
HPADS_Dashboard_Layout::init();
require_once __DIR__ . '/includes/dashboards.php';
HPADS_Dashboards::init();
require_once __DIR__ . '/includes/admin-access.php';
require_once __DIR__ . '/includes/editor-guard.php';
require_once __DIR__ . '/includes/featured-image.php';
HPADS_Featured_Image::init();
require_once __DIR__ . '/includes/native-editor.php';
HPADS_Native_Editor::init();
require_once __DIR__ . '/includes/divi.php';
HPADS_Divi::init();
require_once __DIR__ . '/includes/landing-layout.php';
HPADS_Landing_Layout::init();
require_once __DIR__ . '/includes/update-policy.php';
HPADS_Update_Policy::init();
require_once __DIR__ . '/includes/device-health.php';
HPADS_Device_Health::init();
require_once __DIR__ . '/includes/player-updates.php';
HPADS_Player_Updates::init();
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/device-qr.php';
require_once __DIR__ . '/includes/preview.php';
require_once __DIR__ . '/includes/embeds.php';
HPADS_Embeds::init();
register_activation_hook(__FILE__, ['HPADS_Core', 'activate']);
add_action('plugins_loaded', ['HPADS_Core', 'boot']);

require_once __DIR__ . '/includes/analytics.php';
HPADS_Analytics::init();
require_once __DIR__ . '/includes/play-rules.php';
HPADS_Play_Rules::init();
require_once __DIR__ . '/includes/engagement.php';
HPADS_Engagement::init();

require_once __DIR__ . '/includes/public-device.php';
HPADS_Public_Device::init();
require_once __DIR__ . '/includes/hive-device-updates.php';
HIVE_Device_Updates::init();
// New HIVE shortcodes coexist with all saved legacy shortcodes.
add_action('init',function(){global $shortcode_tags;foreach($shortcode_tags as $tag=>$callback){if(strpos($tag,'hwads_')===0){$alias='hive_'.substr($tag,6);if(!shortcode_exists($alias))add_shortcode($alias,$callback);}}},100);

require_once __DIR__ . '/includes/visit-metrics.php';
HPADS_Visit_Metrics::init();
require_once __DIR__ . '/includes/web-metrics.php';
HPADS_Web_Metrics::init();

require_once __DIR__ . '/includes/migration.php';
HPADS_Migration::init();

require_once __DIR__.'/includes/ad-slots.php';
HPADS_Ad_Slots::init();
require_once __DIR__.'/includes/slot-commerce.php';
HPADS_Slot_Commerce::init();

require_once __DIR__.'/includes/slot-editor.php';
HPADS_Slot_Editor::init();

require_once __DIR__.'/includes/credits.php';
HPADS_Credits::init();
require_once __DIR__.'/includes/credit-pilot.php';
HIVE_Credit_Pilot::init();
require_once __DIR__.'/includes/credit-commerce.php';
HPADS_Credit_Commerce::init();

require_once __DIR__.'/includes/navigation.php';
HPADS_Navigation::init();

require_once __DIR__.'/includes/playlist-manager.php';
HPADS_Playlist_Manager::init();
require_once __DIR__.'/includes/approved-playlist-refresh.php';
require_once __DIR__.'/includes/placement-archive.php';
HPADS_Placement_Archive::init();
HPADS_Approved_Playlist_Refresh::init();

require_once __DIR__.'/includes/ad-trash.php';
HPADS_Ad_Trash::init();

require_once __DIR__.'/includes/native-landing.php';
HPADS_Native_Landing::init();

require_once __DIR__.'/includes/usb-export.php';
HPADS_USB_Export::init();

require_once __DIR__.'/includes/metrics-sandbox.php';
HPADS_Metrics_Sandbox::init();

require_once __DIR__.'/includes/sandbox-mail.php';
HPADS_Sandbox_Mail::init();

require_once __DIR__.'/includes/usb-writer.php';
add_action('rest_api_init',['HPADS_USB_Writer','routes']);

require_once __DIR__.'/includes/usb-batches.php';
HPADS_USB_Batches::init();

require_once __DIR__.'/includes/quick-ad-editor.php';
HPADS_Quick_Ad_Editor::init();

require_once __DIR__ . '/includes/menu-manager.php';
HPADS_Menu_Manager::init();

require_once __DIR__.'/includes/website-playlists.php';
HPADS_Website_Playlists::init();

require_once __DIR__.'/includes/community-sections.php';
HPADS_Community_Sections::init();

require_once __DIR__.'/includes/device-delivery.php';
HIVE_Device_Delivery::init();

require_once __DIR__.'/includes/location-defaults.php';
