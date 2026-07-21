<?php
/**
 * Plugin bootstrap and lifecycle management.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core plugin bootstrapper.
 */
final class DPFB_Plugin {
	/**
	 * Register core hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_woocommerce_compatibility' ) );
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Required for near-real-time retry queue.
		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedule' ) );
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 0 );
		add_action( 'init', array( __CLASS__, 'bootstrap' ), 5 );
		DPFB_License_Manager::init();
		DPFB_License_Admin::init();
		DPFB_License_Updater::init();
	}

	/**
	 * Declare compatibility with WooCommerce order storage features.
	 *
	 * @return void
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				DPFB_PLUGIN_FILE,
				true
			);
		}
	}

	/**
	 * Load translation files.
	 *
	 * @return void
	 */
	public static function load_textdomain(): void {
		$languages_path = trailingslashit( DPFB_PLUGIN_SLUG ) . 'languages';

		load_plugin_textdomain( DPFB_TEXT_DOMAIN, false, $languages_path );

		if ( DPFB_TEXT_DOMAIN_CURRENT !== DPFB_TEXT_DOMAIN ) {
			load_plugin_textdomain( DPFB_TEXT_DOMAIN_CURRENT, false, $languages_path );
		}
	}

	/**
	 * Boot plugin runtime services.
	 *
	 * @return void
	 */
	public static function bootstrap(): void {
		DPWC_Courier_Manager::migrate_focused_scope();
		DPFB_Admin_Settings::init();
		DPFB_Support::init();
		DPWC_Courier_Admin::init();

		if ( ! DPFB_License_Manager::is_active() ) {
			return;
		}

		DPFB_WooCommerce_Events::init();
		DPFB_Incomplete_Orders::init();
		DPFB_Catalog_Feed::init();
		DPWC_Order_Intelligence::init();
		DPWC_Courier_Dispatch::init();
		DPWC_Order_Blocklist::init();
		DPWC_Courier_History_Verification::init();

		$is_rest_request = defined( 'REST_REQUEST' ) && REST_REQUEST;
		$allow_runtime   = ( ! is_admin() && ! $is_rest_request ) || wp_doing_ajax() || wp_doing_cron();

		if ( ! $allow_runtime ) {
			return;
		}

		DPFB_Server_CAPI::init();
		DPFB_Browser_Tracking::init();
	}

	/**
	 * Register custom cron schedule.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public static function register_cron_schedule( array $schedules ): array {
		if ( ! isset( $schedules['dpfb_five_minutes'] ) ) {
			$schedules['dpfb_five_minutes'] = array(
				'interval' => 300,
				'display'  => did_action( 'init' )
					? __( 'Every 5 Minutes', 'devpsoft-fb-pixel-capi' )
					: 'Every 5 Minutes',
			);
		}

		return $schedules;
	}

	/**
	 * Plugin activation handler.
	 *
	 * @return void
	 */
	public static function activate(): void {
		$defaults = DPFB_Utils::get_default_settings();
		$settings = get_option( 'dpfb_settings', array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		update_option( 'dpfb_settings', wp_parse_args( $settings, $defaults ), false );

		if ( ! is_array( get_option( 'dpfb_event_logs', null ) ) ) {
			add_option( 'dpfb_event_logs', array(), '', false );
		}

		if ( ! is_array( get_option( 'dpfb_event_queue', null ) ) ) {
			add_option( 'dpfb_event_queue', array(), '', false );
		}

		DPFB_License_Manager::activate();
		DPFB_Incomplete_Orders::install();

		if ( false === get_option( DPWC_Courier_Manager::OPTION_NAME, false ) ) {
			add_option( DPWC_Courier_Manager::OPTION_NAME, DPWC_Courier_Manager::defaults(), '', false );
		}
	}

	/**
	 * Plugin deactivation handler.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'dpfb_process_event_queue' );
		wp_clear_scheduled_hook( 'dpfb_track_purchase_async' );
		DPFB_Incomplete_Orders::deactivate();
		DPFB_Catalog_Feed::deactivate();
		DPFB_License_Manager::deactivate();
	}
}
