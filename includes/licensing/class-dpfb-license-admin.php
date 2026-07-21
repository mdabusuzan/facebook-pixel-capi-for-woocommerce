<?php
/**
 * License admin UI.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles license admin actions.
 */
final class DPFB_License_Admin {
	/**
	 * License page slug.
	 *
	 * @var string
	 */
	private const PAGE_SLUG = 'devpsoft-fb-pixel-capi-license';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 30 );
		add_action( 'admin_notices', array( __CLASS__, 'render_license_notice' ) );
		add_action( 'admin_post_dpfb_activate_license', array( __CLASS__, 'handle_activate' ) );
		add_action( 'admin_post_dpfb_deactivate_license', array( __CLASS__, 'handle_deactivate' ) );
		add_action( 'admin_post_dpfb_test_license_connection', array( __CLASS__, 'handle_connection_test' ) );
	}

	/**
	 * Register license submenu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		add_submenu_page(
			'devpsoft-fb-pixel-capi',
			__( 'License', 'devpsoft-fb-pixel-capi' ),
			__( 'License', 'devpsoft-fb-pixel-capi' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Render license page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		DPFB_License_Manager::maybe_refresh_from_admin_page();

		$license = DPFB_License_Manager::get_license();
		$status  = DPFB_License_Manager::get_status();
		$domain  = DPFB_License_Client::normalize_domain( home_url() );
		$active  = DPFB_License_Manager::is_active();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'DevPsoft License', 'devpsoft-fb-pixel-capi' ); ?></h1>

			<?php self::render_license_settings_errors(); ?>

			<?php if ( ! $active ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="dpfb_activate_license">
					<?php wp_nonce_field( 'dpfb_activate_license' ); ?>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="dpfb_license_key"><?php esc_html_e( 'License Key', 'devpsoft-fb-pixel-capi' ); ?></label></th>
							<td><input name="license_key" id="dpfb_license_key" type="password" class="regular-text" autocomplete="off" value=""></td>
						</tr>
						<tr>
							<th scope="row"><label for="dpfb_order_email"><?php esc_html_e( 'Order Email', 'devpsoft-fb-pixel-capi' ); ?></label></th>
							<td><input name="order_email" id="dpfb_order_email" type="email" class="regular-text" value=""></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Domain', 'devpsoft-fb-pixel-capi' ); ?></th>
							<td><?php echo esc_html( $domain ); ?></td>
						</tr>
					</table>

					<?php submit_button( __( 'Activate License', 'devpsoft-fb-pixel-capi' ) ); ?>
				</form>

				<hr>
			<?php endif; ?>

			<h2><?php esc_html_e( 'License Status', 'devpsoft-fb-pixel-capi' ); ?></h2>
			<table class="widefat striped" style="max-width: 760px;">
				<tbody>
					<?php self::render_status_row( __( 'Product Name', 'devpsoft-fb-pixel-capi' ), __( 'Facebook Pixel & CAPI for WooCommerce', 'devpsoft-fb-pixel-capi' ) ); ?>
					<?php self::render_status_row( __( 'License Status', 'devpsoft-fb-pixel-capi' ), ucfirst( $status ) ); ?>
					<?php self::render_status_row( __( 'License Type', 'devpsoft-fb-pixel-capi' ), self::format_license_type( $license ) ); ?>
					<?php self::render_status_row( __( 'Expiry', 'devpsoft-fb-pixel-capi' ), self::format_expiry( $license ) ); ?>
					<?php self::render_status_row( __( 'Update Access', 'devpsoft-fb-pixel-capi' ), ! empty( $license['update_access'] ) && $active ? __( 'Available while actively maintained', 'devpsoft-fb-pixel-capi' ) : __( 'Locked', 'devpsoft-fb-pixel-capi' ) ); ?>
					<?php self::render_status_row( __( 'Support', 'devpsoft-fb-pixel-capi' ), __( 'As per support policy', 'devpsoft-fb-pixel-capi' ) ); ?>
					<?php self::render_status_row( __( 'Renewal Fee', 'devpsoft-fb-pixel-capi' ), self::format_renewal_fee( $license ) ); ?>
					<?php self::render_status_row( __( 'Licensed Domain', 'devpsoft-fb-pixel-capi' ), self::value_to_string( $active ? ( $license['normalized_domain'] ?? $domain ) : $domain ) ); ?>
					<?php self::render_status_row( __( 'Last Verified', 'devpsoft-fb-pixel-capi' ), self::format_datetime( $license['last_validated_at'] ?? '' ) ); ?>
				</tbody>
			</table>

			<?php if ( $active ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 16px;">
					<input type="hidden" name="action" value="dpfb_deactivate_license">
					<?php wp_nonce_field( 'dpfb_deactivate_license' ); ?>
					<?php submit_button( __( 'Deactivate License', 'devpsoft-fb-pixel-capi' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>

			<?php if ( DPFB_Utils::setting( 'debug_enabled', 1 ) ) : ?>
				<h2><?php esc_html_e( 'License Debug Events', 'devpsoft-fb-pixel-capi' ); ?></h2>
				<table class="widefat striped" style="max-width: 960px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Event', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Context', 'devpsoft-fb-pixel-capi' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( DPFB_License_Logger::get_logs() as $log ) : ?>
							<tr>
								<td><?php echo esc_html( self::value_to_string( $log['time'] ?? '' ) ); ?></td>
								<td><?php echo esc_html( self::value_to_string( $log['event'] ?? '' ) ); ?></td>
								<td><code><?php echo esc_html( self::encode_context( $log['context'] ?? array() ) ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle license activation.
	 *
	 * @return void
	 */
	public static function handle_activate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_activate_license' );

		$post   = wp_unslash( $_POST );
		$result = DPFB_License_Manager::activate_license(
			self::value_to_string( $post['license_key'] ?? '' ),
			self::value_to_string( $post['order_email'] ?? '' )
		);

		if ( is_wp_error( $result ) ) {
			add_settings_error( 'dpfb_license', 'dpfb_license_failed', $result->get_error_message(), 'error' );
			set_transient( 'settings_errors', get_settings_errors( 'dpfb_license' ), 30 );
		} else {
			add_settings_error( 'dpfb_license', 'dpfb_license_success', __( 'License activated successfully.', 'devpsoft-fb-pixel-capi' ), 'success' );
			set_transient( 'settings_errors', get_settings_errors( 'dpfb_license' ), 30 );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&settings-updated=1' ) );
		exit;
	}

	/**
	 * Handle license deactivation.
	 *
	 * @return void
	 */
	public static function handle_deactivate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_deactivate_license' );
		$result = DPFB_License_Manager::deactivate_license();

		if ( is_wp_error( $result ) ) {
			DPFB_License_Manager::clear_local_license();
			add_settings_error( 'dpfb_license', 'dpfb_license_local_deactivated', __( 'License disconnected locally. Please try again later if you need to sync with the DevPsoft Service.', 'devpsoft-fb-pixel-capi' ), 'updated' );
			set_transient( 'settings_errors', get_settings_errors( 'dpfb_license' ), 30 );
		} else {
			add_settings_error( 'dpfb_license', 'dpfb_license_deactivated', __( 'License deactivated successfully.', 'devpsoft-fb-pixel-capi' ), 'success' );
			set_transient( 'settings_errors', get_settings_errors( 'dpfb_license' ), 30 );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&settings-updated=1' ) );
		exit;
	}

	/**
	 * Handle API server connection diagnostics.
	 *
	 * @return void
	 */
	public static function handle_connection_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_test_license_connection' );

		$result = DPFB_License_Client::diagnose_connection();
		$type   = ! empty( $result['success'] ) ? 'success' : 'error';

		add_settings_error(
			'dpfb_license',
			'dpfb_license_connection_test',
			self::value_to_string( $result['message'] ?? '' ),
			$type
		);
		set_transient( 'settings_errors', get_settings_errors( 'dpfb_license' ), 30 );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&settings-updated=1' ) );
		exit;
	}

	/**
	 * Render admin-only lock notice.
	 *
	 * @return void
	 */
	public static function render_license_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || DPFB_License_Manager::is_active() ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( DPFB_License_Manager::get_lock_message() ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Manage license', 'devpsoft-fb-pixel-capi' )
		);
	}

	/**
	 * Render plugin-owned license notices with an allow class.
	 *
	 * @return void
	 */
	private static function render_license_settings_errors(): void {
		$errors = get_settings_errors( 'dpfb_license' );
		if ( empty( $errors ) ) {
			return;
		}

		foreach ( $errors as $error ) {
			$type    = isset( $error['type'] ) ? sanitize_html_class( (string) $error['type'] ) : 'info';
			$message = isset( $error['message'] ) ? (string) $error['message'] : '';

			if ( '' === $message ) {
				continue;
			}

			if ( 'updated' === $type ) {
				$type = 'success';
			}

			printf(
				'<div class="notice notice-%1$s dpfb-admin-allow-notice is-dismissible"><p>%2$s</p></div>',
				esc_attr( $type ),
				wp_kses_post( $message )
			);
		}
	}

	/**
	 * Render a status table row.
	 *
	 * @param string $label Row label.
	 * @param string $value Row value.
	 * @return void
	 */
	private static function render_status_row( string $label, string $value ): void {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td><?php echo esc_html( '' !== $value ? $value : '-' ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Safely cast scalar values to string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function value_to_string( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Format date/time values for admin display.
	 *
	 * @param mixed $value Raw date/time value.
	 * @return string
	 */
	private static function format_datetime( $value ): string {
		$value = self::value_to_string( $value );
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );
		if ( ! $timestamp ) {
			return $value;
		}

		return wp_date( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * Format license expiry with lifetime compatibility.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return string
	 */
	private static function format_expiry( array $license ): string {
		$expires_at = self::value_to_string( $license['expires_at'] ?? '' );

		if ( self::is_lifetime_license( $license ) ) {
			return __( 'No fixed expiry date', 'devpsoft-fb-pixel-capi' );
		}

		return self::format_datetime( $expires_at );
	}

	/**
	 * Format license type for display.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return string
	 */
	private static function format_license_type( array $license ): string {
		return self::is_lifetime_license( $license )
			? __( 'Lifetime Access', 'devpsoft-fb-pixel-capi' )
			: __( 'Fixed Term Access', 'devpsoft-fb-pixel-capi' );
	}

	/**
	 * Format renewal fee for display.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return string
	 */
	private static function format_renewal_fee( array $license ): string {
		return self::is_lifetime_license( $license )
			? __( 'No yearly renewal fee', 'devpsoft-fb-pixel-capi' )
			: __( 'As per license terms', 'devpsoft-fb-pixel-capi' );
	}

	/**
	 * Detect lifetime licenses from current and legacy-safe server values.
	 *
	 * @param array<string, mixed> $license License cache.
	 * @return bool
	 */
	private static function is_lifetime_license( array $license ): bool {
		$expires_at = self::value_to_string( $license['expires_at'] ?? '' );

		return ! empty( $license['is_lifetime'] ) || str_starts_with( $expires_at, '9999-12-31' );
	}

	/**
	 * Encode debug context without exposing raw unsafe values.
	 *
	 * @param mixed $context Log context.
	 * @return string
	 */
	private static function encode_context( $context ): string {
		$encoded = wp_json_encode( is_array( $context ) ? $context : array() );

		return is_string( $encoded ) ? $encoded : '{}';
	}
}
