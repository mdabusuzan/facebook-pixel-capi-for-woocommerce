<?php
/**
 * FraudBD courier history provider.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FraudBD courier history provider.
 */
final class Courier_API_FraudBD extends Courier_API_Provider {
	/**
	 * Endpoint used by the FraudBD support-provided WordPress plugin.
	 */
	private const ENDPOINT = 'https://fraudbd.com/api/wp-plugin/check-courier-info';

	/**
	 * Retrieve courier history.
	 *
	 * @param string $phone Normalized phone.
	 * @return array<string, float|int|string>|WP_Error
	 */
	public function lookup( string $phone ) {
		$response = $this->post_json(
			self::ENDPOINT,
			array( 'phone_number' => $phone ),
			array(
				'api-key' => $this->api_key,
				'api_key' => $this->api_key,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['status'] ) || empty( $response['data'] ) || ! is_array( $response['data'] ) ) {
			$message = isset( $response['message'] ) && is_scalar( $response['message'] )
				? sanitize_text_field( (string) $response['message'] )
				: __( 'FraudBD returned no courier history data.', 'devpsoft-fb-pixel-capi' );

			return new WP_Error( 'dpwc_history_empty_response', $message );
		}

		$summary = isset( $response['data']['totalSummary'] ) && is_array( $response['data']['totalSummary'] )
			? $response['data']['totalSummary']
			: array();

		$total        = self::count( $summary['total'] ?? null );
		$delivered    = self::count( $summary['success'] ?? null );
		$cancelled    = self::count( $summary['cancel'] ?? null );
		$success_rate = self::rate( $summary['successRate'] ?? null );
		$cancel_rate  = self::rate( $summary['cancelRate'] ?? null );
		$breakdown    = self::breakdown( $response['data']['Summaries'] ?? null );

		if (
			null === $total
			|| null === $delivered
			|| null === $cancelled
			|| null === $success_rate
			|| null === $cancel_rate
			|| is_wp_error( $breakdown )
			|| $total !== $delivered + $cancelled
		) {
			return new WP_Error(
				'dpwc_history_invalid_response',
				__( 'FraudBD returned an invalid courier history response.', 'devpsoft-fb-pixel-capi' )
			);
		}

		if (
			$breakdown['total'] !== $total
			|| $breakdown['success'] !== $delivered
			|| $breakdown['cancel'] !== $cancelled
		) {
			return new WP_Error(
				'dpwc_history_invalid_response',
				__( 'FraudBD returned inconsistent courier history totals.', 'devpsoft-fb-pixel-capi' )
			);
		}

		$risk_score = $cancel_rate >= 50 ? 'High' : ( $cancel_rate >= 25 ? 'Medium' : 'Low' );
		if ( $breakdown['rating_risk'] > self::risk_weight( $risk_score ) ) {
			$risk_score = self::risk_label( $breakdown['rating_risk'] );
		}

		return array(
			'delivered'    => $delivered,
			'cancelled'    => $cancelled,
			'returned'     => 'N/A',
			'success_rate' => $success_rate,
			'risk_score'   => $risk_score,
			'couriers'     => $breakdown['rows'],
		);
	}

	/**
	 * Normalize delivery-count and rating-based courier summaries.
	 *
	 * Rating rows are excluded from aggregate counts, matching FraudBD's
	 * documented totalSummary behavior.
	 *
	 * @param mixed $value Provider courier summaries.
	 * @return array{rows:array<int,array<string,float|int|string>>,total:int,success:int,cancel:int,rating_risk:int}|WP_Error
	 */
	private static function breakdown( $value ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'dpwc_history_invalid_response' );
		}

		$rows        = array();
		$total       = 0;
		$success     = 0;
		$cancel      = 0;
		$rating_risk = 0;

		foreach ( $value as $name => $courier ) {
			if ( ! is_scalar( $name ) || ! is_array( $courier ) ) {
				return new WP_Error( 'dpwc_history_invalid_response' );
			}

			$name      = sanitize_text_field( (string) $name );
			$data_type = isset( $courier['data_type'] ) && is_scalar( $courier['data_type'] )
				? sanitize_key( (string) $courier['data_type'] )
				: 'delivery';

			if ( '' === $name || ! in_array( $data_type, array( 'delivery', 'rating' ), true ) ) {
				return new WP_Error( 'dpwc_history_invalid_response' );
			}

			if ( 'rating' === $data_type ) {
				$customer_rating = isset( $courier['customer_rating'] ) && is_scalar( $courier['customer_rating'] )
					? sanitize_key( (string) $courier['customer_rating'] )
					: '';
				$risk_level      = isset( $courier['risk_level'] ) && is_scalar( $courier['risk_level'] )
					? sanitize_key( (string) $courier['risk_level'] )
					: 'unknown';
				$performance     = self::rate( $courier['success_rate'] ?? null );

				if ( '' === $customer_rating || ! in_array( $risk_level, array( 'low', 'medium', 'high', 'very_high', 'unknown' ), true ) ) {
					return new WP_Error( 'dpwc_history_invalid_response' );
				}

				$rating_risk = max( $rating_risk, self::risk_weight( $risk_level ) );
				$rows[]      = array(
					'courier'     => $name,
					'type'        => __( 'Rating', 'devpsoft-fb-pixel-capi' ),
					'total'       => 'N/A',
					'result'      => self::humanize( $customer_rating ),
					'failed'      => self::humanize( $risk_level ),
					'performance' => null === $performance ? 'N/A' : $performance,
				);
				continue;
			}

			$courier_total   = self::count( $courier['total'] ?? null );
			$courier_success = self::count( $courier['success'] ?? null );
			$courier_cancel  = self::count( $courier['cancel'] ?? null );

			if ( null === $courier_total || null === $courier_success || null === $courier_cancel || $courier_total !== $courier_success + $courier_cancel ) {
				return new WP_Error( 'dpwc_history_invalid_response' );
			}

			$total   += $courier_total;
			$success += $courier_success;
			$cancel  += $courier_cancel;

			$rows[] = array(
				'courier'     => $name,
				'type'        => __( 'Delivery', 'devpsoft-fb-pixel-capi' ),
				'total'       => $courier_total,
				'result'      => $courier_success,
				'failed'      => $courier_cancel,
				'performance' => $courier_total > 0 ? round( ( $courier_success / $courier_total ) * 100, 2 ) : 0,
			);
		}

		return array(
			'rows'        => $rows,
			'total'       => $total,
			'success'     => $success,
			'cancel'      => $cancel,
			'rating_risk' => $rating_risk,
		);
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

	/**
	 * Convert a provider risk value to a comparable weight.
	 *
	 * @param string $risk Risk value.
	 * @return int
	 */
	private static function risk_weight( string $risk ): int {
		$risk = sanitize_key( $risk );

		if ( in_array( $risk, array( 'high', 'very_high' ), true ) ) {
			return 3;
		}

		if ( 'medium' === $risk ) {
			return 2;
		}

		return 'low' === $risk ? 1 : 0;
	}

	/**
	 * Convert a risk weight to the normalized UI label.
	 *
	 * @param int $weight Risk weight.
	 * @return string
	 */
	private static function risk_label( int $weight ): string {
		if ( $weight >= 3 ) {
			return 'High';
		}

		return 2 === $weight ? 'Medium' : 'Low';
	}

	/**
	 * Convert an API enum to a readable label.
	 *
	 * @param string $value API enum.
	 * @return string
	 */
	private static function humanize( string $value ): string {
		return ucwords( str_replace( '_', ' ', sanitize_key( $value ) ) );
	}
}
