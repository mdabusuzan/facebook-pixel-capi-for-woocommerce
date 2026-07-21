<?php
/**
 * Licensed plugin updater.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles secure update checks.
 */
final class DPFB_License_Updater {
	/**
	 * Update cache transient.
	 *
	 * @var string
	 */
	private const UPDATE_CACHE = 'dpfb_license_update_cache';

	/**
	 * Register updater hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_for_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_package_options', array( __CLASS__, 'refresh_update_package' ) );
	}

	/**
	 * Add update info to WordPress transient.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function check_for_update( $transient ) {
		if ( ! is_object( $transient ) || ! DPFB_License_Manager::is_active() ) {
			return $transient;
		}

		$transient_vars = get_object_vars( $transient );
		$responses      = isset( $transient_vars['response'] ) && is_array( $transient_vars['response'] ) ? $transient_vars['response'] : array();

		$release = self::get_release();
		if ( ! empty( $release['update_available'] ) && empty( $release['package_url'] ) ) {
			DPFB_License_Logger::log( 'download_token_failed' );
		}

		if ( empty( $release['update_available'] ) || empty( $release['latest_version'] ) || empty( $release['package_url'] ) ) {
			return $transient;
		}

		if ( 0 === version_compare( DPFB_VERSION, self::value_to_string( $release['latest_version'] ?? '' ) ) ) {
			return $transient;
		}

		$responses[ DPFB_PLUGIN_BASENAME ] = (object) array(
			'id'           => DPFB_PLUGIN_BASENAME,
			'slug'         => DPFB_PLUGIN_SLUG,
			'plugin'       => DPFB_PLUGIN_BASENAME,
			'new_version'  => sanitize_text_field( self::value_to_string( $release['latest_version'] ?? '' ) ),
			'url'          => 'https://devpsoft.com/',
			'package'      => esc_url_raw( self::value_to_string( $release['package_url'] ?? '' ) ),
			'requires'     => sanitize_text_field( self::value_to_string( $release['requires_wp'] ?? '' ) ),
			'requires_php' => sanitize_text_field( self::value_to_string( $release['requires_php'] ?? '' ) ),
			'tested'       => sanitize_text_field( self::value_to_string( $release['tested_up_to'] ?? '' ) ),
		);
		$transient_vars['response']        = $responses;
		$transient                         = (object) $transient_vars;

		return $transient;
	}

	/**
	 * Return plugin details for the update modal.
	 *
	 * @param false|object|array<string, mixed> $result Current result.
	 * @param string                            $action API action.
	 * @param object                            $args   Plugin API args.
	 * @return false|object|array<string, mixed>
	 */
	public static function plugin_info( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || DPFB_PLUGIN_SLUG !== $args->slug ) {
			return $result;
		}

		if ( ! DPFB_License_Manager::is_active() ) {
			return $result;
		}

		$release = self::get_release();

		return (object) array(
			'name'          => 'DevPsoft Facebook Pixel & CAPI for WooCommerce',
			'slug'          => DPFB_PLUGIN_SLUG,
			'version'       => sanitize_text_field( self::value_to_string( $release['latest_version'] ?? DPFB_VERSION ) ),
			'author'        => 'DevPsoft',
			'homepage'      => 'https://devpsoft.com/',
			'requires'      => sanitize_text_field( self::value_to_string( $release['requires_wp'] ?? '' ) ),
			'requires_php'  => sanitize_text_field( self::value_to_string( $release['requires_php'] ?? '' ) ),
			'tested'        => sanitize_text_field( self::value_to_string( $release['tested_up_to'] ?? '' ) ),
			'sections'      => array(
				'description' => did_action( 'init' )
					? __( 'Premium Meta Pixel and Conversions API tracking for WooCommerce.', 'devpsoft-fb-pixel-capi' )
					: 'Premium Meta Pixel and Conversions API tracking for WooCommerce.',
				'changelog'   => wp_kses_post( self::value_to_string( $release['changelog'] ?? '' ) ),
			),
			'download_link' => '',
		);
	}

	/**
	 * Refresh the package URL immediately before WordPress downloads the update.
	 *
	 * @param array<string, mixed> $options Upgrader package options.
	 * @return array<string, mixed>
	 */
	public static function refresh_update_package( array $options ): array {
		$hook_extra = isset( $options['hook_extra'] ) && is_array( $options['hook_extra'] ) ? $options['hook_extra'] : array();
		$plugin     = self::value_to_string( $hook_extra['plugin'] ?? '' );

		if ( DPFB_PLUGIN_BASENAME !== $plugin || ! DPFB_License_Manager::is_active() ) {
			return $options;
		}

		$release     = self::get_release( true );
		$package_url = esc_url_raw( self::value_to_string( $release['package_url'] ?? '' ) );

		if ( '' === $package_url ) {
			DPFB_License_Logger::log( 'download_token_failed' );
			return $options;
		}

		$options['package'] = $package_url;

		return $options;
	}

	/**
	 * Get release data from cache or service.
	 *
	 * @param bool $force_refresh Whether to bypass cached release data.
	 * @return array<string, mixed>
	 */
	private static function get_release( bool $force_refresh = false ): array {
		$cached = $force_refresh ? false : get_site_transient( self::UPDATE_CACHE );
		if ( is_array( $cached ) ) {
			return self::normalize_release( $cached );
		}

		$license = DPFB_License_Manager::get_license();
		$payload = array(
			'license_key'       => self::value_to_string( $license['license_key'] ?? '' ),
			'order_email'       => self::value_to_string( $license['order_email'] ?? '' ),
			'product_code'      => DPFB_PRODUCT_CODE,
			'plugin_slug'       => DPFB_PLUGIN_SLUG,
			'current_version'   => DPFB_VERSION,
			'normalized_domain' => self::value_to_string( $license['normalized_domain'] ?? DPFB_License_Client::normalize_domain( home_url() ) ),
			'activation_id'     => self::value_to_string( $license['activation_id'] ?? '' ),
		);

		$response = DPFB_License_Client::release( $payload );
		if ( is_wp_error( $response ) ) {
			DPFB_License_Logger::log( 'update_check_failed' );
			set_site_transient( self::UPDATE_CACHE, array(), HOUR_IN_SECONDS );
			return array();
		}

		DPFB_License_Logger::log( 'update_check_success' );
		set_site_transient( self::UPDATE_CACHE, $response, 6 * HOUR_IN_SECONDS );

		return self::normalize_release( $response );
	}

	/**
	 * Normalize release response.
	 *
	 * @param array<mixed, mixed> $response Service response.
	 * @return array<string, mixed>
	 */
	private static function normalize_release( array $response ): array {
		$clean = array();

		foreach ( $response as $key => $value ) {
			if ( is_string( $key ) ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * Safely cast scalar values to string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function value_to_string( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
