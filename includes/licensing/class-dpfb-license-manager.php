<?php
/**
 * License cache and state manager.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages local license state.
 */
final class DPFB_License_Manager {
	/**
	 * License cache option.
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'dpfb_license';

	/**
	 * Register license hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'dpfb_validate_license', array( __CLASS__, 'scheduled_validate' ) );
	}

	/**
	 * Get product config.
	 *
	 * @return array<string, string>
	 */
	public static function get_product_config(): array {
		return array(
			'product_name'  => 'DevPsoft Facebook Pixel & CAPI for WooCommerce',
			'product_code'  => DPFB_PRODUCT_CODE,
			'plugin_slug'   => DPFB_PLUGIN_SLUG,
			'version'       => DPFB_VERSION,
			'api_base_url'  => DPFB_API_BASE_URL,
			'license_page'  => 'devpsoft-fb-pixel-capi-license',
			'service_label' => 'DevPsoft Service',
		);
	}

	/**
	 * Get local license cache.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_license(): array {
		$license = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $license ) ) {
			return array();
		}

		$clean = array();
		foreach ( $license as $key => $value ) {
			if ( is_string( $key ) ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * Clear the local license cache.
	 *
	 * @return void
	 */
	public static function clear_local_license(): void {
		delete_option( self::OPTION_NAME );
		DPFB_License_Logger::log( 'license_deactivated' );
	}

	/**
	 * Check if cached license is active and trusted.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		$license = self::get_license();

		if ( ! self::is_cache_signature_valid( $license ) ) {
			return false;
		}

		if ( 'active' !== self::value_to_string( $license['license_status'] ?? '' ) ) {
			return false;
		}

		if ( ! self::is_product_code_match( self::value_to_string( $license['product_code'] ?? '' ) ) ) {
			return false;
		}

		if ( DPFB_License_Client::normalize_domain( home_url() ) !== self::value_to_string( $license['normalized_domain'] ?? '' ) ) {
			return false;
		}

		if ( empty( $license['server_signed_license_token'] ) || empty( $license['update_access'] ) ) {
			return false;
		}

		if ( ! self::is_server_token_consistent( $license ) ) {
			return false;
		}

		return ! self::is_expired( self::value_to_string( $license['expires_at'] ?? '' ) );
	}

	/**
	 * Get customer-facing status.
	 *
	 * @return string
	 */
	public static function get_status(): string {
		$license = self::get_license();

		if ( empty( $license ) ) {
			return 'missing';
		}

		if ( ! self::is_cache_signature_valid( $license ) ) {
			return 'invalid';
		}

		$status = sanitize_key( self::value_to_string( $license['license_status'] ?? 'invalid' ) );
		if ( in_array( $status, array( 'revoked', 'invalid' ), true ) ) {
			return $status;
		}

		if ( 'expired' === $status ) {
			return 'expired';
		}

		if ( self::is_expired( self::value_to_string( $license['expires_at'] ?? '' ) ) ) {
			return 'expired';
		}

		if ( 'active' === $status && ! self::is_server_token_consistent( $license ) ) {
			return 'invalid';
		}

		return $status;
	}

	/**
	 * Activate license with DevPsoft Service.
	 *
	 * @param string $license_key License key.
	 * @param string $order_email Order email.
	 * @return true|WP_Error
	 */
	public static function activate_license( string $license_key, string $order_email ) {
		$payload = DPFB_License_Client::build_payload( $license_key, $order_email );

		if ( '' === self::value_to_string( $payload['license_key'] ?? '' ) || ! is_email( self::value_to_string( $payload['order_email'] ?? '' ) ) ) {
			DPFB_License_Logger::log( 'license_invalid' );
			return new WP_Error( 'invalid_license_input', __( 'Invalid DevPsoft license. Please enter a valid license key and order email.', 'devpsoft-fb-pixel-capi' ) );
		}

		$response = DPFB_License_Client::connect( $payload );
		if ( is_wp_error( $response ) ) {
			DPFB_License_Logger::log( 'license_server_unreachable' );
			return $response;
		}

		return self::store_validated_response( $response, $payload, 'license_activated' );
	}

