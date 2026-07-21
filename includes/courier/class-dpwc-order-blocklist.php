<?php
/**
 * Checkout blocklist validation.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks checkout when a configured phone, email, or IP matches.
 */
final class DPWC_Order_Blocklist {
	/**
	 * Register checkout validation hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		$settings = DPWC_Courier_Manager::settings();

		if ( ! DPWC_Courier_Manager::is_enabled() || empty( $settings['enable_block_list'] ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic_checkout' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_blocks_checkout' ), 10, 2 );
		add_action( 'wp_ajax_dpwc_toggle_order_access', array( __CLASS__, 'handle_access_toggle' ) );
	}

	/**
	 * Render phone and IP access controls for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function render_access_controls( WC_Order $order ): void {
		$settings = DPWC_Courier_Manager::settings();
		$controls = array();

		if ( ! empty( $settings['enable_phone_block'] ) ) {
			$controls['phone'] = array(
				'label' => __( 'Phone', 'devpsoft-fb-pixel-capi' ),
				'value' => self::normalize_phone( $order->get_billing_phone() ),
			);
		}

		if ( ! empty( $settings['enable_email_block'] ) ) {
			$controls['email'] = array(
				'label' => __( 'Email', 'devpsoft-fb-pixel-capi' ),
				'value' => strtolower( sanitize_email( $order->get_billing_email() ) ),
			);
		}

		if ( ! empty( $settings['enable_ip_block'] ) ) {
			$controls['ip'] = array(
				'label' => __( 'IP', 'devpsoft-fb-pixel-capi' ),
				'value' => self::normalize_ip( $order->get_customer_ip_address() ),
			);
		}
		$rendered = false;

		echo '<div class="dpwc-access-controls">';

		foreach ( $controls as $type => $control ) {
			if ( '' === $control['value'] ) {
				continue;
			}

			$blocked  = self::is_value_blocked( $type, $control['value'] );
			$rendered = true;

			echo '<button type="button" class="dpwc-access-toggle ' . esc_attr( $blocked ? 'is-blocked' : 'is-allowed' ) . '" data-order-id="' . esc_attr( (string) $order->get_id() ) . '" data-access-type="' . esc_attr( $type ) . '" aria-pressed="' . esc_attr( $blocked ? 'true' : 'false' ) . '" title="' . esc_attr( self::button_title( $blocked ) ) . '">';
			echo esc_html( $control['label'] );
			echo '</button>';
		}

		if ( ! $rendered ) {
			echo '<span class="dpwc-muted">--</span>';
		}

		echo '<span class="screen-reader-text dpwc-access-feedback" aria-live="polite"></span>';
		echo '</div>';
	}

	/**
	 * Toggle one order identifier in the configured blocklist.
	 *
	 * @return void
	 */
	public static function handle_access_toggle(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change customer access.', 'devpsoft-fb-pixel-capi' ) ), 403 );
		}

		check_ajax_referer( 'dpwc_toggle_order_access', 'nonce' );

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$type     = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;

		if ( ! $order instanceof WC_Order || ! in_array( $type, array( 'phone', 'email', 'ip' ), true ) || ! self::is_type_enabled( $type ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order access request.', 'devpsoft-fb-pixel-capi' ) ), 400 );
		}

		if ( 'phone' === $type ) {
			$value = self::normalize_phone( $order->get_billing_phone() );
		} elseif ( 'email' === $type ) {
			$value = strtolower( sanitize_email( $order->get_billing_email() ) );
		} else {
			$value = self::normalize_ip( $order->get_customer_ip_address() );
		}

		if ( '' === $value ) {
			wp_send_json_error( array( 'message' => __( 'This order does not contain a valid value.', 'devpsoft-fb-pixel-capi' ) ), 400 );
		}

		$settings    = DPWC_Courier_Manager::settings();
		$setting_key = 'phone' === $type ? 'blocked_phones' : ( 'email' === $type ? 'blocked_emails' : 'blocked_ips' );
		$values      = self::normalized_values( $type, (string) $settings[ $setting_key ] );
		$blocked     = in_array( $value, $values, true );

		if ( $blocked ) {
			$values = array_values(
				array_filter(
					$values,
					static function ( string $stored ) use ( $value ): bool {
						return $stored !== $value;
					}
				)
			);
		} else {
			$values[] = $value;
			$values   = array_values( array_unique( $values ) );
		}

		$settings[ $setting_key ] = implode( "\n", $values );
		update_option( DPWC_Courier_Manager::OPTION_NAME, $settings, false );

		wp_send_json_success(
			array(
				'blocked' => ! $blocked,
				'title'   => self::button_title( ! $blocked ),
				'message' => ! $blocked
					? __( 'Customer access blocked.', 'devpsoft-fb-pixel-capi' )
					: __( 'Customer access restored.', 'devpsoft-fb-pixel-capi' ),
			)
		);
	}

