<?php
/**
 * Utility helpers for DevPsoft Facebook Pixel & CAPI for WooCommerce.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.PHP.YodaConditions

/**
 * Utility helper methods.
 */
class DPFB_Utils {
	/**
	 * Runtime event IDs stored for deduplication.
	 *
	 * @var array<string, string>
	 */
	private static $request_event_ids = array();

	/**
	 * Get default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
		return array(
			'pixel_id'                    => '',
			'access_token'                => '',
			'verify_meta_tag'             => '',
			'enable_browser'              => 1,
			'enable_capi'                 => 1,
			'enable_consent_gate'         => 0,
			'enable_geo_ldu'              => 0,
			'enable_pageview'             => 1,
			'enable_viewcontent'          => 1,
			'enable_addtocart'            => 1,
			'enable_removefromcart'       => 1,
			'enable_initiatecheckout'     => 1,
			'enable_purchase'             => 1,
			'enable_completeregistration' => 1,
			'enable_login'                => 1,
			'enable_timeonpage'           => 1,
			'enable_pagescroll'           => 1,
			'enable_form'                 => 1,
			'enable_outboundclick'        => 1,
			'enable_internalclick'        => 1,
			'enable_viewcategory'         => 1,
			'enable_search'               => 1,
			'enable_emailclick'           => 1,
			'enable_phoneclick'           => 1,
			'enable_download'             => 1,
			'time_on_page_seconds'        => 30,
			'page_scroll_percent'         => 50,
			'auto_event_delay_ms'         => 0,
			'enable_landing_page_ad_mode' => 0,
			'landing_page_order_button_id' => 'dp-order-now',
			'landing_page_url_path'       => '',
			'enable_incomplete_orders'    => 0,
			'incomplete_order_abandon_minutes' => 30,
			'incomplete_order_retention_days' => 30,
			'incomplete_order_auto_email' => 0,
			'incomplete_order_auto_sms'   => 0,
			'incomplete_order_email_delay_value' => 30,
			'incomplete_order_email_delay_unit' => 'minutes',
			'incomplete_order_email_step2_delay_value' => 24,
			'incomplete_order_email_step2_delay_unit' => 'hours',
			'incomplete_order_sms_provider' => 'hook',
			'incomplete_order_sms_webhook_url' => '',
			'incomplete_order_sms_webhook_token' => '',
			'incomplete_order_sms_api_key' => '',
			'incomplete_order_sms_api_secret' => '',
			'incomplete_order_sms_sender_id' => '',
			'incomplete_order_sms_username' => '',
			'incomplete_order_sms_gateway_url' => '',
			'incomplete_order_sms_step1_delay_value' => 5,
			'incomplete_order_sms_step1_delay_unit' => 'minutes',
			'incomplete_order_sms_step2_delay_value' => 24,
			'incomplete_order_sms_step2_delay_unit' => 'hours',
			'incomplete_order_sms_template_1' => 'Hi {name}, your order is waiting. Complete it here: {checkout_url}',
			'incomplete_order_sms_template_2' => 'Reminder: your order is still pending. Complete it here: {checkout_url}',
			'incomplete_order_sms_step2_delay_minutes' => 60,
			'incomplete_order_email_subject' => 'Complete your order',
			'incomplete_order_email_subject_2' => 'Reminder: complete your order',
			'incomplete_order_recovery_message' => 'Hi {name}, your cart is waiting. Complete your order here: {checkout_url}',
			'incomplete_order_recovery_message_2' => 'Reminder: your cart is still waiting. Complete your order here: {checkout_url}',
			'click_exclusions'            => '',
			'form_exclusions'             => '',
			'enable_firsttimebuyer'       => 1,
			'enable_returningcustomer'    => 1,
			'enable_frequentshopper'      => 1,
			'enable_vipclient'            => 1,
			'enable_bigwhale'             => 1,
			'use_sku'                     => 0,
			'variable_use_parent_id'      => 1,
			'enable_product_tags'         => 1,
			'track_processing'            => 1,
			'track_completed'             => 1,
			'purchase_value_mode'         => 'order_total',
			'purchase_value_percent'      => 100,
			'purchase_value_fixed'        => 0,
			'enable_test_mode'            => 0,
			'test_event_code'             => '',
			'debug_enabled'               => 1,
			'enable_external_id'          => 1,
			'external_id_expire_days'     => 730,
			'enable_dob_advanced_matching' => 1,
			'dob_field_selectors'         => "#dpm_date_of_birth\ninput[name=\"dpm_date_of_birth\"]\n#billing_dob\ninput[name=\"billing_dob\"]\n#billing_date_of_birth\ninput[name=\"billing_date_of_birth\"]\n#date_of_birth\ninput[name=\"date_of_birth\"]\n#dob\ninput[name=\"dob\"]\n#birthday\ninput[name=\"birthday\"]",
			'gender_field_selectors'      => "#dpm_gender\nselect[name=\"dpm_gender\"]\ninput[name=\"dpm_gender\"]\n#billing_gender\nselect[name=\"billing_gender\"]\ninput[name=\"billing_gender\"]\n#gender\nselect[name=\"gender\"]\ninput[name=\"gender\"]",
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
	}

	/**
	 * Get plugin settings with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$settings = get_option( 'dpfb_settings', array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, self::get_default_settings() );
	}

	/**
	 * Read a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function setting( string $key, $default = '' ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
		$settings = self::get_settings();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Normalize checkbox value to 0/1.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_checkbox( $value ): int {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Check whether DOB advanced matching is enabled.
	 *
	 * @return bool
	 */
	public static function is_dob_advanced_matching_enabled(): bool {
		return (bool) self::setting( 'enable_dob_advanced_matching', 0 );
	}

	/**
	 * Get configured DOB field selectors for browser capture.
	 *
	 * @return array<int, string>
	 */
	public static function get_dob_field_selectors(): array {
		$selectors = (string) self::setting( 'dob_field_selectors', '' );
		$selectors = preg_split( '/[\r\n,]+/', $selectors );

		if ( ! is_array( $selectors ) ) {
			return array();
		}

		$clean = array();
		foreach ( $selectors as $selector ) {
			$selector = sanitize_text_field( (string) $selector );
			if ( '' !== $selector ) {
				$clean[] = $selector;
			}
		}

		return array_values(
			array_unique(
				array_merge(
					array(
						'#dpm_date_of_birth',
						'input[name="dpm_date_of_birth"]',
					),
					$clean
				)
			)
		);
	}

	/**
	 * Get configured gender field selectors for browser capture.
	 *
	 * @return array<int, string>
	 */
	public static function get_gender_field_selectors(): array {
		$selectors = (string) self::setting( 'gender_field_selectors', '' );
		$selectors = preg_split( '/[\r\n,]+/', $selectors );

		if ( ! is_array( $selectors ) ) {
			return array();
		}

		$clean = array();
		foreach ( $selectors as $selector ) {
			$selector = sanitize_text_field( (string) $selector );
			if ( '' !== $selector ) {
				$clean[] = $selector;
			}
		}

		return array_values(
			array_unique(
				array_merge(
					array(
						'#dpm_gender',
						'select[name="dpm_gender"]',
						'input[name="dpm_gender"]',
					),
					$clean
				)
			)
		);
	}

	/**
	 * Check if consent is granted.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function is_consent_allowed( int $order_id = 0 ): bool {
		if ( ! self::setting( 'enable_consent_gate', 0 ) ) {
			return true;
		}

		$order_id = absint( $order_id );
		$allowed  = false;

		if ( $order_id ) {
			$stored = get_post_meta( $order_id, '_dpfb_consent', true );
			if ( $stored !== '' ) {
				$allowed = ( (int) $stored ) === 1;
			}
		}

		if ( ! $allowed ) {
			$cookie = strtolower( (string) self::get_cookie_value( 'dpfb_consent' ) );
			if ( in_array( $cookie, array( '1', 'true', 'yes', 'granted', 'allow' ), true ) ) {
				$allowed = true;
			}
		}

		$allowed = apply_filters( 'dpfb_consent_allowed', $allowed, $order_id );

		return (bool) $allowed;
	}

	/**
	 * Sanitize domain verification tokens input.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_verification_meta_tags( $value ): string {
		$value = is_scalar( $value ) ? (string) wp_unslash( $value ) : '';
		$lines = preg_split( '/\r\n|\r|\n/', $value );
		$clean = array();

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );

			if ( $line === '' ) {
				continue;
			}

			if ( preg_match( '/content\s*=\s*[\"\']([^\"\']+)[\"\']/i', $line, $matches ) ) {
				$line = trim( $matches[1] );
			} else {
				$line = trim( wp_strip_all_tags( $line ) );
			}

			$line = preg_replace( '/^facebook-domain-verification\s*[:=]\s*/i', '', $line );
			$line = preg_replace( '/[^A-Za-z0-9_\-]/', '', $line );

