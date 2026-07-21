<?php
/**
 * Shared courier history provider behavior.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure HTTP and response normalization for courier history providers.
 */
abstract class Courier_API_Provider implements Courier_API_Provider_Interface {
	/**
	 * Maximum accepted API response size.
	 */
	private const MAX_RESPONSE_BYTES = 262144;

	/**
	 * Provider API key.
	 *
	 * @var string
	 */
	protected $api_key;

	/**
	 * Set provider credentials.
	 *
	 * @param string $api_key Provider API key.
	 */
	public function __construct( string $api_key ) {
		$this->api_key = trim( $api_key );
	}

	/**
	 * Send a JSON POST request and normalize the response.
	 *
	 * Expected JSON keys are delivered, cancelled, and returned. The same keys
	 * may be wrapped in a top-level data object.
	 *
	 * @param string               $endpoint HTTPS API endpoint.
	 * @param string               $phone    Normalized phone.
	 * @param array<string,string> $headers  Provider authentication headers.
	 * @return array<string, float|int|string>|WP_Error
	 */
	protected function request( string $endpoint, string $phone, array $headers ) {
		$decoded = $this->post_json( $endpoint, array( 'phone' => $phone ), $headers );
		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$data = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : $decoded;
		/**
		 * Normalized provider payload.
		 *
		 * @var array<string, mixed> $data
		 */

		return $this->normalize( $data );
	}

	/**
	 * Send a secure JSON request and decode its response.
	 *
	 * @param string               $endpoint HTTPS API endpoint.
	 * @param array<string,mixed>  $payload  Request body.
	 * @param array<string,string> $headers  Provider authentication headers.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function post_json( string $endpoint, array $payload, array $headers ) {
		if ( '' === $this->api_key ) {
			return new WP_Error(
				'dpwc_history_invalid_key',
				__( 'The courier history API key is missing or invalid.', 'devpsoft-fb-pixel-capi' )
			);
		}

		if ( ! wp_http_validate_url( $endpoint ) || 0 !== strpos( strtolower( $endpoint ), 'https://' ) ) {
			return new WP_Error(
				'dpwc_history_invalid_endpoint',
				__( 'The courier history API endpoint must be a valid HTTPS URL.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$body = wp_json_encode( $payload );
		if ( false === $body ) {
			return new WP_Error(
				'dpwc_history_invalid_request',
				__( 'The courier history request could not be prepared.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'sslverify'           => true,
				'headers'             => array_merge(
					array(
						'Accept'       => 'application/json',
						'Content-Type' => 'application/json',
					),
					$headers
				),
				'body'                => $body,
				'data_format'         => 'body',
				'limit_response_size' => self::MAX_RESPONSE_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			$message = strtolower( $response->get_error_message() );
			if ( false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) || false !== strpos( $message, 'curl error 28' ) ) {
				return new WP_Error(
					'dpwc_history_timeout',
					__( 'The courier history request timed out. Please try again.', 'devpsoft-fb-pixel-capi' )
				);
			}

			return new WP_Error(
				'dpwc_history_unavailable',
				__( 'The courier history API is currently unavailable.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $status_code, array( 401, 403 ), true ) ) {
			return new WP_Error(
				'dpwc_history_invalid_key',
				__( 'The courier history API key was rejected.', 'devpsoft-fb-pixel-capi' )
			);
		}

		if ( 408 === $status_code || 504 === $status_code ) {
			return new WP_Error(
				'dpwc_history_timeout',
				__( 'The courier history request timed out. Please try again.', 'devpsoft-fb-pixel-capi' )
			);
		}

		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error(
				'dpwc_history_unavailable',
				__( 'The courier history API is currently unavailable.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) >= self::MAX_RESPONSE_BYTES ) {
			return new WP_Error(
				'dpwc_history_response_too_large',
				__( 'The courier history API returned an unexpectedly large response.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$body = trim( $body );
		if ( '' === $body ) {
			return new WP_Error(
				'dpwc_history_empty_response',
				__( 'The courier history API returned an empty response.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'dpwc_history_invalid_response',
				__( 'The courier history API returned an invalid response.', 'devpsoft-fb-pixel-capi' )
			);
		}

		/**
		 * Decoded JSON object.
		 *
		 * @var array<string, mixed> $decoded
		 */

		return $decoded;
	}

	/**
	 * Normalize trusted count fields and derive rate and risk.
	 *
	 * @param array<string,mixed> $data Provider response.
	 * @return array<string, float|int|string>|WP_Error
	 */
	private function normalize( array $data ) {
		$delivered = array_key_exists( 'delivered', $data ) ? self::normalize_count( $data['delivered'] ) : null;
		$cancelled = array_key_exists( 'cancelled', $data ) ? self::normalize_count( $data['cancelled'] ) : null;
		$returned  = array_key_exists( 'returned', $data ) ? self::normalize_count( $data['returned'] ) : null;

		if ( null === $delivered || null === $cancelled || null === $returned ) {
			return new WP_Error(
				'dpwc_history_invalid_response',
				__( 'The courier history API response is missing required order counts.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$total      = $delivered + $cancelled + $returned;
		$success    = $total > 0 ? round( ( $delivered / $total ) * 100, 1 ) : 0;
		$failure    = $total > 0 ? ( ( $cancelled + $returned ) / $total ) * 100 : 0;
		$risk_score = $failure >= 50 ? 'High' : ( $failure >= 25 ? 'Medium' : 'Low' );

		return array(
			'delivered'    => $delivered,
			'cancelled'    => $cancelled,
			'returned'     => $returned,
			'success_rate' => $success,
			'risk_score'   => $risk_score,
		);
	}

	/**
	 * Validate one non-negative count.
	 *
	 * @param mixed $value Provider count.
	 * @return int|null
	 */
	private static function normalize_count( $value ): ?int {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! is_string( $value ) ) {
			return null;
		}

		if ( ! is_numeric( $value ) || (float) $value < 0 ) {
			return null;
		}

		return absint( $value );
	}
}
