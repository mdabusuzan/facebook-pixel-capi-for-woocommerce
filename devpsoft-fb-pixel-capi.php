<?php
/**
 * Plugin Name: Facebook Pixel & CAPI for WooCommerce
 * Plugin URI: https://devpsoft.com/
 * Description: High-performance Meta Pixel and Conversion API tracking for WooCommerce with advanced matching, event deduplication, retries, and event logs.
 * Version: 5.0.10
 * Author: DevPsoft
 * Author URI: https://devpsoft.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Terms URI: https://devpsoft.com/license-terms/
 * Text Domain: devpsoft-fb-pixel-capi
 * Domain Path: /languages
 *
 * Plugin PHP code is licensed under GPLv2 or later where applicable. DevPsoft API,
 * license verification, update server, support, dashboard, documentation, brand,
 * logo, screenshots, hosted services, premium cloud features, commercial workflow,
 * service infrastructure, and product identity are protected under DevPsoft
 * Commercial Service Terms.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DPFB_VERSION', '5.0.10' );
define( 'DPFB_PLUGIN_FILE', __FILE__ );
define( 'DPFB_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'DPFB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DPFB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DPFB_PLUGIN_SLUG', dirname( DPFB_PLUGIN_BASENAME ) );
define( 'DPFB_PRODUCT_CODE', 'DEVPSOFT-FB-PIXEL-CAPI' );
define( 'DPFB_API_BASE_URL', 'https://api.devpsoft.com' );
define( 'DPFB_TEXT_DOMAIN', 'devpsoft-fb-pixel-capi' );
define( 'DPFB_TEXT_DOMAIN_CURRENT', 'devpsoft-fb-pixel-capi' );

$autoload = DPFB_PLUGIN_DIR . 'vendor/autoload.php';
if ( file_exists( $autoload ) ) {
	require_once $autoload;
}

require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-plugin.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-utils.php';
require_once DPFB_PLUGIN_DIR . 'includes/licensing/class-dpfb-license-logger.php';
require_once DPFB_PLUGIN_DIR . 'includes/licensing/class-dpfb-license-client.php';
require_once DPFB_PLUGIN_DIR . 'includes/licensing/class-dpfb-license-manager.php';
require_once DPFB_PLUGIN_DIR . 'includes/licensing/class-dpfb-license-admin.php';
require_once DPFB_PLUGIN_DIR . 'includes/licensing/class-dpfb-license-updater.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-admin-settings.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-support.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-server-capi.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-incomplete-orders.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-catalog-feed.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier/class-dpwc-courier-manager.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier/class-dpwc-courier-admin.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier/class-dpwc-courier-dispatch.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier/class-dpwc-order-intelligence.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier/class-dpwc-order-blocklist.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier-history/interface-courier-api-provider.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier-history/class-courier-api-provider.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier-history/class-courier-api-fraudbd.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier-history/class-courier-api-fraud-dot-bd.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier-history/class-courier-api-custom.php';
require_once DPFB_PLUGIN_DIR . 'includes/courier-history/class-dpwc-courier-history-verification.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-woocommerce-events.php';
require_once DPFB_PLUGIN_DIR . 'includes/class-dpfb-browser-tracking.php';

register_activation_hook( __FILE__, array( 'DPFB_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DPFB_Plugin', 'deactivate' ) );

DPFB_Plugin::init();
