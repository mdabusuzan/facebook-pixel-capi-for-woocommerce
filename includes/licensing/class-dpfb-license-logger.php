<?php
/**
 * Internal license logger.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores sanitized license events for debug review.
 */
final class DPFB_License_Logger {
	/**
	 * Log option name.
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'dpfb_license_logs';

	/**
	 * Maximum retained logs.
	 *
	 * @var int
	 */
	private const MAX_LOGS = 50;

	/**
	 * Add a license log event.
	 *
	 * @param string               $event   Event key.
	 * @param array<string, mixed> $context Sanitized context.
	 * @return void
	 */
	public static function log( string $event, array $context = array() ): void {
		$allowed_events = array(
			'license_activated',
			'license_deactivated',
			'license_validated',
			'license_expired',
			'license_revoked',
			'license_invalid',
			'license_server_unreachable',
			'update_check_success',
			'update_check_failed',
			'download_token_failed',
		);

		if ( ! in_array( $event, $allowed_events, true ) ) {
			return;
		}

		$logs = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}

		array_unshift(
			$logs,
			array(
				'time'    => current_time( 'mysql' ),
				'event'   => $event,
				'context' => self::sanitize_context( $context ),
			)
		);

		$logs = array_slice( $logs, 0, self::MAX_LOGS );
		update_option( self::OPTION_NAME, $logs, false );
	}

	/**
	 * Get retained logs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_logs(): array {
		$logs = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $logs ) ) {
			return array();
		}

		$clean = array();
		foreach ( $logs as $log ) {
			if ( ! is_array( $log ) ) {
				continue;
			}

			$entry = array();
			foreach ( $log as $key => $value ) {
				if ( is_string( $key ) ) {
					$entry[ $key ] = $value;
				}
			}

			if ( ! empty( $entry ) ) {
				$clean[] = $entry;
			}
		}

		return $clean;
	}

	/**
	 * Create log option if missing.
	 *
	 * @return void
	 */
	public static function maybe_install(): void {
		if ( ! is_array( get_option( self::OPTION_NAME, null ) ) ) {
			add_option( self::OPTION_NAME, array(), '', false );
		}
	}

	/**
	 * Sanitize context and mask sensitive values.
	 *
	 * @param array<string, mixed> $context Raw context.
	 * @return array<string, string>
	 */
	private static function sanitize_context( array $context ): array {
		$clean = array();

		foreach ( $context as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}

			$value_string = self::stringify_value( $value );
			if ( in_array( $key, array( 'license_key', 'order_email', 'package_url', 'api_url', 'endpoint', 'request', 'response', 'token' ), true ) ) {
				$clean[ $key ] = self::mask_value( $value_string );
				continue;
			}

			$clean[ $key ] = sanitize_text_field( $value_string );
		}

		return $clean;
	}

	/**
	 * Convert log context value to a safe string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function stringify_value( $value ): string {
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		$encoded = wp_json_encode( $value );

		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Mask sensitive values.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function mask_value( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		if ( is_email( $value ) ) {
			$parts = explode( '@', $value );
			return substr( $parts[0], 0, 2 ) . '***@' . $parts[1];
		}

		return substr( $value, 0, 4 ) . '***' . substr( $value, -4 );
	}
}