			if ( $line !== '' ) {
				$clean[] = $line;
			}
		}

		$clean = array_values( array_unique( $clean ) );

		return implode( "\n", $clean );
	}

	/**
	 * Get domain verification tokens.
	 *
	 * @return array<int, string>
	 */
	public static function get_domain_verification_tokens(): array {
		$raw = self::setting( 'verify_meta_tag', '' );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return array();
		}

		$lines  = preg_split( '/\r\n|\r|\n/', $raw );
		$tokens = array();

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( $line !== '' ) {
				$tokens[] = $line;
			}
		}

		return array_values( array_unique( $tokens ) );
	}

	/**
	 * Generate an event ID.
	 *
	 * @param string $prefix Prefix.
	 * @return string
	 */
	public static function generate_event_id( string $prefix = 'event' ): string {
		$prefix = preg_replace( '/[^a-z0-9_\-]/i', '', strtolower( (string) $prefix ) );
		$prefix = $prefix ? $prefix : 'event';

		return 'dpfb_' . $prefix . '_' . wp_generate_uuid4();
	}

	/**
	 * Get cached request event ID.
	 *
	 * @param string $key Cache key.
	 * @return string
	 */
	public static function get_request_event_id( string $key ): string {
		$key = preg_replace( '/[^a-z0-9_\-]/i', '', strtolower( (string) $key ) );
		$key = $key ? $key : 'event';

		if ( ! isset( self::$request_event_ids[ $key ] ) ) {
			self::$request_event_ids[ $key ] = self::generate_event_id( $key );
		}

		return self::$request_event_ids[ $key ];
	}

	/**
	 * Get or create purchase event ID.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function get_or_create_purchase_event_id( int $order_id ): string {
		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return '';
		}

		$event_id = get_post_meta( $order_id, '_dpfb_purchase_event_id', true );
		if ( ! $event_id ) {
			$event_id = self::generate_event_id( 'purchase' );
			update_post_meta( $order_id, '_dpfb_purchase_event_id', $event_id );
		}

		return sanitize_text_field( $event_id );
	}

	/**
	 * Get or create order event ID.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $key      Event key.
	 * @return string
	 */
	public static function get_or_create_order_event_id( int $order_id, string $key ): string {
		$order_id = absint( $order_id );
		$key      = preg_replace( '/[^a-z0-9_\-]/i', '', strtolower( (string) $key ) );

		if ( ! $order_id || $key === '' ) {
			return '';
		}

		$meta_key = '_dpfb_' . $key . '_event_id';
		$event_id = get_post_meta( $order_id, $meta_key, true );

		if ( ! $event_id ) {
			$event_id = self::generate_event_id( $key );
			update_post_meta( $order_id, $meta_key, $event_id );
		}

		return sanitize_text_field( (string) $event_id );
	}

	/**
	 * Sanitize a plain text value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_text_value( $value ): string {
		return trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Sanitize meta click ID.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_meta_click_id( $value ): string {
		$value = (string) $value;
		$value = str_replace( array( "\r", "\n", "\0" ), '', $value );

		return trim( $value );
	}

	/**
	 * Normalize fbclid value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_meta_fbclid( $value ): string {
		$value = self::sanitize_meta_click_id( $value );

		if ( $value === '' ) {
			return '';
		}

		$value = preg_replace( '/^(?:fbclid[=.:])+?/i', '', $value );
		$value = preg_replace( '/^fbclid/i', '', $value );
		$value = ltrim( (string) $value, '.:=' );

		return self::sanitize_meta_click_id( $value );
	}

	/**
	 * Sanitize fbc value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_meta_fbc( $value ): string {
		$value = self::sanitize_meta_click_id( $value );

		if ( $value === '' ) {
			return '';
		}

		if ( preg_match( '/^fb\.1\.(\d+)\.(.+)$/', $value, $matches ) === 1 ) {
			$timestamp = self::normalize_meta_creation_time( $matches[1] );
			$fbclid    = self::normalize_meta_fbclid( $matches[2] );

			if ( $timestamp > 0 && $fbclid !== '' ) {
				return 'fb.1.' . $timestamp . '.' . $fbclid;
			}

			return '';
		}

		if ( preg_match( '/^fb\.1\.\d+\..+$/', $value ) !== 1 ) {
			return '';
		}

		return $value;
	}

	/**
	 * Normalize email value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_email( $value ): string {
		return strtolower( trim( (string) $value ) );
	}

	/**
	 * Normalize phone value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_phone( $value ): string {
		return preg_replace( '/[^0-9]/', '', (string) $value );
	}

	/**
	 * Normalize plain text value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_plain( $value ): string {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/\s+/', ' ', $value );

		return $value;
	}

	/**
	 * Normalize date of birth for Meta advanced matching.
	 *
	 * @param mixed $value Raw date value.
	 * @return string
	 */
	public static function normalize_date_of_birth( $value ): string {
		$value = trim( (string) $value );
		if ( $value === '' ) {
			return '';
		}

		$year  = 0;
		$month = 0;
		$day   = 0;

		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $matches ) ) {
			$year  = absint( $matches[1] );
			$month = absint( $matches[2] );
			$day   = absint( $matches[3] );
			if ( ! checkdate( $month, $day, $year ) ) {
				$day   = absint( substr( $value, 0, 2 ) );
				$month = absint( substr( $value, 2, 2 ) );
				$year  = absint( substr( $value, 4, 4 ) );
			}
		} elseif ( preg_match( '/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $value, $matches ) ) {
			$year  = absint( $matches[1] );
			$month = absint( $matches[2] );
			$day   = absint( $matches[3] );
		} elseif ( preg_match( '/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $value, $matches ) ) {
			$day   = absint( $matches[1] );
			$month = absint( $matches[2] );
			$year  = absint( $matches[3] );
		}

		if ( $year < 1900 || $year > (int) gmdate( 'Y' ) || ! checkdate( $month, $day, $year ) ) {
			return '';
		}

		return sprintf( '%04d%02d%02d', $year, $month, $day );
	}

	/**
	 * Normalize gender for Meta advanced matching.
	 *
	 * @param mixed $value Raw gender value.
	 * @return string
	 */
	public static function normalize_gender( $value ): string {
		$value = strtolower( self::sanitize_text_value( $value ) );
		$value = preg_replace( '/[^a-z]/', '', $value );

		if ( in_array( $value, array( 'm', 'male', 'man', 'men' ), true ) ) {
			return 'm';
		}

		if ( in_array( $value, array( 'f', 'female', 'woman', 'women' ), true ) ) {
			return 'f';
		}

		return '';
	}

	/**
	 * Hash a personal data value.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Value type.
	 * @return string
	 */
	public static function hash_personal_value( $value, string $type = 'plain' ): string {
		$value = (string) $value;

		switch ( $type ) {
			case 'email':
				$value = self::normalize_email( $value );
				break;
			case 'phone':
				$value = self::normalize_phone( $value );
				break;
			case 'date_of_birth':
				$value = self::normalize_date_of_birth( $value );
				break;
			case 'gender':
				$value = self::normalize_gender( $value );
				break;
			default:
				$value = self::normalize_plain( $value );
				break;
		}

		if ( $value === '' ) {
			return '';
		}

		return hash( 'sha256', $value );
	}

	/**
	 * Hash user data map.
	 *
	 * @param mixed $raw_data Raw data.
	 * @return array<string, string>
	 */
	public static function hash_user_data( $raw_data ): array {
		$raw_data = is_array( $raw_data ) ? $raw_data : array();

		$map = array(
			'email'       => array(
				'key'  => 'em',
				'type' => 'email',
			),
			'phone'       => array(
				'key'  => 'ph',
				'type' => 'phone',
			),
			'first_name'  => array(
				'key'  => 'fn',
				'type' => 'plain',
			),
			'last_name'   => array(
				'key'  => 'ln',
				'type' => 'plain',
			),
			'city'        => array(
				'key'  => 'ct',
				'type' => 'plain',
			),
			'state'       => array(
				'key'  => 'st',
				'type' => 'plain',
			),
			'zip'         => array(
				'key'  => 'zp',
				'type' => 'plain',
			),
			'country'     => array(
				'key'  => 'country',
				'type' => 'plain',
			),
			'external_id' => array(
				'key'  => 'external_id',
				'type' => 'plain',
			),
			'gender'      => array(
				'key'  => 'ge',
				'type' => 'gender',
			),
		);

		if ( self::is_dob_advanced_matching_enabled() ) {
			$map['date_of_birth'] = array(
				'key'  => 'db',
				'type' => 'date_of_birth',
			);
		}

		$hashed = array();

		foreach ( $map as $raw_key => $config ) {
			if ( empty( $raw_data[ $raw_key ] ) ) {
				continue;
			}

			$value = self::hash_personal_value( $raw_data[ $raw_key ], $config['type'] );
			if ( $value !== '' ) {
				$hashed[ $config['key'] ] = $value;
			}
		}

		return $hashed;
	}

	/**
	 * Decode JSON or return array.
	 *
	 * @param mixed $value Raw value.
	 * @return array<mixed>
	 */
	public static function sanitize_json_or_array( $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( wp_unslash( $value ), true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		if ( is_array( $value ) ) {
			return $value;
		}

		return array();
	}

	/**
	 * Sanitize user data input.
	 *
	 * @param mixed $value Raw input.
	 * @return array<string, string>
	 */
	public static function sanitize_user_data_input( $value ): array {
		$value = self::sanitize_json_or_array( $value );

		$clean   = array();
		$allowed = array( 'email', 'phone', 'first_name', 'last_name', 'city', 'state', 'zip', 'country', 'external_id', 'gender' );
		if ( self::is_dob_advanced_matching_enabled() ) {
			$allowed[] = 'date_of_birth';
		}

		foreach ( $allowed as $field ) {
			if ( ! isset( $value[ $field ] ) ) {
				continue;
			}

			if ( 'date_of_birth' === $field ) {
				$clean[ $field ] = self::normalize_date_of_birth( $value[ $field ] );
			} elseif ( 'gender' === $field ) {
				$clean[ $field ] = self::normalize_gender( $value[ $field ] );
			} else {
				$clean[ $field ] = self::sanitize_text_value( $value[ $field ] );
			}
		}

		if ( isset( $value['fbp'] ) ) {
			$clean['fbp'] = self::sanitize_meta_click_id( $value['fbp'] );
		}

		if ( isset( $value['fbc'] ) ) {
			$clean['fbc'] = self::sanitize_meta_fbc( $value['fbc'] );
		}

		return $clean;
	}

	/**
	 * Read persisted user seed.
	 *
	 * @return array<string, string>
	 */
	public static function get_persisted_user_seed(): array {
		$raw_cookie = self::get_cookie_value( 'dpfb_advanced_user_data' );
		if ( $raw_cookie === '' ) {
			return array();
		}

		$decoded = json_decode( $raw_cookie, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		return self::sanitize_user_data_input( $decoded );
	}

	/**
	 * Sanitize custom data input.
	 *
	 * @param mixed $value Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_custom_data_input( $value ): array {
		$value = self::sanitize_json_or_array( $value );

		$clean = array();

		if ( isset( $value['content_ids'] ) && is_array( $value['content_ids'] ) ) {
			$clean['content_ids'] = array_values( array_filter( array_map( 'sanitize_text_field', $value['content_ids'] ) ) );
		}

		if ( isset( $value['contents'] ) && is_array( $value['contents'] ) ) {
			$contents = array();

			foreach ( $value['contents'] as $content ) {
				if ( ! is_array( $content ) ) {
					continue;
				}

				$item = array();

				if ( ! empty( $content['id'] ) ) {
					$item['id'] = sanitize_text_field( $content['id'] );
				}

				if ( isset( $content['quantity'] ) ) {
					$item['quantity'] = max( 1, absint( $content['quantity'] ) );
				}

				if ( isset( $content['item_price'] ) ) {
					$item['item_price'] = (float) $content['item_price'];
				}

				if ( ! empty( $item['id'] ) ) {
					$contents[] = $item;
				}
			}

			if ( ! empty( $contents ) ) {
				$clean['contents'] = array_slice( $contents, 0, 20 );
			}
		}

		if ( ! empty( $value['content_type'] ) ) {
			$clean['content_type'] = sanitize_text_field( $value['content_type'] );
		}

		if ( ! empty( $value['content_name'] ) ) {
			$clean['content_name'] = sanitize_text_field( $value['content_name'] );
		}

		if ( ! empty( $value['search_string'] ) ) {
			$clean['search_string'] = sanitize_text_field( (string) $value['search_string'] );
		}

		if ( ! empty( $value['status'] ) && 'completed' === strtolower( sanitize_text_field( (string) $value['status'] ) ) ) {
			$clean['status'] = 'completed';
		}

		if ( ! empty( $value['content_category'] ) ) {
			$clean['content_category'] = sanitize_text_field( $value['content_category'] );
		}

		if ( isset( $value['value'] ) ) {
			$clean['value'] = (float) $value['value'];
		}

		if ( ! empty( $value['currency'] ) ) {
			$currency = self::normalize_currency( (string) $value['currency'], self::get_currency() );
			if ( $currency !== '' ) {
				$clean['currency'] = $currency;
			}
		}

		if ( isset( $value['num_items'] ) ) {
			$clean['num_items'] = absint( $value['num_items'] );
		}

		if ( isset( $value['tags'] ) && is_array( $value['tags'] ) ) {
			$tags = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $value['tags'] ) ) ) );
			if ( ! empty( $tags ) ) {
				$clean['tags'] = array_slice( $tags, 0, 5 );
			}
		}

		if ( ! empty( $value['category_name'] ) ) {
			$clean['category_name'] = sanitize_text_field( (string) $value['category_name'] );
		}

		$float_keys = array( 'product_price', 'subtotal', 'total', 'tax', 'shipping_cost' );
		foreach ( $float_keys as $float_key ) {
			if ( isset( $value[ $float_key ] ) ) {
				$clean[ $float_key ] = (float) $value[ $float_key ];
			}
		}

		if ( ! empty( $value['referrer_url'] ) ) {
			$clean['referrer_url'] = esc_url_raw( $value['referrer_url'] );
		}

		if ( ! empty( $value['event_action'] ) ) {
			$clean['event_action'] = sanitize_text_field( (string) $value['event_action'] );
		}

		if ( ! empty( $value['event_trigger'] ) ) {
			$clean['event_trigger'] = sanitize_text_field( (string) $value['event_trigger'] );
		}

		if ( ! empty( $value['page_title'] ) ) {
			$clean['page_title'] = sanitize_text_field( (string) $value['page_title'] );
		}

		if ( ! empty( $value['download_name'] ) ) {
			$clean['download_name'] = sanitize_text_field( (string) $value['download_name'] );
		}

		if ( ! empty( $value['download_type'] ) ) {
			$clean['download_type'] = sanitize_text_field( (string) $value['download_type'] );
		}

		if ( ! empty( $value['form_class'] ) ) {
			$clean['form_class'] = sanitize_text_field( (string) $value['form_class'] );
		}

		if ( ! empty( $value['form_submit_label'] ) ) {
			$clean['form_submit_label'] = sanitize_text_field( (string) $value['form_submit_label'] );
		}

		if ( isset( $value['order_id'] ) ) {
			$clean['order_id'] = sanitize_text_field( (string) $value['order_id'] );
		}

		if ( isset( $value['shipping_cost'] ) ) {
			$clean['shipping_cost'] = (float) $value['shipping_cost'];
		}

		if ( isset( $value['coupon_used'] ) ) {
			$clean['coupon_used'] = (int) (bool) $value['coupon_used'];
		}

		if ( ! empty( $value['coupon_name'] ) ) {
			$clean['coupon_name'] = sanitize_text_field( (string) $value['coupon_name'] );
		}

		if ( isset( $value['transactions_count'] ) ) {
			$clean['transactions_count'] = absint( $value['transactions_count'] );
		}

		if ( isset( $value['average_order'] ) ) {
			$clean['average_order'] = (float) $value['average_order'];
		}

		if ( isset( $value['predicted_ltv'] ) ) {
			$clean['predicted_ltv'] = (float) $value['predicted_ltv'];
		}

		return $clean;
	}

	/**
	 * Sanitize event name.
	 *
	 * @param mixed $event_name Raw name.
	 * @return string
	 */
	public static function sanitize_event_name( $event_name ): string {
		$raw_event_name = preg_replace( '/[^A-Za-z0-9_]/', '', sanitize_text_field( (string) $event_name ) );
		$event_name     = strtolower( $raw_event_name );

		$map = array(
			'pageview'             => 'PageView',
			'viewcontent'          => 'ViewContent',
			'addtocart'            => 'AddToCart',
			'removefromcart'       => 'RemoveFromCart',
			'initiatecheckout'     => 'InitiateCheckout',
			'purchase'             => 'Purchase',
			'completeregistration' => 'CompleteRegistration',
		);

		if ( isset( $map[ $event_name ] ) ) {
			return $map[ $event_name ];
		}

		return $raw_event_name !== '' ? $raw_event_name : '';
	}

	/**
	 * Get server value by keys.
	 *
	 * @param array<int, string>|string $keys Keys to check.
	 * @return string
	 */
	public static function get_server_value( $keys ): string {
		foreach ( (array) $keys as $key ) {
			$value = self::get_raw_server_value( $key );
			if ( $value !== '' ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Get raw server value.
	 *
	 * @param string $key Server key.
	 * @return string
	 */
	protected static function get_raw_server_value( string $key ): string {
		$key = strtoupper( sanitize_key( (string) $key ) );
		if ( $key === '' ) {
			return '';
		}

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized through helper before later contextual sanitization.
		return isset( $_SERVER[ $key ] ) ? wp_unslash( $_SERVER[ $key ] ) : '';
	}

	/**
	 * Get POST value.
	 *
	 * @param string $key     Request key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get_post_value( string $key, $default = '' ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
		$key = sanitize_key( (string) $key );
		if ( $key === '' ) {
			return $default;
		}

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Raw input is unslashed here and sanitized by the caller for context.
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
	}

	/**
	 * Get request value.
	 *
	 * @param string $key     Request key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get_request_value( string $key, $default = '' ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
		$key = sanitize_key( (string) $key );
		if ( $key === '' ) {
			return $default;
		}

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Recommended -- Raw input is unslashed here and sanitized by the caller for context.
		return isset( $_REQUEST[ $key ] ) ? wp_unslash( $_REQUEST[ $key ] ) : $default;
	}

	/**
	 * Get current URL.
	 *
	 * @return string
	 */
	public static function get_current_url(): string {
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host   = self::get_server_value( array( 'HTTP_HOST' ) );
		$uri    = self::get_server_value( array( 'REQUEST_URI' ) );

		return esc_url_raw( $scheme . $host . $uri );
	}

	/**
	 * Get product permalink URL.
	 *
	 * @param WC_Product|WC_Product_Variation|null $product Product instance.
	 * @return string
	 */
	public static function get_product_permalink_url( $product = null ): string {
		$product_id = 0;

		if ( $product instanceof WC_Product_Variation ) {
			$product_id = absint( $product->get_parent_id() );
		} elseif ( $product instanceof WC_Product ) {
			$product_id = absint( $product->get_id() );
		} elseif ( function_exists( 'is_product' ) && is_product() ) {
			$product_id = absint( get_the_ID() );
		}

		if ( ! $product_id ) {
			return '';
		}

		$permalink = get_permalink( $product_id );

		return $permalink ? esc_url_raw( $permalink ) : '';
	}

	/**
	 * Resolve context-based source URL.
	 *
	 * @param string $context  Context key.
	 * @param mixed  $resource Context resource.
	 * @return string
	 */
	public static function get_context_source_url( string $context = '', $resource = null ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.resourceFound
		$context = strtolower( sanitize_key( (string) $context ) );

		if ( in_array( $context, array( 'viewcontent', 'product' ), true ) ) {
			$product_url = self::get_product_permalink_url( $resource );
			if ( $product_url !== '' ) {
				return $product_url;
			}
		}

		if ( in_array( $context, array( 'initiatecheckout', 'checkout' ), true ) && function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = wc_get_checkout_url();
			if ( $checkout_url ) {
				return esc_url_raw( $checkout_url );
			}
		}

		if ( in_array( $context, array( 'purchase', 'order-received' ), true ) && $resource instanceof WC_Order ) {
			if ( method_exists( $resource, 'get_checkout_order_received_url' ) ) {
				$order_received_url = $resource->get_checkout_order_received_url();
				if ( $order_received_url ) {
					return esc_url_raw( $order_received_url );
				}
			}

			$saved_source_url = $resource->get_meta( '_dpfb_source_url', true );
			if ( $saved_source_url ) {
				return esc_url_raw( $saved_source_url );
			}
		}

		$current_url = self::get_current_url();
		if ( $current_url !== '' ) {
			return $current_url;
		}

		return self::get_tracking_source_url();
	}

	/**
	 * Get client IP address.
	 *
	 * @return string
	 */
	public static function get_client_ip_address(): string {
		$keys = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_TRUE_CLIENT_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'REMOTE_ADDR',
		);

		foreach ( $keys as $key ) {
			$value = self::get_server_value( array( $key ) );
			if ( ! $value ) {
				continue;
			}

			$parts = array_map( 'trim', explode( ',', $value ) );
			foreach ( $parts as $candidate ) {
				if ( ! self::is_public_client_ip_address( $candidate ) ) {
					continue;
				}

				/**
				 * Filters the resolved public client IP address.
				 *
				 * @param string $candidate Resolved public IP address.
				 * @param string $key       Server header used as the source.
				 */
				$filtered = trim( (string) apply_filters( 'dpfb_client_ip_address', $candidate, $key ) );
				if ( self::is_public_client_ip_address( $filtered ) ) {
					return $filtered;
				}
			}
		}

		$filtered = trim( (string) apply_filters( 'dpfb_client_ip_address', '', '' ) );

		return self::is_public_client_ip_address( $filtered ) ? $filtered : '';
	}

	/**
	 * Validate a public client IP address for CAPI user data.
	 *
	 * @param string $ip_address Candidate IP address.
	 * @return bool
	 */
	private static function is_public_client_ip_address( string $ip_address ): bool {
		$ip_address = trim( $ip_address );
		if ( '' === $ip_address || in_array( $ip_address, array( '0.0.0.0', '1.2.3.4', '127.0.0.1', '::1' ), true ) ) {
			return false;
		}

		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		if ( false === filter_var( $ip_address, FILTER_VALIDATE_IP, $flags ) ) {
			return false;
		}

		$packed = inet_pton( $ip_address );
		if ( false === $packed ) {
			return false;
		}

		if ( 4 === strlen( $packed ) ) {
			$octets = array_values( unpack( 'C4', $packed ) );
			$first  = $octets[0];
			$second = $octets[1];
			$third  = $octets[2];

			if (
				( 100 === $first && $second >= 64 && $second <= 127 )
				|| ( 192 === $first && 0 === $second && in_array( $third, array( 0, 2 ), true ) )
				|| ( 192 === $first && 88 === $second && 99 === $third )
				|| ( 198 === $first && in_array( $second, array( 18, 19 ), true ) )
				|| ( 198 === $first && 51 === $second && 100 === $third )
				|| ( 203 === $first && 0 === $second && 113 === $third )
				|| $first >= 224
			) {
				return false;
			}
		}

		if ( 16 === strlen( $packed ) ) {
			$first  = ord( $packed[0] );
			$second = ord( $packed[1] );
			if (
				0xff === $first
				|| ( 0xfc === ( $first & 0xfe ) )
				|| ( 0xfe === $first && 0x80 === ( $second & 0xc0 ) )
				|| 0 === strncmp( $packed, "\x20\x01\x0d\xb8", 4 )
				|| 0 === strncmp( $packed, str_repeat( "\x00", 10 ) . "\xff\xff", 12 )
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get client user agent.
	 *
	 * @return string
	 */
	public static function get_client_user_agent(): string {
		return substr( self::sanitize_text_value( self::get_server_value( array( 'HTTP_USER_AGENT' ) ) ), 0, 512 );
	}

	/**
	 * Detect cache preload requests from common optimization plugins.
	 *
	 * @return bool
	 */
	public static function is_cache_preload_request(): bool {
		if ( wp_doing_ajax() || wp_doing_cron() || is_admin() ) {
			return false;
		}

		$user_agent = strtolower( self::get_client_user_agent() );
		if ( '' === $user_agent ) {
			return false;
		}

		$preload_agents = array(
			'wp rocket/preload',
			'wp-rocket-preload',
			'wp rocket/homepage_preload',
			'wp rocket/homepage preload',
			'lscache_runner',
			'litespeed cache',
			'litespeed-cache',
		);

		foreach ( $preload_agents as $agent ) {
			if ( false !== strpos( $user_agent, $agent ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get request country code.
	 *
	 * @return string
	 */
	public static function get_request_geo_country(): string {
		$value = self::get_server_value(
			array(
				'HTTP_CF_IPCOUNTRY',
				'HTTP_X_COUNTRY_CODE',
				'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
				'HTTP_X_GEO_COUNTRY',
				'HTTP_FASTLY_COUNTRY_CODE',
				'HTTP_X_APPENGINE_COUNTRY',
			)
		);
		$value = strtoupper( self::sanitize_text_value( $value ) );
		$value = preg_replace( '/[^A-Z]/', '', $value );
		if ( strlen( $value ) > 2 ) {
			$value = substr( $value, 0, 2 );
		}
		return $value;
	}

	/**
	 * Get request region/state.
	 *
	 * @return string
	 */
	public static function get_request_geo_state(): string {
		$value = self::get_server_value(
			array(
				'HTTP_CF_REGION',
				'HTTP_X_REGION_CODE',
				'HTTP_CLOUDFRONT_VIEWER_COUNTRY_REGION',
			)
		);
		$value = strtoupper( self::sanitize_text_value( $value ) );
		$value = preg_replace( '/[^A-Z]/', '', $value );
		if ( strlen( $value ) > 3 ) {
			$value = substr( $value, 0, 3 );
		}
		return $value;
	}

	/**
	 * Build geo context for LDU.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, string>
	 */
	public static function get_geo_context( $order = null ): array {
		$country = '';
		$state   = '';
		$source  = '';

		if ( $order instanceof WC_Order ) {
			$country = strtoupper( self::sanitize_text_value( $order->get_billing_country() ) );
			$state   = strtoupper( self::sanitize_text_value( $order->get_billing_state() ) );
			$source  = ( $country || $state ) ? 'order' : '';
		}

		if ( $country === '' ) {
			$country = self::get_request_geo_country();
			if ( $country !== '' ) {
				$source = $source ? $source : 'header';
			}
		}

		if ( $state === '' ) {
			$state = self::get_request_geo_state();
			if ( $state !== '' && $source === '' ) {
				$source = 'header';
			}
		}

		return array(
			'country' => $country,
			'state'   => $state,
			'source'  => $source,
		);
	}

	/**
	 * Check if region should use LDU.
	 *
	 * @param string $country Country code.
	 * @param string $state   State/region code.
	 * @return bool
	 */
	public static function is_ldu_region( string $country, string $state ): bool {
		$country = strtoupper( self::sanitize_text_value( (string) $country ) );
		$state   = strtoupper( self::sanitize_text_value( (string) $state ) );

		$allowed_countries = apply_filters( 'dpfb_ldu_countries', array( 'US' ) );
		if ( ! in_array( $country, $allowed_countries, true ) ) {
			return false;
		}

		if ( $country === 'US' ) {
			$allowed_states = apply_filters( 'dpfb_ldu_us_states', array( 'CA' ) );
			return in_array( $state, $allowed_states, true );
		}

		return false;
	}

	/**
	 * Resolve LDU context.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	public static function get_ldu_context( $order = null ): array {
		$geo     = self::get_geo_context( $order );
		$enabled = false;

		if ( self::setting( 'enable_geo_ldu', 0 ) ) {
			$enabled = self::is_ldu_region( $geo['country'], $geo['state'] );
			$enabled = (bool) apply_filters( 'dpfb_ldu_enabled', $enabled, $geo, $order );
		}

		return array(
			'enabled' => $enabled,
			'country' => $geo['country'],
			'state'   => $geo['state'],
			'source'  => $geo['source'],
		);
	}

	/**
	 * Build pixel LDU payload.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, int|string>
	 */
	public static function get_pixel_ldu_payload( $order = null ): array {
		$context = self::get_ldu_context( $order );
		if ( empty( $context['enabled'] ) ) {
			return array();
		}

		return array(
			'vdpo'  => 'LDU',
			'dpoco' => 0,
			'dpost' => 0,
		);
	}

	/**
	 * Get stored Facebook login ID.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_facebook_login_id( int $user_id = 0 ): string {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return '';
		}

		return sanitize_text_field( (string) get_user_meta( $user_id, '_socplug_social_id_Facebook', true ) );
	}

	/**
	 * Extract fbclid from URL.
	 *
	 * @param string $url URL string.
	 * @return string
	 */
	public static function get_fbclid_from_url( string $url ): string {
		$url = (string) $url;
		if ( $url === '' ) {
			return '';
		}

		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( ! $query ) {
			return '';
		}

		if ( ! preg_match( '/(?:^|&)fbclid=([^&]+)/', $query, $matches ) ) {
			return '';
		}

		return self::sanitize_meta_click_id( rawurldecode( $matches[1] ) );
	}

	/**
	 * Extract UTM parameters from URL.
	 *
	 * @param string $url URL string.
	 * @return array<string, string>
	 */
	public static function get_utm_params_from_url( string $url ): array {
		$url = (string) $url;
		if ( $url === '' ) {
			return array();
		}

		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( ! $query ) {
			return array();
		}

		parse_str( $query, $params );
		if ( ! is_array( $params ) ) {
			return array();
		}

		$map = array(
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_term',
			'utm_content',
		);

		$clean = array();

		foreach ( $map as $key ) {
			if ( ! isset( $params[ $key ] ) ) {
				continue;
			}
			$value = self::sanitize_text_value( $params[ $key ] );
			if ( $value !== '' ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * Append UTM params to custom data.
	 *
	 * @param array  $custom_data Custom data.
	 * @param string $source_url  Source URL.
	 * @return array<string, mixed>
	 */
	public static function append_utm_params( array $custom_data, string $source_url = '' ): array {
		$custom_data = is_array( $custom_data ) ? $custom_data : array();
		$source_url  = esc_url_raw( (string) $source_url );

		$utm = self::get_utm_params_from_url( $source_url );
		if ( ! empty( $utm ) ) {
			foreach ( $utm as $key => $value ) {
				if ( ! isset( $custom_data[ $key ] ) || $custom_data[ $key ] === '' ) {
					$custom_data[ $key ] = $value;
				}
			}
		}

		$referrer = esc_url_raw( (string) wp_get_referer() );
		if ( $referrer !== '' && empty( $custom_data['referrer_url'] ) ) {
			$custom_data['referrer_url'] = $referrer;
		}

		return $custom_data;
	}

	/**
	 * Build fbc from fbclid.
	 *
	 * @param string $fbclid Click ID.
	 * @return string
	 */
	public static function build_fbc_from_fbclid( string $fbclid ): string {
		$fbclid = self::normalize_meta_fbclid( $fbclid );
		if ( $fbclid === '' ) {
			return '';
		}

		return 'fb.1.' . self::get_meta_creation_time() . '.' . $fbclid;
	}

	/**
	 * Generate browser ID.
	 *
	 * @return string
	 */
	public static function generate_browser_id(): string {
		return 'fb.1.' . self::get_meta_creation_time() . '.' . wp_rand( 100000000, 999999999 );
	}

	/**
	 * Get Meta browser/click identifier creation time in milliseconds.
	 *
	 * @return int
	 */
	public static function get_meta_creation_time(): int {
		return (int) floor( microtime( true ) * 1000 );
	}

	/**
	 * Normalize Meta browser/click identifier creation time.
	 *
	 * @param mixed $timestamp Raw timestamp.
	 * @return int
	 */
	public static function normalize_meta_creation_time( $timestamp ): int {
		$timestamp = preg_replace( '/\D+/', '', (string) $timestamp );

		if ( $timestamp === '' ) {
			return 0;
		}

		if ( strlen( $timestamp ) === 10 ) {
			$timestamp .= '000';
		}

		if ( strlen( $timestamp ) !== 13 ) {
			return 0;
		}

		$timestamp = absint( $timestamp );
		$now       = self::get_meta_creation_time();

		if ( $timestamp < 1262304000000 || $timestamp > ( $now + 300000 ) ) {
			return 0;
		}

		return $timestamp;
	}

	/**
	 * Get tracking session value.
	 *
	 * @param string $key Key name.
	 * @return string
	 */
	public static function get_tracking_session_value( string $key ): string {
		if ( ! function_exists( 'WC' ) || ! WC() || empty( WC()->session ) ) {
			return '';
		}

		$key   = (string) $key;
		$value = (string) WC()->session->get( $key, '' );

		if ( 'dpfb_fbp' === $key ) {
			return self::sanitize_meta_click_id( $value );
		}

		if ( 'dpfb_fbc' === $key ) {
			return self::sanitize_meta_fbc( $value );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Set tracking session value.
	 *
	 * @param string $key   Key name.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public static function set_tracking_session_value( string $key, $value ): void {
		$key = (string) $key;
		if ( 'dpfb_fbp' === $key ) {
			$value = self::sanitize_meta_click_id( $value );
		} elseif ( 'dpfb_fbc' === $key ) {
			$value = self::sanitize_meta_fbc( $value );
		} else {
			$value = sanitize_text_field( (string) $value );
		}

		if ( $value === '' || ! function_exists( 'WC' ) || ! WC() || empty( WC()->session ) ) {
			return;
		}

		WC()->session->set( $key, $value );
	}

	/**
	 * Set tracking cookie.
	 *
	 * @param string $name    Cookie name.
	 * @param mixed  $value   Cookie value.
	 * @param int    $expires Expiry timestamp.
	 * @return void
	 */
	public static function set_tracking_cookie( string $name, $value, int $expires = 0 ): void {
		$name = (string) $name;
		if ( '_fbp' === $name ) {
			$value = self::sanitize_meta_click_id( $value );
		} elseif ( '_fbc' === $name ) {
			$value = self::sanitize_meta_fbc( $value );
		} else {
			$value = sanitize_text_field( (string) $value );
		}

		if ( $value === '' || headers_sent() ) {
			return;
		}

		$expires = $expires ? absint( $expires ) : ( time() + ( 90 * DAY_IN_SECONDS ) );

		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( $name, $value, $expires, is_ssl(), false );
		} else {
			setcookie( $name, $value, $expires, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
		}

		$_COOKIE[ $name ] = $value;
	}

	/**
	 * Set JSON tracking cookie.
	 *
	 * @param string $name    Cookie name.
	 * @param mixed  $value   Cookie value.
	 * @param int    $expires Expiry timestamp.
	 * @return void
	 */
	public static function set_json_tracking_cookie( string $name, $value, int $expires = 0 ): void {
		$name = sanitize_key( (string) $name );
		if ( $name === '' || headers_sent() ) {
			return;
		}

		$encoded = base64_encode( wp_json_encode( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		if ( ! is_string( $encoded ) || $encoded === '' ) {
			return;
		}

		$expires = $expires ? absint( $expires ) : ( time() + DAY_IN_SECONDS );

		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( $name, $encoded, $expires, is_ssl(), false );
		} else {
			setcookie( $name, $encoded, $expires, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
		}

		$_COOKIE[ $name ] = $encoded;
	}

	/**
	 * Read JSON tracking cookie.
	 *
	 * @param string $name Cookie name.
	 * @return array<string, mixed>
	 */
	public static function get_json_tracking_cookie( string $name ): array {
		$name = sanitize_key( (string) $name );
		$raw  = self::get_cookie_value( $name );
		if ( $name === '' || $raw === '' ) {
			return array();
		}
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( $raw === '' ) {
			return array();
		}

		$decoded = base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_string( $decoded ) || $decoded === '' ) {
			return array();
		}

		$data = json_decode( $decoded, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Delete tracking cookie.
	 *
	 * @param string $name Cookie name.
	 * @return void
	 */
	public static function delete_tracking_cookie( string $name ): void {
		$name = sanitize_key( (string) $name );
		if ( $name === '' ) {
			return;
		}

		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( $name, '', time() - HOUR_IN_SECONDS, is_ssl(), false );
		} else {
			setcookie( $name, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
		}

		unset( $_COOKIE[ $name ] );
	}

	/**
	 * Get cookie value.
	 *
	 * @param string $name Cookie name.
	 * @return string
	 */
	public static function get_cookie_value( string $name ): string {
		$name = sanitize_key( (string) $name );
		if ( $name === '' ) {
			return '';
		}

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cookie value is unslashed here and sanitized by the caller for context.
		return isset( $_COOKIE[ $name ] ) ? wp_unslash( $_COOKIE[ $name ] ) : '';
	}

	/**
	 * Get external ID cookie name.
	 *
	 * @return string
	 */
	public static function get_external_id_cookie_name(): string {
		return '_dpfb_pbid';
	}

	/**
	 * Get external ID value.
	 *
	 * @return string
	 */
	public static function get_external_id(): string {
		if ( ! self::setting( 'enable_external_id', 0 ) ) {
			return '';
		}

		if ( ! self::is_consent_allowed() ) {
			return '';
		}

		$cookie_name  = self::get_external_id_cookie_name();
		$existing     = self::get_cookie_value( $cookie_name );
		$expires_days = absint( self::setting( 'external_id_expire_days', 730 ) );
		if ( $expires_days < 1 ) {
			$expires_days = 730;
		}

		if ( $existing !== '' ) {
			$external_id = self::sanitize_text_value( $existing );
			self::set_tracking_cookie( $cookie_name, $external_id, time() + DAY_IN_SECONDS * $expires_days );

			return $external_id;
		}

		$external_id = wp_generate_uuid4();
		self::set_tracking_cookie( $cookie_name, $external_id, time() + DAY_IN_SECONDS * $expires_days );

		return $external_id;
	}

	/**
	 * Get a non-PII external ID fallback.
	 *
	 * @return string
	 */
	private static function get_external_id_fallback(): string {
		return self::setting( 'enable_external_id', 0 ) ? self::get_external_id() : '';
	}

	/**
	 * Persist tracking identifiers for the request.
	 *
	 * @param string $source_url Source URL.
	 * @return array<string, string>
	 */
	public static function persist_tracking_identifiers( string $source_url = '' ): array {
		$source_url = $source_url ? esc_url_raw( $source_url ) : self::get_current_url();
		$fbp        = self::get_request_fbp();
		$fbc        = self::get_request_fbc( $source_url );

		if ( $source_url !== '' ) {
			self::set_tracking_session_value( 'dpfb_source_url', $source_url );
		}

		if ( $fbp === '' ) {
			$fbp = self::generate_browser_id();
		}

		if ( $fbp !== '' ) {
			self::set_tracking_session_value( 'dpfb_fbp', $fbp );
			if ( empty( $_COOKIE['_fbp'] ) ) {
				self::set_tracking_cookie( '_fbp', $fbp );
			}
		}

		if ( $fbc !== '' ) {
			self::set_tracking_session_value( 'dpfb_fbc', $fbc );
			if ( empty( $_COOKIE['_fbc'] ) ) {
				self::set_tracking_cookie( '_fbc', $fbc );
			}
		}

		if ( self::setting( 'enable_external_id', 0 ) ) {
			self::get_external_id();
		}

		return array(
			'fbp' => $fbp,
			'fbc' => $fbc,
		);
	}

	/**
	 * Resolve tracking source URL.
	 *
	 * @param string $fallback Fallback URL.
	 * @return string
	 */
	public static function get_tracking_source_url( string $fallback = '' ): string {
		$source_url = self::get_tracking_session_value( 'dpfb_source_url' );

		if ( $source_url === '' ) {
			$source_url = $fallback ? esc_url_raw( $fallback ) : '';
		}

		if ( $source_url === '' ) {
			$source_url = esc_url_raw( (string) wp_get_referer() );
		}

		if ( $source_url === '' ) {
			$source_url = self::get_current_url();
		}

		return esc_url_raw( $source_url );
	}

	/**
	 * Get request fbp value.
	 *
	 * @return string
	 */
	public static function get_request_fbp(): string {
		$fbp = '';

		$header_fbp = self::get_raw_server_value( 'HTTP_X_FB_CK_FBP' );
		$cookie_fbp = self::get_cookie_value( '_fbp' );

		if ( $header_fbp !== '' ) {
			$fbp = self::sanitize_meta_click_id( $header_fbp );
		} elseif ( $cookie_fbp !== '' ) {
			$fbp = self::sanitize_meta_click_id( $cookie_fbp );
		} else {
			$fbp = self::get_tracking_session_value( 'dpfb_fbp' );
		}

		return self::sanitize_meta_click_id( $fbp );
	}

	/**
	 * Get request fbc value.
	 *
	 * @param string $source_url Source URL.
	 * @return string
	 */
	public static function get_request_fbc( string $source_url = '' ): string {
		$fbc = '';

		$header_fbc = self::get_raw_server_value( 'HTTP_X_FB_CK_FBC' );
		$cookie_fbc = self::get_cookie_value( '_fbc' );

		if ( $header_fbc !== '' ) {
			$fbc = self::sanitize_meta_fbc( $header_fbc );
		} elseif ( $cookie_fbc !== '' ) {
			$fbc = self::sanitize_meta_fbc( $cookie_fbc );
		} else {
			$fbc = self::sanitize_meta_fbc( self::get_tracking_session_value( 'dpfb_fbc' ) );
		}

		if ( $fbc !== '' ) {
			return $fbc;
		}

		$candidate_urls = array();

		if ( $source_url !== '' ) {
			$candidate_urls[] = $source_url;
		}

		$candidate_urls[] = self::get_current_url();

		foreach ( $candidate_urls as $candidate_url ) {
			$fbclid = self::get_fbclid_from_url( $candidate_url );
			if ( $fbclid === '' ) {
				continue;
			}

			$fbc = self::build_fbc_from_fbclid( $fbclid );
			if ( $fbc === '' ) {
				continue;
			}

			self::set_tracking_session_value( 'dpfb_fbc', $fbc );

			if ( empty( $_COOKIE['_fbc'] ) ) {
				self::set_tracking_cookie( '_fbc', $fbc );
			}

			return $fbc;
		}

		return '';
	}

	/**
	 * Materialize request fbc value.
	 *
	 * @param string $source_url   Source URL.
	 * @param string $preferred_fbc Preferred value.
	 * @return string
	 */
	public static function materialize_request_fbc( string $source_url = '', string $preferred_fbc = '' ): string {
		$preferred_fbc = self::sanitize_meta_fbc( $preferred_fbc );

		if ( $preferred_fbc !== '' ) {
			self::set_tracking_session_value( 'dpfb_fbc', $preferred_fbc );
			self::set_tracking_cookie( '_fbc', $preferred_fbc );

			return $preferred_fbc;
		}

		$fbc = self::get_request_fbc( $source_url );
		if ( $fbc !== '' ) {
			self::set_tracking_session_value( 'dpfb_fbc', $fbc );
			self::set_tracking_cookie( '_fbc', $fbc );
		}

		return $fbc;
	}

	/**
	 * Check for checkout block context.
	 *
	 * @return bool
	 */
	public static function is_checkout_block(): bool {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
		}

		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return false;
		}

		if ( ! function_exists( 'has_block' ) ) {
			return false;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		return has_block( 'woocommerce/checkout', $post );
	}

	/**
	 * Get browser user seed.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_browser_user_seed(): array {
		$seed = array(
			'email'         => '',
			'phone'         => '',
			'first_name'    => '',
			'last_name'     => '',
			'city'          => '',
			'state'         => '',
			'zip'           => '',
			'country'       => '',
			'external_id'   => '',
			'gender'        => '',
			'date_of_birth' => '',
		);

		if ( function_exists( 'WC' ) && WC() && isset( WC()->customer ) && WC()->customer ) {
			$seed['email']      = self::sanitize_text_value( WC()->customer->get_billing_email() );
			$seed['phone']      = self::sanitize_text_value( WC()->customer->get_billing_phone() );
			$seed['first_name'] = self::sanitize_text_value( WC()->customer->get_billing_first_name() );
			$seed['last_name']  = self::sanitize_text_value( WC()->customer->get_billing_last_name() );
			$seed['city']       = self::sanitize_text_value( WC()->customer->get_billing_city() );
			$seed['state']      = self::sanitize_text_value( WC()->customer->get_billing_state() );
			$seed['zip']        = self::sanitize_text_value( WC()->customer->get_billing_postcode() );
			$seed['country']    = self::sanitize_text_value( WC()->customer->get_billing_country() );
			$seed['gender']     = method_exists( WC()->customer, 'get_meta' ) ? self::normalize_gender( WC()->customer->get_meta( 'billing_gender' ) ) : '';
		}

		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( $user instanceof WP_User ) {
				if ( $seed['email'] === '' ) {
					$seed['email'] = self::sanitize_text_value( $user->user_email );
				}
				if ( $seed['first_name'] === '' ) {
					$seed['first_name'] = self::sanitize_text_value( $user->first_name );
				}
				if ( $seed['last_name'] === '' ) {
					$seed['last_name'] = self::sanitize_text_value( $user->last_name );
				}
				if ( $seed['phone'] === '' ) {
					$seed['phone'] = self::sanitize_text_value( get_user_meta( $user->ID, 'billing_phone', true ) );
				}
				if ( $seed['city'] === '' ) {
					$seed['city'] = self::sanitize_text_value( get_user_meta( $user->ID, 'billing_city', true ) );
				}
				if ( $seed['state'] === '' ) {
					$seed['state'] = self::sanitize_text_value( get_user_meta( $user->ID, 'billing_state', true ) );
				}
				if ( $seed['zip'] === '' ) {
					$seed['zip'] = self::sanitize_text_value( get_user_meta( $user->ID, 'billing_postcode', true ) );
				}
				if ( $seed['country'] === '' ) {
					$seed['country'] = self::sanitize_text_value( get_user_meta( $user->ID, 'billing_country', true ) );
				}
				if ( $seed['gender'] === '' ) {
					$seed['gender'] = self::get_user_gender( $user->ID );
				}
				if ( $seed['date_of_birth'] === '' ) {
					$seed['date_of_birth'] = self::get_user_date_of_birth( $user->ID );
				}
				if ( $seed['external_id'] === '' ) {
					$seed['external_id'] = (string) $user->ID;
				}
			}
		}

		$persisted = self::get_persisted_user_seed();
		foreach ( array( 'email', 'phone', 'first_name', 'last_name', 'city', 'state', 'zip', 'country', 'external_id', 'gender', 'date_of_birth' ) as $field ) {
			if ( $seed[ $field ] === '' && ! empty( $persisted[ $field ] ) ) {
				$seed[ $field ] = $persisted[ $field ];
			}
		}

		if ( $seed['external_id'] === '' && self::setting( 'enable_external_id', 0 ) ) {
			$external_id = self::get_external_id();
			if ( $external_id !== '' ) {
				$seed['external_id'] = $external_id;
			}
		}

		return $seed;
	}

	/**
	 * Get browser advanced matching seed.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_browser_advanced_matching_seed(): array {
		$seed = self::get_browser_user_seed();

		return self::build_browser_advanced_matching_seed_from_raw( $seed );
	}

	/**
	 * Get user date of birth from common user meta keys.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_user_date_of_birth( int $user_id ): string {
		if ( ! self::is_dob_advanced_matching_enabled() ) {
			return '';
		}

		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return '';
		}

		foreach ( self::get_date_of_birth_meta_keys() as $meta_key ) {
			$value = self::normalize_date_of_birth( get_user_meta( $user_id, $meta_key, true ) );
			if ( $value !== '' ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Get order date of birth from common order meta keys.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return string
	 */
	public static function get_order_date_of_birth( $order ): string {
		if ( ! self::is_dob_advanced_matching_enabled() ) {
			return '';
		}

		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		foreach ( self::get_date_of_birth_meta_keys() as $meta_key ) {
			$value = self::normalize_date_of_birth( $order->get_meta( $meta_key, true ) );
			if ( $value !== '' ) {
				return $value;
			}
		}

		$user_id = absint( $order->get_user_id() );
		if ( $user_id ) {
			return self::get_user_date_of_birth( $user_id );
		}

		return '';
	}

	/**
	 * Get user gender from common user meta keys.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_user_gender( int $user_id ): string {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return '';
		}

		foreach ( self::get_gender_meta_keys() as $meta_key ) {
			$value = self::normalize_gender( get_user_meta( $user_id, $meta_key, true ) );
			if ( $value !== '' ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Get order gender from common order meta keys.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return string
	 */
	public static function get_order_gender( $order ): string {
		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		foreach ( self::get_gender_meta_keys() as $meta_key ) {
			$value = self::normalize_gender( $order->get_meta( $meta_key, true ) );
			if ( $value !== '' ) {
				return $value;
			}
		}

		$user_id = absint( $order->get_user_id() );
		if ( $user_id ) {
			return self::get_user_gender( $user_id );
		}

		return '';
	}

	/**
	 * Get supported date of birth meta keys.
	 *
	 * @return array<int, string>
	 */
	private static function get_date_of_birth_meta_keys(): array {
		return array(
			'dpm_date_of_birth',
			'billing_date_of_birth',
			'_billing_date_of_birth',
			'billing_dob',
			'_billing_dob',
			'date_of_birth',
			'_date_of_birth',
			'dob',
			'_dob',
			'birthday',
			'_birthday',
		);
	}

	/**
	 * Get supported gender meta keys.
	 *
	 * @return array<int, string>
	 */
	private static function get_gender_meta_keys(): array {
		return array(
			'dpm_gender',
			'billing_gender',
			'_billing_gender',
			'gender',
			'_gender',
			'sex',
			'_sex',
		);
	}

	/**
	 * Build browser advanced matching seed from raw data.
	 *
	 * @param array $raw_user_data Raw user data.
	 * @return array<string, mixed>
	 */
	public static function build_browser_advanced_matching_seed_from_raw( array $raw_user_data = array() ): array {
		$raw_user_data = is_array( $raw_user_data ) ? $raw_user_data : array();

		return array_filter(
			array(
				'em'          => ! empty( $raw_user_data['email'] ) ? self::normalize_email( $raw_user_data['email'] ) : '',
				'ph'          => ! empty( $raw_user_data['phone'] ) ? self::normalize_phone( $raw_user_data['phone'] ) : '',
				'fn'          => ! empty( $raw_user_data['first_name'] ) ? self::normalize_plain( $raw_user_data['first_name'] ) : '',
				'ln'          => ! empty( $raw_user_data['last_name'] ) ? self::normalize_plain( $raw_user_data['last_name'] ) : '',
				'ct'          => ! empty( $raw_user_data['city'] ) ? self::normalize_plain( $raw_user_data['city'] ) : '',
				'st'          => ! empty( $raw_user_data['state'] ) ? self::normalize_plain( $raw_user_data['state'] ) : '',
				'zp'          => ! empty( $raw_user_data['zip'] ) ? self::normalize_plain( $raw_user_data['zip'] ) : '',
				'country'     => ! empty( $raw_user_data['country'] ) ? self::normalize_plain( $raw_user_data['country'] ) : '',
				'external_id' => ! empty( $raw_user_data['external_id'] ) ? self::normalize_plain( $raw_user_data['external_id'] ) : '',
				'ge'          => ! empty( $raw_user_data['gender'] ) ? self::normalize_gender( $raw_user_data['gender'] ) : '',
				'db'          => self::is_dob_advanced_matching_enabled() && ! empty( $raw_user_data['date_of_birth'] ) ? self::normalize_date_of_birth( $raw_user_data['date_of_birth'] ) : '',
			)
		);
	}

	/**
	 * Build order advanced matching seed.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	public static function build_order_browser_advanced_matching_seed( $order ): array {
		if ( ! $order instanceof WC_Order ) {
			return self::get_browser_advanced_matching_seed();
		}

		$raw = array(
			'email'         => $order->get_billing_email(),
			'phone'         => $order->get_billing_phone(),
			'first_name'    => $order->get_billing_first_name(),
			'last_name'     => $order->get_billing_last_name(),
			'city'          => $order->get_billing_city(),
			'state'         => $order->get_billing_state(),
			'zip'           => $order->get_billing_postcode(),
			'country'       => $order->get_billing_country(),
			'external_id'   => '',
			'gender'        => self::get_order_gender( $order ),
			'date_of_birth' => self::get_order_date_of_birth( $order ),
		);

		$stored_external_id = (string) $order->get_meta( '_dpfb_external_id', true );
		if ( $stored_external_id !== '' ) {
			$raw['external_id'] = $stored_external_id;
		} elseif ( $order->get_user_id() ) {
			$raw['external_id'] = (string) $order->get_user_id();
		}

		if ( $raw['external_id'] === '' ) {
			$raw['external_id'] = self::get_external_id_fallback();
		}

		return self::build_browser_advanced_matching_seed_from_raw( $raw );
	}

	/**
	 * Build request user data payload.
	 *
	 * @param array  $raw_user_data Raw user data.
	 * @param string $source_url    Source URL.
	 * @return array<string, mixed>
	 */
	public static function build_request_user_data( array $raw_user_data = array(), string $source_url = '' ): array {
		$raw_user_data = self::sanitize_user_data_input( $raw_user_data );
		$seed          = self::get_browser_user_seed();

		$merged = array(
			'email'         => ! empty( $raw_user_data['email'] ) ? $raw_user_data['email'] : $seed['email'],
			'phone'         => ! empty( $raw_user_data['phone'] ) ? $raw_user_data['phone'] : $seed['phone'],
			'first_name'    => ! empty( $raw_user_data['first_name'] ) ? $raw_user_data['first_name'] : $seed['first_name'],
			'last_name'     => ! empty( $raw_user_data['last_name'] ) ? $raw_user_data['last_name'] : $seed['last_name'],
			'city'          => ! empty( $raw_user_data['city'] ) ? $raw_user_data['city'] : $seed['city'],
			'state'         => ! empty( $raw_user_data['state'] ) ? $raw_user_data['state'] : $seed['state'],
			'zip'           => ! empty( $raw_user_data['zip'] ) ? $raw_user_data['zip'] : $seed['zip'],
			'country'       => ! empty( $raw_user_data['country'] ) ? $raw_user_data['country'] : $seed['country'],
			'external_id'   => ! empty( $raw_user_data['external_id'] ) ? $raw_user_data['external_id'] : $seed['external_id'],
			'gender'        => ! empty( $raw_user_data['gender'] ) ? $raw_user_data['gender'] : $seed['gender'],
			'date_of_birth' => ! empty( $raw_user_data['date_of_birth'] ) ? $raw_user_data['date_of_birth'] : $seed['date_of_birth'],
		);

		if ( is_user_logged_in() ) {
			$merged['external_id'] = (string) get_current_user_id();
		} elseif ( empty( $merged['external_id'] ) ) {
			$merged['external_id'] = self::get_external_id_fallback();
		}

		$user_data   = self::hash_user_data( $merged );
		$fbp         = ! empty( $raw_user_data['fbp'] ) ? self::sanitize_meta_click_id( $raw_user_data['fbp'] ) : self::get_request_fbp();
		$fbc         = self::materialize_request_fbc( $source_url, ! empty( $raw_user_data['fbc'] ) ? $raw_user_data['fbc'] : '' );
		$fb_login_id = is_user_logged_in() ? self::get_facebook_login_id( get_current_user_id() ) : '';

		if ( $fbp !== '' ) {
			$user_data['fbp'] = $fbp;
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = $fbc;
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Build request user data payload before hashing.
	 *
	 * @param array  $raw_user_data Raw user data.
	 * @param string $source_url    Source URL.
	 * @return array<string, mixed>
	 */
	public static function build_request_user_data_raw( array $raw_user_data = array(), string $source_url = '' ): array {
		$raw_user_data = self::sanitize_user_data_input( $raw_user_data );
		$seed          = self::get_browser_user_seed();

		$merged = array(
			'email'         => ! empty( $raw_user_data['email'] ) ? $raw_user_data['email'] : $seed['email'],
			'phone'         => ! empty( $raw_user_data['phone'] ) ? $raw_user_data['phone'] : $seed['phone'],
			'first_name'    => ! empty( $raw_user_data['first_name'] ) ? $raw_user_data['first_name'] : $seed['first_name'],
			'last_name'     => ! empty( $raw_user_data['last_name'] ) ? $raw_user_data['last_name'] : $seed['last_name'],
			'city'          => ! empty( $raw_user_data['city'] ) ? $raw_user_data['city'] : $seed['city'],
			'state'         => ! empty( $raw_user_data['state'] ) ? $raw_user_data['state'] : $seed['state'],
			'zip'           => ! empty( $raw_user_data['zip'] ) ? $raw_user_data['zip'] : $seed['zip'],
			'country'       => ! empty( $raw_user_data['country'] ) ? $raw_user_data['country'] : $seed['country'],
			'external_id'   => ! empty( $raw_user_data['external_id'] ) ? $raw_user_data['external_id'] : $seed['external_id'],
			'gender'        => ! empty( $raw_user_data['gender'] ) ? $raw_user_data['gender'] : $seed['gender'],
			'date_of_birth' => ! empty( $raw_user_data['date_of_birth'] ) ? $raw_user_data['date_of_birth'] : $seed['date_of_birth'],
		);

		if ( is_user_logged_in() ) {
			$merged['external_id'] = (string) get_current_user_id();
		} elseif ( empty( $merged['external_id'] ) ) {
			$merged['external_id'] = self::get_external_id_fallback();
		}

		$user_data   = array_filter( $merged );
		$fbp         = ! empty( $raw_user_data['fbp'] ) ? self::sanitize_meta_click_id( $raw_user_data['fbp'] ) : self::get_request_fbp();
		$fbc         = self::materialize_request_fbc( $source_url, ! empty( $raw_user_data['fbc'] ) ? $raw_user_data['fbc'] : '' );
		$fb_login_id = is_user_logged_in() ? self::get_facebook_login_id( get_current_user_id() ) : '';

		if ( $fbp !== '' ) {
			$user_data['fbp'] = $fbp;
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = $fbc;
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Build PageView user data.
	 *
	 * @param string $source_url    Source URL.
	 * @param array  $raw_user_data Raw user data.
	 * @return array<string, mixed>
	 */
	public static function build_pageview_user_data( string $source_url = '', array $raw_user_data = array() ): array {
		$raw_user_data = is_array( $raw_user_data ) ? self::sanitize_user_data_input( $raw_user_data ) : array();
		$seed          = self::get_browser_user_seed();
		$pageview_seed = array(
			'email'         => ! empty( $raw_user_data['email'] ) ? $raw_user_data['email'] : $seed['email'],
			'phone'         => ! empty( $raw_user_data['phone'] ) ? $raw_user_data['phone'] : $seed['phone'],
			'first_name'    => ! empty( $raw_user_data['first_name'] ) ? $raw_user_data['first_name'] : $seed['first_name'],
			'last_name'     => ! empty( $raw_user_data['last_name'] ) ? $raw_user_data['last_name'] : $seed['last_name'],
			'city'          => ! empty( $raw_user_data['city'] ) ? $raw_user_data['city'] : $seed['city'],
			'state'         => ! empty( $raw_user_data['state'] ) ? $raw_user_data['state'] : $seed['state'],
			'zip'           => ! empty( $raw_user_data['zip'] ) ? $raw_user_data['zip'] : $seed['zip'],
			'country'       => ! empty( $raw_user_data['country'] ) ? $raw_user_data['country'] : $seed['country'],
			'external_id'   => ! empty( $raw_user_data['external_id'] ) ? $raw_user_data['external_id'] : $seed['external_id'],
			'gender'        => ! empty( $raw_user_data['gender'] ) ? $raw_user_data['gender'] : $seed['gender'],
			'date_of_birth' => ! empty( $raw_user_data['date_of_birth'] ) ? $raw_user_data['date_of_birth'] : $seed['date_of_birth'],
		);
		$user_data     = self::hash_user_data( $pageview_seed );
		$fbp           = ! empty( $raw_user_data['fbp'] ) ? self::sanitize_meta_click_id( $raw_user_data['fbp'] ) : self::get_request_fbp();
		$fbc           = self::materialize_request_fbc( $source_url, ! empty( $raw_user_data['fbc'] ) ? $raw_user_data['fbc'] : '' );
		$fb_login_id   = is_user_logged_in() ? self::get_facebook_login_id( get_current_user_id() ) : '';

		if ( $fbp !== '' ) {
			$user_data['fbp'] = $fbp;
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = $fbc;
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Build raw PageView user data.
	 *
	 * @param string $source_url    Source URL.
	 * @param array  $raw_user_data Raw user data.
	 * @return array<string, mixed>
	 */
	public static function build_pageview_user_data_raw( string $source_url = '', array $raw_user_data = array() ): array {
		$raw_user_data = is_array( $raw_user_data ) ? self::sanitize_user_data_input( $raw_user_data ) : array();
		$seed          = self::get_browser_user_seed();
		$pageview_seed = array(
			'email'         => ! empty( $raw_user_data['email'] ) ? $raw_user_data['email'] : $seed['email'],
			'phone'         => ! empty( $raw_user_data['phone'] ) ? $raw_user_data['phone'] : $seed['phone'],
			'first_name'    => ! empty( $raw_user_data['first_name'] ) ? $raw_user_data['first_name'] : $seed['first_name'],
			'last_name'     => ! empty( $raw_user_data['last_name'] ) ? $raw_user_data['last_name'] : $seed['last_name'],
			'city'          => ! empty( $raw_user_data['city'] ) ? $raw_user_data['city'] : $seed['city'],
			'state'         => ! empty( $raw_user_data['state'] ) ? $raw_user_data['state'] : $seed['state'],
			'zip'           => ! empty( $raw_user_data['zip'] ) ? $raw_user_data['zip'] : $seed['zip'],
			'country'       => ! empty( $raw_user_data['country'] ) ? $raw_user_data['country'] : $seed['country'],
			'external_id'   => ! empty( $raw_user_data['external_id'] ) ? $raw_user_data['external_id'] : $seed['external_id'],
			'gender'        => ! empty( $raw_user_data['gender'] ) ? $raw_user_data['gender'] : $seed['gender'],
			'date_of_birth' => ! empty( $raw_user_data['date_of_birth'] ) ? $raw_user_data['date_of_birth'] : $seed['date_of_birth'],
		);

		$user_data   = array_filter( $pageview_seed );
		$fbp         = ! empty( $raw_user_data['fbp'] ) ? self::sanitize_meta_click_id( $raw_user_data['fbp'] ) : self::get_request_fbp();
		$fbc         = self::materialize_request_fbc( $source_url, ! empty( $raw_user_data['fbc'] ) ? $raw_user_data['fbc'] : '' );
		$fb_login_id = is_user_logged_in() ? self::get_facebook_login_id( get_current_user_id() ) : '';

		if ( $fbp !== '' ) {
			$user_data['fbp'] = $fbp;
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = $fbc;
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Build raw order user data.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	public static function build_order_user_data_raw( $order ): array {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$order_id = absint( $order->get_id() );

		$raw = array(
			'email'         => $order->get_billing_email(),
			'phone'         => $order->get_billing_phone(),
			'first_name'    => $order->get_billing_first_name(),
			'last_name'     => $order->get_billing_last_name(),
			'city'          => $order->get_billing_city(),
			'state'         => $order->get_billing_state(),
			'zip'           => $order->get_billing_postcode(),
			'country'       => $order->get_billing_country(),
			'gender'        => self::get_order_gender( $order ),
			'date_of_birth' => self::get_order_date_of_birth( $order ),
		);

		$stored_external_id = (string) $order->get_meta( '_dpfb_external_id', true );
		if ( $stored_external_id !== '' ) {
			$raw['external_id'] = $stored_external_id;
		} elseif ( $order->get_user_id() ) {
			$raw['external_id'] = (string) $order->get_user_id();
		} else {
			$raw['external_id'] = self::get_external_id_fallback();
		}

		$user_data   = array_filter( $raw );
		$fb_login_id = $order->get_user_id() ? self::get_facebook_login_id( $order->get_user_id() ) : '';

		$fbp = $order->get_meta( '_dpfb_fbp', true );
		$fbc = $order->get_meta( '_dpfb_fbc', true );

		if ( ! $fbp && $order_id ) {
			$fbp = get_post_meta( $order_id, '_dpfb_fbp', true );
		}

		if ( ! $fbc && $order_id ) {
			$fbc = get_post_meta( $order_id, '_dpfb_fbc', true );
		}

		if ( ! $fbp ) {
			$fbp = self::get_request_fbp();
		}

		if ( ! $fbc ) {
			$source_url = $order->get_meta( '_dpfb_source_url', true );
			$fbc        = self::get_request_fbc( is_scalar( $source_url ) ? (string) $source_url : '' );
		}

		if ( $fbp !== '' ) {
			$user_data['fbp'] = self::sanitize_meta_click_id( $fbp );
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = self::sanitize_meta_fbc( $fbc );
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Build order user data.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	public static function build_order_user_data( $order ): array {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$order_id = absint( $order->get_id() );

		$raw = array(
			'email'         => $order->get_billing_email(),
			'phone'         => $order->get_billing_phone(),
			'first_name'    => $order->get_billing_first_name(),
			'last_name'     => $order->get_billing_last_name(),
			'city'          => $order->get_billing_city(),
			'state'         => $order->get_billing_state(),
			'zip'           => $order->get_billing_postcode(),
			'country'       => $order->get_billing_country(),
			'gender'        => self::get_order_gender( $order ),
			'date_of_birth' => self::get_order_date_of_birth( $order ),
		);

		$stored_external_id = (string) $order->get_meta( '_dpfb_external_id', true );
		if ( $stored_external_id !== '' ) {
			$raw['external_id'] = $stored_external_id;
		} elseif ( $order->get_user_id() ) {
			$raw['external_id'] = (string) $order->get_user_id();
		} else {
			$raw['external_id'] = self::get_external_id_fallback();
		}

		$user_data   = self::hash_user_data( $raw );
		$fb_login_id = $order->get_user_id() ? self::get_facebook_login_id( $order->get_user_id() ) : '';

		$fbp = $order->get_meta( '_dpfb_fbp', true );
		$fbc = $order->get_meta( '_dpfb_fbc', true );

		if ( ! $fbp && $order_id ) {
			$fbp = get_post_meta( $order_id, '_dpfb_fbp', true );
		}

		if ( ! $fbc && $order_id ) {
			$fbc = get_post_meta( $order_id, '_dpfb_fbc', true );
		}

		if ( ! $fbp ) {
			$fbp = self::get_request_fbp();
		}

		if ( ! $fbc ) {
			$source_url = $order->get_meta( '_dpfb_source_url', true );
			$fbc        = self::get_request_fbc( $source_url );
		}

		if ( $fbp ) {
			$user_data['fbp'] = self::sanitize_meta_click_id( $fbp );
		}

		if ( $fbc ) {
			$user_data['fbc'] = self::sanitize_meta_fbc( $fbc );
		}

		$ip_address = $order->get_customer_ip_address();
		if ( ! $ip_address ) {
			$ip_address = self::get_client_ip_address();
		}
		if ( $ip_address ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = $order->get_customer_user_agent();
		if ( ! $user_agent ) {
			$user_agent = self::get_client_user_agent();
		}
		if ( $user_agent ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Build raw registered user data.
	 *
	 * @param int    $user_id    User ID.
	 * @param string $source_url Source URL.
	 * @return array<string, mixed>
	 */
	public static function build_registered_user_data_raw( int $user_id, string $source_url = '' ): array {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return array();
		}

		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return array();
		}

		$raw = array(
			'email'         => $user->user_email,
			'first_name'    => get_user_meta( $user_id, 'first_name', true ),
			'last_name'     => get_user_meta( $user_id, 'last_name', true ),
			'phone'         => get_user_meta( $user_id, 'billing_phone', true ),
			'city'          => get_user_meta( $user_id, 'billing_city', true ),
			'state'         => get_user_meta( $user_id, 'billing_state', true ),
			'zip'           => get_user_meta( $user_id, 'billing_postcode', true ),
			'country'       => get_user_meta( $user_id, 'billing_country', true ),
			'external_id'   => (string) $user_id,
			'gender'        => self::get_user_gender( $user_id ),
			'date_of_birth' => self::get_user_date_of_birth( $user_id ),
		);

		$user_data   = array_filter( $raw );
		$fbp         = self::get_request_fbp();
		$fbc         = self::get_request_fbc( $source_url );
		$fb_login_id = self::get_facebook_login_id( $user_id );

		if ( $fbp !== '' ) {
			$user_data['fbp'] = $fbp;
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = $fbc;
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Resolve product instance.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return WC_Product|null
	 */
	public static function resolve_product( int $product_id, int $variation_id = 0 ): ?WC_Product {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$target_id = $variation_id ? $variation_id : $product_id;
		$product   = $target_id ? wc_get_product( $target_id ) : null;

		if ( ! $product && $variation_id ) {
			$product = wc_get_product( $variation_id );
		}

		if ( ! $product && $product_id ) {
			$product = wc_get_product( $product_id );
		}

		return $product;
	}

	/**
	 * Get product identifier.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return string
	 */
	public static function get_product_identifier( ?WC_Product $product ): string {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$use_sku    = (bool) self::setting( 'use_sku', 0 );
		$use_parent = (bool) self::setting( 'variable_use_parent_id', 0 );

		if ( $product instanceof WC_Product_Variation && $use_parent ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $use_sku && $parent instanceof WC_Product && $parent->get_sku() ) {
				return (string) $parent->get_sku();
			}

			return (string) $product->get_parent_id();
		}

		if ( $use_sku && $product->get_sku() ) {
			return (string) $product->get_sku();
		}

		return (string) $product->get_id();
	}

	/**
	 * Get product content type.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return string
	 */
	public static function get_product_content_type( ?WC_Product $product ): string {
		if ( ! $product instanceof WC_Product ) {
			return 'product';
		}

		$use_parent = (bool) self::setting( 'variable_use_parent_id', 0 );
		$type       = method_exists( $product, 'get_type' ) ? (string) $product->get_type() : '';

		if ( ! $use_parent && ( $type === 'variable' || $type === 'variation' ) ) {
			return 'product_group';
		}

		return 'product';
	}

	/**
	 * Check whether catalog product identifiers should be sent with event payloads.
	 *
	 * @return bool
	 */
	public static function should_send_catalog_content_data(): bool {
		return true;
	}

	/**
	 * Get product categories.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return array<int, string>
	 */
	public static function get_product_categories( ?WC_Product $product ): array {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}

		$post_id = $product instanceof WC_Product_Variation ? $product->get_parent_id() : $product->get_id();
		$terms   = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'names' ) );

		return is_wp_error( $terms ) ? array() : array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $terms ) ) ) );
	}

	/**
	 * Get product tags.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return array<int, string>
	 */
	public static function get_product_tags( ?WC_Product $product ): array {
		if ( ! self::setting( 'enable_product_tags', 0 ) || ! $product instanceof WC_Product ) {
			return array();
		}

		$post_id = $product instanceof WC_Product_Variation ? $product->get_parent_id() : $product->get_id();
		$terms   = wp_get_post_terms( $post_id, 'product_tag', array( 'fields' => 'names' ) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$tags = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $terms ) ) ) );

		return array_slice( $tags, 0, 5 );
	}

	/**
	 * Get product tags attribute value.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return string
	 */
	public static function get_product_tags_attribute_value( ?WC_Product $product ): string {
		$tags = self::get_product_tags( $product );

		return ! empty( $tags ) ? implode( ', ', $tags ) : '';
	}

	/**
	 * Get base product for catalog-aligned metadata.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return WC_Product|null
	 */
	private static function get_base_product( ?WC_Product $product ): ?WC_Product {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		if ( $product instanceof WC_Product_Variation ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent instanceof WC_Product ) {
				return $parent;
			}
		}

		return $product;
	}

	/**
	 * Get product image URL from WooCommerce media only.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return string
	 */
	public static function get_product_image_url( ?WC_Product $product ): string {
		$base_product = self::get_base_product( $product );
		if ( ! $product instanceof WC_Product || ! $base_product instanceof WC_Product ) {
			return '';
		}

		$image_id = absint( $product->get_image_id() );
		if ( ! $image_id ) {
			$image_id = absint( $base_product->get_image_id() );
		}
		if ( ! $image_id ) {
			return '';
		}

		$image_url = wp_get_attachment_image_url( $image_id, 'full' );

		return $image_url ? esc_url_raw( $image_url ) : '';
	}

	/**
	 * Get real product brand from WooCommerce meta or taxonomy.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return string
	 */
	public static function get_product_brand( ?WC_Product $product ): string {
		$base_product = self::get_base_product( $product );
		if ( ! $product instanceof WC_Product || ! $base_product instanceof WC_Product ) {
			return '';
		}

		foreach ( array( $product, $base_product ) as $target_product ) {
			foreach ( array( '_brand', 'brand' ) as $meta_key ) {
				$brand = $target_product->get_meta( $meta_key, true );
				if ( is_scalar( $brand ) && (string) $brand !== '' ) {
					return sanitize_text_field( (string) $brand );
				}
			}
		}

		foreach ( array( 'product_brand', 'pa_brand' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$terms = wp_get_post_terms( $base_product->get_id(), $taxonomy, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				return sanitize_text_field( (string) reset( $terms ) );
			}
		}

		return '';
	}

	/**
	 * Get product attribute value.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @param string          $name    Attribute slug.
	 * @return string
	 */
	public static function get_product_attribute_value( ?WC_Product $product, string $name ): string {
		$base_product = self::get_base_product( $product );
		if ( ! $product instanceof WC_Product || ! $base_product instanceof WC_Product ) {
			return '';
		}

		$name       = sanitize_title( $name );
		$candidates = array_values( array_unique( array_filter( array( $name, 'pa_' . $name ) ) ) );

		foreach ( array( $product, $base_product ) as $target_product ) {
			foreach ( $candidates as $attribute_name ) {
				$value = $target_product->get_attribute( $attribute_name );
				if ( is_string( $value ) && $value !== '' ) {
					return sanitize_text_field( $value );
				}
			}
		}

		return '';
	}

	/**
	 * Get display price from a product raw price.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @param mixed           $price   Raw price.
	 * @return float
	 */
	private static function get_product_display_price_from_raw( ?WC_Product $product, $price ): float {
		if ( ! $product instanceof WC_Product || $price === '' ) {
			return 0.0;
		}

		if ( function_exists( 'wc_get_price_to_display' ) ) {
			return (float) wc_get_price_to_display( $product, array( 'price' => (float) $price ) );
		}

		return (float) $price;
	}

	/**
	 * Build enhanced product metadata from real WooCommerce data only.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return array<string, mixed>
	 */
	public static function build_product_metadata( ?WC_Product $product ): array {
		$base_product = self::get_base_product( $product );
		if ( ! $product instanceof WC_Product || ! $base_product instanceof WC_Product ) {
			return array();
		}

		$categories    = self::get_product_categories( $product );
		$regular_price = self::get_product_display_price_from_raw( $product, $product->get_regular_price() );
		$sale_price    = $product->is_on_sale() ? self::get_product_display_price_from_raw( $product, $product->get_sale_price() ) : 0.0;
		$metadata      = array(
			'product_url'   => self::get_product_permalink_url( $product ),
			'image_url'     => self::get_product_image_url( $product ),
			'link'          => self::get_product_permalink_url( $product ),
			'image_link'    => self::get_product_image_url( $product ),
			'brand'         => self::get_product_brand( $product ),
			'availability'  => $product->is_in_stock() ? 'in stock' : 'out of stock',
			'item_group_id' => $product instanceof WC_Product_Variation ? self::get_product_identifier( $base_product ) : '',
			'product_type'  => implode( ', ', $categories ),
			'regular_price' => $regular_price > 0 ? round( $regular_price, 2 ) : 0,
			'sale_price'    => $sale_price > 0 ? round( $sale_price, 2 ) : 0,
		);

		foreach ( array( 'color', 'size', 'material', 'pattern', 'gender' ) as $attribute_name ) {
			$metadata[ $attribute_name ] = self::get_product_attribute_value( $product, $attribute_name );
		}

		return array_filter( $metadata );
	}

	/**
	 * Get store currency.
	 *
	 * @return string
	 */
	public static function get_currency(): string {
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : get_option( 'woocommerce_currency', 'USD' );
		return self::normalize_currency( $currency, 'USD' );
	}

	/**
	 * Normalize currency code.
	 *
	 * @param string $currency Currency code.
	 * @param string $fallback Fallback code.
	 * @return string
	 */
	public static function normalize_currency( string $currency, string $fallback = '' ): string {
		$currency = strtoupper( sanitize_text_field( (string) $currency ) );
		$currency = preg_replace( '/[^A-Z]/', '', $currency );

		if ( strlen( $currency ) === 3 ) {
			return $currency;
		}

		if ( $fallback !== '' ) {
			return self::normalize_currency( $fallback, '' );
		}

		return '';
	}

	/**
	 * Get product price.
	 *
	 * @param WC_Product|null $product Product instance.
	 * @return float
	 */
	public static function get_product_price( ?WC_Product $product ): float {
		if ( ! $product instanceof WC_Product ) {
			return 0.0;
		}

		$price = 0.0;
		if ( function_exists( 'wc_get_price_to_display' ) ) {
			$price = (float) wc_get_price_to_display( $product );
		} else {
			$price = (float) $product->get_price();
		}

		if ( $price > 0 ) {
			return $price;
		}

		$regular_price = $product->get_regular_price();
		if ( is_numeric( $regular_price ) && (float) $regular_price > 0 ) {
			return self::get_product_display_price_from_raw( $product, $regular_price );
		}

		return 0.0;
	}

	/**
	 * Build content item payload.
	 *
	 * @param WC_Product|null $product  Product instance.
	 * @param int             $quantity Quantity.
	 * @return array<string, mixed>
	 */
	public static function build_content_item( ?WC_Product $product, int $quantity = 1 ): array {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}

		$quantity = max( 1, absint( $quantity ) );

		return array(
			'id'         => self::get_product_identifier( $product ),
			'quantity'   => $quantity,
			'item_price' => round( self::get_product_price( $product ), 2 ),
		);
	}

	/**
	 * Build product custom data.
	 *
	 * @param WC_Product|null $product  Product instance.
	 * @param int             $quantity Quantity.
	 * @return array<string, mixed>
	 */
	public static function build_product_custom_data( ?WC_Product $product, int $quantity = 1 ): array {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}

		$quantity   = max( 1, absint( $quantity ) );
		$categories = self::get_product_categories( $product );
		$price      = self::get_product_price( $product );
		$tags       = self::get_product_tags( $product );

		$category_name = implode( ', ', $categories );

		$payload = array(
			'content_name'     => $product->get_name(),
			'content_category' => $category_name,
			'category_name'    => $category_name,
			'value'            => round( $price * $quantity, 2 ),
			'currency'         => self::get_currency(),
			'num_items'        => $quantity,
			'product_price'    => round( $price, 2 ),
			'tags'             => $tags,
		);

		if ( self::should_send_catalog_content_data() ) {
			$payload['content_ids']  = array( self::get_product_identifier( $product ) );
			$payload['content_type'] = self::get_product_content_type( $product );
			$payload['contents']     = array( self::build_content_item( $product, $quantity ) );
		}

		return array_filter( $payload );
	}

	/**
	 * Build cart item custom data.
	 *
	 * @param array $cart_item Cart item data.
	 * @return array<string, mixed>
	 */
	public static function build_cart_item_custom_data( array $cart_item ): array {
		$cart_item = is_array( $cart_item ) ? $cart_item : array();
		$product   = self::resolve_product(
			isset( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0,
			isset( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : 0
		);

		if ( ! $product instanceof WC_Product ) {
			return array();
		}

		$quantity = isset( $cart_item['quantity'] ) ? max( 1, absint( $cart_item['quantity'] ) ) : 1;

		return self::build_product_custom_data( $product, $quantity );
	}

	/**
	 * Build cart item payload map.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_cart_item_payload_map(): array {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return array();
		}

		$map = array();

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$payload = self::build_cart_item_custom_data( $cart_item );
			if ( ! empty( $payload ) ) {
				$map[ sanitize_text_field( (string) $cart_item_key ) ] = $payload;
			}
		}

		return $map;
	}

	/**
	 * Build cart custom data.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_cart_custom_data(): array {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return array();
		}

		$content_ids = array();
		$names       = array();
		$categories  = array();
		$tags        = array();
		$contents    = array();
		$num_items   = 0;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = self::resolve_product(
				isset( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0,
				isset( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : 0
			);

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$content_ids[] = self::get_product_identifier( $product );
			$names[]       = $product->get_name();
			$categories    = array_merge( $categories, self::get_product_categories( $product ) );
			$tags          = array_merge( $tags, self::get_product_tags( $product ) );
			$contents[]    = self::build_content_item( $product, isset( $cart_item['quantity'] ) ? absint( $cart_item['quantity'] ) : 1 );
			$num_items    += isset( $cart_item['quantity'] ) ? absint( $cart_item['quantity'] ) : 0;
		}

		$value         = method_exists( WC()->cart, 'get_total' ) ? (float) WC()->cart->get_total( 'edit' ) : (float) WC()->cart->get_cart_contents_total();
		$subtotal      = method_exists( WC()->cart, 'get_cart_contents_total' ) ? (float) WC()->cart->get_cart_contents_total() : $value;
		$category_name = implode( ', ', array_values( array_unique( array_filter( $categories ) ) ) );

		$payload = array(
			'content_name'     => implode( ', ', array_values( array_unique( array_filter( $names ) ) ) ),
			'content_category' => $category_name,
			'category_name'    => $category_name,
			'value'            => $value,
			'subtotal'         => round( $subtotal, 2 ),
			'currency'         => self::get_currency(),
			'num_items'        => $num_items,
			'tags'             => array_slice( array_values( array_unique( array_filter( $tags ) ) ), 0, 5 ),
		);

		if ( self::should_send_catalog_content_data() ) {
			$payload['content_ids']  = array_values( array_unique( array_filter( $content_ids ) ) );
			$payload['content_type'] = 'product';
			$payload['contents']     = array_values( array_filter( $contents ) );
		}

		return array_filter( $payload );
	}

	/**
	 * Build order custom data.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	public static function build_order_custom_data( $order ): array {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$content_ids = array();
		$names       = array();
		$categories  = array();
		$tags        = array();
		$contents    = array();
		$num_items   = 0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$product = self::resolve_product( $item->get_product_id(), $item->get_variation_id() );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$content_ids[] = self::get_product_identifier( $product );
			$names[]       = $product->get_name();
			$categories    = array_merge( $categories, self::get_product_categories( $product ) );
			$tags          = array_merge( $tags, self::get_product_tags( $product ) );
			$contents[]    = self::build_content_item( $product, $item->get_quantity() );
			$num_items    += absint( $item->get_quantity() );
		}

		$currency = self::normalize_currency( $order->get_currency(), self::get_currency() );
		if ( $currency === '' ) {
			$currency = 'USD';
		}

		$purchase_value = self::get_purchase_value_from_order( $order );
		if ( $purchase_value < 0 ) {
			$purchase_value = 0;
		}

		$shipping_total = (float) $order->get_shipping_total();
		$order_total    = (float) $order->get_total();
		$order_tax      = (float) $order->get_total_tax();
		$coupons        = $order->get_coupon_codes();
		$coupon_used    = ! empty( $coupons );
		$coupon_name    = $coupon_used ? implode( ', ', array_values( $coupons ) ) : '';

		$metrics            = self::get_purchase_customer_metrics( $order );
		$transactions_count = isset( $metrics['order_count'] ) ? (int) $metrics['order_count'] : 0;
		$average_order      = isset( $metrics['avg_order_value'] ) ? (float) $metrics['avg_order_value'] : 0.0;
		$predicted_ltv      = isset( $metrics['total_spent'] ) ? (float) $metrics['total_spent'] : 0.0;

		$category_name = implode( ', ', array_values( array_unique( array_filter( $categories ) ) ) );
		$custom_data   = array(
			'content_name'       => implode( ', ', array_values( array_unique( array_filter( $names ) ) ) ),
			'content_category'   => $category_name,
			'category_name'      => $category_name,
			'value'              => (float) $purchase_value,
			'currency'           => $currency,
			'num_items'          => $num_items,
			'tags'               => array_slice( array_values( array_unique( array_filter( $tags ) ) ), 0, 5 ),
			'order_id'           => (string) $order->get_id(),
			'shipping_cost'      => $shipping_total,
			'total'              => round( $order_total, 2 ),
			'tax'                => round( $order_tax, 2 ),
			'coupon_used'        => $coupon_used ? 1 : 0,
			'coupon_name'        => $coupon_name,
			'transactions_count' => $transactions_count,
			'average_order'      => round( $average_order, 2 ),
		);

		if ( self::should_send_catalog_content_data() ) {
			$custom_data['content_ids']  = array_values( array_unique( array_filter( $content_ids ) ) );
			$custom_data['content_type'] = 'product';
			$custom_data['contents']     = array_values( array_filter( $contents ) );
		}

		$custom_data = array_filter( $custom_data );

		if ( $predicted_ltv > 0 ) {
			$custom_data['predicted_ltv'] = round( $predicted_ltv, 2 );
		}

		return $custom_data;
	}

	/**
	 * Calculate purchase value for an order.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return float
	 */
	public static function get_purchase_value_from_order( $order ): float {
		if ( ! $order instanceof WC_Order ) {
			return 0.0;
		}

		$mode        = sanitize_key( (string) self::setting( 'purchase_value_mode', 'order_total' ) );
		$order_total = (float) $order->get_total();
		$subtotal    = (float) $order->get_subtotal();
		$shipping    = (float) $order->get_shipping_total();
		$tax         = (float) $order->get_total_tax();

		switch ( $mode ) {
			case 'subtotal':
				return $subtotal;
			case 'subtotal_minus_shipping':
				return max( 0.0, $subtotal - $shipping );
			case 'subtotal_minus_tax':
				return max( 0.0, $subtotal - $tax );
			case 'percent_of_total':
				$percent = absint( self::setting( 'purchase_value_percent', 100 ) );
				if ( $percent < 1 ) {
					$percent = 1;
				}
				if ( $percent > 100 ) {
					$percent = 100;
				}
				return round( $order_total * ( $percent / 100 ), 2 );
			case 'fixed_value':
				$fixed = (float) self::setting( 'purchase_value_fixed', 0 );
				return max( 0.0, $fixed );
			case 'order_total':
			default:
				return $order_total;
		}
	}

	/**
	 * Build purchase recovery payload.
	 *
	 * @param WC_Order|null $order            Order instance.
	 * @param string        $source_url       Source URL.
	 * @param string        $event_id         Event ID.
	 * @param array         $marketing_events Marketing events.
	 * @return array<string, mixed>
	 */
	public static function build_purchase_recovery_payload( $order, string $source_url = '', string $event_id = '', array $marketing_events = array() ): array {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$order_id = absint( $order->get_id() );
		if ( ! $order_id ) {
			return array();
		}

		$event_id = sanitize_text_field( (string) $event_id );
		if ( $event_id === '' ) {
			$event_id = self::get_or_create_purchase_event_id( $order_id );
		}

		$source_url = esc_url_raw( (string) $source_url );
		if ( $source_url === '' ) {
			$source_url = self::get_context_source_url( 'purchase', $order );
		}
		if ( $source_url === '' ) {
			$stored_source = $order->get_meta( '_dpfb_source_url', true );
			if ( is_scalar( $stored_source ) ) {
				$source_url = (string) $stored_source;
			}
		}

		$normalized_marketing_events = array();
		foreach ( $marketing_events as $key => $marketing_event ) {
			if ( ! is_array( $marketing_event ) ) {
				continue;
			}

			$event_name = sanitize_text_field( (string) ( $marketing_event['eventName'] ?? $marketing_event['event_name'] ?? '' ) );
			if ( $event_name === '' ) {
				continue;
			}

			$marketing_event_id = sanitize_text_field( (string) ( $marketing_event['eventId'] ?? '' ) );
			if ( $marketing_event_id === '' && is_string( $key ) && $key !== '' ) {
				$marketing_event_id = self::get_or_create_order_event_id( $order_id, 'purchase_' . sanitize_key( $key ) );
			}
			if ( $marketing_event_id === '' ) {
				continue;
			}

			$custom_data                   = $marketing_event['customData'] ?? $marketing_event['custom_data'] ?? array();
			$normalized_marketing_events[] = array(
				'eventName'  => $event_name,
				'eventId'    => $marketing_event_id,
				'customData' => is_array( $custom_data ) ? $custom_data : array(),
			);
		}

		$payload = array(
			'eventId'          => $event_id,
			'orderId'          => $order_id,
			'sourceUrl'        => $source_url,
			'order'            => self::build_order_custom_data( $order ),
			'advancedMatching' => self::build_order_browser_advanced_matching_seed( $order ),
			'marketingEvents'  => $normalized_marketing_events,
		);

		return self::is_valid_purchase_recovery_payload( $payload ) ? $payload : array();
	}

	/**
	 * Build search custom data.
	 *
	 * @param mixed $search_query Search query.
	 * @return array<string, string>
	 */
	public static function build_search_custom_data( $search_query ): array {
		$search_query = is_scalar( $search_query ) ? sanitize_text_field( (string) $search_query ) : '';
		if ( $search_query === '' ) {
			return array();
		}

		$payload = array(
			'search_string' => $search_query,
			'content_type'  => 'product',
		);

		if ( self::should_send_catalog_content_data() && function_exists( 'wc_get_product' ) ) {
			global $wp_query;
			$content_ids = array();
			$posts       = $wp_query instanceof WP_Query ? $wp_query->posts : array();

			foreach ( $posts as $post ) {
				if ( ! $post instanceof WP_Post ) {
					continue;
				}
				if ( 'product' !== $post->post_type || empty( $post->ID ) ) {
					continue;
				}

				$product = wc_get_product( (int) $post->ID );
				if ( ! $product instanceof WC_Product ) {
					continue;
				}

				$content_ids[] = self::get_product_identifier( $product );
			}

			$content_ids = array_values( array_unique( array_filter( $content_ids ) ) );
			if ( ! empty( $content_ids ) ) {
				$payload['content_ids'] = $content_ids;
			}
		}

		return $payload;
	}

	/**
	 * Build category custom data.
	 *
	 * @param WP_Term|object|null $term Term object.
	 * @return array<string, mixed>
	 */
	public static function build_category_custom_data( $term ): array {
		if ( ! $term || is_wp_error( $term ) ) {
			return array();
		}

		$name = '';
		if ( isset( $term->name ) && is_scalar( $term->name ) ) {
			$name = sanitize_text_field( (string) $term->name );
		}

		$payload = array(
			'content_category' => $name,
			'category_name'    => $name,
		);

		if ( function_exists( 'is_product_category' ) || function_exists( 'is_product_tag' ) ) {
			$is_product_tax = ( function_exists( 'is_product_category' ) && is_product_category() )
				|| ( function_exists( 'is_product_tag' ) && is_product_tag() );

			if ( $is_product_tax && self::should_send_catalog_content_data() && function_exists( 'wc_get_product' ) ) {
				global $wp_query;
				$content_ids = array();
				$names       = array();
				$has_group   = false;
				$posts       = $wp_query instanceof WP_Query ? $wp_query->posts : array();

				foreach ( $posts as $post ) {
					if ( ! $post instanceof WP_Post ) {
						continue;
					}
					if ( 'product' !== $post->post_type ) {
						continue;
					}
					if ( empty( $post->ID ) ) {
						continue;
					}
					$product = wc_get_product( (int) $post->ID );
					if ( ! $product instanceof WC_Product ) {
						continue;
					}
					$content_ids[] = self::get_product_identifier( $product );
					$names[]       = $product->get_name();
					if ( self::get_product_content_type( $product ) === 'product_group' ) {
						$has_group = true;
					}
				}

				$content_ids = array_values( array_unique( array_filter( $content_ids ) ) );
				$names       = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $names ) ) ) );

				if ( ! empty( $content_ids ) ) {
					$payload['content_ids']  = $content_ids;
					$payload['content_type'] = $has_group ? 'product_group' : 'product';
				}

				if ( $name !== '' ) {
					$payload['content_name'] = $name;
				} elseif ( ! empty( $names ) ) {
					$payload['content_name'] = implode( ', ', array_slice( $names, 0, 6 ) );
				}
			}
		}

		return array_filter( $payload );
	}

	/**
	 * Validate purchase recovery payload.
	 *
	 * @param mixed $payload Payload.
	 * @return bool
	 */
	public static function is_valid_purchase_recovery_payload( $payload ): bool {
		if ( ! is_array( $payload ) ) {
			return false;
		}

		$event_id    = ( isset( $payload['eventId'] ) && is_scalar( $payload['eventId'] ) )
			? sanitize_text_field( (string) $payload['eventId'] )
			: '';
		$order_id    = isset( $payload['orderId'] ) ? absint( $payload['orderId'] ) : 0;
		$source_url  = ( isset( $payload['sourceUrl'] ) && is_scalar( $payload['sourceUrl'] ) )
			? esc_url_raw( (string) $payload['sourceUrl'] )
			: '';
		$order_data  = ! empty( $payload['order'] ) && is_array( $payload['order'] ) ? $payload['order'] : array();
		$value       = isset( $order_data['value'] ) ? (float) $order_data['value'] : 0.0;
		$currency    = ( isset( $order_data['currency'] ) && is_scalar( $order_data['currency'] ) )
			? strtoupper( sanitize_text_field( (string) $order_data['currency'] ) )
			: '';
		$content_ids = ! empty( $order_data['content_ids'] ) && is_array( $order_data['content_ids'] ) ? array_values( array_filter( $order_data['content_ids'] ) ) : array();

		if ( $event_id === '' || $order_id < 1 || $source_url === '' ) {
			return false;
		}

		if ( $value <= 0 || $currency === '' ) {
			return false;
		}

		if ( self::should_send_catalog_content_data() && empty( $content_ids ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Calculate purchase customer metrics.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	private static function get_purchase_customer_metrics( $order ): array {
		if ( ! $order instanceof WC_Order || ! function_exists( 'wc_get_orders' ) ) {
			return array(
				'order_count'       => 0,
				'prior_order_count' => 0,
				'total_spent'       => 0.0,
				'avg_order_value'   => 0.0,
				'order_total'       => 0.0,
			);
		}

		$order_total       = (float) $order->get_total();
		$order_id          = absint( $order->get_id() );
		$user_id           = absint( $order->get_user_id() );
		$order_count       = 0;
		$prior_order_count = 0;
		$total_spent       = 0.0;

		if ( $user_id && function_exists( 'wc_get_customer_order_count' ) && function_exists( 'wc_get_customer_total_spent' ) ) {
			$order_count       = (int) wc_get_customer_order_count( $user_id );
			$total_spent       = (float) wc_get_customer_total_spent( $user_id );
			$prior_orders      = wc_get_orders(
				array(
					'customer_id'  => $user_id,
					'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
					'exclude'      => array( $order_id ),
					'date_created' => '>' . gmdate( 'Y-m-d H:i:s', strtotime( '-540 days' ) ),
					'limit'        => -1,
					'return'       => 'ids',
				)
			);
			$prior_order_count = is_array( $prior_orders ) ? count( $prior_orders ) : 0;
		} else {
			$billing_email = sanitize_email( (string) $order->get_billing_email() );
			if ( $billing_email !== '' ) {
				$orders = wc_get_orders(
					array(
						'billing_email' => $billing_email,
						'status'        => array( 'wc-processing', 'wc-completed' ),
						'limit'         => -1,
						'return'        => 'objects',
					)
				);

				if ( is_array( $orders ) ) {
					$order_count = count( $orders );
					foreach ( $orders as $customer_order ) {
						if ( $customer_order instanceof WC_Order ) {
							$total_spent += (float) $customer_order->get_total();
							if (
								absint( $customer_order->get_id() ) !== $order_id
								&& $customer_order->get_date_created()
								&& $customer_order->get_date_created()->getTimestamp() >= strtotime( '-540 days' )
							) {
								++$prior_order_count;
							}
						}
					}
				}
			}
		}

		if ( $order_count < 1 ) {
			$order_count = 1;
		}

		if ( $total_spent < $order_total ) {
			$total_spent = $order_total;
		}

		$avg_order_value = $order_count > 0 ? ( $total_spent / $order_count ) : 0.0;

		return array(
			'order_count'       => $order_count,
			'prior_order_count' => $prior_order_count,
			'total_spent'       => $total_spent,
			'avg_order_value'   => $avg_order_value,
			'order_total'       => $order_total,
		);
	}

	/**
	 * Build purchase marketing events.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<string, mixed>
	 */
	public static function build_purchase_marketing_events( $order ): array {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$metrics           = self::get_purchase_customer_metrics( $order );
		$order_count       = isset( $metrics['order_count'] ) ? (int) $metrics['order_count'] : 0;
		$prior_order_count = isset( $metrics['prior_order_count'] ) ? (int) $metrics['prior_order_count'] : 0;
		$total_spent       = isset( $metrics['total_spent'] ) ? (float) $metrics['total_spent'] : 0.0;
		$avg_order_value   = isset( $metrics['avg_order_value'] ) ? (float) $metrics['avg_order_value'] : 0.0;
		$base_custom_data  = self::build_customer_segment_custom_data( $order, $metrics );

		$events = array();

		if ( $prior_order_count <= 0 && self::setting( 'enable_firsttimebuyer', 1 ) ) {
			$events['first_time_buyer'] = array(
				'event_name'  => 'FirstTimeBuyer',
				'custom_data' => $base_custom_data,
			);
		} elseif ( self::setting( 'enable_returningcustomer', 1 ) ) {
			$events['returning_customer'] = array(
				'event_name'  => 'ReturningCustomer',
				'custom_data' => $base_custom_data,
			);
		}

		if ( $order_count >= 2 && self::setting( 'enable_frequentshopper', 1 ) ) {
			$events['frequent_shopper'] = array(
				'event_name'  => 'FrequentShopper',
				'custom_data' => array_merge(
					$base_custom_data,
					array(
						'transactions_count' => $order_count,
					)
				),
			);
		}

		if ( $order_count >= 3 && $avg_order_value >= 200 && self::setting( 'enable_vipclient', 1 ) ) {
			$events['vip_client'] = array(
				'event_name'  => 'VipClient',
				'custom_data' => array_merge(
					$base_custom_data,
					array(
						'transactions_count' => $order_count,
						'average_order'      => round( $avg_order_value, 2 ),
					)
				),
			);
		}

		if ( $total_spent >= 500 && self::setting( 'enable_bigwhale', 1 ) ) {
			$events['big_whale'] = array(
				'event_name'  => 'BigWhale',
				'custom_data' => array_merge(
					$base_custom_data,
					array(
						'predicted_ltv' => round( $total_spent, 2 ),
					)
				),
			);
		}

		return $events;
	}

	/**
	 * Build clean customer segment custom data.
	 *
	 * @param WC_Order|null        $order   Order instance.
	 * @param array<string, mixed> $metrics Purchase metrics.
	 * @return array<string, mixed>
	 */
	private static function build_customer_segment_custom_data( $order, array $metrics ): array {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$currency = self::normalize_currency( $order->get_currency(), self::get_currency() );
		if ( $currency === '' ) {
			$currency = 'USD';
		}

		$data = array(
			'value'              => max( 0.0, (float) self::get_purchase_value_from_order( $order ) ),
			'currency'           => $currency,
			'transactions_count' => isset( $metrics['order_count'] ) ? absint( $metrics['order_count'] ) : 0,
			'average_order'      => isset( $metrics['avg_order_value'] ) ? round( (float) $metrics['avg_order_value'], 2 ) : 0,
			'predicted_ltv'      => isset( $metrics['total_spent'] ) ? round( (float) $metrics['total_spent'], 2 ) : 0,
		);

		return array_filter( $data );
	}

	/**
	 * Build complete registration custom data.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_complete_registration_custom_data(): array {
		$custom_data = array(
			'status' => 'completed',
		);

		if ( function_exists( 'WC' ) && WC() && WC()->cart && ! WC()->cart->is_empty() ) {
			$value = method_exists( WC()->cart, 'get_total' )
				? (float) WC()->cart->get_total( 'edit' )
				: (float) WC()->cart->get_cart_contents_total();

			if ( $value > 0 ) {
				$custom_data['value']    = $value;
				$custom_data['currency'] = self::get_currency();
			}
		}

		return array_filter( $custom_data );
	}

	/**
	 * Build registered user data for server events.
	 *
	 * @param int    $user_id    User ID.
	 * @param string $source_url Source URL.
	 * @return array<string, mixed>
	 */
	public static function build_registered_user_data( int $user_id, string $source_url = '' ): array {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return array();
		}

		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return array();
		}

		$raw = array(
			'email'         => $user->user_email,
			'first_name'    => get_user_meta( $user_id, 'first_name', true ),
			'last_name'     => get_user_meta( $user_id, 'last_name', true ),
			'phone'         => get_user_meta( $user_id, 'billing_phone', true ),
			'city'          => get_user_meta( $user_id, 'billing_city', true ),
			'state'         => get_user_meta( $user_id, 'billing_state', true ),
			'zip'           => get_user_meta( $user_id, 'billing_postcode', true ),
			'country'       => get_user_meta( $user_id, 'billing_country', true ),
			'external_id'   => (string) $user_id,
			'gender'        => self::get_user_gender( $user_id ),
			'date_of_birth' => self::get_user_date_of_birth( $user_id ),
		);

		$user_data   = self::hash_user_data( $raw );
		$fbp         = self::get_request_fbp();
		$fbc         = self::get_request_fbc( $source_url );
		$fb_login_id = self::get_facebook_login_id( $user_id );

		if ( $fbp !== '' ) {
			$user_data['fbp'] = $fbp;
		}

		if ( $fbc !== '' ) {
			$user_data['fbc'] = $fbc;
		}

		$ip_address = self::get_client_ip_address();
		if ( $ip_address !== '' ) {
			$user_data['client_ip_address'] = $ip_address;
		}

		$user_agent = self::get_client_user_agent();
		if ( $user_agent !== '' ) {
			$user_data['client_user_agent'] = $user_agent;
		}

		if ( $fb_login_id !== '' ) {
			$user_data['fb_login_id'] = $fb_login_id;
		}

		return array_filter( $user_data );
	}

	/**
	 * Log event entry.
	 *
	 * @param string $event_name Event name.
	 * @param string $event_id   Event ID.
	 * @param string $status     Status string.
	 * @param mixed  $response   Response body.
	 * @param string $transport  Transport label.
	 * @param array  $context    Log context.
	 * @return void
	 */
	public static function log_event( string $event_name, string $event_id, string $status, $response, string $transport = 'server', array $context = array() ): void {
		if ( ! self::setting( 'debug_enabled', 1 ) && strpos( $status, 'failed' ) === false ) {
			return;
		}

		$logs = get_option( 'dpfb_event_logs', array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}

		if ( ! is_scalar( $response ) ) {
			$response = wp_json_encode( $response );
		}

		$context = is_array( $context ) ? $context : array();
		if ( empty( $context['source'] ) ) {
			$context['source'] = self::get_event_log_source( $transport );
		}
		if ( empty( $context['event_name'] ) ) {
			$context['event_name'] = sanitize_text_field( (string) $event_name );
		}
		if ( empty( $context['event_id'] ) ) {
			$context['event_id'] = sanitize_text_field( (string) $event_id );
		}
		if ( empty( $context['dedup_pair_status'] ) ) {
			$context['dedup_pair_status'] = self::get_event_log_dedup_status( $event_name );
		}

		array_unshift(
			$logs,
			array(
				'time'      => current_time( 'mysql' ),
				'event'     => sanitize_text_field( (string) $event_name ),
				'event_id'  => sanitize_text_field( (string) $event_id ),
				'status'    => sanitize_text_field( (string) $status ),
				'transport' => sanitize_text_field( (string) $transport ),
				'response'  => self::sanitize_text_value( (string) $response ),
				'context'   => is_array( $context ) ? array_map( 'sanitize_text_field', array_map( 'strval', $context ) ) : array(),
			)
		);

		$logs = array_slice( $logs, 0, 50 );
		update_option( 'dpfb_event_logs', $logs, false );
	}

	/**
	 * Resolve event log source label.
	 *
	 * @param string $transport Transport label.
	 * @return string
	 */
	private static function get_event_log_source( string $transport ): string {
		$transport = strtolower( sanitize_text_field( (string) $transport ) );

		if ( strpos( $transport, 'browser' ) !== false ) {
			return 'browser';
		}

		return 'server';
	}

	/**
	 * Resolve debug deduplication status label.
	 *
	 * @param string $event_name Event name.
	 * @return string
	 */
	private static function get_event_log_dedup_status( string $event_name ): string {
		$standard_events = array(
			'PageView',
			'ViewContent',
			'AddToCart',
			'RemoveFromCart',
			'InitiateCheckout',
			'Purchase',
			'CompleteRegistration',
			'Search',
		);

		return in_array( sanitize_text_field( (string) $event_name ), $standard_events, true )
			? 'hybrid_event_id_ready'
			: 'custom_event';
	}

	/**
	 * Get event logs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_logs(): array {
		$logs = get_option( 'dpfb_event_logs', array() );

		return is_array( $logs ) ? $logs : array();
	}

	/**
	 * Clear event logs.
	 *
	 * @return void
	 */
	public static function clear_logs(): void {
		update_option( 'dpfb_event_logs', array(), false );
	}

	/**
	 * Clear tracking cache.
	 *
	 * @return void
	 */
	public static function clear_tracking_cache(): void {
		$session_keys = array(
			'dpfb_source_url',
			'dpfb_fbp',
			'dpfb_fbc',
		);

		if ( function_exists( 'WC' ) && WC() && ! empty( WC()->session ) ) {
			foreach ( $session_keys as $session_key ) {
				WC()->session->set( $session_key, null );
			}
		}

		$cookie_names = array(
			'_fbp',
			'_fbc',
			'_dpfb_reg_event_id',
			'_dpfb_reg_source_url',
			'_dpfb_purchase_recovery',
		);

		foreach ( $cookie_names as $cookie_name ) {
			self::delete_tracking_cookie( $cookie_name );
		}
	}
}

// phpcs:enable WordPress.PHP.YodaConditions
