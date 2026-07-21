<?php
/**
 * Order protection configuration manager.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Focused order protection settings.
 */
final class DPWC_Courier_Manager {
	/**
	 * Option name.
	 */
	public const OPTION_NAME = 'dpwc_courier_settings';

	/**
	 * Get default module settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'                     => 0,
			'enable_duplicate_check'      => 1,
			'enable_courier_dispatch'     => 0,
			'enable_history_verification' => 0,
			'enable_block_list'           => 1,
			'enable_phone_block'          => 1,
			'enable_email_block'          => 1,
			'enable_ip_block'             => 1,
			'enable_invoice_print'        => 1,
			'enable_steadfast'            => 1,
			'enable_pathao'               => 1,
			'enable_redx'                 => 1,
			'history_api_provider'        => 'fraudbd',
			'history_api_key'             => '',
			'history_api_secret'          => '',
			'history_custom_endpoint'     => '',
			'steadfast_api_key'           => '',
			'steadfast_secret_key'        => '',
			'pathao_base_url'             => 'https://api-hermes.pathao.com',
			'pathao_client_id'            => '',
			'pathao_client_secret'        => '',
			'pathao_store_id'             => '',
			'pathao_city_id'              => '',
			'pathao_zone_id'              => '',
			'pathao_area_id'              => '',
			'redx_base_url'               => 'https://openapi.redx.com.bd',
			'redx_api_token'              => '',
			'invoice_logo_url'            => '',
			'invoice_brand_color'         => '#11ecf5',
			'invoice_store_name'          => '',
			'invoice_website_url'         => '',
			'invoice_phone'               => '',
			'invoice_email'               => '',
			'invoice_address'             => '',
			'invoice_business_id'         => '',
			'invoice_return_policy'       => '',
			'invoice_thank_you'           => 'Thank you for your order.',
			'blocked_phones'              => '',
			'blocked_emails'              => '',
			'blocked_ips'                 => '',
		);
	}

	/**
	 * Get saved settings with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$settings = get_option( self::OPTION_NAME, array() );

		return wp_parse_args( is_array( $settings ) ? $settings : array(), self::defaults() );
	}

	/**
	 * Check whether the module is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		$settings = self::settings();

		return ! empty( $settings['enabled'] );
	}

	/**
	 * Remove retired courier-dispatch settings and scheduled work once.
	 *
	 * @return void
	 */
	public static function migrate_focused_scope(): void {
		if ( '1' === get_option( 'dpwc_focused_scope_version', '' ) ) {
			return;
		}

		$current = get_option( self::OPTION_NAME, array() );
		$current = is_array( $current ) ? $current : array();
		$clean   = array_intersect_key( $current, self::defaults() );

		update_option( self::OPTION_NAME, wp_parse_args( $clean, self::defaults() ), false );
		delete_option( 'dpwc_courier_logs' );
		wp_clear_scheduled_hook( 'dpwc_sync_courier_status' );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'dpwc_sync_courier_status', array(), 'dpwc-courier' );
		}

		update_option( 'dpwc_focused_scope_version', '1', false );
	}
}
