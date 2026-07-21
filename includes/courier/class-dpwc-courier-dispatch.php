<?php
/**
 * Server-side courier dispatch actions.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatch WooCommerce orders to configured courier providers.
 */
final class DPWC_Courier_Dispatch {
	/**
	 * Supported couriers.
	 *
	 * @return array<string, string>
	 */
	public static function couriers(): array {
		return array(
			'steadfast' => 'Steadfast',
			'pathao'    => 'Pathao',
			'redx'      => 'RedX',
		);
	}

	/**
	 * Register AJAX actions.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wp_ajax_dpwc_send_to_courier', array( __CLASS__, 'handle_ajax' ) );
	}

	/**
	 * Render order table buttons.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function render_buttons( WC_Order $order ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = DPWC_Courier_Manager::settings();
		echo '<div class="dpwc-send-courier" data-order-id="' . esc_attr( (string) $order->get_id() ) . '">';
		foreach ( self::couriers() as $courier => $label ) {
			if ( empty( $settings[ 'enable_' . $courier ] ) ) {
				continue;
			}

			$tracking = self::saved_tracking_id( $order, $courier );
			printf(
				'<button type="button" class="dpwc-send-courier__btn%1$s" data-courier="%2$s" title="%3$s">%4$s</button>',
				'' !== $tracking ? ' is-sent' : '',
				esc_attr( $courier ),
				esc_attr(
					'' !== $tracking
						/* translators: %s: courier tracking ID. */
						? sprintf( __( 'Already sent. Tracking: %s', 'devpsoft-fb-pixel-capi' ), $tracking )
						/* translators: %s: courier provider name. */
						: sprintf( __( 'Send to %s', 'devpsoft-fb-pixel-capi' ), $label )
				),
				esc_html( $label )
			);
		}
		echo '<span class="dpwc-send-courier__feedback" aria-live="polite"></span></div>';
	}

	/**
	 * Handle AJAX courier dispatch.
	 *
	 * @return void
	 */
	public static function handle_ajax(): void {
		check_ajax_referer( 'dpwc_send_to_courier', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to send orders to courier.', 'devpsoft-fb-pixel-capi' ) ), 403 );
		}

		$settings = DPWC_Courier_Manager::settings();
		if ( empty( $settings['enable_courier_dispatch'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Send To Courier is disabled.', 'devpsoft-fb-pixel-capi' ) ), 400 );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		$courier  = isset( $_POST['courier'] ) ? sanitize_key( (string) wp_unslash( $_POST['courier'] ) ) : '';
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order || ! array_key_exists( $courier, self::couriers() ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid courier dispatch request.', 'devpsoft-fb-pixel-capi' ) ), 400 );
		}

		if ( empty( $settings[ 'enable_' . $courier ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This courier provider is disabled.', 'devpsoft-fb-pixel-capi' ) ), 400 );
		}

		$existing_tracking = self::saved_tracking_id( $order, $courier );
		if ( '' !== $existing_tracking ) {
			wp_send_json_error( array( 'message' => __( 'This order was already sent to this courier.', 'devpsoft-fb-pixel-capi' ) ), 409 );
		}

		$validation = self::validate_order( $order );
		if ( is_wp_error( $validation ) ) {
			wp_send_json_error( array( 'message' => $validation->get_error_message() ), 400 );
		}

		if ( 'steadfast' === $courier ) {
			$result = self::send_steadfast( $order, $settings );
		} elseif ( 'pathao' === $courier ) {
			$result = self::send_pathao( $order, $settings );
		} else {
			$result = self::send_redx( $order, $settings );
		}

		if ( is_wp_error( $result ) ) {
			$order->update_meta_data( '_dpwc_courier_last_error', sanitize_text_field( $result->get_error_message() ) );
			$order->save();
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		self::save_dispatch_result( $order, $courier, $result );

		wp_send_json_success(
			array(
				/* translators: %s: courier provider name. */
				'message'  => sprintf( __( 'Sent to %s successfully.', 'devpsoft-fb-pixel-capi' ), self::couriers()[ $courier ] ),
				'tracking' => $result['tracking_id'],
			)
		);
	}

	/**
	 * Validate required order fields.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	private static function validate_order( WC_Order $order ) {
		if ( '' === trim( $order->get_formatted_billing_full_name() ) ) {
			return new WP_Error( 'dpwc_missing_name', __( 'Customer name is missing.', 'devpsoft-fb-pixel-capi' ) );
		}
		if ( '' === self::phone( $order ) ) {
			return new WP_Error( 'dpwc_missing_phone', __( 'Customer phone is missing or invalid.', 'devpsoft-fb-pixel-capi' ) );
		}
		if ( '' === self::address( $order ) ) {
			return new WP_Error( 'dpwc_missing_address', __( 'Customer address is missing.', 'devpsoft-fb-pixel-capi' ) );
		}

		return true;
	}

	/**
	 * Dispatch to Steadfast.
	 *
	 * @param WC_Order             $order    Order.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, string>|WP_Error
	 */
	private static function send_steadfast( WC_Order $order, array $settings ) {
		if ( empty( $settings['steadfast_api_key'] ) || empty( $settings['steadfast_secret_key'] ) ) {
			return new WP_Error( 'dpwc_missing_steadfast_keys', __( 'Steadfast API Key and Secret Key are required.', 'devpsoft-fb-pixel-capi' ) );
		}

		$response = wp_remote_post(
			'https://portal.packzy.com/api/v1/create_order',
			array(
				'timeout' => 30,
				'headers' => array(
					'content-type' => 'application/json',
					'api-key'      => sanitize_text_field( (string) $settings['steadfast_api_key'] ),
					'secret-key'   => sanitize_text_field( (string) $settings['steadfast_secret_key'] ),
				),
				'body'    => wp_json_encode(
					array(
						'invoice'           => self::invoice_id( $order ),
						'recipient_name'    => trim( $order->get_formatted_billing_full_name() ),
						'recipient_phone'   => self::phone( $order ),
						'recipient_address' => self::address( $order ),
						'cod_amount'        => self::cod_amount( $order ),
						'note'              => sanitize_text_field( $order->get_customer_note() ),
					)
				),
			)
		);

		$data = self::decode_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$consignment = isset( $data['consignment'] ) && is_array( $data['consignment'] ) ? $data['consignment'] : array();
		$tracking    = sanitize_text_field( (string) ( $consignment['tracking_code'] ?? $consignment['consignment_id'] ?? '' ) );
		if ( '' === $tracking ) {
			return new WP_Error( 'dpwc_steadfast_missing_tracking', __( 'Steadfast did not return a tracking ID.', 'devpsoft-fb-pixel-capi' ) );
		}

		return array(
			'tracking_id'    => $tracking,
			'consignment_id' => sanitize_text_field( (string) ( $consignment['consignment_id'] ?? $tracking ) ),
			'status'         => sanitize_text_field( (string) ( $data['status'] ?? 'sent' ) ),
		);
	}

	/**
	 * Dispatch to Pathao.
	 *
	 * @param WC_Order             $order    Order.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, string>|WP_Error
	 */
	private static function send_pathao( WC_Order $order, array $settings ) {
		foreach ( array( 'pathao_client_id', 'pathao_client_secret', 'pathao_store_id', 'pathao_city_id', 'pathao_zone_id' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				return new WP_Error( 'dpwc_missing_pathao_config', __( 'Pathao Client ID, Client Secret, Store ID, City ID, and Zone ID are required.', 'devpsoft-fb-pixel-capi' ) );
			}
		}

		$base_url = untrailingslashit( esc_url_raw( (string) $settings['pathao_base_url'] ) );
		$token    = self::pathao_token( $base_url, $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$payload = array(
			'store_id'                  => absint( $settings['pathao_store_id'] ),
			'merchant_order_id'         => self::invoice_id( $order ),
			'recipient_name'            => trim( $order->get_formatted_billing_full_name() ),
			'recipient_phone'           => self::phone( $order ),
			'recipient_secondary_phone' => '',
			'recipient_address'         => self::address( $order ),
			'recipient_city'            => absint( $settings['pathao_city_id'] ),
			'recipient_zone'            => absint( $settings['pathao_zone_id'] ),
			'delivery_type'             => 48,
			'item_type'                 => 2,
			'special_instruction'       => sanitize_text_field( $order->get_customer_note() ),
			'item_quantity'             => self::item_quantity( $order ),
			'item_weight'               => 1,
			'item_description'          => self::item_description( $order ),
			'amount_to_collect'         => self::cod_amount( $order ),
		);

		if ( ! empty( $settings['pathao_area_id'] ) ) {
			$payload['recipient_area'] = absint( $settings['pathao_area_id'] );
		}

		$response = wp_remote_post(
			$base_url . '/aladdin/api/v1/orders',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
					'source'        => 'woocommerce',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		$data = self::decode_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$response_data = isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : $data;
		$tracking      = sanitize_text_field( (string) ( $response_data['consignment_id'] ?? $response_data['tracking_number'] ?? '' ) );
		if ( '' === $tracking ) {
			return new WP_Error( 'dpwc_pathao_missing_tracking', __( 'Pathao did not return a consignment ID.', 'devpsoft-fb-pixel-capi' ) );
		}

		return array(
			'tracking_id'    => $tracking,
			'consignment_id' => $tracking,
			'status'         => 'sent',
		);
	}

	/**
	 * Dispatch to RedX.
	 *
	 * @param WC_Order             $order    Order.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, string>|WP_Error
	 */
	private static function send_redx( WC_Order $order, array $settings ) {
		if ( empty( $settings['redx_api_token'] ) ) {
			return new WP_Error( 'dpwc_missing_redx_token', __( 'RedX API Key / Token is required.', 'devpsoft-fb-pixel-capi' ) );
		}

		$base_url = untrailingslashit( esc_url_raw( (string) $settings['redx_base_url'] ) );
		$response = wp_remote_post(
			$base_url . '/v1.0.0-beta/wordpress/parcel',
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'API-ACCESS-TOKEN' => 'Bearer ' . sanitize_text_field( (string) $settings['redx_api_token'] ),
				),
				'body'    => wp_json_encode(
					array(
						'customer_name'          => trim( $order->get_formatted_billing_full_name() ),
						'customer_phone'         => self::phone( $order ),
						'customer_address'       => self::address( $order ),
						'merchant_invoice_id'    => self::invoice_id( $order ),
						'cash_collection_amount' => self::cod_amount( $order ),
						'parcel_weight'          => 1,
						'instruction'            => sanitize_text_field( $order->get_customer_note() ),
						'value'                  => (float) $order->get_total(),
					)
				),
			)
		);

		$data = self::decode_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$tracking = sanitize_text_field( (string) ( $data['tracking_id'] ?? $data['tracking_number'] ?? '' ) );
		if ( '' === $tracking ) {
			return new WP_Error( 'dpwc_redx_missing_tracking', __( 'RedX did not return a tracking ID.', 'devpsoft-fb-pixel-capi' ) );
		}

		return array(
			'tracking_id'    => $tracking,
			'consignment_id' => $tracking,
			'status'         => 'sent',
		);
	}

	/**
	 * Get a Pathao token.
	 *
	 * @param string               $base_url Base URL.
	 * @param array<string, mixed> $settings Settings.
	 * @return string|WP_Error
	 */
	private static function pathao_token( string $base_url, array $settings ) {
		$response = wp_remote_post(
			$base_url . '/aladdin/api/v1/external/login',
			array(
				'timeout' => 20,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'client_id'     => sanitize_text_field( (string) $settings['pathao_client_id'] ),
						'client_secret' => sanitize_text_field( (string) $settings['pathao_client_secret'] ),
					)
				),
			)
		);

		$data = self::decode_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$token = sanitize_text_field( (string) ( $data['access_token'] ?? '' ) );
		return '' !== $token ? $token : new WP_Error( 'dpwc_pathao_token_failed', __( 'Pathao did not return an access token.', 'devpsoft-fb-pixel-capi' ) );
	}

	/**
	 * Decode an HTTP JSON response.
	 *
	 * @param array<string, mixed>|WP_Error $response HTTP response.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function decode_response( $response ) {
		if ( is_wp_error( $response ) ) {
			/* translators: %s: courier API error message. */
			return new WP_Error( 'dpwc_courier_network_error', sprintf( __( 'Courier API request failed: %s', 'devpsoft-fb-pixel-capi' ), $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'dpwc_courier_invalid_json', __( 'Courier API returned an invalid response.', 'devpsoft-fb-pixel-capi' ) );
		}

		if ( $code < 200 || $code >= 300 ) {
			$message = self::response_message( $data );
			return new WP_Error( 'dpwc_courier_api_error', '' !== $message ? $message : __( 'Courier API rejected the request.', 'devpsoft-fb-pixel-capi' ) );
		}

		if ( ! empty( $data['error'] ) || ( isset( $data['status'] ) && is_numeric( $data['status'] ) && (int) $data['status'] >= 300 ) ) {
			$message = self::response_message( $data );
			return new WP_Error( 'dpwc_courier_api_error', '' !== $message ? $message : __( 'Courier API rejected the request.', 'devpsoft-fb-pixel-capi' ) );
		}

		return $data;
	}

	/**
	 * Save safe courier metadata.
	 *
	 * @param WC_Order             $order   Order.
	 * @param string               $courier Courier key.
	 * @param array<string,string> $result  Dispatch result.
	 * @return void
	 */
	private static function save_dispatch_result( WC_Order $order, string $courier, array $result ): void {
		$label = self::couriers()[ $courier ];
		$order->update_meta_data( '_dpwc_courier_name', $courier );
		$order->update_meta_data( '_dpwc_courier_tracking_id', $result['tracking_id'] );
		$order->update_meta_data( '_dpwc_courier_consignment_id', $result['consignment_id'] );
		$order->update_meta_data( '_dpwc_courier_status', sanitize_key( $result['status'] ) );
		$order->update_meta_data( '_dpwc_courier_sent_at', current_time( 'mysql' ) );
		$order->update_meta_data( '_dpwc_' . $courier . '_tracking_id', $result['tracking_id'] );
		$order->update_meta_data( '_dpwc_' . $courier . '_consignment_id', $result['consignment_id'] );
		$order->update_meta_data( '_dpwc_' . $courier . '_sent_at', current_time( 'mysql' ) );
		$order->delete_meta_data( '_dpwc_courier_last_error' );
		/* translators: 1: courier provider name, 2: courier tracking ID. */
		$order->add_order_note( sprintf( __( 'Order sent to %1$s. Tracking ID: %2$s', 'devpsoft-fb-pixel-capi' ), $label, $result['tracking_id'] ) );
		$order->save();
	}

	/**
	 * Get saved tracking ID for a courier.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $courier Courier key.
	 * @return string
	 */
	private static function saved_tracking_id( WC_Order $order, string $courier ): string {
		return sanitize_text_field( (string) $order->get_meta( '_dpwc_' . sanitize_key( $courier ) . '_tracking_id', true ) );
	}

	/**
	 * Extract a human readable API error.
	 *
	 * @param array<string, mixed> $data Response data.
	 * @return string
	 */
	private static function response_message( array $data ): string {
		foreach ( array( 'message', 'error', 'detail' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
				return sanitize_text_field( (string) $data[ $key ] );
			}
		}

		if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
			$messages = array();
			array_walk_recursive(
				$data['errors'],
				static function ( $value ) use ( &$messages ): void {
					if ( is_scalar( $value ) ) {
						$messages[] = sanitize_text_field( (string) $value );
					}
				}
			);
			return implode( ' ', array_slice( $messages, 0, 3 ) );
		}

		return '';
	}

	/**
	 * Build order invoice ID.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function invoice_id( WC_Order $order ): string {
		return sanitize_text_field( $order->get_order_number() );
	}

	/**
	 * Get order phone.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function phone( WC_Order $order ): string {
		$shipping_phone = method_exists( $order, 'get_shipping_phone' ) ? $order->get_shipping_phone() : $order->get_meta( '_shipping_phone', true );
		$phone          = (string) ( $shipping_phone ? $shipping_phone : $order->get_billing_phone() );
		$phone          = preg_replace( '/\D+/', '', $phone );
		$phone          = is_string( $phone ) ? $phone : '';

		if ( 13 === strlen( $phone ) && 0 === strpos( $phone, '880' ) ) {
			$phone = '0' . substr( $phone, 3 );
		} elseif ( 10 === strlen( $phone ) && '1' === substr( $phone, 0, 1 ) ) {
			$phone = '0' . $phone;
		}

		return sanitize_text_field( $phone );
	}

	/**
	 * Get compact order address.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function address( WC_Order $order ): string {
		$use_shipping = '' !== trim( (string) $order->get_shipping_address_1() );
		$parts        = array_filter(
			array(
				$use_shipping ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
				$use_shipping ? $order->get_shipping_address_2() : $order->get_billing_address_2(),
				$use_shipping ? $order->get_shipping_city() : $order->get_billing_city(),
				$use_shipping ? $order->get_shipping_state() : $order->get_billing_state(),
				$use_shipping ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
			)
		);

		return sanitize_text_field( implode( ', ', $parts ) );
	}

	/**
	 * Return COD collection amount.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	private static function cod_amount( WC_Order $order ): int {
		return 'cod' === $order->get_payment_method() ? (int) round( (float) $order->get_total() ) : 0;
	}

	/**
	 * Count ordered items.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	private static function item_quantity( WC_Order $order ): int {
		$quantity = 0;
		foreach ( $order->get_items() as $item ) {
			$quantity += absint( $item->get_quantity() );
		}

		return max( 1, $quantity );
	}

	/**
	 * Build safe item description.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function item_description( WC_Order $order ): string {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = sanitize_text_field( $item->get_name() . ' x ' . $item->get_quantity() );
		}

		return substr( implode( ', ', $items ), 0, 240 );
	}
}