	/**
	 * Deactivate local activation.
	 *
	 * @return true|WP_Error
	 */
	public static function deactivate_license() {
		$license                  = self::get_license();
		$payload                  = DPFB_License_Client::build_payload(
			self::value_to_string( $license['license_key'] ?? '' ),
			self::value_to_string( $license['order_email'] ?? '' )
		);
		$payload['activation_id'] = sanitize_text_field( self::value_to_string( $license['activation_id'] ?? '' ) );
		$payload['intent']        = 'disconnect';

		$response = DPFB_License_Client::connect( $payload );
		if ( is_wp_error( $response ) ) {
			DPFB_License_Logger::log( 'license_server_unreachable' );
			return $response;
		}

		self::clear_local_license();

		return true;
	}

	/**
	 * Validate cached license.
	 *
	 * @return bool
	 */
	public static function validate_cached_license(): bool {
		$license = self::get_license();

		if ( empty( $license['license_key'] ) || empty( $license['order_email'] ) ) {
			return false;
		}

		$payload                  = DPFB_License_Client::build_payload( self::value_to_string( $license['license_key'] ?? '' ), self::value_to_string( $license['order_email'] ?? '' ) );
		$payload['activation_id'] = sanitize_text_field( self::value_to_string( $license['activation_id'] ?? '' ) );

		$response = DPFB_License_Client::verify( $payload );
		if ( is_wp_error( $response ) ) {
			DPFB_License_Logger::log( 'license_server_unreachable' );
			return self::is_active();
		}

		$result = self::store_validated_response( $response, $payload, 'license_validated' );

		return true === $result;
	}

	/**
	 * Scheduled validation callback.
	 *
	 * @return void
	 */
	public static function scheduled_validate(): void {
		self::validate_cached_license();
	}

	/**
	 * Refresh license state from the admin license page without noisy repeated requests.
	 *
	 * @return void
	 */
	public static function maybe_refresh_from_admin_page(): void {
		self::validate_cached_license();
	}

