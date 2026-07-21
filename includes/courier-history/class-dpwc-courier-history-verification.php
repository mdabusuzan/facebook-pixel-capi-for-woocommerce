<?php
/**
 * WooCommerce courier history verification.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds secure AJAX courier history checks to order edit screens.
 */
final class DPWC_Courier_History_Verification {
	/**
	 * AJAX nonce action.
	 */
	private const NONCE_ACTION = 'dpwc_verify_courier_history';

	/**
	 * Successful lookup cache duration.
	 */
	private const CACHE_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Maximum live lookups allowed per administrator per minute.
	 */
	private const RATE_LIMIT = 15;

	/**
	 * Cache schema version.
	 */
	private const CACHE_VERSION = '3';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_dpwc_verify_courier_history', array( __CLASS__, 'handle_ajax' ) );
	}

	/**
	 * Render an API-only verification popup trigger in the orders list.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function render_list_button( WC_Order $order ): void {
		self::render_trigger( array( 'data-order-id' => (string) $order->get_id() ) );
	}

	/**
	 * Render an API-only verification popup trigger for a captured phone number.
	 *
	 * @param string $phone Customer phone.
	 * @return void
	 */
	public static function render_phone_button( string $phone ): void {
		if ( ! self::is_enabled() ) {
			echo '<span class="dpwc-muted">--</span>';
			return;
		}

		$normalized_phone = self::normalize_phone( $phone );
		if ( is_wp_error( $normalized_phone ) ) {
			echo '<span class="dpwc-muted">--</span>';
			return;
		}

		self::render_trigger( array( 'data-phone' => $normalized_phone ) );
	}

	/**
	 * Render the shared verification popup trigger.
	 *
	 * @param array<string, string> $data_attributes Data attributes.
	 * @return void
	 */
	private static function render_trigger( array $data_attributes ): void {
		$dialog_id = wp_unique_id( 'dpwc-api-history-dialog-' );
		?>
		<div class="dpwc-history-verification dpwc-history-verification--list"
		<?php
		foreach ( $data_attributes as $name => $value ) :
			?>
			<?php echo esc_attr( $name ); ?>="<?php echo esc_attr( $value ); ?>"<?php endforeach; ?>>
			<button type="button" class="button button-small dpwc-history-check dpwc-history-verification__button" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $dialog_id ); ?>">
				<?php esc_html_e( 'Check', 'devpsoft-fb-pixel-capi' ); ?>
			</button>
			<span class="spinner" aria-hidden="true"></span>
			<div id="<?php echo esc_attr( $dialog_id ); ?>" class="dpwc-history-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $dialog_id ); ?>-title" style="display:none" hidden>
				<div class="dpwc-history-dialog__panel">
					<div class="dpwc-history-dialog__header">
						<div>
							<h2 id="<?php echo esc_attr( $dialog_id ); ?>-title"><?php esc_html_e( 'Courier History Verification', 'devpsoft-fb-pixel-capi' ); ?></h2>
							<p><?php esc_html_e( 'Live information from the configured third-party API provider.', 'devpsoft-fb-pixel-capi' ); ?></p>
						</div>
						<button type="button" class="dpwc-history-dialog__close" aria-label="<?php esc_attr_e( 'Close', 'devpsoft-fb-pixel-capi' ); ?>">&times;</button>
					</div>
					<p class="dpwc-history-verification__error" role="alert" hidden></p>
					<section class="dpwc-history-verification__result" aria-live="polite" hidden>
						<div class="dpwc-history-verification__grid">
							<div><span><?php esc_html_e( 'Delivered Orders', 'devpsoft-fb-pixel-capi' ); ?></span><strong data-field="delivered"></strong></div>
							<div><span><?php esc_html_e( 'Cancelled Orders', 'devpsoft-fb-pixel-capi' ); ?></span><strong data-field="cancelled"></strong></div>
							<div><span><?php esc_html_e( 'Returned Orders', 'devpsoft-fb-pixel-capi' ); ?></span><strong data-field="returned"></strong></div>
							<div><span><?php esc_html_e( 'Success Rate', 'devpsoft-fb-pixel-capi' ); ?></span><strong data-field="success_rate"></strong></div>
							<div><span><?php esc_html_e( 'Risk Score', 'devpsoft-fb-pixel-capi' ); ?></span><strong data-field="risk_score"></strong></div>
						</div>
						<?php self::render_courier_breakdown(); ?>
						<p class="dpwc-history-verification__disclaimer"><?php esc_html_e( 'Courier history information is provided by the selected third-party API provider. DevPsoft does not own, verify, or guarantee the accuracy of this data.', 'devpsoft-fb-pixel-capi' ); ?></p>
					</section>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the provider courier breakdown table.
	 *
	 * @return void
	 */
	private static function render_courier_breakdown(): void {
		?>
		<section class="dpwc-history-verification__couriers" hidden>
			<h3><?php esc_html_e( 'Courier Breakdown', 'devpsoft-fb-pixel-capi' ); ?></h3>
			<div class="dpwc-history-verification__table-wrap">
				<table>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Courier', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Data', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Total', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Success / Rating', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Cancel / Return', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Performance', 'devpsoft-fb-pixel-capi' ); ?></th>
						</tr>
					</thead>
					<tbody data-courier-breakdown></tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Load order verification behavior and settings field visibility.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		$screen        = get_current_screen();
		$screen_id     = $screen ? (string) $screen->id : '';
		$order_screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$order_screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		$is_settings          = 'woocommerce_page_dpwc-courier' === $hook;
		$is_order             = in_array( $screen_id, array_unique( array_filter( $order_screens ) ), true );
		$is_list              = 'woocommerce_page_wc-orders' === $hook || 'edit-shop_order' === $screen_id;
		$is_incomplete_orders = 'woocommerce_page_devpsoft-fb-pixel-capi-incomplete-orders' === $hook;
		if ( ! $is_settings && ! $is_order && ! $is_list && ! $is_incomplete_orders ) {
			return;
		}

		$css = DPFB_PLUGIN_DIR . 'assets/css/admin.css';
		$js  = DPFB_PLUGIN_DIR . 'assets/js/courier-history-verification.js';

		wp_enqueue_style(
			'dpfb-admin',
			DPFB_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css ) ? (string) filemtime( $css ) : DPFB_VERSION
		);
		wp_enqueue_script(
			'dpwc-courier-history-verification',
			DPFB_PLUGIN_URL . 'assets/js/courier-history-verification.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : DPFB_VERSION,
			true
		);
		wp_localize_script(
			'dpwc-courier-history-verification',
			'dpwcCourierHistory',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE_ACTION ),
				'checking'   => __( 'Checking...', 'devpsoft-fb-pixel-capi' ),
				'button'     => __( 'Check Courier History', 'devpsoft-fb-pixel-capi' ),
				'listButton' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
				'error'      => __( 'Unable to check courier history.', 'devpsoft-fb-pixel-capi' ),
			)
		);
	}

	/**
	 * Process a secured courier history lookup.
	 *
	 * @return void
	 */
	public static function handle_ajax(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to check courier history.', 'devpsoft-fb-pixel-capi' ) ), 403 );
		}

		if ( ! self::is_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Courier history verification is disabled.', 'devpsoft-fb-pixel-capi' ) ), 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Scalar input is sanitized after unslashing.
		$phone_raw = isset( $_POST['phone'] ) ? wp_unslash( $_POST['phone'] ) : '';
		$phone_raw = is_scalar( $phone_raw ) ? sanitize_text_field( (string) $phone_raw ) : '';

		if ( '' !== $phone_raw ) {
			$phone = self::normalize_phone( $phone_raw );
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Scalar input is sanitized with absint below.
			$order_id_raw = isset( $_POST['order_id'] ) ? wp_unslash( $_POST['order_id'] ) : '';
			$order_id     = is_scalar( $order_id_raw ) ? absint( (string) $order_id_raw ) : 0;
			$order        = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				wp_send_json_error( array( 'message' => __( 'The WooCommerce order could not be found.', 'devpsoft-fb-pixel-capi' ) ), 404 );
			}

			$phone = self::normalize_phone( (string) $order->get_billing_phone() );
		}

		if ( is_wp_error( $phone ) ) {
			wp_send_json_error( array( 'message' => $phone->get_error_message() ), 400 );
		}

		$cache_key = self::cache_key( $phone );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			wp_send_json_success( $cached );
		}

		if ( ! self::consume_rate_limit() ) {
			wp_send_json_error(
				array( 'message' => __( 'Too many courier history requests. Please wait a minute and try again.', 'devpsoft-fb-pixel-capi' ) ),
				429
			);
		}

		$provider = self::provider();
		$result   = is_wp_error( $provider ) ? $provider : $provider->lookup( $phone );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		set_transient( $cache_key, $result, self::CACHE_TTL );
		wp_send_json_success( $result );
	}

	/**
	 * Build a provider-specific cache key without storing the phone in plain text.
	 *
	 * @param string $phone Normalized phone.
	 * @return string
	 */
	private static function cache_key( string $phone ): string {
		$settings = DPWC_Courier_Manager::settings();
		$provider = isset( $settings['history_api_provider'] ) && is_scalar( $settings['history_api_provider'] )
			? sanitize_key( (string) $settings['history_api_provider'] )
			: 'fraudbd';
		$key      = isset( $settings['history_api_key'] ) && is_scalar( $settings['history_api_key'] )
			? (string) $settings['history_api_key']
			: '';
		$secret   = isset( $settings['history_api_secret'] ) && is_scalar( $settings['history_api_secret'] )
			? (string) $settings['history_api_secret']
			: '';
		$endpoint = isset( $settings['history_custom_endpoint'] ) && is_scalar( $settings['history_custom_endpoint'] )
			? (string) $settings['history_custom_endpoint']
			: '';

		return 'dpwc_history_' . md5( self::CACHE_VERSION . '|' . $provider . '|' . $phone . '|' . hash( 'sha256', $key . '|' . $secret . '|' . $endpoint ) );
	}

	/**
	 * Apply a bounded live-request limit per authenticated administrator.
	 *
	 * @return bool
	 */
	private static function consume_rate_limit(): bool {
		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}

		$key   = 'dpwc_history_rate_' . $user_id;
		$count = absint( get_transient( $key ) );
		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Build the configured provider.
	 *
	 * @return Courier_API_Provider_Interface|WP_Error
	 */
	private static function provider() {
		$settings     = DPWC_Courier_Manager::settings();
		$key_value    = $settings['history_api_key'] ?? '';
		$secret_value = $settings['history_api_secret'] ?? '';
		$provider_key = $settings['history_api_provider'] ?? '';
		$endpoint     = $settings['history_custom_endpoint'] ?? '';
		$key          = is_scalar( $key_value ) ? (string) $key_value : '';
		$secret       = is_scalar( $secret_value ) ? (string) $secret_value : '';
		$provider_key = is_scalar( $provider_key ) ? sanitize_key( (string) $provider_key ) : '';
		$provider_key = in_array( $provider_key, array( 'fraudbd', 'fraud_dot_bd', 'custom' ), true ) ? $provider_key : 'fraudbd';
		$endpoint     = is_scalar( $endpoint ) ? (string) $endpoint : '';

		switch ( $provider_key ) {
			case 'fraudbd':
				return new Courier_API_FraudBD( $key );
			case 'fraud_dot_bd':
				return new Courier_API_Fraud_Dot_BD( $key, $secret );
			case 'custom':
				return new Courier_API_Custom( $key, $endpoint );
			default:
				return new WP_Error(
					'dpwc_history_unknown_provider',
					__( 'Select a valid courier history API provider.', 'devpsoft-fb-pixel-capi' )
				);
		}
	}

	/**
	 * Normalize and validate a Bangladesh mobile phone number.
	 *
	 * @param string $phone Billing phone.
	 * @return string|WP_Error
	 */
	private static function normalize_phone( string $phone ) {
		$digits = preg_replace( '/\D+/', '', $phone );
		$digits = is_string( $digits ) ? $digits : '';

		if ( 13 === strlen( $digits ) && 0 === strpos( $digits, '880' ) ) {
			$digits = '0' . substr( $digits, 3 );
		} elseif ( 10 === strlen( $digits ) && '1' === substr( $digits, 0, 1 ) ) {
			$digits = '0' . $digits;
		}

		if ( 1 !== preg_match( '/^01[3-9][0-9]{8}$/', $digits ) ) {
			return new WP_Error(
				'dpwc_history_invalid_phone',
				__( 'The customer does not contain a valid Bangladesh phone number.', 'devpsoft-fb-pixel-capi' )
			);
		}

		return $digits;
	}

	/**
	 * Check whether verification is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		$settings = DPWC_Courier_Manager::settings();

		return ! empty( $settings['enable_history_verification'] );
	}
}
