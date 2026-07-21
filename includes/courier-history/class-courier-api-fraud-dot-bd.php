<?php
/**
 * Fraud.bd courier history provider.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fraud.bd courier history provider.
 */
final class Courier_API_Fraud_Dot_BD extends Courier_API_Provider {
	/**
	 * Fraud.bd history search endpoint.
	 */
	private const ENDPOINT = 'https://fraud.bd/api/v1/search';

	/**
	 * Provider secret key.
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * Set Fraud.bd credentials.
	 *
	 * @param string $api_key    Public API key.
	 * @param string $secret_key Secret key.
	 */
	public function __construct( string $api_key, string $secret_key ) {
		parent::__construct( $api_key );
		$this->secret_key = trim( $secret_key );
	}

	/**
	 * Retrieve courier history.
	 *
	 * @param string $phone Normalized phone.
	 * @return array<string, mixed>|WP_Error
	 */
	public function lookup( string $phone ) {
		if ( '' === $this->secret_key ) {
			return new WP_Error(
				'dpwc_history_invalid_key',
				__( 'The Fraud.bd secret key is missing or invalid.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$response = $this->post_json(
			self::ENDPOINT,
			array( 'phone' => $phone ),
			array(
				'RKR-API-KEY'    => $this->api_key,
				'RKR-SECRET-KEY' => $this->secret_key,
				'Origin'         => site_url(),
				'Referer'        => site_url(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['success'] ) || empty( $response['data'] ) || ! is_array( $response['data'] ) ) {
			$message = isset( $response['message'] ) && is_scalar( $response['message'] )
				? sanitize_text_field( (string) $response['message'] )
				: __( 'Fraud.bd returned no courier history data.', 'devpsoft-fb-pixel-capi' );

			return new WP_Error( 'dpwc_history_empty_response', $message );
		}

		$stats = isset( $response['data']['overall_stats'] ) && is_array( $response['data']['overall_stats'] )
			? $response['data']['overall_stats']
			: array();

		$breakdown = self::breakdown( $response['data']['courier_breakdown'] ?? null );
		if ( is_wp_error( $breakdown ) ) {
			return new WP_Error(
				'dpwc_history_invalid_response',
				__( 'Fraud.bd returned an invalid courier history response.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$total        = self::count( $stats['total_orders'] ?? null );
		$delivered    = self::count( $stats['total_delivered'] ?? null );
		$success_rate = self::rate( $stats['success_rate'] ?? null );

		if ( null === $total ) {
			$total = array_sum( array_column( $breakdown, 'total' ) );
		}
		if ( null === $delivered ) {
			$delivered = array_sum( array_column( $breakdown, 'delivered' ) );
		}
		if ( null === $success_rate ) {
			$success_rate = $total > 0 ? round( ( $delivered / $total ) * 100, 2 ) : 0;
		}

		if ( $delivered > $total ) {
			return new WP_Error(
				'dpwc_history_invalid_response',
				__( 'Fraud.bd returned an invalid courier history response.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$failure_rate = 100 - $success_rate;

		return array(
			'delivered'    => $delivered,
			'cancelled'    => 'N/A',
			'returned'     => max( 0, $total - $delivered ),
			'success_rate' => $success_rate,
			'risk_score'   => $failure_rate >= 50 ? 'High' : ( $failure_rate >= 25 ? 'Medium' : 'Low' ),
			'couriers'     => $breakdown,
		);
	}

	/**
	 * Normalize and verify courier-specific counts.
	 *
	 * @param mixed $value Provider courier breakdown.
	 * @return array<int, array<string, float|int|string>>|WP_Error
	 */
	private static function breakdown( $value ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'dpwc_history_invalid_response' );
		}

		$breakdown = array();
		foreach ( $value as $courier ) {
			if ( ! is_array( $courier ) ) {
				return new WP_Error( 'dpwc_history_invalid_response' );
			}

			$name        = isset( $courier['courier'] ) && is_scalar( $courier['courier'] ) ? sanitize_text_field( (string) $courier['courier'] ) : '';
			$total       = self::count( $courier['orders'] ?? null );
			$delivered   = self::count( $courier['delivered'] ?? null );
			$returned    = self::count( $courier['returned'] ?? null );
			$performance = self::rate( $courier['performance'] ?? null );

			if ( '' === $name || null === $total || null === $delivered || $delivered > $total ) {
				return new WP_Error( 'dpwc_history_invalid_response' );
			}
			if ( null === $returned ) {
				$returned = max( 0, $total - $delivered );
			}
			if ( null === $performance ) {
				$performance = $total > 0 ? round( ( $delivered / $total ) * 100, 2 ) : 0;
			}

			if ( 0 === $total ) {
				continue;
			}

			$breakdown[] = array(
				'courier'     => $name,
				'total'       => $total,
				'delivered'   => $delivered,
				'returned'    => $returned,
				'performance' => $performance,
			);
		}

		return $breakdown;
	}

	/**
	 * Normalize a non-negative count.
	 *
	 * @param mixed $value Provider count.
	 * @return int|null
	 */
	private static function count( $value ): ?int {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! is_string( $value ) ) {
			return null;
		}

		if ( ! is_numeric( $value ) || (float) $value < 0 ) {
			return null;
		}

		return absint( $value );
	}

	/**
	 * Normalize an API-provided percentage.
	 *
	 * @param mixed $value Provider percentage.
	 * @return float|null
	 */
	private static function rate( $value ): ?float {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! is_string( $value ) ) {
			return null;
		}

		if ( ! is_numeric( $value ) || (float) $value < 0 || (float) $value > 100 ) {
			return null;
		}

		return round( (float) $value, 2 );
	}
}
