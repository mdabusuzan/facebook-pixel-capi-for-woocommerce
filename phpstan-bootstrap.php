<?php
/**
 * PHPStan bootstrap for DevPsoft plugin static analysis.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	$wp_root = getenv( 'PHPSTAN_WP_ROOT' );
	define( 'ABSPATH', $wp_root ? rtrim( (string) $wp_root, '\\/' ) . DIRECTORY_SEPARATOR : dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR );
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! defined( 'COOKIEPATH' ) ) {
	define( 'COOKIEPATH', '/' );
}

if ( ! defined( 'COOKIE_DOMAIN' ) ) {
	define( 'COOKIE_DOMAIN', '' );
}

if ( ! defined( 'DPFB_VERSION' ) ) {
	define( 'DPFB_VERSION', '3.0.0' );
}

if ( ! defined( 'DPFB_PLUGIN_FILE' ) ) {
	define( 'DPFB_PLUGIN_FILE', __DIR__ . DIRECTORY_SEPARATOR . 'devpsoft-fb-pixel-capi.php' );
}

if ( ! defined( 'DPFB_PLUGIN_BASENAME' ) ) {
	define( 'DPFB_PLUGIN_BASENAME', 'devpsoft-fb-pixel-capi/devpsoft-fb-pixel-capi.php' );
}

if ( ! defined( 'DPFB_PLUGIN_DIR' ) ) {
	define( 'DPFB_PLUGIN_DIR', __DIR__ . DIRECTORY_SEPARATOR );
}

if ( ! defined( 'DPFB_PLUGIN_URL' ) ) {
	define( 'DPFB_PLUGIN_URL', 'https://example.test/wp-content/plugins/devpsoft-fb-pixel-capi/' );
}

if ( ! defined( 'DPFB_PLUGIN_SLUG' ) ) {
	define( 'DPFB_PLUGIN_SLUG', 'devpsoft-fb-pixel-capi' );
}

if ( ! defined( 'DPFB_PRODUCT_CODE' ) ) {
	define( 'DPFB_PRODUCT_CODE', 'DEVPSOFT-FB-PIXEL-CAPI' );
}

if ( ! defined( 'DPFB_TEXT_DOMAIN' ) ) {
	define( 'DPFB_TEXT_DOMAIN', 'devpsoft-fb-pixel-capi' );
}

if ( ! defined( 'DPFB_TEXT_DOMAIN_CURRENT' ) ) {
	define( 'DPFB_TEXT_DOMAIN_CURRENT', 'devpsoft-fb-pixel-capi' );
}

if ( ! defined( 'DPFB_API_BASE_URL' ) ) {
	define( 'DPFB_API_BASE_URL', 'https://example.test' );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'FS_CHMOD_FILE' ) ) {
	define( 'FS_CHMOD_FILE', 0644 );
}

$autoload = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

if ( file_exists( $autoload ) ) {
	require_once $autoload;
}
