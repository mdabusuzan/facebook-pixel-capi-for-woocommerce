<?php
/**
 * Incomplete order capture and recovery helpers.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Capture checkout leads and maintain a temporary WooCommerce draft order.
 */
class DPFB_Incomplete_Orders {
	/**
	 * Admin submenu slug.
	 *
	 * @var string
	 */
	private const PAGE_SLUG = 'devpsoft-fb-pixel-capi-incomplete-orders';

	/**
	 * Rows shown per admin table page.
	 *
	 * @var int
	 */
	private const PER_PAGE = 50;

	/**
	 * Table schema version.
	 *
	 * @var string
	 */
	private const SCHEMA_VERSION = '1.3.1';

	/**
	 * Bootstrap hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( get_option( 'dpfb_incomplete_orders_schema_version', '' ) !== self::SCHEMA_VERSION ) {
			self::install();
		}

		add_action( 'init', array( __CLASS__, 'register_autosave_status' ), 9 );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_autosave_status' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 21 );
		add_action( 'admin_head', array( __CLASS__, 'suppress_external_notices' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_dpfb_save_incomplete_order', array( __CLASS__, 'handle_capture' ) );
		add_action( 'wp_ajax_nopriv_dpfb_save_incomplete_order', array( __CLASS__, 'handle_capture' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'match_order' ), 30, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'match_processed_order' ), 30, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'match_order' ), 30, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'match_order' ), 30, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'handle_autosave_status_change' ), 9, 4 );
		add_action( 'dpfb_cleanup_incomplete_orders', array( __CLASS__, 'cleanup' ) );
		add_action( 'admin_post_dpfb_incomplete_order_status', array( __CLASS__, 'handle_status_update' ) );
		add_action( 'admin_post_dpfb_incomplete_create_order', array( __CLASS__, 'handle_create_order' ) );
		add_action( 'admin_post_dpfb_export_incomplete_orders', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_dpfb_test_incomplete_order_email', array( __CLASS__, 'handle_test_email' ) );
		add_action( 'admin_post_dpfb_test_incomplete_order_sms', array( __CLASS__, 'handle_test_sms' ) );

		self::ensure_recovery_cron();
	}

	/**
	 * Register the temporary autosave order status.
	 *
	 * @return void
	 */
	public static function register_autosave_status(): void {
		register_post_status(
			'wc-dpfb-autosave',
			array(
				'label'                     => _x( 'Autosave', 'Order status', 'devpsoft-fb-pixel-capi' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of autosaved orders. */
				'label_count'               => _n_noop( 'Autosave <span class="count">(%s)</span>', 'Autosave <span class="count">(%s)</span>', 'devpsoft-fb-pixel-capi' ),
			)
		);
	}

	/**
	 * Add Autosave to WooCommerce order status labels.
	 *
	 * @param array<string, string> $statuses Order statuses.
	 * @return array<string, string>
	 */
	public static function add_autosave_status( array $statuses ): array {
		$statuses['wc-dpfb-autosave'] = _x( 'Autosave', 'Order status', 'devpsoft-fb-pixel-capi' );

		return $statuses;
	}

	/**
	 * Create or update the custom table.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		$table           = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id varchar(80) NOT NULL,
			status varchar(30) NOT NULL DEFAULT 'contactable',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			first_name varchar(120) NOT NULL DEFAULT '',
			last_name varchar(120) NOT NULL DEFAULT '',
			address_1 varchar(255) NOT NULL DEFAULT '',
			city varchar(120) NOT NULL DEFAULT '',
			state varchar(120) NOT NULL DEFAULT '',
			postcode varchar(40) NOT NULL DEFAULT '',
			country varchar(80) NOT NULL DEFAULT '',
			products longtext NULL,
			value decimal(18,4) NOT NULL DEFAULT 0,
			currency varchar(10) NOT NULL DEFAULT '',
			source_url text NULL,
			landing_page text NULL,
			utm_json longtext NULL,
			fbp varchar(120) NOT NULL DEFAULT '',
			fbc varchar(255) NOT NULL DEFAULT '',
			event_id varchar(120) NOT NULL DEFAULT '',
			lead_score smallint(5) unsigned NOT NULL DEFAULT 0,
			recovery_notes text NULL,
			recovered_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			recovery_sent_count smallint(5) unsigned NOT NULL DEFAULT 0,
			consent tinyint(1) unsigned NOT NULL DEFAULT 0,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			user_agent_hash varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			abandoned_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_id (session_id),
			KEY status (status),
			KEY lead_score (lead_score),
			KEY phone (phone),
			KEY email (email),
			KEY recovered_order_id (recovered_order_id),
			KEY updated_at (updated_at)
		) {$charset_collate};";

		dbDelta( $sql );
		self::ensure_activity_column();
		self::ensure_sms_columns();
		self::ensure_email_columns();
		update_option( 'dpfb_incomplete_orders_schema_version', self::SCHEMA_VERSION, false );

		self::ensure_recovery_cron();
	}

	/**
	 * Clear scheduled cleanup.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'dpfb_cleanup_incomplete_orders' );
	}

	/**
	 * Ensure recovery automation runs on the near-real-time schedule.
	 *
	 * @return void
	 */
	private static function ensure_recovery_cron(): void {
		$next_run = wp_next_scheduled( 'dpfb_cleanup_incomplete_orders' );
		if ( false !== $next_run && $next_run <= time() + ( 10 * MINUTE_IN_SECONDS ) ) {
			return;
		}

		if ( false !== $next_run ) {
			wp_clear_scheduled_hook( 'dpfb_cleanup_incomplete_orders' );
		}

		wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'dpfb_five_minutes', 'dpfb_cleanup_incomplete_orders' );
	}

	/**
	 * Add activity log column safely for upgraded installs.
	 *
	 * @return void
	 */
	private static function ensure_activity_column(): void {
		global $wpdb;

		$table   = self::get_table_name();
		$columns = $wpdb->get_col( "DESC {$table}", 0 );
		if ( ! is_array( $columns ) ) {
			return;
		}

		self::add_column_if_missing(
			$table,
			'activity_log',
			'ALTER TABLE ' . $table . ' ADD COLUMN activity_log text NULL',
			$columns
		);
	}

	/**
	 * Add SMS recovery columns safely for new and upgraded installs.
	 *
	 * @return void
	 */
	private static function ensure_sms_columns(): void {
		global $wpdb;

		$table   = self::get_table_name();
		$columns = $wpdb->get_col( "DESC {$table}", 0 );
		if ( ! is_array( $columns ) ) {
			return;
		}

		$column_map = array(
			'sms_sent_count'   => 'ALTER TABLE ' . $table . ' ADD COLUMN sms_sent_count smallint(5) unsigned NOT NULL DEFAULT 0',
			'sms_last_sent_at' => 'ALTER TABLE ' . $table . ' ADD COLUMN sms_last_sent_at datetime NULL',
			'sms_log'          => 'ALTER TABLE ' . $table . ' ADD COLUMN sms_log text NULL',
		);

		foreach ( $column_map as $column => $query ) {
			self::add_column_if_missing( $table, $column, $query, $columns );
		}
	}

	/**
	 * Add email recovery columns safely for new and upgraded installs.
	 *
	 * @return void
	 */
	private static function ensure_email_columns(): void {
		global $wpdb;

		$table   = self::get_table_name();
		$columns = $wpdb->get_col( "DESC {$table}", 0 );
		if ( ! is_array( $columns ) ) {
			return;
		}

		$column_map = array(
			'email_sent_count'   => 'ALTER TABLE ' . $table . ' ADD COLUMN email_sent_count smallint(5) unsigned NOT NULL DEFAULT 0',
			'email_last_sent_at' => 'ALTER TABLE ' . $table . ' ADD COLUMN email_last_sent_at datetime NULL',
			'email_log'          => 'ALTER TABLE ' . $table . ' ADD COLUMN email_log text NULL',
		);

		foreach ( $column_map as $column => $query ) {
			self::add_column_if_missing( $table, $column, $query, $columns );
		}
	}