	/**
	 * Validate the classic checkout request.
	 *
	 * @param array    $data   Checkout data.
	 * @param WP_Error $errors Validation errors.
	 * @return void
	 */
	public static function validate_classic_checkout( array $data, WP_Error $errors ): void {
		$phone = isset( $data['billing_phone'] ) ? (string) $data['billing_phone'] : '';
		$email = isset( $data['billing_email'] ) ? (string) $data['billing_email'] : '';

		if ( self::is_blocked( $phone, $email, self::customer_ip() ) ) {
			$errors->add(
				'dpwc_blocked_checkout',
				__( 'This order cannot be placed. Please contact the store for assistance.', 'devpsoft-fb-pixel-capi' )
			);
		}
	}

	/**
	 * Validate a Checkout Block request before order processing.
	 *
	 * @param WC_Order        $order   Checkout order.
	 * @param WP_REST_Request $request Store API request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When checkout access is blocked.
	 * @return void
	 */
	public static function validate_blocks_checkout( $order, $request ): void {
		unset( $request );

		if ( ! $order instanceof WC_Order || ! self::is_blocked( $order->get_billing_phone(), $order->get_billing_email(), self::customer_ip() ) ) {
			return;
		}

		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'dpwc_blocked_checkout',
				esc_html__( 'This order cannot be placed. Please contact the store for assistance.', 'devpsoft-fb-pixel-capi' ),
				403
			);
		}
	}

	/**
	 * Check configured identifiers.
	 *
	 * @param string $phone Customer phone.
	 * @param string $email Customer email.
	 * @param string $ip    Customer IP.
	 * @return bool
	 */
	private static function is_blocked( string $phone, string $email, string $ip ): bool {
		$phone = self::normalize_phone( $phone );
		$email = strtolower( sanitize_email( $email ) );
		$ip    = self::normalize_ip( $ip );

		return ( '' !== $phone && self::is_type_enabled( 'phone' ) && self::is_value_blocked( 'phone', $phone ) )
			|| ( '' !== $email && self::is_type_enabled( 'email' ) && self::is_value_blocked( 'email', $email ) )
			|| ( '' !== $ip && self::is_type_enabled( 'ip' ) && self::is_value_blocked( 'ip', $ip ) );
	}

	/**
	 * Check whether a blocklist type is enabled.
	 *
	 * @param string $type Value type.
	 * @return bool
	 */
	private static function is_type_enabled( string $type ): bool {
		$settings = DPWC_Courier_Manager::settings();

		if ( empty( $settings['enable_block_list'] ) ) {
			return false;
		}

		if ( 'phone' === $type ) {
			return ! empty( $settings['enable_phone_block'] );
		}

		if ( 'ip' === $type ) {
			return ! empty( $settings['enable_ip_block'] );
		}

		if ( 'email' === $type ) {
			return ! empty( $settings['enable_email_block'] );
		}

		return true;
	}

	/**
	 * Check one normalized value against its configured blocklist.
	 *
	 * @param string $type  Value type.
	 * @param string $value Normalized value.
	 * @return bool
	 */
	private static function is_value_blocked( string $type, string $value ): bool {
		$settings = DPWC_Courier_Manager::settings();
		$keys     = array(
			'phone' => 'blocked_phones',
			'email' => 'blocked_emails',
			'ip'    => 'blocked_ips',
		);

		if ( ! isset( $keys[ $type ] ) ) {
			return false;
		}

		$values = self::normalized_values( $type, (string) $settings[ $keys[ $type ] ] );

		if ( 'ip' === $type ) {
			foreach ( $values as $stored ) {
				if ( $stored === $value || self::ip_matches_cidr( $value, $stored ) ) {
					return true;
				}
			}

			return false;
		}

		return in_array( $value, $values, true );
	}

	/**
	 * Normalize a newline-separated blocklist.
	 *
	 * @param string $type Value type.
	 * @param string $raw_list Raw list.
	 * @return array<int, string>
	 */
	private static function normalized_values( string $type, string $raw_list ): array {
		$values = array();

		foreach ( self::lines( $raw_list ) as $value ) {
			if ( 'phone' === $type ) {
				$value = self::normalize_phone( $value );
			} elseif ( 'email' === $type ) {
				$value = strtolower( sanitize_email( $value ) );
			} elseif ( 'ip' === $type ) {
				$value = self::normalize_ip_or_cidr( $value );
			} else {
				$value = '';
			}

			if ( '' !== $value ) {
				$values[] = $value;
			}
		}

		return array_values( array_unique( $values ) );
	}

	/**
	 * Split a newline-separated setting.
	 *
	 * @param string $value Raw setting.
	 * @return array<int, string>
	 */
	private static function lines( string $value ): array {
		$lines = preg_split( '/\R+/', $value );

		return array_values( array_filter( array_map( 'trim', is_array( $lines ) ? $lines : array() ) ) );
	}

	/**
	 * Normalize common Bangladesh phone formats.
	 *
	 * @param string $phone Raw phone.
	 * @return string
	 */
	private static function normalize_phone( string $phone ): string {
		$phone = preg_replace( '/\D+/', '', $phone );
		$phone = is_string( $phone ) ? $phone : '';

		if ( 13 === strlen( $phone ) && 0 === strpos( $phone, '880' ) ) {
			return '0' . substr( $phone, 3 );
		}

		if ( 10 === strlen( $phone ) && '1' === substr( $phone, 0, 1 ) ) {
			return '0' . $phone;
		}

		return $phone;
	}

	/**
	 * Normalize a valid IP address.
	 *
	 * @param string $ip Raw IP.
	 * @return string
	 */
	private static function normalize_ip( string $ip ): string {
		$ip = trim( $ip );

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Normalize IP or CIDR value.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function normalize_ip_or_cidr( string $value ): string {
		$value = trim( $value );

		if ( false !== filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return $value;
		}

		if ( ! preg_match( '/^(.+)\/(\d{1,3})$/', $value, $matches ) ) {
			return '';
		}

		$ip         = self::normalize_ip( (string) $matches[1] );
		$prefix     = absint( $matches[2] );
		$max_prefix = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? 32 : 128;

		return '' !== $ip && $prefix <= $max_prefix ? $ip . '/' . $prefix : '';
	}

	/**
	 * Check whether an IP matches a CIDR range.
	 *
	 * @param string $ip   IP address.
	 * @param string $cidr CIDR value.
	 * @return bool
	 */
	private static function ip_matches_cidr( string $ip, string $cidr ): bool {
		if ( false === strpos( $cidr, '/' ) ) {
			return false;
		}

		list( $range, $prefix ) = array_pad( explode( '/', $cidr, 2 ), 2, '' );
		$ip_bin                 = inet_pton( $ip );
		$range_bin              = inet_pton( $range );
		$prefix                 = absint( $prefix );

		if ( false === $ip_bin || false === $range_bin || strlen( $ip_bin ) !== strlen( $range_bin ) ) {
			return false;
		}

		$bytes = intdiv( $prefix, 8 );
		$bits  = $prefix % 8;

		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $range_bin, 0, $bytes ) ) {
			return false;
		}

		if ( 0 === $bits ) {
			return true;
		}

		$mask = ( 0xff << ( 8 - $bits ) ) & 0xff;

		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $range_bin[ $bytes ] ) & $mask );
	}

	/**
	 * Get the current access-button tooltip.
	 *
	 * @param bool $blocked Whether access is blocked.
	 * @return string
	 */
	private static function button_title( bool $blocked ): string {
		return $blocked
			? __( 'Blocked. Click to unblock.', 'devpsoft-fb-pixel-capi' )
			: __( 'Allowed. Click to block.', 'devpsoft-fb-pixel-capi' );
	}

	/**
	 * Get the WooCommerce-normalized customer IP.
	 *
	 * @return string
	 */
	private static function customer_ip(): string {
		return class_exists( 'WC_Geolocation' ) ? (string) WC_Geolocation::get_ip_address() : '';
	}
}
