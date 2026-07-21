<?php
/**
 * DevPsoft license service client.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles internal-only DevPsoft service requests.
 */
final class DPFB_License_Client {
	/**
	 * Request timeout seconds.
	 *
	 * @var int
	 */
	private const TIMEOUT = 15;

	/**
	 * Connect or deactivate a license.
	 *
	 * @param array<string, mixed> $payload Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function connect( array $payload ) {
		return self::post( '/v1/connect', $payload );
	}

	/**
	 * Verify a license.
	 *
	 * @param array<string, mixed> $payload Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function verify( array $payload ) {
		return self::post( '/v1/verify', $payload );
	}

	/**
	 * Check release metadata.
	 *
	 * @param array<string, mixed> $payload Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function release( array $payload ) {
		return self::post( '/v1/release', $payload );
	}

	/**
	 * Diagnose API server reachability without changing license state.
	 *
	 * @return array{success: bool, message: string}
	 */
	public static function diagnose_connection(): array {
		$url  = trailingslashit( self::api_base_url() ) . 'v1/verify';
		$body = wp_json_encode( array() );
		if ( ! is_string( $body ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection test failed before sending the request.', 'devpsoft-fb-pixel-capi' ),
			);
		}

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => self::format_transport_error( $response ),
			);
		}

		$code                = (int) wp_remote_retrieve_response_code( $response );
		$content_type_header = wp_remote_retrieve_header( $response, 'content-type' );
		$content_type        = is_array( $content_type_header ) ? implode( ', ', self::stringify_list( $content_type_header ) ) : (string) $content_type_header;
		$decoded             = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $decoded ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: 1: HTTP status code, 2: content type. */
					__( 'API server reached, but it returned a non-JSON response. HTTP %1$d, Content-Type: %2$s.', 'devpsoft-fb-pixel-capi' ),
					$code,
					'' !== $content_type ? $content_type : __( 'unknown', 'devpsoft-fb-pixel-capi' )
				),
			);
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: HTTP status code. */
				__( 'API server connection is working. JSON response received with HTTP %d.', 'devpsoft-fb-pixel-capi' ),
				$code
			),
		);
	}

	/**
	 * Normalize license key.
	 *
	 * @param mixed $license_key Raw license key.
	 * @return string
	 */
	public static function normalize_license_key( $license_key ): string {
		$license_key = sanitize_text_field( is_scalar( $license_key ) ? (string) $license_key : '' );

		return strtoupper( trim( $license_key ) );
	}

	/**
	 * Normalize order email.
	 *
	 * @param mixed $order_email Raw email.
	 * @return string
	 */
	public static function normalize_order_email( $order_email ): string {
		$order_email = sanitize_email( is_scalar( $order_email ) ? (string) $order_email : '' );

		return strtolower( trim( $order_email ) );
	}

	/**
	 * Normalize domain from WordPress URLs.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize_domain( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			$host = preg_replace( '#^https?://#i', '', $url );
			$host = explode( '/', (string) $host )[0];
		}

		$host = strtolower( trim( (string) $host ) );
		$host = preg_replace( '/:\d+$/', '', $host );
		$host = preg_replace( '/^www\./', '', (string) $host );

		return rtrim( sanitize_text_field( (string) $host ), '/' );
	}

	/**
	 * Build common license payload.
	 *
	 * @param string $license_key License key.
	 * @param string $order_email Order email.
	 * @return array<string, mixed>
	 */
	public static function build_payload( string $license_key, string $order_email ): array {
		return array(
			'license_key'       => self::normalize_license_key( $license_key ),
			'order_email'       => self::normalize_order_email( $order_email ),
			'product_code'      => DPFB_PRODUCT_CODE,
			'plugin_slug'       => DPFB_PLUGIN_SLUG,
			'plugin_version'    => DPFB_VERSION,
			'site_url'          => site_url(),
			'home_url'          => home_url(),
			'normalized_domain' => self::normalize_domain( home_url() ? home_url() : site_url() ),
			'wordpress_version' => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
		);
	}

	/**
	 * Send an internal POST request.
	 *
	 * @param string               $route   API route.
	 * @param array<string, mixed> $payload Request payload.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function post( string $route, array $payload ) {
		$url  = trailingslashit( self::api_base_url() ) . ltrim( $route, '/' );
		$body = wp_json_encode( self::sanitize_payload( $payload ) );
		if ( ! is_string( $body ) ) {
			return new WP_Error( 'devpsoft_service_failed', __( 'License validation failed. Please try again later.', 'devpsoft-fb-pixel-capi' ) );
		}

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'devpsoft_service_unreachable', self::format_transport_error( $response ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$body = json_decode( $raw, true );

		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'devpsoft_service_failed',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'API server returned an invalid response. Expected JSON, received HTTP %d. Please contact your hosting support and ask them to allow API requests to api.devpsoft.com.', 'devpsoft-fb-pixel-capi' ),
					$code
				)
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			return self::normalize_response( $body );
		}

		return self::normalize_response( $body );
	}

	/**
	 * Get internal API base URL.
	 *
	 * The filter is PHP-only and intended for staging/runtime diagnostics.
	 *
	 * @return string
	 */
	private static function api_base_url(): string {
		$url = apply_filters( 'dpfb_license_api_base_url', DPFB_API_BASE_URL );

		return esc_url_raw( is_string( $url ) ? $url : DPFB_API_BASE_URL );
	}

	/**
	 * Format WordPress HTTP transport errors for admin diagnostics.
	 *
	 * @param WP_Error $error Transport error.
	 * @return string
	 */
	private static function format_transport_error( WP_Error $error ): string {
		$code    = sanitize_key( strval( $error->get_error_code() ) );
		$message = sanitize_text_field( $error->get_error_message() );

		return sprintf(
			/* translators: 1: transport error code, 2: transport error message. */
			__( 'API server is unreachable from this hosting. Error: %1$s - %2$s. Please contact your hosting support to allow outbound HTTPS requests to api.devpsoft.com:443 and verify PHP cURL/OpenSSL support.', 'devpsoft-fb-pixel-capi' ),
			'' !== $code ? $code : __( 'unknown', 'devpsoft-fb-pixel-capi' ),
			'' !== $message ? $message : __( 'No error message returned.', 'devpsoft-fb-pixel-capi' )
		);
	}

	/**
	 * Sanitize payload before sending.
	 *
	 * @param array<string, mixed> $payload Raw payload.
	 * @return array<string, mixed>
	 */
	private static function sanitize_payload( array $payload ): array {
		$clean = array();

		foreach ( $payload as $key => $value ) {
			$key = sanitize_key( strval( $key ) );
			if ( '' === $key ) {
				continue;
			}

			$clean[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value;
		}

		return $clean;
	}

	/**
	 * Cast a mixed list to strings.
	 *
	 * @param array<mixed> $values Raw values.
	 * @return array<int, string>
	 */
	private static function stringify_list( array $values ): array {
		$strings = array();

		foreach ( $values as $value ) {
			$strings[] = is_scalar( $value ) ? (string) $value : '';
		}

		return $strings;
	}

	/**
	 * Normalize decoded response for static analysis and safe callers.
	 *
	 * @param array<mixed, mixed> $body Decoded response.
	 * @return array<string, mixed>
	 */
	private static function normalize_response( array $body ): array {
		$clean = array();

		foreach ( $body as $key => $value ) {
			if ( is_string( $key ) ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}
}