	/**
	 * Add a table column only if it is still missing.
	 *
	 * @param string            $table        Table name.
	 * @param string            $column       Column name.
	 * @param string            $query        ALTER TABLE query.
	 * @param array<int,string> $known_columns Columns read before migration.
	 * @return void
	 */
	private static function add_column_if_missing( string $table, string $column, string $query, array $known_columns ): void {
		global $wpdb;

		if ( in_array( $column, $known_columns, true ) ) {
			return;
		}

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SHOW COLUMNS FROM {$table} LIKE %s",
				$column
			)
		);
		if ( null !== $existing ) {
			return;
		}

		$previous_suppression = $wpdb->suppress_errors( true );
		$wpdb->query( $query );
		$wpdb->suppress_errors( $previous_suppression );
	}

	/**
	 * Get table name.
	 *
	 * @return string
	 */
	public static function get_table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'dpfb_incomplete_orders';
	}

	/**
	 * Get supported SMS provider modes.
	 *
	 * @return array<string, string>
	 */
	public static function get_sms_providers(): array {
		return array(
			'hook'         => __( 'Custom Hook', 'devpsoft-fb-pixel-capi' ),
			'webhook'      => __( 'Custom HTTPS Webhook', 'devpsoft-fb-pixel-capi' ),
			'bulksmsbd'    => __( 'BulkSMSBD (Bangladesh)', 'devpsoft-fb-pixel-capi' ),
			'alpha_sms'    => __( 'Alpha SMS (Bangladesh)', 'devpsoft-fb-pixel-capi' ),
			'bulksmsdhaka' => __( 'Bulk SMS Dhaka (Custom Endpoint)', 'devpsoft-fb-pixel-capi' ),
			'smsinbd'      => __( 'SMSinBD (Custom Endpoint)', 'devpsoft-fb-pixel-capi' ),
			'zancomm'      => __( 'Zan Comm (Custom Endpoint)', 'devpsoft-fb-pixel-capi' ),
			'twilio'       => __( 'Twilio (International)', 'devpsoft-fb-pixel-capi' ),
			'vonage'       => __( 'Vonage/Nexmo (International)', 'devpsoft-fb-pixel-capi' ),
			'messagebird'  => __( 'MessageBird (International)', 'devpsoft-fb-pixel-capi' ),
			'plivo'        => __( 'Plivo (International)', 'devpsoft-fb-pixel-capi' ),
			'clicksend'    => __( 'ClickSend (International)', 'devpsoft-fb-pixel-capi' ),
		);
	}

	/**
	 * Get recovery delay unit options.
	 *
	 * @return array<string, string>
	 */
	private static function get_delay_units(): array {
		return array(
			'minutes' => __( 'Minutes', 'devpsoft-fb-pixel-capi' ),
			'hours'   => __( 'Hours', 'devpsoft-fb-pixel-capi' ),
			'days'    => __( 'Days', 'devpsoft-fb-pixel-capi' ),
		);
	}

	/**
	 * Render SMS provider credential guide.
	 *
	 * @return void
	 */
	private static function render_sms_provider_guide(): void {
		$rows = array(
			array(
				'provider' => __( 'BulkSMSBD / Bulk SMS Dhaka', 'devpsoft-fb-pixel-capi' ),
				'fields'   => __( 'SMS API Key + SMS Sender ID / From', 'devpsoft-fb-pixel-capi' ),
			),
			array(
				'provider' => __( 'Alpha SMS', 'devpsoft-fb-pixel-capi' ),
				'fields'   => __( 'SMS API Key. Sender ID is optional if your account has one approved.', 'devpsoft-fb-pixel-capi' ),
			),
			array(
				'provider' => __( 'Twilio / Vonage / Plivo', 'devpsoft-fb-pixel-capi' ),
				'fields'   => __( 'SMS API Key + SMS API Secret / Auth Token + SMS Sender ID / From', 'devpsoft-fb-pixel-capi' ),
			),
			array(
				'provider' => __( 'MessageBird', 'devpsoft-fb-pixel-capi' ),
				'fields'   => __( 'SMS API Key + SMS Sender ID / From', 'devpsoft-fb-pixel-capi' ),
			),
			array(
				'provider' => __( 'ClickSend', 'devpsoft-fb-pixel-capi' ),
				'fields'   => __( 'SMS Username + SMS API Key. Sender ID / From is optional.', 'devpsoft-fb-pixel-capi' ),
			),
			array(
				'provider' => __( 'Custom HTTPS Webhook / Custom Hook', 'devpsoft-fb-pixel-capi' ),
				'fields'   => __( 'Webhook URL or custom hook integration. Webhook token is optional.', 'devpsoft-fb-pixel-capi' ),
			),
		);
		?>
		<div class="dpfb-recovery-note dpfb-sms-provider-guide">
			<strong><?php esc_html_e( 'Required SMS fields by provider', 'devpsoft-fb-pixel-capi' ); ?></strong>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Provider', 'devpsoft-fb-pixel-capi' ); ?></th>
						<th><?php esc_html_e( 'Required fields', 'devpsoft-fb-pixel-capi' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['provider'] ); ?></td>
							<td><?php echo esc_html( $row['fields'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Register the WooCommerce submenu page.
	 *
	 * @return void
	 */
	public static function register_admin_menu(): void {
		add_submenu_page(
			'devpsoft-fb-pixel-capi',
			__( 'Incomplete Order Recovery', 'devpsoft-fb-pixel-capi' ),
			__( 'Incomplete Orders', 'devpsoft-fb-pixel-capi' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Hide third-party admin notices only on the incomplete order page.
	 *
	 * @return void
	 */
	public static function suppress_external_notices(): void {
		$page = sanitize_key( (string) filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * Render standalone admin page under WooCommerce.
	 *
	 * @return void
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'devpsoft-fb-pixel-capi' ) );
		}

		$settings              = DPFB_Utils::get_settings();
		$settings_updated_flag = filter_input( INPUT_GET, 'settings-updated', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$settings_saved        = 'true' === $settings_updated_flag;
		?>
		<div class="wrap dpfb-admin-wrap dpfb-admin-wrap--standalone">
			<?php if ( $settings_saved ) : ?>
				<div class="dpfb-inline-message dpfb-inline-message--success" role="status">
					<?php esc_html_e( 'Incomplete order settings saved.', 'devpsoft-fb-pixel-capi' ); ?>
				</div>
			<?php endif; ?>

			<?php self::render_admin_panel( $settings ); ?>
		</div>
		<?php
	}

	/**
	 * Enqueue checkout capture script.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		if ( ! self::is_enabled() || ( DPFB_Utils::setting( 'enable_consent_gate', 0 ) && ! DPFB_Utils::is_consent_allowed() ) ) {
			return;
		}

		wp_enqueue_script(
			'dpfb-incomplete-orders',
			DPFB_PLUGIN_URL . 'assets/js/incomplete-orders.js',
			array(),
			self::get_asset_version( 'assets/js/incomplete-orders.js' ),
			true
		);

		wp_script_add_data( 'dpfb-incomplete-orders', 'strategy', 'defer' );
		wp_localize_script(
			'dpfb-incomplete-orders',
			'DPFB_INCOMPLETE_ORDERS',
			array(
				'enabled'          => true,
				'ajax_url'         => admin_url( 'admin-ajax.php' ),
				'nonce'            => wp_create_nonce( 'dpfb_save_incomplete_order' ),
				'currency'         => DPFB_Utils::get_currency(),
				'cart'             => self::get_cart_snapshot(),
				'checkout_markers' => array( 'form.checkout', '.woocommerce-checkout', '#customer_details', '.wc-block-checkout', '.wp-block-woocommerce-checkout', '#dp-order-now' ),
			)
		);
	}

	/**
	 * Handle checkout lead capture.
	 *
	 * @return void
	 */
	public static function handle_capture(): void {
		if ( ! self::is_enabled() || ( DPFB_Utils::setting( 'enable_consent_gate', 0 ) && ! DPFB_Utils::is_consent_allowed() ) ) {
			wp_send_json_error( array( 'message' => 'disabled' ), 403 );
		}

		check_ajax_referer( 'dpfb_save_incomplete_order', 'nonce' );

		$payload = self::sanitize_capture_payload( wp_unslash( $_POST ) );
		if ( ! self::has_meaningful_contact( $payload ) ) {
			wp_send_json_error( array( 'message' => 'missing_contact' ), 422 );
		}

		$lead_id = self::upsert_lead( $payload );
		if ( $lead_id <= 0 ) {
			wp_send_json_error( array( 'message' => 'save_failed' ), 500 );
		}

		$autosave_order_id = self::sync_autosave_order( $payload, $lead_id );

		wp_send_json_success(
			array(
				'id'                => $lead_id,
				'autosave_order_id' => $autosave_order_id,
				'status'            => 'saved',
			)
		);
	}

	/**
	 * Match an incomplete lead when WooCommerce creates an order.
	 *
	 * @param WC_Order             $order Order instance.
	 * @param array<string, mixed> $data  Checkout data.
	 * @return void
	 */
	public static function match_order( WC_Order $order, array $data = array() ): void {
		unset( $data );

		if ( ! self::is_enabled() || ! $order->get_id() || $order->has_status( array( 'checkout-draft', 'dpfb-autosave' ) ) ) {
			return;
		}

		$email      = sanitize_email( (string) $order->get_billing_email() );
		$phone      = self::normalize_phone( (string) $order->get_billing_phone() );
		$session_id = self::get_request_session_id();

		self::mark_recovered( $order->get_id(), $session_id, $email, $phone );
		self::delete_autosave_order( $session_id, $order->get_id(), $email, $phone );
	}

	/**
	 * Match and resolve autosave data after a checkout order is saved.
	 *
	 * @param int $order_id Real WooCommerce order ID.
	 * @return void
	 */
	public static function match_processed_order( int $order_id ): void {
		if ( ! self::is_enabled() || $order_id <= 0 ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || $order->has_status( array( 'checkout-draft', 'dpfb-autosave' ) ) ) {
			return;
		}

		$email      = sanitize_email( (string) $order->get_billing_email() );
		$phone      = self::normalize_phone( (string) $order->get_billing_phone() );
		$session_id = self::get_request_session_id();

		self::mark_recovered( $order_id, $session_id, $email, $phone );
		self::delete_autosave_order( $session_id, $order_id, $email, $phone );
	}

	/**
	 * Convert an autosaved order into a real order when the merchant confirms it.
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $old_status Previous order status.
	 * @param string   $new_status New order status.
	 * @param WC_Order $order      Order instance.
	 * @return void
	 */
	public static function handle_autosave_status_change( int $order_id, string $old_status, string $new_status, WC_Order $order ): void {
		unset( $old_status );

		if ( ! self::is_enabled() || ! in_array( $new_status, array( 'processing', 'completed' ), true ) ) {
			return;
		}

		if ( 'yes' !== $order->get_meta( '_dpfb_incomplete_autosave', true ) ) {
			return;
		}

		$session_id = (string) $order->get_meta( '_dpfb_incomplete_session_id', true );
		$email      = sanitize_email( (string) $order->get_billing_email() );
		$phone      = self::normalize_phone( (string) $order->get_billing_phone() );

		self::mark_recovered( $order_id, $session_id, $email, $phone );

		if ( '' !== $session_id ) {
			delete_option( self::get_autosave_pointer_key( $session_id ) );
		}

		$order->delete_meta_data( '_dpfb_incomplete_autosave' );
		$order->update_meta_data( '_dpfb_incomplete_confirmed_at', current_time( 'mysql' ) );
		$order->save();
	}

	/**
	 * Mark old contactable leads abandoned and delete expired rows.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		if ( ! self::is_enabled() ) {
			return;
		}

		global $wpdb;

		$table          = esc_sql( self::get_table_name() );
		$delay_minutes  = max( 5, absint( DPFB_Utils::setting( 'incomplete_order_abandon_minutes', 30 ) ) );
		$retention_days = max( 1, absint( DPFB_Utils::setting( 'incomplete_order_retention_days', 30 ) ) );
		$abandon_before = self::get_local_datetime_before( $delay_minutes * MINUTE_IN_SECONDS );
		$delete_before  = self::get_local_datetime_before( $retention_days * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, abandoned_at = %s WHERE status = %s AND updated_at < %s AND recovered_order_id = 0",
				'abandoned',
				current_time( 'mysql' ),
				'contactable',
				$abandon_before
			)
		);

		self::process_auto_recovery();
		self::resolve_matched_autosave_orders();
		self::cleanup_autosave_orders( $retention_days );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE updated_at < %s AND status IN ('ignored', 'recovered', 'converted', 'abandoned')",
				$delete_before
			)
		);
	}

	/**
	 * Build a WordPress-local datetime threshold for DB comparisons.
	 *
	 * Lead rows are stored with current_time( 'mysql' ), so automation
	 * thresholds must use the same local timeline instead of UTC.
	 *
	 * @param int $seconds Seconds before the current local time.
	 * @return string
	 */
	private static function get_local_datetime_before( int $seconds ): string {
		$datetime = current_datetime()->modify( '-' . max( 0, $seconds ) . ' seconds' );

		return $datetime->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Render admin settings and lead list.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return void
	 */
	public static function render_admin_panel( array $settings ): void {
		$active_tab = isset( $_GET['dpfb_io_tab'] ) ? sanitize_key( wp_unslash( $_GET['dpfb_io_tab'] ) ) : 'captured'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $active_tab, array( 'captured', 'email', 'sms' ), true ) ) {
			$active_tab = 'captured';
		}
		$base_url     = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$captured_url = add_query_arg( 'dpfb_io_tab', 'captured', $base_url );
		$email_url    = add_query_arg( 'dpfb_io_tab', 'email', $base_url );
		$sms_url      = add_query_arg( 'dpfb_io_tab', 'sms', $base_url );
		?>
		<section id="dpfb-incomplete-orders" class="dpfb-panel">
			<div class="dpfb-panel__header">
				<div>
					<h2><?php esc_html_e( 'Incomplete Order Recovery', 'devpsoft-fb-pixel-capi' ); ?></h2>
					<p><?php esc_html_e( 'Capture high-intent checkout leads, recover them by email/SMS follow-up, and match recovered WooCommerce orders without creating fake orders.', 'devpsoft-fb-pixel-capi' ); ?></p>
				</div>
				<div class="dpfb-panel__actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'dpfb_export_incomplete_orders' ); ?>
						<input type="hidden" name="action" value="dpfb_export_incomplete_orders">
						<?php submit_button( __( 'Export CSV', 'devpsoft-fb-pixel-capi' ), 'secondary', 'submit', false ); ?>
					</form>
				</div>
			</div>
			<nav class="dpfb-io-tabs" aria-label="<?php esc_attr_e( 'Incomplete order sections', 'devpsoft-fb-pixel-capi' ); ?>">
				<a class="<?php echo 'captured' === $active_tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( $captured_url ); ?>">
					<span class="dashicons dashicons-list-view" aria-hidden="true"></span>
					<?php esc_html_e( 'Captured Carts', 'devpsoft-fb-pixel-capi' ); ?>
				</a>
				<a class="<?php echo 'email' === $active_tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( $email_url ); ?>">
					<span class="dashicons dashicons-email" aria-hidden="true"></span>
					<?php esc_html_e( 'Email Automation', 'devpsoft-fb-pixel-capi' ); ?>
				</a>
				<a class="<?php echo 'sms' === $active_tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( $sms_url ); ?>">
					<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
					<?php esc_html_e( 'SMS Automation', 'devpsoft-fb-pixel-capi' ); ?>
				</a>
			</nav>
			<?php self::render_test_result_notice(); ?>
			<?php self::render_order_create_notice(); ?>
			<?php if ( 'sms' === $active_tab ) : ?>
			<form method="post" action="options.php" class="dpfb-form-shell">
				<?php settings_fields( 'dpfb_settings_group' ); ?>
				<div class="dpfb-settings-grid">
					<?php DPFB_Admin_Settings::render_toggle_field( 'incomplete_order_auto_sms', __( 'Auto SMS Follow-up', 'devpsoft-fb-pixel-capi' ), __( 'Send two recovery SMS steps through a configured hook or webhook. Automatically stops after recovery.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php DPFB_Admin_Settings::render_select_field( 'incomplete_order_sms_provider', __( 'SMS Provider', 'devpsoft-fb-pixel-capi' ), __( 'Choose a built-in gateway or keep Custom Hook/Webhook for your own integration.', 'devpsoft-fb-pixel-capi' ), $settings, self::get_sms_providers(), 'hook' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_api_key', __( 'SMS API Key', 'devpsoft-fb-pixel-capi' ), __( 'Required for BulkSMSBD, Alpha SMS, Bulk SMS Dhaka, and most API providers.', 'devpsoft-fb-pixel-capi' ), $settings, '', 'password' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_sender_id', __( 'SMS Sender ID / From', 'devpsoft-fb-pixel-capi' ), __( 'Required for BulkSMSBD and Bulk SMS Dhaka. Optional for Alpha SMS if your account has an approved Sender ID.', 'devpsoft-fb-pixel-capi' ), $settings, '' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_webhook_url', __( 'SMS Webhook URL', 'devpsoft-fb-pixel-capi' ), __( 'Optional. Used only when provider mode is webhook. Keep this inside admin only.', 'devpsoft-fb-pixel-capi' ), $settings, '' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_webhook_token', __( 'SMS Webhook Token', 'devpsoft-fb-pixel-capi' ), __( 'Optional bearer token for your SMS webhook. Never exposed on the frontend.', 'devpsoft-fb-pixel-capi' ), $settings, '' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_gateway_url', __( 'Gateway Endpoint URL', 'devpsoft-fb-pixel-capi' ), __( 'Optional. Used only for Custom HTTPS Webhook, SMSinBD, Zan Comm, or your own provider endpoint.', 'devpsoft-fb-pixel-capi' ), $settings, 'https://provider.example/send' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_api_secret', __( 'SMS API Secret / Auth Token', 'devpsoft-fb-pixel-capi' ), __( 'Optional. Needed only for providers such as Twilio, Vonage, Plivo, or custom secured endpoints.', 'devpsoft-fb-pixel-capi' ), $settings, '', 'password' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_username', __( 'SMS Username', 'devpsoft-fb-pixel-capi' ), __( 'Optional. Needed only for providers such as ClickSend that require username plus API key.', 'devpsoft-fb-pixel-capi' ), $settings, '' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_step1_delay_value', __( 'First SMS Delay', 'devpsoft-fb-pixel-capi' ), __( 'Wait after the lead becomes abandoned before sending the first SMS.', 'devpsoft-fb-pixel-capi' ), $settings, '5', 'number' ); ?>
					<?php DPFB_Admin_Settings::render_select_field( 'incomplete_order_sms_step1_delay_unit', __( 'First SMS Delay Unit', 'devpsoft-fb-pixel-capi' ), __( 'Choose minutes, hours, or days for the first SMS delay.', 'devpsoft-fb-pixel-capi' ), $settings, self::get_delay_units(), 'minutes' ); ?>
					<?php DPFB_Admin_Settings::render_textarea_field( 'incomplete_order_sms_template_1', __( 'SMS Template Step 1', 'devpsoft-fb-pixel-capi' ), __( 'Available tags: {name}, {checkout_url}, {cart_contents}.', 'devpsoft-fb-pixel-capi' ), $settings, 'Hi {name}, your order is waiting. Complete it here: {checkout_url}' ); ?>
					<?php DPFB_Admin_Settings::render_textarea_field( 'incomplete_order_sms_template_2', __( 'SMS Template Step 2', 'devpsoft-fb-pixel-capi' ), __( 'Sent only if the lead is still not recovered after the step-2 delay.', 'devpsoft-fb-pixel-capi' ), $settings, 'Reminder: your order is still pending. Complete it here: {checkout_url}' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_sms_step2_delay_value', __( 'Second SMS Delay', 'devpsoft-fb-pixel-capi' ), __( 'Wait after the first SMS before sending the second SMS.', 'devpsoft-fb-pixel-capi' ), $settings, '24', 'number' ); ?>
					<?php DPFB_Admin_Settings::render_select_field( 'incomplete_order_sms_step2_delay_unit', __( 'Second SMS Delay Unit', 'devpsoft-fb-pixel-capi' ), __( 'Choose minutes, hours, or days for the second SMS delay.', 'devpsoft-fb-pixel-capi' ), $settings, self::get_delay_units(), 'hours' ); ?>
				</div>
				<?php submit_button( __( 'Save SMS Automation Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
			</form>
				<?php self::render_sms_provider_guide(); ?>
				<?php self::render_sms_test_form(); ?>
				<?php self::render_sms_sending_log(); ?>
			<?php elseif ( 'email' === $active_tab ) : ?>
			<form method="post" action="options.php" class="dpfb-form-shell">
				<?php settings_fields( 'dpfb_settings_group' ); ?>
				<div class="dpfb-settings-grid">
					<?php DPFB_Admin_Settings::render_toggle_field( 'incomplete_order_auto_email', __( 'Auto Email Follow-up', 'devpsoft-fb-pixel-capi' ), __( 'Send one recovery email after a lead becomes abandoned.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_email_delay_value', __( 'Email Delay', 'devpsoft-fb-pixel-capi' ), __( 'Wait after the lead becomes abandoned before sending the recovery email.', 'devpsoft-fb-pixel-capi' ), $settings, '30', 'number' ); ?>
					<?php DPFB_Admin_Settings::render_select_field( 'incomplete_order_email_delay_unit', __( 'Email Delay Unit', 'devpsoft-fb-pixel-capi' ), __( 'Choose minutes, hours, or days for the recovery email delay.', 'devpsoft-fb-pixel-capi' ), $settings, self::get_delay_units(), 'minutes' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_email_subject', __( 'First Email Subject', 'devpsoft-fb-pixel-capi' ), __( 'Used for the first automatic recovery email.', 'devpsoft-fb-pixel-capi' ), $settings, 'Complete your order' ); ?>
					<?php DPFB_Admin_Settings::render_textarea_field( 'incomplete_order_recovery_message', __( 'First Email Message', 'devpsoft-fb-pixel-capi' ), __( 'Available tags: {name}, {checkout_url}, {cart_contents}.', 'devpsoft-fb-pixel-capi' ), $settings, 'Hi {name}, your cart is waiting. Complete your order here: {checkout_url}' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_email_step2_delay_value', __( 'Second Email Delay', 'devpsoft-fb-pixel-capi' ), __( 'Wait after the first email before sending the second follow-up email.', 'devpsoft-fb-pixel-capi' ), $settings, '24', 'number' ); ?>
					<?php DPFB_Admin_Settings::render_select_field( 'incomplete_order_email_step2_delay_unit', __( 'Second Email Delay Unit', 'devpsoft-fb-pixel-capi' ), __( 'Choose minutes, hours, or days for the second email delay.', 'devpsoft-fb-pixel-capi' ), $settings, self::get_delay_units(), 'hours' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_email_subject_2', __( 'Second Email Subject', 'devpsoft-fb-pixel-capi' ), __( 'Used for the second automatic recovery email.', 'devpsoft-fb-pixel-capi' ), $settings, 'Reminder: complete your order' ); ?>
					<?php DPFB_Admin_Settings::render_textarea_field( 'incomplete_order_recovery_message_2', __( 'Second Email Message', 'devpsoft-fb-pixel-capi' ), __( 'Sent only if the lead is still not recovered after the second email delay.', 'devpsoft-fb-pixel-capi' ), $settings, 'Reminder: your cart is still waiting. Complete your order here: {checkout_url}' ); ?>
				</div>
				<?php submit_button( __( 'Save Email Automation Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
			</form>
				<?php self::render_email_test_form(); ?>
				<?php self::render_email_sending_log(); ?>
			<?php else : ?>
			<form method="post" action="options.php" class="dpfb-form-shell">
				<?php settings_fields( 'dpfb_settings_group' ); ?>
				<div class="dpfb-settings-grid">
					<?php DPFB_Admin_Settings::render_toggle_field( 'enable_incomplete_orders', __( 'Enable Incomplete Orders', 'devpsoft-fb-pixel-capi' ), __( 'Saves meaningful checkout details and maintains one temporary WooCommerce draft per visitor session. Purchase tracking remains unchanged.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_abandon_minutes', __( 'Abandoned After Minutes', 'devpsoft-fb-pixel-capi' ), __( 'Lead becomes abandoned if no WooCommerce order is matched after this time.', 'devpsoft-fb-pixel-capi' ), $settings, '30', 'number' ); ?>
					<?php DPFB_Admin_Settings::render_text_field( 'incomplete_order_retention_days', __( 'Retention Days', 'devpsoft-fb-pixel-capi' ), __( 'Recovered, ignored, and abandoned leads older than this are cleaned automatically.', 'devpsoft-fb-pixel-capi' ), $settings, '30', 'number' ); ?>
				</div>
				<?php submit_button( __( 'Save Captured Cart Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
			</form>
			<div class="dpfb-recovery-note">
				<strong><?php esc_html_e( 'How recovery is counted', 'devpsoft-fb-pixel-capi' ); ?></strong>
				<p><?php esc_html_e( 'A lead is counted as recovered only when DevPsoft matches it to a real WooCommerce order by session, phone, or email. Purchase tracking remains unchanged.', 'devpsoft-fb-pixel-capi' ); ?></p>
			</div>
				<?php self::render_analytics(); ?>
				<?php self::render_leads_table(); ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Handle status update actions.
	 *
	 * @return void
	 */
	public static function handle_status_update(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_incomplete_order_status' );

		$request  = 'POST' === self::get_server_value( 'REQUEST_METHOD' ) ? wp_unslash( $_POST ) : wp_unslash( $_GET );
		$lead_id  = isset( $request['lead_id'] ) ? absint( $request['lead_id'] ) : 0;
		$lead_ids = isset( $request['lead_ids'] ) && is_array( $request['lead_ids'] ) ? array_map( 'absint', $request['lead_ids'] ) : array();
		$lead_ids = array_values( array_filter( $lead_ids ) );
		$status   = isset( $request['lead_status'] ) ? sanitize_key( $request['lead_status'] ) : '';
		$notes    = isset( $request['recovery_notes'] ) ? sanitize_textarea_field( $request['recovery_notes'] ) : null;
		$allowed  = array( 'abandoned', 'contacted', 'ignored', 'recovered', 'delete' );

		if ( 'delete' === $status && ! empty( $lead_ids ) ) {
			global $wpdb;
			$table = esc_sql( self::get_table_name() );

			foreach ( $lead_ids as $delete_id ) {
				$deleted = $wpdb->delete(
					$table,
					array( 'id' => $delete_id ),
					array( '%d' )
				);
				if ( $deleted ) {
					self::increment_deleted_count();
				}
			}
		} elseif ( in_array( $status, array( 'abandoned', 'contacted', 'ignored', 'recovered' ), true ) && ! empty( $lead_ids ) ) {
			foreach ( $lead_ids as $bulk_id ) {
				self::update_lead_status( $bulk_id, $status );
			}
		} elseif ( $lead_id > 0 && ( in_array( $status, $allowed, true ) || null !== $notes ) ) {
			global $wpdb;
			$table = esc_sql( self::get_table_name() );
			if ( 'delete' === $status ) {
				$deleted = $wpdb->delete(
					$table,
					array( 'id' => $lead_id ),
					array( '%d' )
				);
				if ( $deleted ) {
					self::increment_deleted_count();
				}
			} elseif ( in_array( $status, array( 'abandoned', 'contacted', 'ignored', 'recovered' ), true ) ) {
				self::update_lead_status( $lead_id, $status );
			}

			if ( null !== $notes ) {
				$activity_log = self::append_activity_log( self::get_activity_log_for_lead( $lead_id ), 'recovery_note_saved' );
				$wpdb->update(
					$table,
					array(
						'recovery_notes' => $notes,
						'activity_log'   => $activity_log,
						'updated_at'     => current_time( 'mysql' ),
					),
					array( 'id' => $lead_id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Create a WooCommerce order from a captured incomplete lead.
	 *
	 * @return void
	 */
	public static function handle_create_order(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to create orders.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_incomplete_create_order' );

		$lead_id = isset( $_GET['lead_id'] ) ? absint( wp_unslash( (string) $_GET['lead_id'] ) ) : 0;
		$result  = self::create_order_from_lead( $lead_id );
		$args    = array( 'page' => self::PAGE_SLUG );

		if ( is_wp_error( $result ) ) {
			$args['dpfb_order_result'] = 'failed';
			$args['dpfb_order_msg']    = rawurlencode( $result->get_error_message() );
		} else {
			$args['dpfb_order_result'] = 'created';
			$args['dpfb_order_id']     = absint( $result );
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Create a pending WooCommerce order from saved lead data.
	 *
	 * @param int $lead_id Lead ID.
	 * @return int|WP_Error
	 */
	private static function create_order_from_lead( int $lead_id ) {
		if ( $lead_id <= 0 || ! function_exists( 'wc_create_order' ) ) {
			return new WP_Error( 'dpfb_invalid_lead', __( 'Unable to create order from this lead.', 'devpsoft-fb-pixel-capi' ) );
		}

		$lead = self::get_lead( $lead_id );
		if ( empty( $lead ) ) {
			return new WP_Error( 'dpfb_missing_lead', __( 'Incomplete order lead could not be found.', 'devpsoft-fb-pixel-capi' ) );
		}

		if ( absint( $lead['recovered_order_id'] ) > 0 ) {
			return absint( $lead['recovered_order_id'] );
		}

		$order             = self::find_autosave_order( (string) $lead['session_id'] );
		$created_order     = false;
		$has_autosave_cart = $order instanceof WC_Order && count( $order->get_items( 'line_item' ) ) > 0;
		if ( ! $order ) {
			$order         = wc_create_order(
				array(
					'status'      => 'pending',
					'customer_id' => 0,
					'created_via' => 'dpfb-incomplete-admin',
				)
			);
			$created_order = true;
		}

		if ( is_wp_error( $order ) || ! $order instanceof WC_Order ) {
			return new WP_Error( 'dpfb_order_failed', __( 'WooCommerce could not create the order.', 'devpsoft-fb-pixel-capi' ) );
		}

		self::apply_lead_customer_data( $order, $lead );
		$items_added = $has_autosave_cart ? count( $order->get_items( 'line_item' ) ) : self::apply_saved_products_to_order( $order, (string) $lead['products'] );
		if ( $items_added < 1 ) {
			if ( $created_order ) {
				$order->delete( true );
			}
			return new WP_Error( 'dpfb_no_products', __( 'No matching WooCommerce products were found in this saved cart.', 'devpsoft-fb-pixel-capi' ) );
		}

		$order->set_status( 'pending' );
		$order->set_payment_method( 'cod' );
		$order->set_payment_method_title( __( 'Cash on delivery', 'devpsoft-fb-pixel-capi' ) );
		$order->update_meta_data( '_dpfb_incomplete_admin_created', 'yes' );
		$order->update_meta_data( '_dpfb_incomplete_lead_id', (string) $lead_id );
		$order->update_meta_data( '_dpfb_incomplete_session_id', (string) $lead['session_id'] );
		$order->update_meta_data( '_dpfb_fbp', (string) $lead['fbp'] );
		$order->update_meta_data( '_dpfb_fbc', (string) $lead['fbc'] );
		$order->update_meta_data( '_dpfb_source_url', (string) $lead['source_url'] );
		$order->delete_meta_data( '_dpfb_incomplete_autosave' );
		$order->add_order_note( __( 'Order created from Incomplete Order Recovery by admin.', 'devpsoft-fb-pixel-capi' ) );
		$order->calculate_totals( false );
		$order->save();

		self::mark_recovered( $order->get_id(), (string) $lead['session_id'], (string) $lead['email'], (string) $lead['phone'] );
		delete_option( self::get_autosave_pointer_key( (string) $lead['session_id'] ) );

		return $order->get_id();
	}

	/**
	 * Update a captured lead status from the admin table.
	 *
	 * @param int    $lead_id Lead ID.
	 * @param string $status  New status.
	 * @return void
	 */
	private static function update_lead_status( int $lead_id, string $status ): void {
		if ( $lead_id <= 0 || ! in_array( $status, array( 'abandoned', 'contacted', 'ignored', 'recovered' ), true ) ) {
			return;
		}

		global $wpdb;

		$table        = esc_sql( self::get_table_name() );
		$activity_key = 'contacted' === $status ? 'mark_contacted' : $status;
		$activity_log = self::append_activity_log( self::get_activity_log_for_lead( $lead_id ), $activity_key );
		$data         = array(
			'status'       => $status,
			'activity_log' => $activity_log,
			'updated_at'   => current_time( 'mysql' ),
		);
		$formats      = array( '%s', '%s', '%s' );

		if ( 'contacted' === $status ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET status = %s, recovery_sent_count = recovery_sent_count + 1, activity_log = %s, updated_at = %s WHERE id = %d",
					$status,
					$activity_log,
					current_time( 'mysql' ),
					$lead_id
				)
			);
			return;
		}

		if ( 'abandoned' === $status ) {
			$data['abandoned_at'] = current_time( 'mysql' );
			$formats[]            = '%s';
		}

		if ( 'recovered' === $status ) {
			$data['lead_score'] = 100;
			$formats[]          = '%d';
		}

		$wpdb->update(
			$table,
			$data,
			array( 'id' => $lead_id ),
			$formats,
			array( '%d' )
		);
	}

	/**
	 * Export recent incomplete orders as CSV.
	 *
	 * @return void
	 */
	public static function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_export_incomplete_orders' );

		$filename = 'devpsoft-incomplete-orders-' . gmdate( 'Y-m-d-His' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}

		fputcsv( $output, array( 'Name', 'Phone', 'Emails', 'Status', 'Cart Contents', 'Captured At', 'Recovered At' ) );
		foreach ( self::get_recent_leads( 500 ) as $lead ) {
			fputcsv(
				$output,
				array(
					trim( (string) $lead['first_name'] . ' ' . (string) $lead['last_name'] ),
					(string) $lead['phone'],
					(string) $lead['email'],
					(string) $lead['status'],
					self::format_cart_contents( (string) $lead['products'] ),
					self::format_datetime( (string) $lead['created_at'] ),
					self::format_recovered_at( $lead ),
				)
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming CSV response to php://output.
		fclose( $output );
		exit;
	}

	/**
	 * Send a test recovery email through WordPress mail.
	 *
	 * @return void
	 */
	public static function handle_test_email(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_test_incomplete_order_email' );

		$email = isset( $_POST['test_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['test_email'] ) ) : '';
		$sent  = false;

		if ( is_email( $email ) ) {
			$lead    = self::get_test_lead();
			$message = self::build_recovery_message( $lead );
			$subject = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_email_subject', __( 'Complete your order', 'devpsoft-fb-pixel-capi' ) ) );
			$sent    = wp_mail( $email, $subject, $message );
		}

		self::redirect_after_test( 'email', $sent );
	}

	/**
	 * Render admin-created order result notice.
	 *
	 * @return void
	 */
	private static function render_order_create_notice(): void {
		$result = isset( $_GET['dpfb_order_result'] ) ? sanitize_key( wp_unslash( (string) $_GET['dpfb_order_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $result ) {
			return;
		}

		if ( 'created' === $result ) {
			$order_id = isset( $_GET['dpfb_order_id'] ) ? absint( wp_unslash( (string) $_GET['dpfb_order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$message  = $order_id > 0
				? sprintf(
					/* translators: %d: WooCommerce order ID. */
					__( 'WooCommerce order #%d created from the incomplete order lead.', 'devpsoft-fb-pixel-capi' ),
					$order_id
				)
				: __( 'WooCommerce order created from the incomplete order lead.', 'devpsoft-fb-pixel-capi' );
			echo '<div class="dpfb-inline-message dpfb-inline-message--success" role="status">' . esc_html( $message ) . '</div>';
			return;
		}

		$message = isset( $_GET['dpfb_order_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( (string) $_GET['dpfb_order_msg'] ) ) ) : __( 'Order could not be created.', 'devpsoft-fb-pixel-capi' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		echo '<div class="dpfb-inline-message dpfb-inline-message--error" role="alert">' . esc_html( $message ) . '</div>';
	}

	/**
	 * Send a test recovery SMS through the selected provider.
	 *
	 * @return void
	 */
	public static function handle_test_sms(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_test_incomplete_order_sms' );

		$phone = filter_input( INPUT_POST, 'test_phone', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$phone = null !== $phone && false !== $phone ? self::normalize_phone( wp_unslash( (string) $phone ) ) : '';
		$sent  = false;

		if ( '' !== $phone ) {
			$lead          = self::get_test_lead();
			$lead['phone'] = $phone;
			$message       = self::build_sms_message( $lead, 1 );
			$sent          = self::send_sms_message( $lead, $message, 1 );
		}

		self::redirect_after_test( 'sms', $sent );
	}

	/**
	 * Whether incomplete order capture is enabled.
	 *
	 * @return bool
	 */
	private static function is_enabled(): bool {
		return DPFB_License_Manager::is_active() && (bool) DPFB_Utils::setting( 'enable_incomplete_orders', 0 );
	}

	/**
	 * Create or update one temporary WooCommerce order per checkout session.
	 *
	 * @param array<string, mixed> $payload Sanitized checkout payload.
	 * @param int                  $lead_id Incomplete lead ID.
	 * @return int
	 */
	private static function sync_autosave_order( array $payload, int $lead_id ): int {
		if ( ! function_exists( 'wc_create_order' ) || ! self::has_valid_order_contact( $payload ) ) {
			return 0;
		}

		$session_id = (string) $payload['session_id'];
		$lock_key   = 'dpfb_autosave_' . md5( $session_id );
		if ( ! self::acquire_autosave_lock( $lock_key ) ) {
			return 0;
		}

		try {
			$order = self::find_autosave_order( $session_id );
			if ( ! $order ) {
				$order = wc_create_order(
					array(
						'status'      => 'dpfb-autosave',
						'customer_id' => get_current_user_id(),
						'created_via' => 'dpfb-incomplete-autosave',
					)
				);
			}

			if ( is_wp_error( $order ) || ! $order instanceof WC_Order ) {
				return 0;
			}

			self::apply_autosave_customer_data( $order, $payload );
			self::apply_autosave_cart( $order );

			$order->update_meta_data( '_dpfb_incomplete_autosave', 'yes' );
			$order->update_meta_data( '_dpfb_incomplete_session_id', $session_id );
			$order->update_meta_data( '_dpfb_incomplete_lead_id', (string) $lead_id );
			$order->update_meta_data( '_dpfb_incomplete_updated_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_dpfb_fbp', (string) $payload['fbp'] );
			$order->update_meta_data( '_dpfb_fbc', (string) $payload['fbc'] );
			$order->update_meta_data( '_dpfb_source_url', (string) $payload['source_url'] );
			$order->update_meta_data( '_dpfb_purchase_source_url', (string) $payload['source_url'] );
			$order->save();
			update_option( self::get_autosave_pointer_key( $session_id ), (string) $order->get_id(), false );

			return $order->get_id();
		} finally {
			delete_option( $lock_key );
		}
	}

	/**
	 * Check whether enough verified contact data exists to create a draft order.
	 *
	 * @param array<string, mixed> $payload Sanitized checkout payload.
	 * @return bool
	 */
	private static function has_valid_order_contact( array $payload ): bool {
		$phone_digits = preg_replace( '/\D+/', '', (string) $payload['phone'] );
		$email        = (string) $payload['email'];

		return strlen( $phone_digits ) >= 6 || is_email( $email );
	}

	/**
	 * Acquire a short-lived session lock to prevent parallel draft creation.
	 *
	 * @param string $lock_key Lock option key.
	 * @return bool
	 */
	private static function acquire_autosave_lock( string $lock_key ): bool {
		$now = time();
		if ( add_option( $lock_key, (string) $now, '', false ) ) {
			return true;
		}

		$locked_at = absint( get_option( $lock_key, 0 ) );
		if ( $locked_at > 0 && $locked_at < $now - 30 ) {
			delete_option( $lock_key );

			return add_option( $lock_key, (string) $now, '', false );
		}

		return false;
	}

	/**
	 * Find the existing temporary order for a visitor session.
	 *
	 * @param string $session_id Visitor session ID.
	 * @return WC_Order|null
	 */
	private static function find_autosave_order( string $session_id ): ?WC_Order {
		$order_id = absint( get_option( self::get_autosave_pointer_key( $session_id ), 0 ) );
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : null;

		if ( $order instanceof WC_Order && 'yes' === $order->get_meta( '_dpfb_incomplete_autosave', true ) ) {
			return $order;
		}

		return null;
	}

	/**
	 * Build the non-autoloaded order pointer key for a visitor session.
	 *
	 * @param string $session_id Visitor session ID.
	 * @return string
	 */
	private static function get_autosave_pointer_key( string $session_id ): string {
		return 'dpfb_autosave_order_' . md5( $session_id );
	}

	/**
	 * Apply sanitized checkout identity to a temporary order.
	 *
	 * @param WC_Order             $order   Temporary order.
	 * @param array<string, mixed> $payload Sanitized checkout payload.
	 * @return void
	 */
	private static function apply_autosave_customer_data( WC_Order $order, array $payload ): void {
		$order->set_billing_first_name( (string) $payload['first_name'] );
		$order->set_billing_last_name( (string) $payload['last_name'] );
		$order->set_billing_address_1( (string) $payload['address_1'] );
		$order->set_billing_city( (string) $payload['city'] );
		$order->set_billing_state( (string) $payload['state'] );
		$order->set_billing_postcode( (string) $payload['postcode'] );
		$order->set_billing_country( (string) $payload['country'] );
		$order->set_billing_phone( (string) $payload['phone'] );
		$order->set_billing_email( (string) $payload['email'] );

		$order->set_customer_ip_address( WC_Geolocation::get_ip_address() );
		$order->set_customer_user_agent( self::get_server_value( 'HTTP_USER_AGENT' ) );
	}

	/**
	 * Apply saved lead customer data to an admin-created order.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $lead  Lead row.
	 * @return void
	 */
	private static function apply_lead_customer_data( WC_Order $order, array $lead ): void {
		$order->set_billing_first_name( (string) $lead['first_name'] );
		$order->set_billing_last_name( (string) $lead['last_name'] );
		$order->set_billing_address_1( (string) $lead['address_1'] );
		$order->set_billing_city( (string) $lead['city'] );
		$order->set_billing_state( (string) $lead['state'] );
		$order->set_billing_postcode( (string) $lead['postcode'] );
		$order->set_billing_country( (string) $lead['country'] );
		$order->set_billing_phone( (string) $lead['phone'] );
		$order->set_billing_email( (string) $lead['email'] );
		$order->set_shipping_first_name( (string) $lead['first_name'] );
		$order->set_shipping_last_name( (string) $lead['last_name'] );
		$order->set_shipping_address_1( (string) $lead['address_1'] );
		$order->set_shipping_city( (string) $lead['city'] );
		$order->set_shipping_state( (string) $lead['state'] );
		$order->set_shipping_postcode( (string) $lead['postcode'] );
		$order->set_shipping_country( (string) $lead['country'] );
	}

	/**
	 * Add saved cart products to an order.
	 *
	 * @param WC_Order $order         Order.
	 * @param string   $products_json Saved product payload.
	 * @return int
	 */
	private static function apply_saved_products_to_order( WC_Order $order, string $products_json ): int {
		$products = json_decode( $products_json, true );
		if ( ! is_array( $products ) ) {
			return 0;
		}
		if ( isset( $products['contents'] ) && is_array( $products['contents'] ) ) {
			$products = $products['contents'];
		}

		$order->remove_order_items( 'line_item' );
		$added = 0;
		foreach ( $products as $product_data ) {
			if ( ! is_array( $product_data ) ) {
				continue;
			}

			$product = self::resolve_saved_product( $product_data );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$quantity = isset( $product_data['quantity'] ) ? absint( $product_data['quantity'] ) : 0;
			if ( $quantity <= 0 && isset( $product_data['num_items'] ) ) {
				$quantity = absint( $product_data['num_items'] );
			}
			$quantity = max( 1, $quantity );
			$order->add_product( $product, $quantity );
			++$added;
		}

		return $added;
	}

	/**
	 * Resolve a saved product payload to a WooCommerce product.
	 *
	 * @param array<string, mixed> $product_data Product payload.
	 * @return WC_Product|null
	 */
	private static function resolve_saved_product( array $product_data ): ?WC_Product {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$content_ids = array();
		if ( ! empty( $product_data['id'] ) ) {
			$content_ids[] = $product_data['id'];
		}
		if ( isset( $product_data['content_ids'] ) && is_array( $product_data['content_ids'] ) ) {
			$content_ids = array_merge( $content_ids, $product_data['content_ids'] );
		}
		if ( isset( $product_data['contents'] ) && is_array( $product_data['contents'] ) ) {
			foreach ( $product_data['contents'] as $content ) {
				if ( is_array( $content ) && ! empty( $content['id'] ) ) {
					$content_ids[] = $content['id'];
				}
			}
		}

		foreach ( array_unique( array_filter( array_map( 'sanitize_text_field', $content_ids ) ) ) as $identifier ) {
			$product_id = absint( $identifier );
			if ( $product_id <= 0 && function_exists( 'wc_get_product_id_by_sku' ) ) {
				$product_id = absint( wc_get_product_id_by_sku( $identifier ) );
			}
			$product = $product_id > 0 ? wc_get_product( $product_id ) : null;
			if ( $product instanceof WC_Product ) {
				return $product;
			}
		}

		return null;
	}

	/**
	 * Refresh temporary order line items from the active WooCommerce cart.
	 *
	 * @param WC_Order $order Temporary order.
	 * @return void
	 */
	private static function apply_autosave_cart( WC_Order $order ): void {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return;
		}

		$order->remove_order_items( 'line_item' );
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product  = isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ? $cart_item['data'] : null;
			$quantity = isset( $cart_item['quantity'] ) ? max( 1, absint( $cart_item['quantity'] ) ) : 1;
			if ( $product ) {
				$order->add_product( $product, $quantity );
			}
		}

		self::apply_autosave_shipping( $order );
		$order->calculate_totals( false );
	}

	/**
	 * Sync the selected checkout shipping method into the temporary order.
	 *
	 * @param WC_Order $order Temporary order.
	 * @return void
	 */
	private static function apply_autosave_shipping( WC_Order $order ): void {
		if ( ! WC()->session || ! class_exists( 'WC_Shipping_Rate' ) ) {
			return;
		}

		$order->remove_order_items( 'shipping' );

		$chosen_methods = WC()->session->get( 'chosen_shipping_methods' );
		$method_id      = is_array( $chosen_methods ) && ! empty( $chosen_methods[0] ) ? sanitize_text_field( (string) $chosen_methods[0] ) : '';
		$shipping_total = WC()->cart ? (float) WC()->cart->get_shipping_total() : 0.0;

		if ( '' === $method_id || $shipping_total <= 0 ) {
			return;
		}

		$order->add_shipping( new WC_Shipping_Rate( $method_id, __( 'Shipping', 'devpsoft-fb-pixel-capi' ), $shipping_total, array(), $method_id ) );
	}

	/**
	 * Delete a matching temporary order after the real checkout order is created.
	 *
	 * @param string $session_id    Visitor session ID.
	 * @param int    $real_order_id Real WooCommerce order ID.
	 * @param string $email         Billing email.
	 * @param string $phone         Billing phone.
	 * @return void
	 */
	private static function delete_autosave_order( string $session_id, int $real_order_id, string $email = '', string $phone = '' ): void {
		$deleted_ids = array();

		if ( '' !== $session_id ) {
			$order = self::find_autosave_order( $session_id );
			if ( $order && $order->get_id() !== $real_order_id ) {
				$deleted_ids[] = $order->get_id();
				$order->delete( true );
			}
			delete_option( self::get_autosave_pointer_key( $session_id ) );
		}

		foreach ( self::find_autosave_orders_by_contact( $email, $phone ) as $order ) {
			if ( ! $order instanceof WC_Order || $order->get_id() === $real_order_id || in_array( $order->get_id(), $deleted_ids, true ) ) {
				continue;
			}

			$matched_session_id = (string) $order->get_meta( '_dpfb_incomplete_session_id', true );
			$order->delete( true );

			if ( '' !== $matched_session_id ) {
				delete_option( self::get_autosave_pointer_key( $matched_session_id ) );
			}
		}
	}

	/**
	 * Find temporary autosave orders by checkout contact data.
	 *
	 * @param string $email Billing email.
	 * @param string $phone Billing phone.
	 * @return array<int, WC_Order>
	 */
	private static function find_autosave_orders_by_contact( string $email, string $phone ): array {
		$orders = array();

		foreach (
			array(
				'billing_email' => $email,
				'billing_phone' => $phone,
			) as $field => $value
		) {
			if ( '' === $value ) {
				continue;
			}

			$matches = wc_get_orders(
				array(
					'limit'      => 10,
					'orderby'    => 'date',
					'order'      => 'DESC',
					'status'     => array( 'wc-dpfb-autosave', 'dpfb-autosave' ),
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_key'   => '_dpfb_incomplete_autosave',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'meta_value' => 'yes',
					$field       => $value,
				)
			);

			foreach ( $matches as $order ) {
				if ( $order instanceof WC_Order ) {
					$orders[ $order->get_id() ] = $order;
				}
			}
		}

		return array_values( $orders );
	}

	/**
	 * Resolve temporary autosave orders that already have a matching real order.
	 *
	 * @return void
	 */
	private static function resolve_matched_autosave_orders(): void {
		$orders = wc_get_orders(
			array(
				'limit'      => 50,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'status'     => array( 'wc-dpfb-autosave', 'dpfb-autosave' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_key'   => '_dpfb_incomplete_autosave',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value' => 'yes',
			)
		);

		foreach ( $orders as $autosave_order ) {
			if ( ! $autosave_order instanceof WC_Order ) {
				continue;
			}

			$real_order = self::find_real_order_for_autosave( $autosave_order );
			if ( ! $real_order instanceof WC_Order ) {
				continue;
			}

			$session_id = (string) $autosave_order->get_meta( '_dpfb_incomplete_session_id', true );
			$email      = sanitize_email( (string) $autosave_order->get_billing_email() );
			$phone      = self::normalize_phone( (string) $autosave_order->get_billing_phone() );

			self::mark_recovered( $real_order->get_id(), $session_id, $email, $phone );
			$autosave_order->delete( true );

			if ( '' !== $session_id ) {
				delete_option( self::get_autosave_pointer_key( $session_id ) );
			}
		}
	}

	/**
	 * Find a real WooCommerce order that matches an autosave order.
	 *
	 * @param WC_Order $autosave_order Temporary autosave order.
	 * @return WC_Order|null
	 */
	private static function find_real_order_for_autosave( WC_Order $autosave_order ): ?WC_Order {
		$email = sanitize_email( (string) $autosave_order->get_billing_email() );
		$phone = self::normalize_phone( (string) $autosave_order->get_billing_phone() );

		if ( '' === $email && '' === $phone ) {
			return null;
		}

		$date_created = $autosave_order->get_date_created();
		$created_at   = $date_created instanceof WC_DateTime ? $date_created->getTimestamp() : time();
		$after        = wp_date( 'Y-m-d H:i:s', max( 0, $created_at - ( 10 * MINUTE_IN_SECONDS ) ) );
		$statuses     = array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-dpfb-autosave' ) ) );

		foreach (
			array(
				'billing_phone' => $phone,
				'billing_email' => $email,
			) as $field => $value
		) {
			if ( '' === $value ) {
				continue;
			}

			$matches = wc_get_orders(
				array(
					'limit'        => 5,
					'orderby'      => 'date',
					'order'        => 'DESC',
					'status'       => $statuses,
					'date_created' => '>=' . $after,
					$field         => $value,
				)
			);

			foreach ( $matches as $order ) {
				if ( ! $order instanceof WC_Order || $order->get_id() === $autosave_order->get_id() ) {
					continue;
				}

				if ( $order->has_status( array( 'checkout-draft', 'dpfb-autosave' ) ) || 'yes' === $order->get_meta( '_dpfb_incomplete_autosave', true ) ) {
					continue;
				}

				return $order;
			}
		}

		if ( '' !== $phone ) {
			$recent_orders = wc_get_orders(
				array(
					'limit'        => 20,
					'orderby'      => 'date',
					'order'        => 'DESC',
					'status'       => $statuses,
					'date_created' => '>=' . $after,
				)
			);

			foreach ( $recent_orders as $order ) {
				if ( ! $order instanceof WC_Order || $order->get_id() === $autosave_order->get_id() ) {
					continue;
				}

				if ( $order->has_status( array( 'checkout-draft', 'dpfb-autosave' ) ) || 'yes' === $order->get_meta( '_dpfb_incomplete_autosave', true ) ) {
					continue;
				}

				if ( self::normalize_phone( (string) $order->get_billing_phone() ) === $phone ) {
					return $order;
				}
			}
		}

		return null;
	}

	/**
	 * Remove expired temporary orders in bounded batches.
	 *
	 * @param int $retention_days Retention period.
	 * @return void
	 */
	private static function cleanup_autosave_orders( int $retention_days ): void {
		$orders = wc_get_orders(
			array(
				'limit'        => 50,
				'status'       => array_unique( array_merge( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft', 'wc-dpfb-autosave' ) ) ),
				'date_created' => '<' . self::get_local_datetime_before( max( 1, $retention_days ) * DAY_IN_SECONDS ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Cleanup is retention-bound and limited to 50 temporary orders.
				'meta_key'     => '_dpfb_incomplete_autosave',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Cleanup is retention-bound and limited to 50 temporary orders.
				'meta_value'   => 'yes',
			)
		);

		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$session_id = (string) $order->get_meta( '_dpfb_incomplete_session_id', true );
				$order->delete( true );
				if ( '' !== $session_id ) {
					delete_option( self::get_autosave_pointer_key( $session_id ) );
				}
			}
		}
	}

	/**
	 * Get asset version.
	 *
	 * @param string $relative_path Relative asset path.
	 * @return string
	 */
	private static function get_asset_version( string $relative_path ): string {
		$path = DPFB_PLUGIN_DIR . ltrim( $relative_path, '/\\' );

		return file_exists( $path ) ? (string) filemtime( $path ) : DPFB_VERSION;
	}

	/**
	 * Sanitize AJAX payload.
	 *
	 * @param array<string, mixed> $input Raw request.
	 * @return array<string, mixed>
	 */
	private static function sanitize_capture_payload( array $input ): array {
		$source_url   = isset( $input['source_url'] ) ? esc_url_raw( (string) $input['source_url'] ) : DPFB_Utils::get_current_url();
		$landing_page = isset( $input['landing_page'] ) ? esc_url_raw( (string) $input['landing_page'] ) : '';
		$session_id   = isset( $input['session_id'] ) ? sanitize_text_field( (string) $input['session_id'] ) : '';
		$session_id   = preg_replace( '/[^A-Za-z0-9_-]/', '', $session_id );

		if ( '' === $session_id ) {
			$session_id = wp_generate_uuid4();
		}

		$payload = array(
			'session_id'   => substr( $session_id, 0, 80 ),
			'email'        => isset( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '',
			'phone'        => isset( $input['phone'] ) ? self::normalize_phone( (string) $input['phone'] ) : '',
			'first_name'   => isset( $input['first_name'] ) ? sanitize_text_field( (string) $input['first_name'] ) : '',
			'last_name'    => isset( $input['last_name'] ) ? sanitize_text_field( (string) $input['last_name'] ) : '',
			'address_1'    => isset( $input['address_1'] ) ? sanitize_text_field( (string) $input['address_1'] ) : '',
			'city'         => isset( $input['city'] ) ? sanitize_text_field( (string) $input['city'] ) : '',
			'state'        => isset( $input['state'] ) ? sanitize_text_field( (string) $input['state'] ) : '',
			'postcode'     => isset( $input['postcode'] ) ? sanitize_text_field( (string) $input['postcode'] ) : '',
			'country'      => isset( $input['country'] ) ? sanitize_text_field( (string) $input['country'] ) : '',
			'value'        => isset( $input['value'] ) ? max( 0, (float) $input['value'] ) : 0,
			'currency'     => isset( $input['currency'] ) ? sanitize_text_field( (string) $input['currency'] ) : DPFB_Utils::get_currency(),
			'source_url'   => $source_url,
			'landing_page' => $landing_page,
			'fbp'          => isset( $input['fbp'] ) ? DPFB_Utils::sanitize_meta_click_id( (string) $input['fbp'] ) : DPFB_Utils::get_request_fbp(),
			'fbc'          => isset( $input['fbc'] ) ? DPFB_Utils::sanitize_meta_fbc( (string) $input['fbc'] ) : DPFB_Utils::get_request_fbc( $source_url ),
			'event_id'     => isset( $input['event_id'] ) ? sanitize_text_field( (string) $input['event_id'] ) : '',
			'consent'      => DPFB_Utils::is_consent_allowed() ? 1 : 0,
			'utm_json'     => wp_json_encode( DPFB_Utils::get_utm_params_from_url( $source_url ) ),
			'products'     => self::sanitize_json_string( isset( $input['products'] ) ? $input['products'] : '' ),
		);

		return $payload;
	}

	/**
	 * Store or update a lead.
	 *
	 * @param array<string, mixed> $payload Sanitized payload.
	 * @return int
	 */
	private static function upsert_lead( array $payload ): int {
		global $wpdb;

		$table = esc_sql( self::get_table_name() );
		$now   = current_time( 'mysql' );
		$row   = array(
			'session_id'      => $payload['session_id'],
			'status'          => 'contactable',
			'email'           => $payload['email'],
			'phone'           => $payload['phone'],
			'first_name'      => $payload['first_name'],
			'last_name'       => $payload['last_name'],
			'address_1'       => $payload['address_1'],
			'city'            => $payload['city'],
			'state'           => $payload['state'],
			'postcode'        => $payload['postcode'],
			'country'         => $payload['country'],
			'products'        => $payload['products'],
			'value'           => $payload['value'],
			'currency'        => $payload['currency'],
			'source_url'      => $payload['source_url'],
			'landing_page'    => $payload['landing_page'],
			'utm_json'        => $payload['utm_json'],
			'fbp'             => $payload['fbp'],
			'fbc'             => $payload['fbc'],
			'event_id'        => $payload['event_id'],
			'lead_score'      => self::calculate_lead_score( $payload ),
			'consent'         => $payload['consent'],
			'ip_hash'         => self::hash_request_value( self::get_server_value( 'REMOTE_ADDR' ) ),
			'user_agent_hash' => self::hash_request_value( self::get_server_value( 'HTTP_USER_AGENT' ) ),
			'updated_at'      => $now,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE session_id = %s LIMIT 1",
				$payload['session_id']
			)
		);

		if ( $existing_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				$row,
				array( 'id' => $existing_id ),
				self::get_row_formats( $row ),
				array( '%d' )
			);

			return $existing_id;
		}

		$row['created_at']   = $now;
		$row['activity_log'] = self::append_activity_log( '', 'lead_captured' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table, $row, self::get_row_formats( $row ) );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Mark a matching lead as recovered.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $session_id Session ID.
	 * @param string $email      Email.
	 * @param string $phone      Phone.
	 * @return void
	 */
	private static function mark_recovered( int $order_id, string $session_id, string $email, string $phone ): void {
		global $wpdb;

		$table = esc_sql( self::get_table_name() );
		$where = '';
		$args  = array();

		if ( '' !== $session_id ) {
			$where  = 'session_id = %s';
			$args[] = $session_id;
		} elseif ( '' !== $phone ) {
			$where  = 'phone = %s';
			$args[] = $phone;
		} elseif ( '' !== $email ) {
			$where  = 'email = %s';
			$args[] = $email;
		}

		if ( '' === $where ) {
			return;
		}

		$query = "SELECT id FROM {$table} WHERE {$where} AND recovered_order_id = 0 ORDER BY updated_at DESC LIMIT 1";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lead_id = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				$query,
				$args
			)
		);

		if ( $lead_id <= 0 ) {
			return;
		}

		$current_logs      = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT sms_log, email_log, activity_log, fbp, fbc FROM {$table} WHERE id = %d",
				$lead_id
			),
			ARRAY_A
		);
		$current_sms_log   = is_array( $current_logs ) ? (string) $current_logs['sms_log'] : '';
		$current_email_log = is_array( $current_logs ) ? (string) $current_logs['email_log'] : '';
		$current_activity  = is_array( $current_logs ) ? (string) $current_logs['activity_log'] : '';
		$lead_fbp          = is_array( $current_logs ) ? DPFB_Utils::sanitize_meta_click_id( (string) $current_logs['fbp'] ) : '';
		$lead_fbc          = is_array( $current_logs ) ? DPFB_Utils::sanitize_meta_fbc( (string) $current_logs['fbc'] ) : '';

		if ( '' !== $lead_fbp && ! get_post_meta( $order_id, '_dpfb_fbp', true ) ) {
			update_post_meta( $order_id, '_dpfb_fbp', $lead_fbp );
		}

		if ( '' !== $lead_fbc && ! get_post_meta( $order_id, '_dpfb_fbc', true ) ) {
			update_post_meta( $order_id, '_dpfb_fbc', $lead_fbc );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'             => 'recovered',
				'lead_score'         => 100,
				'recovered_order_id' => $order_id,
				'email_log'          => self::append_email_log( $current_email_log, 'recovered_email_stopped' ),
				'sms_log'            => self::append_sms_log( $current_sms_log, 'recovered_sms_stopped' ),
				'activity_log'       => self::append_activity_log( $current_activity, 'recovered', '#' . $order_id ),
				'updated_at'         => current_time( 'mysql' ),
			),
			array( 'id' => $lead_id ),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Render recovery analytics cards.
	 *
	 * @return void
	 */
	private static function render_analytics(): void {
		$analytics = self::get_analytics();
		?>
		<div class="dpfb-metrics-grid">
			<?php DPFB_Admin_Settings::render_metric_card( __( 'Captured Leads', 'devpsoft-fb-pixel-capi' ), (string) $analytics['total'], __( 'Total checkout leads saved', 'devpsoft-fb-pixel-capi' ), 'blue' ); ?>
			<?php DPFB_Admin_Settings::render_metric_card( __( 'Hot Leads', 'devpsoft-fb-pixel-capi' ), (string) $analytics['hot'], __( 'Score 70 or higher', 'devpsoft-fb-pixel-capi' ), 'amber' ); ?>
			<?php DPFB_Admin_Settings::render_metric_card( __( 'Contacted', 'devpsoft-fb-pixel-capi' ), (string) $analytics['contacted'], __( 'Email, SMS, or manual follow-up done', 'devpsoft-fb-pixel-capi' ), 'blue' ); ?>
			<?php DPFB_Admin_Settings::render_metric_card( __( 'Recovered', 'devpsoft-fb-pixel-capi' ), (string) $analytics['recovered'], __( 'Matched to WooCommerce orders', 'devpsoft-fb-pixel-capi' ), 'green' ); ?>
			<?php DPFB_Admin_Settings::render_metric_card( __( 'Recovery Rate', 'devpsoft-fb-pixel-capi' ), $analytics['rate'] . '%', __( 'Recovered from captured leads', 'devpsoft-fb-pixel-capi' ), 'purple' ); ?>
		</div>
		<?php
	}

	/**
	 * Render recent leads table.
	 *
	 * @return void
	 */
	private static function render_leads_table(): void {
		$page          = self::get_current_page_number( 'dpfb_leads_page' );
		$status_filter = self::get_lead_status_filter();
		$total         = self::get_recent_leads_count( $status_filter );
		$leads         = self::get_recent_leads( self::PER_PAGE, $page, $status_filter );
		?>
		<div class="dpfb-log-table-wrap">
			<?php self::render_status_views( $status_filter ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'dpfb_incomplete_order_status' ); ?>
				<input type="hidden" name="action" value="dpfb_incomplete_order_status">
				<div class="dpfb-bulk-actions">
					<select name="lead_status" aria-label="<?php esc_attr_e( 'Bulk action', 'devpsoft-fb-pixel-capi' ); ?>">
						<option value=""><?php esc_html_e( 'Bulk Actions', 'devpsoft-fb-pixel-capi' ); ?></option>
						<option value="abandoned"><?php esc_html_e( 'Mark Abandoned', 'devpsoft-fb-pixel-capi' ); ?></option>
						<option value="recovered"><?php esc_html_e( 'Mark Recovered', 'devpsoft-fb-pixel-capi' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete', 'devpsoft-fb-pixel-capi' ); ?></option>
					</select>
					<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( 'Apply this bulk action to selected leads?', 'devpsoft-fb-pixel-capi' ) ); ?>');"><?php esc_html_e( 'Apply', 'devpsoft-fb-pixel-capi' ); ?></button>
				</div>
			<table class="widefat striped">
				<thead>
					<tr>
						<th class="check-column"><input type="checkbox" class="dpfb-select-all-leads" aria-label="<?php esc_attr_e( 'Select all leads', 'devpsoft-fb-pixel-capi' ); ?>"></th>
						<th><?php esc_html_e( 'Customer', 'devpsoft-fb-pixel-capi' ); ?></th>
						<th><?php esc_html_e( 'Courier Check', 'devpsoft-fb-pixel-capi' ); ?></th>
						<th><?php esc_html_e( 'Status', 'devpsoft-fb-pixel-capi' ); ?></th>
						<th><?php esc_html_e( 'Cart Contents', 'devpsoft-fb-pixel-capi' ); ?></th>
						<th><?php esc_html_e( 'Captured At', 'devpsoft-fb-pixel-capi' ); ?></th>
						<th><?php esc_html_e( 'Recovered At', 'devpsoft-fb-pixel-capi' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $leads ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No incomplete orders captured yet.', 'devpsoft-fb-pixel-capi' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $leads as $lead ) : ?>
						<?php
						$customer_name = trim( (string) $lead['first_name'] . ' ' . (string) $lead['last_name'] );
						$is_recovered  = ! empty( $lead['recovered_order_id'] ) || 'recovered' === (string) $lead['status'];
						?>
						<tr class="<?php echo $is_recovered ? 'dpfb-row--recovered' : ''; ?>">
							<td class="check-column"><input type="checkbox" name="lead_ids[]" value="<?php echo esc_attr( (string) absint( $lead['id'] ) ); ?>" aria-label="<?php esc_attr_e( 'Select lead', 'devpsoft-fb-pixel-capi' ); ?>"></td>
							<td><?php self::render_customer_summary( $lead, $customer_name ); ?></td>
							<td>
								<?php
								if ( class_exists( 'DPWC_Courier_History_Verification' ) ) {
									DPWC_Courier_History_Verification::render_phone_button( (string) $lead['phone'] );
								} else {
									echo '<span class="dpwc-muted">--</span>';
								}
								?>
							</td>
							<td>
								<?php self::render_status_badge( $lead ); ?>
								<?php self::render_status_actions( $lead ); ?>
								<?php self::render_latest_activity( $lead ); ?>
							</td>
							<td><?php echo self::format_cart_contents_html( (string) $lead['products'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( self::format_datetime( (string) $lead['created_at'] ) ); ?></td>
							<td><?php echo esc_html( self::format_recovered_at( $lead ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
				<?php self::render_pagination( $total, $page, 'dpfb_leads_page' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render test result notice.
	 *
	 * @return void
	 */
	private static function render_test_result_notice(): void {
		$result = isset( $_GET['dpfb_test'] ) ? sanitize_key( wp_unslash( (string) $_GET['dpfb_test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type   = isset( $_GET['dpfb_test_type'] ) ? sanitize_key( wp_unslash( (string) $_GET['dpfb_test_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $result, array( 'success', 'failed' ), true ) || ! in_array( $type, array( 'email', 'sms' ), true ) ) {
			return;
		}

		$message = 'success' === $result
			? sprintf(
				/* translators: %s: channel name. */
				__( 'Test %s submitted successfully.', 'devpsoft-fb-pixel-capi' ),
				strtoupper( $type )
			)
			: sprintf(
				/* translators: %s: channel name. */
				__( 'Test %s failed. Please check the saved settings and try again.', 'devpsoft-fb-pixel-capi' ),
				strtoupper( $type )
			);
		$class = 'success' === $result ? 'dpfb-inline-message--success' : 'dpfb-inline-message--error';
		?>
		<div class="dpfb-inline-message <?php echo esc_attr( $class ); ?>" role="status">
			<?php echo esc_html( $message ); ?>
		</div>
		<?php
	}

	/**
	 * Render email test form.
	 *
	 * @return void
	 */
	private static function render_email_test_form(): void {
		$default_email = wp_get_current_user()->user_email;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dpfb-test-send-form">
			<?php wp_nonce_field( 'dpfb_test_incomplete_order_email' ); ?>
			<input type="hidden" name="action" value="dpfb_test_incomplete_order_email">
			<label for="dpfb-test-email"><?php esc_html_e( 'Test Email Address', 'devpsoft-fb-pixel-capi' ); ?></label>
			<input id="dpfb-test-email" type="email" name="test_email" value="<?php echo esc_attr( $default_email ); ?>" required>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Send Test Email', 'devpsoft-fb-pixel-capi' ); ?></button>
			<p><?php esc_html_e( 'Uses your WordPress mail/SMTP setup.', 'devpsoft-fb-pixel-capi' ); ?></p>
		</form>
		<?php
	}

	/**
	 * Render SMS test form.
	 *
	 * @return void
	 */
	private static function render_sms_test_form(): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dpfb-test-send-form">
			<?php wp_nonce_field( 'dpfb_test_incomplete_order_sms' ); ?>
			<input type="hidden" name="action" value="dpfb_test_incomplete_order_sms">
			<label for="dpfb-test-phone"><?php esc_html_e( 'Test Phone Number', 'devpsoft-fb-pixel-capi' ); ?></label>
			<input id="dpfb-test-phone" type="text" name="test_phone" value="" placeholder="+8801XXXXXXXXX" required>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Send Test SMS', 'devpsoft-fb-pixel-capi' ); ?></button>
			<p><?php esc_html_e( 'Uses the selected SMS provider and saved credentials.', 'devpsoft-fb-pixel-capi' ); ?></p>
		</form>
		<?php
	}

	/**
	 * Render recent email automation attempts.
	 *
	 * @return void
	 */
	private static function render_email_sending_log(): void {
		$page  = self::get_current_page_number( 'dpfb_email_page' );
		$total = self::get_recent_sending_logs_count( 'email' );
		$leads = self::get_recent_sending_logs( 'email', self::PER_PAGE, $page );
		?>
		<div class="dpfb-sending-log">
			<h3><?php esc_html_e( 'Email Sending Log', 'devpsoft-fb-pixel-capi' ); ?></h3>
			<p><?php esc_html_e( 'This log shows the latest recovery emails sent by the automation.', 'devpsoft-fb-pixel-capi' ); ?></p>
			<div class="dpfb-log-table-wrap dpfb-log-table-wrap--compact">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Customer Name', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Email', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Last Email Time', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Email Status', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Recovered Order', 'devpsoft-fb-pixel-capi' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $leads ) ) : ?>
							<tr><td colspan="5"><?php esc_html_e( 'No email automation log yet.', 'devpsoft-fb-pixel-capi' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $leads as $lead ) : ?>
							<?php $customer_name = trim( (string) $lead['first_name'] . ' ' . (string) $lead['last_name'] ); ?>
							<tr>
								<td><?php echo esc_html( '' !== $customer_name ? $customer_name : __( 'Unknown', 'devpsoft-fb-pixel-capi' ) ); ?></td>
								<td><?php echo esc_html( (string) $lead['email'] ); ?></td>
								<td><?php echo esc_html( self::format_datetime( (string) $lead['email_last_sent_at'] ) ); ?></td>
								<td><?php echo esc_html( self::format_email_log( $lead ) ); ?></td>
								<td><?php echo esc_html( self::format_recovered_order_label( $lead ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php self::render_pagination( $total, $page, 'dpfb_email_page' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render recent SMS automation attempts.
	 *
	 * @return void
	 */
	private static function render_sms_sending_log(): void {
		$page  = self::get_current_page_number( 'dpfb_sms_page' );
		$total = self::get_recent_sending_logs_count( 'sms' );
		$leads = self::get_recent_sending_logs( 'sms', self::PER_PAGE, $page );
		?>
		<div class="dpfb-sending-log">
			<h3><?php esc_html_e( 'SMS Sending Log', 'devpsoft-fb-pixel-capi' ); ?></h3>
			<p><?php esc_html_e( 'This log shows the latest recovery SMS messages sent by the automation.', 'devpsoft-fb-pixel-capi' ); ?></p>
			<div class="dpfb-log-table-wrap dpfb-log-table-wrap--compact">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Customer Name', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Phone Number', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'SMS Count', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Last SMS Time', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'SMS Status', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Recovered Order', 'devpsoft-fb-pixel-capi' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $leads ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No SMS automation log yet.', 'devpsoft-fb-pixel-capi' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $leads as $lead ) : ?>
							<?php $customer_name = trim( (string) $lead['first_name'] . ' ' . (string) $lead['last_name'] ); ?>
							<tr>
								<td><?php echo esc_html( '' !== $customer_name ? $customer_name : __( 'Unknown', 'devpsoft-fb-pixel-capi' ) ); ?></td>
								<td><?php echo esc_html( (string) $lead['phone'] ); ?></td>
								<td><?php echo esc_html( (string) absint( $lead['sms_sent_count'] ) ); ?></td>
								<td><?php echo esc_html( self::format_datetime( (string) $lead['sms_last_sent_at'] ) ); ?></td>
								<td><?php echo esc_html( self::format_sms_log( $lead ) ); ?></td>
								<td><?php echo esc_html( self::format_recovered_order_label( $lead ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php self::render_pagination( $total, $page, 'dpfb_sms_page' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render admin pagination links.
	 *
	 * @param int    $total     Total rows.
	 * @param int    $page      Current page.
	 * @param string $page_key  Query arg key.
	 * @return void
	 */
	private static function render_pagination( int $total, int $page, string $page_key ): void {
		$total_pages = (int) ceil( $total / self::PER_PAGE );
		if ( $total_pages <= 1 ) {
			return;
		}

		$page = max( 1, min( $page, $total_pages ) );
		?>
		<nav class="dpfb-table-pagination" aria-label="<?php esc_attr_e( 'Table pagination', 'devpsoft-fb-pixel-capi' ); ?>">
			<span class="dpfb-table-pagination__count">
				<?php echo esc_html( sprintf( /* translators: %d: total rows. */ __( '%d items', 'devpsoft-fb-pixel-capi' ), $total ) ); ?>
			</span>
			<?php foreach ( self::get_pagination_pages( $page, $total_pages ) as $item ) : ?>
				<?php if ( 'dots' === $item ) : ?>
					<span class="dpfb-table-pagination__dots">&hellip;</span>
				<?php else : ?>
					<?php
					$item_page = absint( $item );
					$url       = self::get_pagination_url( $page_key, $item_page );
					?>
					<a class="<?php echo $item_page === $page ? 'is-current' : ''; ?>" href="<?php echo esc_url( $url ); ?>">
						<?php echo esc_html( (string) $item_page ); ?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( $page < $total_pages ) : ?>
				<a href="<?php echo esc_url( self::get_pagination_url( $page_key, $page + 1 ) ); ?>">
					<?php esc_html_e( 'Next', 'devpsoft-fb-pixel-capi' ); ?> &raquo;
				</a>
			<?php endif; ?>
		</nav>
		<?php
	}

	/**
	 * Get compact pagination page list.
	 *
	 * @param int $page        Current page.
	 * @param int $total_pages Total pages.
	 * @return array<int, int|string>
	 */
	private static function get_pagination_pages( int $page, int $total_pages ): array {
		$pages = array( 1, $page - 1, $page, $page + 1, $total_pages );
		$pages = array_values(
			array_unique(
				array_filter(
					$pages,
					static function ( int $item ) use ( $total_pages ): bool {
						return $item >= 1 && $item <= $total_pages;
					}
				)
			)
		);
		sort( $pages );

		$output = array();
		$last   = 0;
		foreach ( $pages as $item ) {
			if ( $last > 0 && $item > $last + 1 ) {
				$output[] = 'dots';
			}
			$output[] = $item;
			$last     = $item;
		}

		return $output;
	}

	/**
	 * Build pagination URL.
	 *
	 * @param string $page_key Query arg key.
	 * @param int    $page     Target page.
	 * @return string
	 */
	private static function get_pagination_url( string $page_key, int $page ): string {
		$args = array(
			'page'    => self::PAGE_SLUG,
			$page_key => max( 1, $page ),
		);

		if ( isset( $_GET['dpfb_io_tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['dpfb_io_tab'] = sanitize_key( wp_unslash( (string) $_GET['dpfb_io_tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Read current pagination page.
	 *
	 * @param string $page_key Query arg key.
	 * @return int
	 */
	private static function get_current_page_number( string $page_key ): int {
		return isset( $_GET[ $page_key ] ) ? max( 1, absint( wp_unslash( $_GET[ $page_key ] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Render lead action links.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return void
	 */
	private static function render_lead_actions( array $lead ): void {
		$is_recovered  = ! empty( $lead['recovered_order_id'] ) || 'recovered' === (string) $lead['status'];
		$contacted_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'dpfb_incomplete_order_status',
					'lead_id'     => absint( $lead['id'] ),
					'lead_status' => 'contacted',
				),
				admin_url( 'admin-post.php' )
			),
			'dpfb_incomplete_order_status'
		);
		$ignored_url   = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'dpfb_incomplete_order_status',
					'lead_id'     => absint( $lead['id'] ),
					'lead_status' => 'ignored',
				),
				admin_url( 'admin-post.php' )
			),
			'dpfb_incomplete_order_status'
		);
		$delete_url    = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'dpfb_incomplete_order_status',
					'lead_id'     => absint( $lead['id'] ),
					'lead_status' => 'delete',
				),
				admin_url( 'admin-post.php' )
			),
			'dpfb_incomplete_order_status'
		);

		if ( ! $is_recovered ) {
			echo '<a class="button button-small" href="' . esc_url( $contacted_url ) . '">' . esc_html__( 'Mark Contacted', 'devpsoft-fb-pixel-capi' ) . '</a> ';
			echo '<a class="button button-small" href="' . esc_url( $ignored_url ) . '">' . esc_html__( 'Ignore', 'devpsoft-fb-pixel-capi' ) . '</a> ';
		}
		echo '<a class="button button-small dpfb-danger-link" href="' . esc_url( $delete_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this incomplete order lead?', 'devpsoft-fb-pixel-capi' ) ) . '\');">' . esc_html__( 'Delete', 'devpsoft-fb-pixel-capi' ) . '</a>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;">
			<?php wp_nonce_field( 'dpfb_incomplete_order_status' ); ?>
			<input type="hidden" name="action" value="dpfb_incomplete_order_status">
			<input type="hidden" name="lead_id" value="<?php echo esc_attr( (string) absint( $lead['id'] ) ); ?>">
			<textarea name="recovery_notes" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Recovery note', 'devpsoft-fb-pixel-capi' ); ?>"><?php echo esc_textarea( (string) $lead['recovery_notes'] ); ?></textarea>
			<button type="submit" class="button button-small"><?php esc_html_e( 'Save Note', 'devpsoft-fb-pixel-capi' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Render lead status badge.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return void
	 */
	private static function render_status_badge( array $lead ): void {
		$status       = sanitize_key( (string) $lead['status'] );
		$is_recovered = ! empty( $lead['recovered_order_id'] ) || 'recovered' === $status;
		$label        = $is_recovered ? __( 'Recovered', 'devpsoft-fb-pixel-capi' ) : ucfirst( $status );
		$class        = $is_recovered ? 'dpfb-status-badge dpfb-status-badge--recovered' : 'dpfb-status-badge';

		echo '<span class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Render compact customer details in one table cell.
	 *
	 * @param array<string, mixed> $lead          Lead row.
	 * @param string               $customer_name Customer name.
	 * @return void
	 */
	private static function render_customer_summary( array $lead, string $customer_name ): void {
		$address = array_filter(
			array(
				(string) $lead['address_1'],
				(string) $lead['city'],
				(string) $lead['state'],
				(string) $lead['postcode'],
				(string) $lead['country'],
			)
		);
		?>
		<div class="dpfb-customer-summary">
			<strong><?php echo esc_html( '' !== $customer_name ? $customer_name : __( 'Unknown', 'devpsoft-fb-pixel-capi' ) ); ?></strong>
			<?php if ( '' !== (string) $lead['phone'] ) : ?>
				<span><?php echo esc_html( (string) $lead['phone'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== (string) $lead['email'] ) : ?>
				<span><?php echo esc_html( (string) $lead['email'] ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $address ) ) : ?>
				<small><?php echo esc_html( implode( ', ', $address ) ); ?></small>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render compact status change actions for a lead.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return void
	 */
	private static function render_status_actions( array $lead ): void {
		$lead_id      = absint( $lead['id'] );
		$is_recovered = ! empty( $lead['recovered_order_id'] ) || 'recovered' === (string) $lead['status'];
		$actions      = $is_recovered
			? array( 'abandoned' => __( 'Mark Abandoned', 'devpsoft-fb-pixel-capi' ) )
			: array(
				'recovered' => __( 'Mark Recovered', 'devpsoft-fb-pixel-capi' ),
				'abandoned' => __( 'Mark Abandoned', 'devpsoft-fb-pixel-capi' ),
			);

		if ( $lead_id <= 0 ) {
			return;
		}

		echo '<div class="dpfb-status-actions">';
		if ( empty( $lead['recovered_order_id'] ) && ! empty( $lead['products'] ) ) {
			$create_url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => 'dpfb_incomplete_create_order',
						'lead_id' => $lead_id,
					),
					admin_url( 'admin-post.php' )
				),
				'dpfb_incomplete_create_order'
			);
			echo '<a class="dpfb-status-actions__primary" href="' . esc_url( $create_url ) . '">' . esc_html__( 'Create Order', 'devpsoft-fb-pixel-capi' ) . '</a> ';
		}
		foreach ( $actions as $status => $label ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'      => 'dpfb_incomplete_order_status',
						'lead_id'     => $lead_id,
						'lead_status' => $status,
					),
					admin_url( 'admin-post.php' )
				),
				'dpfb_incomplete_order_status'
			);
			echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</div>';
	}

	/**
	 * Render status filter links for the captured leads table.
	 *
	 * @param string $current Current status filter.
	 * @return void
	 */
	private static function render_status_views( string $current ): void {
		$counts = self::get_status_view_counts();
		$views  = array(
			'all'       => __( 'All', 'devpsoft-fb-pixel-capi' ),
			'abandoned' => __( 'Abandoned', 'devpsoft-fb-pixel-capi' ),
			'recovered' => __( 'Recovered', 'devpsoft-fb-pixel-capi' ),
		);
		$links  = array();

		foreach ( $views as $status => $label ) {
			$url     = add_query_arg(
				array(
					'page'            => self::PAGE_SLUG,
					'dpfb_io_tab'     => 'captured',
					'lead_status'     => 'all' === $status ? false : $status,
					'dpfb_leads_page' => false,
				),
				admin_url( 'admin.php' )
			);
			$class   = $current === $status ? ' class="current"' : '';
			$count   = isset( $counts[ $status ] ) ? absint( $counts[ $status ] ) : 0;
			$links[] = '<a href="' . esc_url( $url ) . '"' . $class . '>' . esc_html( $label ) . ' <span class="count">(' . esc_html( (string) $count ) . ')</span></a>';
		}

		echo '<div class="subsubsub dpfb-status-views">' . wp_kses_post( implode( ' | ', $links ) ) . '</div>';
	}

	/**
	 * Render the latest internal recovery activity.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return void
	 */
	private static function render_latest_activity( array $lead ): void {
		$latest = self::get_latest_log_entry( (string) ( $lead['activity_log'] ?? '' ) );
		if ( '' === $latest ) {
			return;
		}

		echo '<span class="dpfb-activity-note">' . esc_html( self::format_activity_log_entry( $latest ) ) . '</span>';
	}

	/**
	 * Send automatic recovery follow-ups once per abandoned lead.
	 *
	 * @return void
	 */
	private static function process_auto_recovery(): void {
		$email_enabled = (bool) DPFB_Utils::setting( 'incomplete_order_auto_email', 0 );
		$sms_enabled   = (bool) DPFB_Utils::setting( 'incomplete_order_auto_sms', 0 );

		if ( ! $email_enabled && ! $sms_enabled ) {
			return;
		}

		global $wpdb;

		$table         = esc_sql( self::get_table_name() );
		$email_before  = self::get_local_datetime_before( self::get_delay_seconds( 'incomplete_order_email_delay', 30, 'minutes' ) );
		$email2_before = self::get_local_datetime_before( self::get_delay_seconds( 'incomplete_order_email_step2_delay', 24, 'hours' ) );
		$query         = "SELECT * FROM {$table} WHERE recovered_order_id = 0 AND status IN ('abandoned', 'contacted') AND ((email_sent_count = 0 AND abandoned_at < %s) OR (email_sent_count = 1 AND COALESCE(email_last_sent_at, updated_at) < %s)) ORDER BY updated_at ASC LIMIT 20";
		$leads         = $wpdb->get_results(
			$wpdb->prepare(
				$query,
				$email_before,
				$email2_before
			),
			ARRAY_A
		);
		if ( ! empty( $leads ) && is_array( $leads ) ) {
			foreach ( $leads as $lead ) {
				$sent      = false;
				$next_step = min( 2, absint( $lead['email_sent_count'] ) + 1 );
				$message   = self::build_recovery_message( $lead, $next_step );

				if ( $email_enabled && is_email( (string) $lead['email'] ) ) {
					$subject = self::get_email_subject( $next_step );
					$sent    = wp_mail( (string) $lead['email'], $subject, $message ) || $sent;
				}

				if ( $email_enabled && is_email( (string) $lead['email'] ) ) {
					$email_count = $sent ? $next_step : absint( $lead['email_sent_count'] );
					$email_event = $sent ? 'email_step_' . $next_step . '_sent' : 'email_step_' . $next_step . '_failed';
					$email_log   = self::append_email_log( (string) $lead['email_log'], $email_event );
					$wpdb->update(
						$table,
						array(
							'status'              => $sent ? 'contacted' : (string) $lead['status'],
							'recovery_sent_count' => $sent ? max( 1, absint( $lead['recovery_sent_count'] ) ) : absint( $lead['recovery_sent_count'] ),
							'email_sent_count'    => $email_count,
							'email_last_sent_at'  => $sent ? current_time( 'mysql' ) : $lead['email_last_sent_at'],
							'email_log'           => $email_log,
							'activity_log'        => self::append_activity_log( (string) $lead['activity_log'], $email_event ),
							'updated_at'          => current_time( 'mysql' ),
						),
						array( 'id' => absint( $lead['id'] ) ),
						array( '%s', '%d', '%d', '%s', '%s', '%s', '%s' ),
						array( '%d' )
					);
				}
			}
		}

		if ( $sms_enabled ) {
			self::process_sms_recovery();
		}
	}

	/**
	 * Send SMS recovery steps without touching recovered leads.
	 *
	 * @return void
	 */
	private static function process_sms_recovery(): void {
		global $wpdb;

		$table        = esc_sql( self::get_table_name() );
		$step1_before = self::get_local_datetime_before( self::get_delay_seconds( 'incomplete_order_sms_step1_delay', 5, 'minutes' ) );
		$step2_before = self::get_local_datetime_before( self::get_sms_step2_delay_seconds() );

		$query = "SELECT * FROM {$table} WHERE recovered_order_id = 0 AND status IN ('abandoned', 'contacted') AND ((sms_sent_count = 0 AND abandoned_at < %s) OR (sms_sent_count = 1 AND COALESCE(sms_last_sent_at, updated_at) < %s)) ORDER BY updated_at ASC LIMIT 20";
		$leads = $wpdb->get_results(
			$wpdb->prepare(
				$query,
				$step1_before,
				$step2_before
			),
			ARRAY_A
		);

		if ( empty( $leads ) || ! is_array( $leads ) ) {
			return;
		}

		foreach ( $leads as $lead ) {
			if ( empty( $lead['phone'] ) || ! empty( $lead['recovered_order_id'] ) || 'recovered' === (string) $lead['status'] ) {
				continue;
			}

			$next_step = min( 2, absint( $lead['sms_sent_count'] ) + 1 );
			$message   = self::build_sms_message( $lead, $next_step );
			$sent      = self::send_sms_message( $lead, $message, $next_step );
			$log       = $sent ? 'sms_step_' . $next_step . '_sent' : 'sms_step_' . $next_step . '_failed';

			$wpdb->update(
				$table,
				array(
					'status'           => $sent ? 'contacted' : (string) $lead['status'],
					'sms_sent_count'   => $sent ? $next_step : absint( $lead['sms_sent_count'] ),
					'sms_last_sent_at' => $sent ? current_time( 'mysql' ) : $lead['sms_last_sent_at'],
					'sms_log'          => self::append_sms_log( (string) $lead['sms_log'], $log ),
					'activity_log'     => self::append_activity_log( (string) $lead['activity_log'], $log ),
					'updated_at'       => current_time( 'mysql' ),
				),
				array( 'id' => absint( $lead['id'] ) ),
				array( '%s', '%d', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Get delay duration in seconds.
	 *
	 * @param string $prefix        Setting key prefix.
	 * @param int    $default_value Default delay value.
	 * @param string $default_unit  Default delay unit.
	 * @return int
	 */
	private static function get_delay_seconds( string $prefix, int $default_value, string $default_unit ): int {
		$value = absint( DPFB_Utils::setting( $prefix . '_value', $default_value ) );
		$unit  = sanitize_key( (string) DPFB_Utils::setting( $prefix . '_unit', $default_unit ) );

		if ( $value < 1 ) {
			$value = $default_value;
		}

		if ( 'days' === $unit ) {
			return min( $value, 30 ) * DAY_IN_SECONDS;
		}

		if ( 'hours' === $unit ) {
			return min( $value, 720 ) * HOUR_IN_SECONDS;
		}

		return min( $value, 43200 ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Get SMS step 2 delay with legacy minutes fallback.
	 *
	 * @return int
	 */
	private static function get_sms_step2_delay_seconds(): int {
		$saved_value = DPFB_Utils::setting( 'incomplete_order_sms_step2_delay_value', null );
		if ( null === $saved_value || '' === $saved_value ) {
			$legacy_minutes = max( 5, min( 1440, absint( DPFB_Utils::setting( 'incomplete_order_sms_step2_delay_minutes', 60 ) ) ) );
			return $legacy_minutes * MINUTE_IN_SECONDS;
		}

		return self::get_delay_seconds( 'incomplete_order_sms_step2_delay', 24, 'hours' );
	}

	/**
	 * Build recovery message from saved template.
	 *
	 * @param array<string, mixed> $lead Incomplete order row.
	 * @param int                  $step Recovery email step.
	 * @return string
	 */
	private static function build_recovery_message( array $lead, int $step = 1 ): string {
		$template_key = $step >= 2 ? 'incomplete_order_recovery_message_2' : 'incomplete_order_recovery_message';
		$fallback     = $step >= 2 ? 'Reminder: your cart is still waiting. Complete your order here: {checkout_url}' : 'Hi {name}, your cart is waiting. Complete your order here: {checkout_url}';
		$template     = (string) DPFB_Utils::setting( $template_key, $fallback );
		$name         = trim( (string) $lead['first_name'] . ' ' . (string) $lead['last_name'] );

		if ( '' === $name ) {
			$name = __( 'there', 'devpsoft-fb-pixel-capi' );
		}

		return strtr(
			$template,
			array(
				'{name}'          => $name,
				'{checkout_url}'  => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' ),
				'{cart_contents}' => self::format_cart_contents( (string) $lead['products'] ),
			)
		);
	}

	/**
	 * Get email subject for recovery step.
	 *
	 * @param int $step Recovery email step.
	 * @return string
	 */
	private static function get_email_subject( int $step ): string {
		$key      = $step >= 2 ? 'incomplete_order_email_subject_2' : 'incomplete_order_email_subject';
		$fallback = $step >= 2 ? __( 'Reminder: complete your order', 'devpsoft-fb-pixel-capi' ) : __( 'Complete your order', 'devpsoft-fb-pixel-capi' );

		return sanitize_text_field( (string) DPFB_Utils::setting( $key, $fallback ) );
	}

	/**
	 * Build SMS recovery message for a specific step.
	 *
	 * @param array<string, mixed> $lead Incomplete order row.
	 * @param int                  $step SMS step number.
	 * @return string
	 */
	private static function build_sms_message( array $lead, int $step ): string {
		$default  = 2 === $step ? 'Reminder: your order is still pending. Complete it here: {checkout_url}' : 'Hi {name}, your order is waiting. Complete it here: {checkout_url}';
		$template = (string) DPFB_Utils::setting( 'incomplete_order_sms_template_' . $step, $default );
		$name     = trim( (string) $lead['first_name'] . ' ' . (string) $lead['last_name'] );

		if ( '' === $name ) {
			$name = __( 'there', 'devpsoft-fb-pixel-capi' );
		}

		return wp_strip_all_tags(
			strtr(
				$template,
				array(
					'{name}'          => $name,
					'{checkout_url}'  => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' ),
					'{cart_contents}' => self::format_cart_contents( (string) $lead['products'] ),
				)
			)
		);
	}

	/**
	 * Send SMS through hook or configured webhook.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @param int                  $step    SMS step.
	 * @return bool
	 */
	private static function send_sms_message( array $lead, string $message, int $step ): bool {
		$provider = sanitize_key( (string) DPFB_Utils::setting( 'incomplete_order_sms_provider', 'hook' ) );

		switch ( $provider ) {
			case 'webhook':
				return self::send_sms_webhook( $lead, $message, $step );
			case 'bulksmsbd':
				return self::send_sms_bulksmsbd( $lead, $message );
			case 'alpha_sms':
				return self::send_sms_alpha_sms( $lead, $message );
			case 'bulksmsdhaka':
				return self::send_sms_bulksmsdhaka( $lead, $message );
			case 'smsinbd':
			case 'zancomm':
				return self::send_sms_custom_endpoint( $lead, $message, $step, $provider );
			case 'twilio':
				return self::send_sms_twilio( $lead, $message );
			case 'vonage':
				return self::send_sms_vonage( $lead, $message );
			case 'messagebird':
				return self::send_sms_messagebird( $lead, $message );
			case 'plivo':
				return self::send_sms_plivo( $lead, $message );
			case 'clicksend':
				return self::send_sms_clicksend( $lead, $message );
		}

		if ( ! has_action( 'dpfb_incomplete_order_send_sms' ) && ! has_filter( 'dpfb_incomplete_order_sms_sent' ) ) {
			return false;
		}

		/**
		 * Filters whether a hook-based SMS recovery was sent.
		 *
		 * Return true/false to explicitly report delivery status.
		 *
		 * @param bool|null            $sent    Sent state.
		 * @param array<string, mixed> $lead    Incomplete order row.
		 * @param string               $message SMS message.
		 * @param int                  $step    SMS step.
		 */
		$sent = apply_filters( 'dpfb_incomplete_order_sms_sent', null, $lead, $message, $step );

		/**
		 * Fires for custom SMS integrations.
		 *
		 * @param array<string, mixed> $lead    Incomplete order row.
		 * @param string               $message SMS message.
		 * @param int                  $step    SMS step.
		 */
		do_action( 'dpfb_incomplete_order_send_sms', $lead, $message, $step );

		return null === $sent ? true : (bool) $sent;
	}

	/**
	 * Send SMS through a configured HTTPS webhook.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @param int                  $step    SMS step.
	 * @return bool
	 */
	private static function send_sms_webhook( array $lead, string $message, int $step ): bool {
		$url = esc_url_raw( (string) DPFB_Utils::setting( 'incomplete_order_sms_webhook_url', '' ) );
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return false;
		}

		$headers = array(
			'Content-Type' => 'application/json',
		);
		$token   = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_webhook_token', '' ) );
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => 8,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'phone'    => (string) $lead['phone'],
						'message'  => $message,
						'lead_id'  => absint( $lead['id'] ),
						'step'     => $step,
						'provider' => 'devpsoft',
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return $code >= 200 && $code < 300;
	}

	/**
	 * Send SMS through BulkSMSBD.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_bulksmsbd( array $lead, string $message ): bool {
		$api_key = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		$sender  = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) );
		if ( '' === $api_key || '' === $sender ) {
			return false;
		}

		return self::send_sms_get_request(
			'https://bulksmsbd.net/api/smsapi',
			array(
				'api_key'  => $api_key,
				'type'     => 'text',
				'number'   => (string) $lead['phone'],
				'senderid' => $sender,
				'message'  => $message,
			)
		);
	}

	/**
	 * Send SMS through Alpha SMS.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_alpha_sms( array $lead, string $message ): bool {
		$api_key = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		$sender  = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) );
		if ( '' === $api_key || '' === $sender ) {
			return false;
		}

		return self::send_sms_get_request(
			'https://api.sms.net.bd/sendsms',
			array(
				'api_key'   => $api_key,
				'msg'       => $message,
				'to'        => (string) $lead['phone'],
				'sender_id' => $sender,
			)
		);
	}

	/**
	 * Send SMS through Bulk SMS Dhaka.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_bulksmsdhaka( array $lead, string $message ): bool {
		$api_key = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		$sender  = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) );
		if ( '' === $api_key || '' === $sender ) {
			return false;
		}

		return self::send_sms_get_request(
			'https://bulksmsdhaka.net/api/sendtext',
			array(
				'apikey'   => $api_key,
				'callerID' => $sender,
				'number'   => (string) $lead['phone'],
				'message'  => $message,
			)
		);
	}

	/**
	 * Send SMS through a provider-owned custom endpoint.
	 *
	 * @param array<string, mixed> $lead     Incomplete order row.
	 * @param string               $message  SMS message.
	 * @param int                  $step     SMS step.
	 * @param string               $provider Provider key.
	 * @return bool
	 */
	private static function send_sms_custom_endpoint( array $lead, string $message, int $step, string $provider ): bool {
		$url = esc_url_raw( (string) DPFB_Utils::setting( 'incomplete_order_sms_gateway_url', '' ) );
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return false;
		}

		return self::send_sms_json_request(
			$url,
			array(
				'api_key'   => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) ),
				'secret'    => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_secret', '' ) ),
				'sender_id' => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) ),
				'phone'     => (string) $lead['phone'],
				'message'   => $message,
				'lead_id'   => absint( $lead['id'] ),
				'step'      => $step,
				'provider'  => $provider,
			)
		);
	}

	/**
	 * Send SMS through Twilio.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_twilio( array $lead, string $message ): bool {
		$sid    = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		$token  = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_secret', '' ) );
		$sender = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) );
		if ( '' === $sid || '' === $token || '' === $sender ) {
			return false;
		}

		return self::send_sms_form_request(
			'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $sid ) . '/Messages.json',
			array(
				'To'   => (string) $lead['phone'],
				'From' => $sender,
				'Body' => $message,
			),
			self::basic_auth_header( $sid, $token )
		);
	}

	/**
	 * Send SMS through Vonage/Nexmo.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_vonage( array $lead, string $message ): bool {
		return self::send_sms_json_request(
			'https://rest.nexmo.com/sms/json',
			array(
				'api_key'    => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) ),
				'api_secret' => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_secret', '' ) ),
				'to'         => (string) $lead['phone'],
				'from'       => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) ),
				'text'       => $message,
			)
		);
	}

	/**
	 * Send SMS through MessageBird.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_messagebird( array $lead, string $message ): bool {
		$api_key = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		if ( '' === $api_key ) {
			return false;
		}

		return self::send_sms_json_request(
			'https://rest.messagebird.com/messages',
			array(
				'originator' => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) ),
				'recipients' => array( (string) $lead['phone'] ),
				'body'       => $message,
			),
			array(
				'Authorization' => 'AccessKey ' . $api_key,
			)
		);
	}

	/**
	 * Send SMS through Plivo.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_plivo( array $lead, string $message ): bool {
		$auth_id    = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		$auth_token = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_secret', '' ) );
		if ( '' === $auth_id || '' === $auth_token ) {
			return false;
		}

		return self::send_sms_json_request(
			'https://api.plivo.com/v1/Account/' . rawurlencode( $auth_id ) . '/Message/',
			array(
				'src'  => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) ),
				'dst'  => (string) $lead['phone'],
				'text' => $message,
			),
			self::basic_auth_header( $auth_id, $auth_token )
		);
	}

	/**
	 * Send SMS through ClickSend.
	 *
	 * @param array<string, mixed> $lead    Incomplete order row.
	 * @param string               $message SMS message.
	 * @return bool
	 */
	private static function send_sms_clicksend( array $lead, string $message ): bool {
		$username = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_username', '' ) );
		$api_key  = sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_api_key', '' ) );
		if ( '' === $username || '' === $api_key ) {
			return false;
		}

		return self::send_sms_json_request(
			'https://rest.clicksend.com/v3/sms/send',
			array(
				'messages' => array(
					array(
						'body'   => $message,
						'to'     => (string) $lead['phone'],
						'from'   => sanitize_text_field( (string) DPFB_Utils::setting( 'incomplete_order_sms_sender_id', '' ) ),
						'source' => 'DevPsoft',
					),
				),
			),
			self::basic_auth_header( $username, $api_key )
		);
	}

	/**
	 * Send a JSON SMS request.
	 *
	 * @param string                $url     Request URL.
	 * @param array<string, mixed>  $payload Request payload.
	 * @param array<string, string> $headers Extra headers.
	 * @return bool
	 */
	private static function send_sms_json_request( string $url, array $payload, array $headers = array() ): bool {
		$headers['Content-Type'] = 'application/json';

		return self::is_sms_response_success(
			wp_safe_remote_post(
				$url,
				array(
					'timeout' => 8,
					'headers' => $headers,
					'body'    => wp_json_encode( $payload ),
				)
			)
		);
	}

	/**
	 * Send a form-encoded SMS request.
	 *
	 * @param string                $url     Request URL.
	 * @param array<string, mixed>  $payload Request payload.
	 * @param array<string, string> $headers Extra headers.
	 * @return bool
	 */
	private static function send_sms_form_request( string $url, array $payload, array $headers = array() ): bool {
		return self::is_sms_response_success(
			wp_safe_remote_post(
				$url,
				array(
					'timeout' => 8,
					'headers' => $headers,
					'body'    => $payload,
				)
			)
		);
	}

	/**
	 * Send a GET SMS request.
	 *
	 * @param string               $url    Request URL.
	 * @param array<string, mixed> $params Query parameters.
	 * @return bool
	 */
	private static function send_sms_get_request( string $url, array $params ): bool {
		return self::is_sms_response_success(
			wp_safe_remote_get(
				add_query_arg(
					$params,
					$url
				),
				array(
					'timeout' => 8,
				)
			)
		);
	}

	/**
	 * Build a Basic Authorization header.
	 *
	 * @param string $username Username.
	 * @param string $password Password.
	 * @return array<string, string>
	 */
	private static function basic_auth_header( string $username, string $password ): array {
		return array(
			'Authorization' => 'Basic ' . base64_encode( $username . ':' . $password ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		);
	}

	/**
	 * Check whether an SMS HTTP response succeeded.
	 *
	 * @param array<string, mixed>|\WP_Error $response HTTP response.
	 * @return bool
	 */
	private static function is_sms_response_success( $response ): bool {
		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return $code >= 200 && $code < 300;
	}

	/**
	 * Get recovery analytics.
	 *
	 * @return array<string, int|string>
	 */
	private static function get_analytics(): array {
		global $wpdb;

		$table = esc_sql( self::get_table_name() );
		$query = "SELECT COUNT(*) total, SUM(CASE WHEN lead_score >= 70 THEN 1 ELSE 0 END) hot, SUM(CASE WHEN status = 'contacted' OR email_sent_count > 0 OR sms_sent_count > 0 THEN 1 ELSE 0 END) contacted, SUM(CASE WHEN recovered_order_id > 0 OR status = 'recovered' THEN 1 ELSE 0 END) recovered, SUM(CASE WHEN status = 'ignored' THEN 1 ELSE 0 END) ignored FROM {$table}";
		$row   = $wpdb->get_row( $query, ARRAY_A );

		$total     = isset( $row['total'] ) ? absint( $row['total'] ) : 0;
		$hot       = isset( $row['hot'] ) ? absint( $row['hot'] ) : 0;
		$contacted = isset( $row['contacted'] ) ? absint( $row['contacted'] ) : 0;
		$recovered = isset( $row['recovered'] ) ? absint( $row['recovered'] ) : 0;
		$inactive  = ( isset( $row['ignored'] ) ? absint( $row['ignored'] ) : 0 ) + absint( get_option( 'dpfb_incomplete_order_deleted_count', 0 ) );
		$rate      = $total > 0 ? round( ( $recovered / $total ) * 100, 1 ) : 0;

		return array(
			'total'     => $total,
			'hot'       => $hot,
			'contacted' => $contacted,
			'recovered' => $recovered,
			'inactive'  => $inactive,
			'rate'      => (string) $rate,
		);
	}

	/**
	 * Calculate lead score.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return int
	 */
	private static function calculate_lead_score( array $payload ): int {
		$score  = 0;
		$score += strlen( (string) $payload['phone'] ) >= 6 ? 30 : 0;
		$score += is_email( (string) $payload['email'] ) ? 20 : 0;
		$score += strlen( (string) $payload['first_name'] ) >= 3 ? 10 : 0;
		$score += strlen( (string) $payload['address_1'] ) >= 3 ? 15 : 0;
		$score += (float) $payload['value'] > 0 ? 10 : 0;
		$score += ! empty( $payload['fbc'] ) ? 10 : 0;
		$score += ! empty( $payload['utm_json'] ) && '{}' !== $payload['utm_json'] && '[]' !== $payload['utm_json'] ? 5 : 0;

		return min( 100, $score );
	}

	/**
	 * Format lead score label.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	private static function format_score_label( int $score ): string {
		if ( $score >= 70 ) {
			return sprintf( 'Hot %d', $score );
		}
		if ( $score >= 40 ) {
			return sprintf( 'Warm %d', $score );
		}

		return sprintf( 'Cold %d', $score );
	}

	/**
	 * Get recent leads.
	 *
	 * @param int    $limit         Maximum rows.
	 * @param int    $page          Current page.
	 * @param string $status_filter Lead status filter.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_recent_leads( int $limit = 25, int $page = 1, string $status_filter = 'all' ): array {
		global $wpdb;

		$table  = esc_sql( self::get_table_name() );
		$limit  = max( 1, min( 500, $limit ) );
		$page   = max( 1, $page );
		$offset = ( $page - 1 ) * $limit;
		$where  = self::get_status_where_clause( $status_filter );
		$query  = $wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY updated_at DESC LIMIT %d OFFSET %d", $limit, $offset );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $query, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get a single captured lead row.
	 *
	 * @param int $lead_id Lead ID.
	 * @return array<string, mixed>
	 */
	private static function get_lead( int $lead_id ): array {
		global $wpdb;

		if ( $lead_id <= 0 ) {
			return array();
		}

		$table = esc_sql( self::get_table_name() );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $lead_id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : array();
	}

	/**
	 * Get total captured lead count.
	 *
	 * @param string $status_filter Lead status filter.
	 * @return int
	 */
	private static function get_recent_leads_count( string $status_filter = 'all' ): int {
		global $wpdb;

		$table = esc_sql( self::get_table_name() );
		$where = self::get_status_where_clause( $status_filter );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" ) );
	}

	/**
	 * Get the captured table status filter.
	 *
	 * @return string
	 */
	private static function get_lead_status_filter(): string {
		$status = isset( $_GET['lead_status'] ) ? sanitize_key( wp_unslash( (string) $_GET['lead_status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $status, array( 'abandoned', 'recovered' ), true ) ? $status : 'all';
	}

	/**
	 * Build a safe status WHERE clause.
	 *
	 * @param string $status_filter Status filter.
	 * @return string
	 */
	private static function get_status_where_clause( string $status_filter ): string {
		if ( 'abandoned' === $status_filter ) {
			return "WHERE status = 'abandoned' AND recovered_order_id = 0";
		}

		if ( 'recovered' === $status_filter ) {
			return "WHERE status = 'recovered' OR recovered_order_id > 0";
		}

		return '';
	}

	/**
	 * Get counts for captured lead status views.
	 *
	 * @return array<string, int>
	 */
	private static function get_status_view_counts(): array {
		return array(
			'all'       => self::get_recent_leads_count( 'all' ),
			'abandoned' => self::get_recent_leads_count( 'abandoned' ),
			'recovered' => self::get_recent_leads_count( 'recovered' ),
		);
	}

	/**
	 * Get recent automation log rows.
	 *
	 * @param string $type Log type.
	 * @param int    $limit Maximum rows.
	 * @param int    $page Current page.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_recent_sending_logs( string $type, int $limit = 20, int $page = 1 ): array {
		global $wpdb;

		$table  = esc_sql( self::get_table_name() );
		$limit  = max( 1, min( 500, $limit ) );
		$page   = max( 1, $page );
		$offset = ( $page - 1 ) * $limit;
		$where  = self::get_sending_log_where( $type );
		$query  = $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY updated_at DESC LIMIT %d OFFSET %d", $limit, $offset );
		$rows   = $wpdb->get_results( $query, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get total automation log count.
	 *
	 * @param string $type Log type.
	 * @return int
	 */
	private static function get_recent_sending_logs_count( string $type ): int {
		global $wpdb;

		$table = esc_sql( self::get_table_name() );
		$where = self::get_sending_log_where( $type );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ) );
	}

	/**
	 * Get automation log WHERE clause.
	 *
	 * @param string $type Log type.
	 * @return string
	 */
	private static function get_sending_log_where( string $type ): string {
		return 'sms' === $type ? "(sms_sent_count > 0 OR COALESCE(sms_log, '') <> '')" : "(email_sent_count > 0 OR COALESCE(email_log, '') <> '')";
	}

	/**
	 * Build a safe sample lead for test messages.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_test_lead(): array {
		return array(
			'id'         => 0,
			'email'      => wp_get_current_user()->user_email,
			'phone'      => '',
			'first_name' => __( 'Customer', 'devpsoft-fb-pixel-capi' ),
			'last_name'  => '',
			'products'   => wp_json_encode(
				array(
					array(
						'content_name' => __( 'Test Product', 'devpsoft-fb-pixel-capi' ),
						'num_items'    => 1,
					),
				)
			),
		);
	}

	/**
	 * Redirect after a test send attempt.
	 *
	 * @param string $type Test type.
	 * @param bool   $sent Whether the message was submitted.
	 * @return void
	 */
	private static function redirect_after_test( string $type, bool $sent ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE_SLUG,
					'dpfb_io_tab'    => $type,
					'dpfb_test'      => $sent ? 'success' : 'failed',
					'dpfb_test_type' => $type,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Get duplicate lead count for phone or email.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return int
	 */
	private static function get_duplicate_count( array $lead ): int {
		global $wpdb;

		$table = esc_sql( self::get_table_name() );
		$phone = (string) $lead['phone'];
		$email = (string) $lead['email'];

		if ( '' === $phone && '' === $email ) {
			return 0;
		}

		if ( '' !== $phone && '' !== $email ) {
			$query = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE phone = %s OR email = %s", $phone, $email );
		} elseif ( '' !== $phone ) {
			$query = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE phone = %s", $phone );
		} else {
			$query = $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE email = %s", $email );
		}

		return (int) $wpdb->get_var( $query );
	}

	/**
	 * Get follow-up reminder label.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return string
	 */
	private static function get_followup_label( array $lead ): string {
		$status = (string) $lead['status'];
		if ( in_array( $status, array( 'recovered', 'ignored' ), true ) ) {
			return __( 'Done', 'devpsoft-fb-pixel-capi' );
		}

		$delay_minutes = max( 5, absint( DPFB_Utils::setting( 'incomplete_order_abandon_minutes', 30 ) ) );
		$updated_at    = strtotime( (string) $lead['updated_at'] );
		if ( ! $updated_at ) {
			return __( 'Waiting', 'devpsoft-fb-pixel-capi' );
		}

		$due_at = $updated_at + ( $delay_minutes * MINUTE_IN_SECONDS );
		if ( time() >= $due_at ) {
			return __( 'Due now', 'devpsoft-fb-pixel-capi' );
		}

		return sprintf(
			/* translators: %s: human readable time difference. */
			__( 'Due in %s', 'devpsoft-fb-pixel-capi' ),
			human_time_diff( time(), $due_at )
		);
	}

	/**
	 * Build cart snapshot for frontend.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_cart_snapshot(): array {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return array(
				'products' => array(),
				'value'    => 0,
			);
		}

		return array(
			'products' => DPFB_Utils::build_cart_item_payload_map(),
			'value'    => (float) WC()->cart->get_total( 'edit' ),
		);
	}

	/**
	 * Validate contact data.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return bool
	 */
	private static function has_meaningful_contact( array $payload ): bool {
		return strlen( (string) $payload['phone'] ) >= 6
			|| is_email( (string) $payload['email'] )
			|| strlen( (string) $payload['first_name'] ) >= 3
			|| strlen( (string) $payload['address_1'] ) >= 3;
	}

	/**
	 * Normalize phone for matching.
	 *
	 * @param string $phone Raw phone.
	 * @return string
	 */
	private static function normalize_phone( string $phone ): string {
		return substr( preg_replace( '/[^0-9+]/', '', $phone ), 0, 60 );
	}

	/**
	 * Get session ID from request/cookie.
	 *
	 * @return string
	 */
	private static function get_request_session_id(): string {
		if ( isset( $_COOKIE['dpfb_incomplete_session'] ) ) {
			return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_COOKIE['dpfb_incomplete_session'] ) ) ), 0, 80 );
		}

		return '';
	}

	/**
	 * Sanitize a JSON string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function sanitize_json_string( $value ): string {
		if ( is_array( $value ) ) {
			return wp_json_encode( $value );
		}

		$decoded = json_decode( (string) $value, true );
		if ( ! is_array( $decoded ) ) {
			return '[]';
		}

		return wp_json_encode( $decoded );
	}

	/**
	 * Hash request metadata.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function hash_request_value( string $value ): string {
		return '' === $value ? '' : hash( 'sha256', $value );
	}

	/**
	 * Safely read a server value.
	 *
	 * @param string $key Server key.
	 * @return string
	 */
	private static function get_server_value( string $key ): string {
		$key = strtoupper( sanitize_key( $key ) );
		if ( '' === $key || ! isset( $_SERVER[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
	}

	/**
	 * Get wpdb formats for row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<int, string>
	 */
	private static function get_row_formats( array $row ): array {
		$formats = array();
		foreach ( $row as $key => $value ) {
			unset( $value );
			$formats[] = in_array( $key, array( 'value' ), true ) ? '%f' : ( in_array( $key, array( 'consent', 'lead_score', 'recovered_order_id', 'recovery_sent_count', 'email_sent_count', 'sms_sent_count' ), true ) ? '%d' : '%s' );
		}

		return $formats;
	}

	/**
	 * Format a MySQL datetime for display.
	 *
	 * @param string $datetime MySQL datetime.
	 * @return string
	 */
	private static function format_datetime( string $datetime ): string {
		if ( '' === $datetime ) {
			return '';
		}

		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $datetime ) );
	}

	/**
	 * Format saved cart products for admin display and CSV.
	 *
	 * @param string $products_json Saved products JSON.
	 * @return string
	 */
	private static function format_cart_contents( string $products_json ): string {
		$products = json_decode( $products_json, true );
		if ( ! is_array( $products ) ) {
			return '';
		}
		if ( isset( $products['contents'] ) && is_array( $products['contents'] ) ) {
			$products = $products['contents'];
		}

		$items = array();
		foreach ( $products as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$matched_product = self::resolve_saved_product( $product );
			$name            = isset( $product['content_name'] ) ? sanitize_text_field( (string) $product['content_name'] ) : '';
			if ( '' === $name && $matched_product instanceof WC_Product ) {
				$name = $matched_product->get_name();
			}
			$qty = isset( $product['quantity'] ) ? absint( $product['quantity'] ) : 0;
			if ( $qty <= 0 && isset( $product['num_items'] ) ) {
				$qty = absint( $product['num_items'] );
			}
			if ( '' === $name ) {
				continue;
			}

			$items[] = sprintf( '%s x %d', $name, max( 1, $qty ) );
		}

		return implode( ', ', $items );
	}

	/**
	 * Format saved cart products as admin product links.
	 *
	 * @param string $products_json Saved products JSON.
	 * @return string
	 */
	private static function format_cart_contents_html( string $products_json ): string {
		$products = json_decode( $products_json, true );
		if ( ! is_array( $products ) ) {
			return '';
		}
		if ( isset( $products['contents'] ) && is_array( $products['contents'] ) ) {
			$products = $products['contents'];
		}

		$items = array();
		foreach ( $products as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$matched_product = self::resolve_saved_product( $product );
			$name            = isset( $product['content_name'] ) ? sanitize_text_field( (string) $product['content_name'] ) : '';
			if ( '' === $name && $matched_product instanceof WC_Product ) {
				$name = $matched_product->get_name();
			}
			$qty = isset( $product['quantity'] ) ? absint( $product['quantity'] ) : 0;
			if ( $qty <= 0 && isset( $product['num_items'] ) ) {
				$qty = absint( $product['num_items'] );
			}
			if ( '' === $name ) {
				continue;
			}

			$label = sprintf( '%s x %d', $name, max( 1, $qty ) );
			if ( $matched_product instanceof WC_Product ) {
				$url = get_edit_post_link( $matched_product->get_id(), '' );
				if ( $url ) {
					$items[] = '<a class="dpfb-cart-product-link" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
					continue;
				}
			}

			$items[] = '<span class="dpfb-cart-product-link dpfb-cart-product-link--plain">' . esc_html( $label ) . '</span>';
		}

		return implode( '<br>', $items );
	}

	/**
	 * Format recovered time for display.
	 *
	 * @param array<string, mixed> $lead Incomplete order row.
	 * @return string
	 */
	private static function format_recovered_at( array $lead ): string {
		if ( empty( $lead['recovered_order_id'] ) && 'recovered' !== (string) $lead['status'] ) {
			return __( 'N/A', 'devpsoft-fb-pixel-capi' );
		}

		return self::format_datetime( (string) $lead['updated_at'] );
	}

	/**
	 * Format recovered order label for automation logs.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return string
	 */
	private static function format_recovered_order_label( array $lead ): string {
		$order_id = absint( $lead['recovered_order_id'] );
		if ( $order_id <= 0 ) {
			return __( 'N/A', 'devpsoft-fb-pixel-capi' );
		}

		return sprintf(
			/* translators: %d: WooCommerce order ID. */
			__( 'Recovered via Order #%d', 'devpsoft-fb-pixel-capi' ),
			$order_id
		);
	}

	/**
	 * Append a safe email log event.
	 *
	 * @param string $existing Existing log.
	 * @param string $event    Event key.
	 * @return string
	 */
	private static function append_email_log( string $existing, string $event ): string {
		$event     = sanitize_key( $event );
		$entries   = array_filter( array_map( 'trim', explode( "\n", $existing ) ) );
		$entries[] = gmdate( 'Y-m-d H:i:s' ) . ' ' . $event;
		$entries   = array_slice( $entries, -8 );

		return implode( "\n", $entries );
	}

	/**
	 * Append a safe SMS log event.
	 *
	 * @param string $existing Existing log.
	 * @param string $event    Event key.
	 * @return string
	 */
	private static function append_sms_log( string $existing, string $event ): string {
		$event     = sanitize_key( $event );
		$entries   = array_filter( array_map( 'trim', explode( "\n", $existing ) ) );
		$entries[] = gmdate( 'Y-m-d H:i:s' ) . ' ' . $event;
		$entries   = array_slice( $entries, -8 );

		return implode( "\n", $entries );
	}

	/**
	 * Append a safe internal activity event.
	 *
	 * @param string $existing Existing activity log.
	 * @param string $event    Event key.
	 * @param string $context  Optional context.
	 * @return string
	 */
	private static function append_activity_log( string $existing, string $event, string $context = '' ): string {
		$event   = sanitize_key( $event );
		$context = sanitize_text_field( $context );
		$entries = array_filter( array_map( 'trim', explode( "\n", $existing ) ) );
		$line    = gmdate( 'Y-m-d H:i:s' ) . ' ' . $event;

		if ( '' !== $context ) {
			$line .= ' ' . $context;
		}

		$entries[] = $line;
		$entries   = array_slice( $entries, -12 );

		return implode( "\n", $entries );
	}

	/**
	 * Get existing activity log for a lead.
	 *
	 * @param int $lead_id Lead ID.
	 * @return string
	 */
	private static function get_activity_log_for_lead( int $lead_id ): string {
		global $wpdb;

		if ( $lead_id <= 0 ) {
			return '';
		}

		$table = esc_sql( self::get_table_name() );

		return (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT activity_log FROM {$table} WHERE id = %d",
				$lead_id
			)
		);
	}

	/**
	 * Increment deleted lead counter for analytics.
	 *
	 * @return void
	 */
	private static function increment_deleted_count(): void {
		update_option( 'dpfb_incomplete_order_deleted_count', absint( get_option( 'dpfb_incomplete_order_deleted_count', 0 ) ) + 1, false );
	}

	/**
	 * Get latest line from a newline log.
	 *
	 * @param string $log Newline separated log.
	 * @return string
	 */
	private static function get_latest_log_entry( string $log ): string {
		$entries = array_filter( array_map( 'trim', explode( "\n", $log ) ) );
		$latest  = end( $entries );

		return false === $latest ? '' : (string) $latest;
	}

	/**
	 * Format SMS log for compact table display.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return string
	 */
	private static function format_sms_log( array $lead ): string {
		$log = trim( (string) $lead['sms_log'] );
		if ( '' === $log ) {
			return __( 'No SMS yet', 'devpsoft-fb-pixel-capi' );
		}

		$latest = self::get_latest_log_entry( $log );

		return '' === $latest ? __( 'No SMS yet', 'devpsoft-fb-pixel-capi' ) : self::format_activity_log_entry( $latest );
	}

	/**
	 * Format email log for compact table display.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return string
	 */
	private static function format_email_log( array $lead ): string {
		$log = trim( (string) $lead['email_log'] );
		if ( '' === $log ) {
			return __( 'No email yet', 'devpsoft-fb-pixel-capi' );
		}

		$latest = self::get_latest_log_entry( $log );

		return '' === $latest ? __( 'No email yet', 'devpsoft-fb-pixel-capi' ) : self::format_activity_log_entry( $latest );
	}

	/**
	 * Format an internal activity log line for admin display.
	 *
	 * @param string $entry Raw log entry.
	 * @return string
	 */
	private static function format_activity_log_entry( string $entry ): string {
		$entry = trim( $entry );
		if ( '' === $entry ) {
			return '';
		}

		$parts   = preg_split( '/\s+/', $entry, 4 );
		$date    = isset( $parts[0], $parts[1] ) ? $parts[0] . ' ' . $parts[1] : '';
		$event   = isset( $parts[2] ) ? sanitize_key( $parts[2] ) : sanitize_key( $entry );
		$context = isset( $parts[3] ) ? sanitize_text_field( $parts[3] ) : '';
		$labels  = array(
			'lead_captured'           => __( 'Lead captured', 'devpsoft-fb-pixel-capi' ),
			'mark_contacted'          => __( 'Mark contacted', 'devpsoft-fb-pixel-capi' ),
			'ignored'                 => __( 'Ignored', 'devpsoft-fb-pixel-capi' ),
			'recovery_note_saved'     => __( 'Recovery note saved', 'devpsoft-fb-pixel-capi' ),
			'recovered'               => __( 'Recovered', 'devpsoft-fb-pixel-capi' ),
			'email_step_1_sent'       => __( 'Email 1 sent', 'devpsoft-fb-pixel-capi' ),
			'email_step_1_failed'     => __( 'Email 1 failed', 'devpsoft-fb-pixel-capi' ),
			'email_step_2_sent'       => __( 'Email 2 sent', 'devpsoft-fb-pixel-capi' ),
			'email_step_2_failed'     => __( 'Email 2 failed', 'devpsoft-fb-pixel-capi' ),
			'sms_step_1_sent'         => __( 'SMS 1 sent', 'devpsoft-fb-pixel-capi' ),
			'sms_step_1_failed'       => __( 'SMS 1 failed', 'devpsoft-fb-pixel-capi' ),
			'sms_step_2_sent'         => __( 'SMS 2 sent', 'devpsoft-fb-pixel-capi' ),
			'sms_step_2_failed'       => __( 'SMS 2 failed', 'devpsoft-fb-pixel-capi' ),
			'recovered_email_stopped' => __( 'Email stopped after recovery', 'devpsoft-fb-pixel-capi' ),
			'recovered_sms_stopped'   => __( 'SMS stopped after recovery', 'devpsoft-fb-pixel-capi' ),
		);
		$label   = $labels[ $event ] ?? ucwords( str_replace( '_', ' ', $event ) );
		$display = '' !== $date ? self::format_datetime( $date ) . ' - ' . $label : $label;

		if ( '' !== $context ) {
			$display .= ' ' . $context;
		}

		return $display;
	}
}