	/**
	 * Install license options and cron.
	 *
	 * @return void
	 */
	public static function activate(): void {
		DPFB_License_Logger::maybe_install();

		if ( ! wp_next_scheduled( 'dpfb_validate_license' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', 'dpfb_validate_license' );
		}
	}

	/**
	 * Clear license cron.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'dpfb_validate_license' );
	}

	/**
	 * Store a successful server response.
	 *
	 * @param array<string, mixed> $response Response.
	 * @param array<string, mixed> $payload  Request payload.
	 * @param string               $log_key  Success log key.
	 * @return true|WP_Error
	 */
	private static function store_validated_response( array $response, array $payload, string $log_key ) {
		if ( empty( $response['success'] ) ) {
			$status = self::resolve_lock_status( $response );
			self::store_server_lock_status( $status, $payload );
			return new WP_Error( 'license_invalid', self::get_lock_message( $status ) );
		}

		$required = array( 'license_status', 'activation_id', 'product_code', 'normalized_domain', 'update_access', 'server_signed_license_token' );
		foreach ( $required as $key ) {
			if ( ! isset( $response[ $key ] ) ) {
				DPFB_License_Logger::log( 'license_invalid' );
				return new WP_Error( 'license_invalid', __( 'Invalid DevPsoft license. Please enter a valid license key and order email.', 'devpsoft-fb-pixel-capi' ) );
			}
		}

		$is_lifetime = ! empty( $response['is_lifetime'] );
		$expires_at  = self::normalize_expires_at( self::value_to_string( $response['expires_at'] ?? '' ), $is_lifetime );
		if ( ! $is_lifetime && '' === $expires_at ) {
			DPFB_License_Logger::log( 'license_invalid' );
			return new WP_Error( 'license_invalid', __( 'Invalid DevPsoft license. Please enter a valid license key and order email.', 'devpsoft-fb-pixel-capi' ) );
		}

		if (
			'active' !== self::value_to_string( $response['license_status'] ?? '' )
			|| ! self::is_product_code_match( self::value_to_string( $response['product_code'] ?? '' ) )
			|| DPFB_License_Client::normalize_domain( home_url() ) !== self::value_to_string( $response['normalized_domain'] ?? '' )
			|| self::is_expired( $expires_at )
		) {
			$status = self::resolve_lock_status( $response );
			self::store_server_lock_status( $status, $payload );
			return new WP_Error( 'license_invalid', self::get_lock_message( $status ) );
		}

		$license = array(
			'license_key'                 => self::value_to_string( $payload['license_key'] ?? '' ),
			'order_email'                 => self::value_to_string( $payload['order_email'] ?? '' ),
			'license_status'              => 'active',
			'product_code'                => DPFB_PRODUCT_CODE,
			'normalized_domain'           => self::value_to_string( $response['normalized_domain'] ?? '' ),
			'activation_id'               => sanitize_text_field( self::value_to_string( $response['activation_id'] ?? '' ) ),
			'expires_at'                  => sanitize_text_field( $expires_at ),
			'is_lifetime'                 => $is_lifetime || str_starts_with( $expires_at, '9999-12-31' ),
			'last_validated_at'           => current_time( 'mysql' ),
			'update_access'               => ! empty( $response['update_access'] ),
			'server_signed_license_token' => sanitize_text_field( self::value_to_string( $response['server_signed_license_token'] ?? '' ) ),
			'max_domains'                 => absint( self::value_to_string( $response['max_domains'] ?? '0' ) ),
			'activated_domains_count'     => absint( self::value_to_string( $response['activated_domains_count'] ?? '0' ) ),
		);

		if ( ! self::is_server_token_consistent( $license ) ) {
			DPFB_License_Logger::log( 'license_invalid' );
			return new WP_Error( 'license_invalid', __( 'Invalid DevPsoft license. Please enter a valid license key and order email.', 'devpsoft-fb-pixel-capi' ) );
		}

		$license['cache_signature'] = self::create_cache_signature( $license );

		update_option( self::OPTION_NAME, $license, false );
		DPFB_License_Logger::log(
			$log_key,
			array(
				'status' => 'active',
				'domain' => $license['normalized_domain'],
			)
		);

		return true;
	}

	/**
	 * Store server-confirmed lock status.
	 *
	 * @param string               $status  License status.
	 * @param array<string, mixed> $payload Request payload.
	 * @return void
	 */
	private static function store_server_lock_status( string $status, array $payload ): void {
		$status                     = in_array( $status, array( 'domain_limit', 'expired', 'revoked', 'invalid' ), true ) ? $status : 'invalid';
		$license                    = array(
			'license_key'       => self::value_to_string( $payload['license_key'] ?? '' ),
			'order_email'       => self::value_to_string( $payload['order_email'] ?? '' ),
			'license_status'    => $status,
			'product_code'      => DPFB_PRODUCT_CODE,
			'normalized_domain' => DPFB_License_Client::normalize_domain( home_url() ),
			'last_validated_at' => current_time( 'mysql' ),
		);
		$license['cache_signature'] = self::create_cache_signature( $license );

		update_option( self::OPTION_NAME, $license, false );
		DPFB_License_Logger::log( 'license_' . $status );
	}

	/**
	 * Build lock message.
	 *
	 * @param string $status License status.
	 * @return string
	 */
	public static function get_lock_message( string $status = '' ): string {
		$status = $status ? $status : self::get_status();

		if ( 'domain_limit' === $status ) {
			return __( 'This license has reached its domain activation limit. To activate this plugin on another website, please purchase an additional license or upgrade your current license.', 'devpsoft-fb-pixel-capi' );
		}

		if ( 'expired' === $status ) {
			return __( 'Your DevPsoft license has expired. Please renew your license to continue using this plugin.', 'devpsoft-fb-pixel-capi' );
		}

		if ( 'revoked' === $status ) {
			return __( 'Your DevPsoft license has been revoked. Please contact DevPsoft support.', 'devpsoft-fb-pixel-capi' );
		}

		return __( 'Invalid DevPsoft license. Please enter a valid license key and order email.', 'devpsoft-fb-pixel-capi' );
	}

	/**
	 * Resolve server lock status from a failed response.
	 *
	 * @param array<string, mixed> $response Server response.
	 * @return string
	 */
	private static function resolve_lock_status( array $response ): string {
		$error_code = strtoupper( self::value_to_string( $response['error_code'] ?? '' ) );

		if ( in_array( $error_code, array( 'ACTIVATION_LIMIT_REACHED', 'DOMAIN_LIMIT_EXCEEDED' ), true ) ) {
			return 'domain_limit';
		}

		$status = sanitize_key( self::value_to_string( $response['license_status'] ?? $response['status'] ?? 'invalid' ) );

		return in_array( $status, array( 'domain_limit', 'expired', 'revoked' ), true ) ? $status : 'invalid';
	}

	/**
	 * Check expiry string.
	 *
	 * @param string $expires_at Expiry date/time.
	 * @return bool
	 */
	private static function is_expired( string $expires_at ): bool {
		if ( '' === $expires_at ) {
			return false;
		}

		$expires = strtotime( $expires_at );

		return ! $expires || $expires < time();
	}

	/**
	 * Create local cache signature.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return string
	 */
	private static function create_cache_signature( array $license ): string {
		$data = array(
			'license_key'                 => self::value_to_string( $license['license_key'] ?? '' ),
			'order_email'                 => self::value_to_string( $license['order_email'] ?? '' ),
			'license_status'              => self::value_to_string( $license['license_status'] ?? '' ),
			'product_code'                => self::value_to_string( $license['product_code'] ?? '' ),
			'normalized_domain'           => self::value_to_string( $license['normalized_domain'] ?? '' ),
			'activation_id'               => self::value_to_string( $license['activation_id'] ?? '' ),
			'expires_at'                  => self::value_to_string( $license['expires_at'] ?? '' ),
			'update_access'               => ! empty( $license['update_access'] ) ? '1' : '0',
			'server_signed_license_token' => self::value_to_string( $license['server_signed_license_token'] ?? '' ),
		);

		$encoded = wp_json_encode( $data );

		return hash_hmac( 'sha256', is_string( $encoded ) ? $encoded : '', wp_salt( 'auth' ) );
	}

	/**
	 * Validate local cache signature.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return bool
	 */
	private static function is_cache_signature_valid( array $license ): bool {
		if ( empty( $license['cache_signature'] ) ) {
			return false;
		}

		return hash_equals( self::value_to_string( $license['cache_signature'] ?? '' ), self::create_cache_signature( $license ) );
	}

	/**
	 * Verify server token payload matches this install.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return bool
	 */
	private static function is_server_token_consistent( array $license ): bool {
		$token = self::value_to_string( $license['server_signed_license_token'] ?? '' );
		if ( '' === $token || false === strpos( $token, '.' ) ) {
			return false;
		}

		$parts = explode( '.', $token, 2 );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes the server-signed license token payload for local consistency checks.
		$decoded = base64_decode( $parts[0], true );
		if ( ! is_string( $decoded ) || '' === $decoded ) {
			return false;
		}

		$payload = json_decode( $decoded, true );
		if ( ! is_array( $payload ) ) {
			return false;
		}

		$product_code    = self::value_to_string( $payload['product_code'] ?? '' );
		$domain          = self::value_to_string( $payload['domain'] ?? '' );
		$activation_uuid = self::value_to_string( $payload['activation_uuid'] ?? '' );
		$expires_at      = self::value_to_string( $payload['expires_at'] ?? '' );
		$license_expires = self::value_to_string( $license['expires_at'] ?? '' );

		if ( self::is_lifetime_license( $license ) ) {
			$expires_at      = self::normalize_expires_at( $expires_at, true );
			$license_expires = self::normalize_expires_at( $license_expires, true );
		}

		if ( ! self::is_product_code_match( $product_code ) ) {
			return false;
		}

		if ( self::value_to_string( $license['normalized_domain'] ?? '' ) !== $domain ) {
			return false;
		}

		if ( self::value_to_string( $license['activation_id'] ?? '' ) !== $activation_uuid ) {
			return false;
		}

		if ( $license_expires !== $expires_at ) {
			return false;
		}

		return ! self::is_expired( $expires_at );
	}

	/**
	 * Normalize lifetime expiry values for current and legacy-safe responses.
	 *
	 * @param string $expires_at  Raw expiry.
	 * @param bool   $is_lifetime Server lifetime flag.
	 * @return string
	 */
	private static function normalize_expires_at( string $expires_at, bool $is_lifetime ): string {
		$expires_at = trim( $expires_at );

		if ( $is_lifetime || str_starts_with( $expires_at, '9999-12-31' ) ) {
			return '9999-12-31T23:59:59+00:00';
		}

		return $expires_at;
	}

	/**
	 * Detect lifetime cache safely.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return bool
	 */
	private static function is_lifetime_license( array $license ): bool {
		return ! empty( $license['is_lifetime'] ) || str_starts_with( self::value_to_string( $license['expires_at'] ?? '' ), '9999-12-31' );
	}

	/**
	 * Compare product codes safely while preserving product ownership.
	 *
	 * @param string $product_code Product code from cache or server token.
	 * @return bool
	 */
	private static function is_product_code_match( string $product_code ): bool {
		return strtolower( trim( $product_code ) ) === strtolower( trim( DPFB_PRODUCT_CODE ) );
	}

	/**
	 * Safely cast scalar option/API values to string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function value_to_string( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
