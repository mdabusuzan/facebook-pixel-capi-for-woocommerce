<?php
/**
 * Facebook and Instagram catalog feed generator.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a tokenized static product feed for Meta Commerce catalogs.
 */
class DPFB_Catalog_Feed {
	/**
	 * Admin submenu slug.
	 *
	 * @var string
	 */
	private const PAGE_SLUG = 'devpsoft-fb-pixel-capi-catalog-feed';

	/**
	 * Feed option key.
	 *
	 * @var string
	 */
	private const OPTION_KEY = 'dpfb_catalog_feed_settings';

	/**
	 * Cron hook name.
	 *
	 * @var string
	 */
	private const CRON_HOOK = 'dpfb_generate_catalog_feed';

	/**
	 * Batch continuation cron hook.
	 *
	 * @var string
	 */
	private const BATCH_CRON_HOOK = 'dpfb_generate_catalog_feed_batch';

	/**
	 * Feed generation state option key.
	 *
	 * @var string
	 */
	private const STATE_OPTION_KEY = 'dpfb_catalog_feed_state';

	/**
	 * Feed generation lock transient key.
	 *
	 * @var string
	 */
	private const LOCK_KEY = 'dpfb_catalog_feed_lock';

	/**
	 * Products processed per feed batch.
	 *
	 * @var int
	 */
	private const BATCH_SIZE = 200;

	/**
	 * Maximum batches processed per request.
	 *
	 * @var int
	 */
	private const MAX_BATCHES_PER_RUN = 5;

	/**
	 * Feed folder inside uploads.
	 *
	 * @var string
	 */
	private const FEED_DIR = 'product';

	/**
	 * Public catalog feed filename.
	 *
	 * @var string
	 */
	private const FEED_FILE = 'catalog-feed.xml';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 23 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_head', array( __CLASS__, 'suppress_external_notices' ), 1 );
		add_action( 'admin_post_dpfb_catalog_feed_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_dpfb_catalog_feed_generate', array( __CLASS__, 'handle_generate' ) );
		add_action( 'wp_ajax_dpfb_catalog_feed_continue', array( __CLASS__, 'handle_ajax_continue' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'generate_feed' ) );
		add_action( self::BATCH_CRON_HOOK, array( __CLASS__, 'generate_feed' ) );

		self::sync_schedule();
	}

	/**
	 * Clear scheduled feed generation.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::BATCH_CRON_HOOK );
	}

	/**
	 * Register plugin submenu.
	 *
	 * @return void
	 */
	public static function register_admin_menu(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_submenu_page(
			'devpsoft-fb-pixel-capi',
			__( 'Facebook & Instagram Catalog Feed', 'devpsoft-fb-pixel-capi' ),
			__( 'Catalog Feed', 'devpsoft-fb-pixel-capi' ),
			// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability.
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue admin styles on this submenu only.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( string $hook ): void {
		$page = sanitize_key( (string) filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( 'woocommerce_page_' . self::PAGE_SLUG !== $hook && self::PAGE_SLUG !== $page ) {
			return;
		}

		wp_enqueue_style(
			'dpfb-admin',
			DPFB_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			DPFB_VERSION
		);
	}

	/**
	 * Hide third-party admin notices only on the catalog feed page.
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
	 * Get feed defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_defaults(): array {
		return array(
			'enabled'              => 0,
			'format'               => 'xml',
			'token'                => self::generate_token(),
			'schedule'             => 'daily',
			'exclude_out_of_stock' => 1,
			'include_categories'   => array(),
			'exclude_categories'   => '',
			'google_category'      => '',
			'facebook_category'    => '',
			'variant_attributes'   => 1,
			'last_generated_at'    => '',
			'last_error'           => '',
			'health'               => array(),
		);
	}

	/**
	 * Get saved feed settings.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_settings(): array {
		$settings = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, self::get_defaults() );
	}

	/**
	 * Save feed settings.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @return void
	 */
	private static function save_settings( array $settings ): void {
		update_option( self::OPTION_KEY, wp_parse_args( $settings, self::get_defaults() ), false );
	}

	/**
	 * Handle settings save.
	 *
	 * @return void
	 */
	public static function handle_save(): void {
		self::verify_admin_action( 'dpfb_catalog_feed_save' );

		$settings = self::get_settings();
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked above; values sanitized field-by-field below.
		$input = isset( $_POST['dpfb_catalog_feed'] ) && is_array( $_POST['dpfb_catalog_feed'] )
			? wp_unslash( $_POST['dpfb_catalog_feed'] )
			: array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$settings['enabled']              = empty( $input['enabled'] ) ? 0 : 1;
		$settings['format']               = 'xml';
		$settings['schedule']             = self::sanitize_schedule( isset( $input['schedule'] ) ? (string) $input['schedule'] : 'off' );
		$settings['exclude_out_of_stock'] = empty( $input['exclude_out_of_stock'] ) ? 0 : 1;
		$settings['include_categories']   = self::sanitize_id_array( isset( $input['include_categories'] ) && is_array( $input['include_categories'] ) ? $input['include_categories'] : array() );
		$settings['exclude_categories']   = '';
		$settings['google_category']      = self::sanitize_mapping_text( isset( $input['google_category'] ) ? (string) $input['google_category'] : '' );
		$settings['facebook_category']    = self::sanitize_mapping_text( isset( $input['facebook_category'] ) ? (string) $input['facebook_category'] : '' );
		$settings['variant_attributes']   = empty( $input['variant_attributes'] ) ? 0 : 1;

		self::save_settings( $settings );
		self::sync_schedule();
		self::redirect_with_status( 'settings_saved' );
	}

	/**
	 * Handle manual feed generation.
	 *
	 * @return void
	 */
	public static function handle_generate(): void {
		self::verify_admin_action( 'dpfb_catalog_feed_generate' );

		$result = self::generate_feed( true );
		$state  = self::get_generation_state();
		$status = $result && 'running' === ( $state['status'] ?? '' ) ? 'generation_started' : 'generated';

		self::redirect_with_status( $result ? $status : 'generate_failed' );
	}

	/**
	 * Continue feed generation from the admin page without relying only on WP-Cron.
	 *
	 * @return void
	 */
	public static function handle_ajax_continue(): void {
		check_ajax_referer( 'dpfb_catalog_feed_generate', 'nonce' );

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to generate the feed.', 'devpsoft-fb-pixel-capi' ),
				),
				403
			);
		}

		$result = self::generate_feed( false );
		$state  = self::get_generation_state();

		wp_send_json_success(
			array(
				'status'    => isset( $state['status'] ) ? sanitize_key( (string) $state['status'] ) : 'idle',
				'processed' => absint( $state['processed'] ?? 0 ),
				'total'     => absint( $state['total'] ?? 0 ),
				'failed'    => absint( $state['failed'] ?? 0 ),
				'done'      => ! $result || 'running' !== ( $state['status'] ?? '' ),
			)
		);
	}

	/**
	 * Generate the static XML feed.
	 *
	 * @param bool $force_restart Whether to start a fresh generation run.
	 * @return bool
	 */
	public static function generate_feed( bool $force_restart = false ): bool {
		$settings = self::get_settings();

		if ( empty( $settings['enabled'] ) ) {
			return false;
		}

		if ( ! function_exists( 'wc_get_products' ) ) {
			$settings['last_error'] = __( 'WooCommerce is not available.', 'devpsoft-fb-pixel-capi' );
			self::save_settings( $settings );
			return false;
		}

		if ( ! self::acquire_generation_lock() ) {
			return true;
		}

		try {
			$state = self::get_generation_state();
			if ( $force_restart || 'running' !== ( $state['status'] ?? '' ) ) {
				$state = self::start_generation_state( $settings );
			}

			$result = self::process_generation_batches( $settings, $state );
		} finally {
			self::release_generation_lock();
		}

		return $result;
	}

	/**
	 * Render catalog feed admin page.
	 *
	 * @return void
	 */
	public static function render_admin_page(): void {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'devpsoft-fb-pixel-capi' ) );
		}

		$settings = self::get_settings();
		$health   = is_array( $settings['health'] ) ? $settings['health'] : array();
		$status   = sanitize_key( (string) filter_input( INPUT_GET, 'dpfb_catalog_status', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$feed_url = self::get_feed_url( (string) $settings['token'] );
		$state    = self::get_generation_state();
		?>
		<div class="wrap dpfb-admin-wrap dpfb-admin-wrap--standalone">
			<section class="dpfb-panel dpfb-panel--standalone">
				<div class="dpfb-panel__header">
					<div>
						<h1><?php esc_html_e( 'Facebook & Instagram Catalog Feed', 'devpsoft-fb-pixel-capi' ); ?></h1>
						<p><?php esc_html_e( 'Generate a clean WooCommerce product feed for Meta Commerce Manager catalog ads.', 'devpsoft-fb-pixel-capi' ); ?></p>
					</div>
				</div>

				<?php self::render_status_message( $status ); ?>
				<?php self::render_generation_runner( $state ); ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dpfb-settings-form">
					<input type="hidden" name="action" value="dpfb_catalog_feed_save" />
					<?php wp_nonce_field( 'dpfb_catalog_feed_save' ); ?>

					<div class="dpfb-settings-grid">
						<?php
						self::render_toggle_card(
							'enabled',
							__( 'Enable Catalog Feed', 'devpsoft-fb-pixel-capi' ),
							__( 'Turn on static XML feed generation for Facebook and Instagram catalog ads.', 'devpsoft-fb-pixel-capi' ),
							(int) $settings['enabled']
						);
						self::render_select_card( $settings );
						self::render_toggle_card(
							'exclude_out_of_stock',
							__( 'Exclude Out of Stock', 'devpsoft-fb-pixel-capi' ),
							__( 'Recommended for ad quality. Out-of-stock products will not be exported.', 'devpsoft-fb-pixel-capi' ),
							(int) $settings['exclude_out_of_stock']
						);
						?>
						<div class="dpfb-catalog-two-column dpfb-setting-card--wide">
							<div class="dpfb-setting-card">
								<div>
									<h3><?php esc_html_e( 'Feed URL', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Use this URL inside Meta Commerce Manager as your scheduled data feed.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
								<div class="dpfb-field-stack">
									<input type="url" readonly value="<?php echo esc_url( $feed_url ); ?>" class="regular-text dpfb-copy-source" />
									<button type="button" class="button dpfb-copy-button" onclick="navigator.clipboard && navigator.clipboard.writeText(this.previousElementSibling.value);">
										<?php esc_html_e( 'Copy Feed URL', 'devpsoft-fb-pixel-capi' ); ?>
									</button>
								</div>
							</div>
							<?php self::render_category_card( is_array( $settings['include_categories'] ) ? $settings['include_categories'] : self::parse_id_list( (string) $settings['include_categories'] ) ); ?>
						</div>
						<?php self::render_advanced_mapping_card( $settings ); ?>
					</div>

					<p>
						<button type="submit" class="button button-primary dpfb-primary-button">
							<?php esc_html_e( 'Save Feed Settings', 'devpsoft-fb-pixel-capi' ); ?>
						</button>
					</p>
				</form>

				<div class="dpfb-action-row">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="dpfb_catalog_feed_generate" />
						<?php wp_nonce_field( 'dpfb_catalog_feed_generate' ); ?>
						<button type="submit" class="button button-primary dpfb-primary-button"><?php esc_html_e( 'Generate Feed Now', 'devpsoft-fb-pixel-capi' ); ?></button>
					</form>
				</div>

				<?php self::render_health_cards( $settings, $health ); ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Render save/generation status message.
	 *
	 * @param string $status Status key.
	 * @return void
	 */
	private static function render_status_message( string $status ): void {
		$messages = array(
			'settings_saved'     => __( 'Catalog feed settings saved.', 'devpsoft-fb-pixel-capi' ),
			'generated'          => __( 'Catalog feed generated successfully.', 'devpsoft-fb-pixel-capi' ),
			'generation_started' => __( 'Catalog feed generation started. Large catalogs will continue safely in the background.', 'devpsoft-fb-pixel-capi' ),
			'generate_failed'    => __( 'Catalog feed generation failed. Check Feed Health for details.', 'devpsoft-fb-pixel-capi' ),
		);

		if ( ! isset( $messages[ $status ] ) ) {
			return;
		}
		?>
		<div class="dpfb-inline-message dpfb-inline-message--success" role="status">
			<?php echo esc_html( $messages[ $status ] ); ?>
		</div>
		<?php
	}

	/**
	 * Render admin-page AJAX runner for large feed generation.
	 *
	 * @param array<string, mixed> $state Current generation state.
	 * @return void
	 */
	private static function render_generation_runner( array $state ): void {
		if ( 'running' !== ( $state['status'] ?? '' ) ) {
			return;
		}

		$payload = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'dpfb_catalog_feed_generate' ),
			'action'  => 'dpfb_catalog_feed_continue',
			'done'    => __( 'Catalog feed generation completed. Refresh this page to review Feed Health.', 'devpsoft-fb-pixel-capi' ),
			'failed'  => __( 'Catalog feed generation stopped. Check Feed Health for details.', 'devpsoft-fb-pixel-capi' ),
		);
		?>
		<div class="dpfb-inline-message dpfb-inline-message--success" role="status" id="dpfb-catalog-feed-runner">
			<?php
			printf(
				/* translators: 1: processed product count, 2: total product count */
				esc_html__( 'Catalog feed is generating in safe batches. Processed: %1$d / %2$d.', 'devpsoft-fb-pixel-capi' ),
				absint( $state['processed'] ?? 0 ),
				absint( $state['total'] ?? 0 )
			);
			?>
		</div>
		<script>
			(function(config) {
				var target = document.getElementById('dpfb-catalog-feed-runner');
				if (!target || !window.fetch) {
					return;
				}

				function runBatch() {
					var data = new window.FormData();
					data.append('action', config.action);
					data.append('nonce', config.nonce);

					window.fetch(config.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body: data
					}).then(function(response) {
						return response.json();
					}).then(function(response) {
						if (!response || !response.success || !response.data) {
							target.textContent = config.failed;
							return;
						}

						if (response.data.done) {
							target.textContent = config.done;
							return;
						}

						target.textContent = 'Catalog feed is generating in safe batches. Processed: ' + response.data.processed + ' / ' + response.data.total + '.';
						window.setTimeout(runBatch, 1200);
					}).catch(function() {
						target.textContent = config.failed;
					});
				}

				window.setTimeout(runBatch, 800);
			})(<?php echo wp_json_encode( $payload ); ?>);
		</script>
		<?php
	}

	/**
	 * Render a toggle setting card.
	 *
	 * @param string $key         Setting key.
	 * @param string $title       Card title.
	 * @param string $description Card description.
	 * @param int    $enabled     Current value.
	 * @return void
	 */
	private static function render_toggle_card( string $key, string $title, string $description, int $enabled ): void {
		?>
		<label class="dpfb-setting-card">
			<span>
				<h3><?php echo esc_html( $title ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
			</span>
			<input type="hidden" name="dpfb_catalog_feed[<?php echo esc_attr( $key ); ?>]" value="0" />
			<span class="dpfb-switch">
				<input type="checkbox" name="dpfb_catalog_feed[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $enabled, 1 ); ?> />
				<span class="dpfb-switch__slider" aria-hidden="true"></span>
			</span>
		</label>
		<?php
	}

	/**
	 * Render schedule card.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @return void
	 */
	private static function render_select_card( array $settings ): void {
		$schedules = self::get_schedule_options();
		$current   = (string) $settings['schedule'];
		?>
		<div class="dpfb-setting-card">
			<div>
				<h3><?php esc_html_e( 'Auto Refresh Schedule', 'devpsoft-fb-pixel-capi' ); ?></h3>
				<p><?php esc_html_e( 'Keep the static feed updated without generating it on every request.', 'devpsoft-fb-pixel-capi' ); ?></p>
			</div>
			<select name="dpfb_catalog_feed[schedule]">
				<?php foreach ( $schedules as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Render WooCommerce category checklist.
	 *
	 * @param array<int, int> $selected Selected category IDs.
	 * @return void
	 */
	private static function render_category_card( array $selected ): void {
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		?>
		<div class="dpfb-setting-card dpfb-category-card">
			<div>
				<h3><?php esc_html_e( 'Facebook Feed Categories', 'devpsoft-fb-pixel-capi' ); ?></h3>
				<p><?php esc_html_e( 'Select the WooCommerce categories that should be included in the Facebook and Instagram catalog feed. If none are selected, all categories are included.', 'devpsoft-fb-pixel-capi' ); ?></p>
			</div>
			<div class="dpfb-category-checklist">
				<?php if ( is_wp_error( $categories ) || empty( $categories ) ) : ?>
					<p><?php esc_html_e( 'No WooCommerce product categories found.', 'devpsoft-fb-pixel-capi' ); ?></p>
				<?php else : ?>
					<?php foreach ( $categories as $category ) : ?>
						<label class="dpfb-category-option">
							<input type="checkbox" name="dpfb_catalog_feed[include_categories][]" value="<?php echo esc_attr( (string) $category->term_id ); ?>" <?php checked( in_array( absint( $category->term_id ), $selected, true ) ); ?> />
							<span><?php echo esc_html( $category->name ); ?></span>
							<small>#<?php echo esc_html( (string) $category->term_id ); ?></small>
						</label>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render advanced feed mapping settings.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @return void
	 */
	private static function render_advanced_mapping_card( array $settings ): void {
		?>
		<div class="dpfb-setting-card dpfb-setting-card--wide dpfb-advanced-feed-mapping">
			<div>
				<h3><?php esc_html_e( 'Advanced Feed Mapping', 'devpsoft-fb-pixel-capi' ); ?></h3>
				<p><?php esc_html_e( 'Optional catalog quality fields for Meta ads. Leave blank if you do not need category mapping.', 'devpsoft-fb-pixel-capi' ); ?></p>
			</div>
			<div class="dpfb-mapping-fields">
				<label>
					<span><?php esc_html_e( 'Meta Catalog Category (Google Taxonomy)', 'devpsoft-fb-pixel-capi' ); ?></span>
					<input type="text" name="dpfb_catalog_feed[google_category]" value="<?php echo esc_attr( (string) $settings['google_category'] ); ?>" placeholder="<?php esc_attr_e( 'Example: Home & Garden > Kitchen & Dining', 'devpsoft-fb-pixel-capi' ); ?>" />
				</label>
				<label>
					<span><?php esc_html_e( 'Meta Product Category', 'devpsoft-fb-pixel-capi' ); ?></span>
					<input type="text" name="dpfb_catalog_feed[facebook_category]" value="<?php echo esc_attr( (string) $settings['facebook_category'] ); ?>" placeholder="<?php esc_attr_e( 'Optional Meta category value', 'devpsoft-fb-pixel-capi' ); ?>" />
				</label>
				<label class="dpfb-inline-toggle">
					<span>
						<strong><?php esc_html_e( 'Export Variant Attributes', 'devpsoft-fb-pixel-capi' ); ?></strong>
						<small><?php esc_html_e( 'Adds color, size, material, pattern, and gender when WooCommerce attributes exist.', 'devpsoft-fb-pixel-capi' ); ?></small>
					</span>
					<input type="hidden" name="dpfb_catalog_feed[variant_attributes]" value="0" />
					<span class="dpfb-switch">
						<input type="checkbox" name="dpfb_catalog_feed[variant_attributes]" value="1" <?php checked( (int) $settings['variant_attributes'], 1 ); ?> />
						<span class="dpfb-switch__slider" aria-hidden="true"></span>
					</span>
				</label>
			</div>
		</div>
		<?php
	}

	/**
	 * Render feed health cards.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @param array<string, mixed> $health   Feed health data.
	 * @return void
	 */
	private static function render_health_cards( array $settings, array $health ): void {
		$cards = array(
			'total_products'      => __( 'Products Included', 'devpsoft-fb-pixel-capi' ),
			'missing_image'       => __( 'Missing Images', 'devpsoft-fb-pixel-capi' ),
			'missing_price'       => __( 'Missing Prices', 'devpsoft-fb-pixel-capi' ),
			'missing_text'        => __( 'Missing Text', 'devpsoft-fb-pixel-capi' ),
			'missing_identifier'  => __( 'Missing Identifiers', 'devpsoft-fb-pixel-capi' ),
			'last_generated_at'   => __( 'Last Generated', 'devpsoft-fb-pixel-capi' ),
			'last_error'          => __( 'Last Error', 'devpsoft-fb-pixel-capi' ),
			'content_id_matching' => __( 'ID Matching Rule', 'devpsoft-fb-pixel-capi' ),
		);
		?>
		<div class="dpfb-health-grid">
			<?php foreach ( $cards as $key => $label ) : ?>
				<div class="dpfb-stat-card">
					<span><?php echo esc_html( $label ); ?></span>
					<strong><?php echo esc_html( self::get_health_value( $key, $settings, $health ) ); ?></strong>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Get display value for a feed health card.
	 *
	 * @param string               $key      Health key.
	 * @param array<string, mixed> $settings Feed settings.
	 * @param array<string, mixed> $health   Health data.
	 * @return string
	 */
	private static function get_health_value( string $key, array $settings, array $health ): string {
		if ( 'last_generated_at' === $key ) {
			return ! empty( $settings['last_generated_at'] ) ? (string) $settings['last_generated_at'] : __( 'Not generated', 'devpsoft-fb-pixel-capi' );
		}

		if ( 'last_error' === $key ) {
			return ! empty( $settings['last_error'] ) ? (string) $settings['last_error'] : __( 'None', 'devpsoft-fb-pixel-capi' );
		}

		if ( 'content_id_matching' === $key ) {
			return DPFB_Utils::setting( 'use_sku', 0 )
				? __( 'SKU first, then ID', 'devpsoft-fb-pixel-capi' )
				: __( 'Product/variation ID', 'devpsoft-fb-pixel-capi' );
		}

		return isset( $health[ $key ] ) ? (string) absint( $health[ $key ] ) : '0';
	}

	/**
	 * Get current feed generation state.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_generation_state(): array {
		$state = get_option( self::STATE_OPTION_KEY, array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Save current feed generation state.
	 *
	 * @param array<string, mixed> $state Generation state.
	 * @return void
	 */
	private static function save_generation_state( array $state ): void {
		update_option( self::STATE_OPTION_KEY, $state, false );
	}

	/**
	 * Acquire a short feed generation lock.
	 *
	 * @return bool
	 */
	private static function acquire_generation_lock(): bool {
		if ( get_transient( self::LOCK_KEY ) ) {
			return false;
		}

		set_transient( self::LOCK_KEY, 1, 5 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Release the feed generation lock.
	 *
	 * @return void
	 */
	private static function release_generation_lock(): void {
		delete_transient( self::LOCK_KEY );
	}

	/**
	 * Start a fresh shutdown-safe feed generation state.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @return array<string, mixed>
	 */
	private static function start_generation_state( array $settings ): array {
		$temp_file = self::get_feed_temp_file_path( (string) $settings['token'] );
		self::delete_file( $temp_file );

		if ( ! self::write_feed_file( $temp_file, self::build_xml_header() ) ) {
			$settings['last_error'] = __( 'Temporary feed file could not be started.', 'devpsoft-fb-pixel-capi' );
			self::save_settings( $settings );

			return array(
				'status' => 'failed',
			);
		}

		$state = array(
			'status'     => 'running',
			'total'      => self::estimate_product_total(),
			'page'       => 1,
			'offset'     => 0,
			'processed'  => 0,
			'failed'     => 0,
			'temp_file'  => $temp_file,
			'started_at' => current_time( 'mysql' ),
			'updated_at' => current_time( 'mysql' ),
			'health'     => self::get_empty_health(),
		);

		self::save_generation_state( $state );

		return $state;
	}

	/**
	 * Process feed products in safe batches.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @param array<string, mixed> $state    Generation state.
	 * @return bool
	 */
	private static function process_generation_batches( array $settings, array $state ): bool {
		if ( 'running' !== ( $state['status'] ?? '' ) ) {
			return false;
		}

		$batches_processed = 0;
		$page              = max( 1, absint( $state['page'] ?? 1 ) );
		$health            = isset( $state['health'] ) && is_array( $state['health'] ) ? $state['health'] : self::get_empty_health();
		$temp_file         = isset( $state['temp_file'] ) ? (string) $state['temp_file'] : self::get_feed_temp_file_path( (string) $settings['token'] );

		while ( $batches_processed < self::MAX_BATCHES_PER_RUN ) {
			$products = wc_get_products(
				array(
					'status' => 'publish',
					'type'   => self::get_feed_product_types(),
					'limit'  => self::BATCH_SIZE,
					'page'   => $page,
					'return' => 'objects',
				)
			);

			if ( ! is_array( $products ) ) {
				return self::fail_generation( $settings, $state, __( 'WooCommerce products could not be loaded.', 'devpsoft-fb-pixel-capi' ) );
			}

			$chunk = '';
			foreach ( $products as $product ) {
				if ( ! $product instanceof WC_Product || ! self::should_include_product( $product, $settings ) ) {
					continue;
				}

				try {
					$item   = self::build_feed_item( $product, $settings );
					$chunk .= self::build_xml_item( $item );
					self::update_health_from_item( $health, $item );
					$state['processed'] = absint( $state['processed'] ?? 0 ) + 1;
				} catch ( Throwable $exception ) {
					unset( $exception );
					$state['failed'] = absint( $state['failed'] ?? 0 ) + 1;
				}
			}

			if ( '' !== $chunk && ! self::write_feed_chunk( $temp_file, $chunk ) ) {
				return self::fail_generation( $settings, $state, __( 'Temporary feed file could not be written.', 'devpsoft-fb-pixel-capi' ) );
			}

			$product_count       = count( $products );
			$state['page']       = $page + 1;
			$state['offset']     = absint( $state['offset'] ?? 0 ) + $product_count;
			$state['updated_at'] = current_time( 'mysql' );
			$state['health']     = $health;
			self::save_generation_state( $state );

			if ( $product_count < self::BATCH_SIZE ) {
				return self::complete_generation( $settings, $state, $temp_file, $health );
			}

			++$page;
			++$batches_processed;
		}

		self::schedule_generation_continuation();

		return true;
	}

	/**
	 * Mark generation as failed.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @param array<string, mixed> $state    Generation state.
	 * @param string               $message  Error message.
	 * @return bool
	 */
	private static function fail_generation( array $settings, array $state, string $message ): bool {
		$settings['last_error'] = $message;
		self::save_settings( $settings );

		$state['status']     = 'failed';
		$state['updated_at'] = current_time( 'mysql' );
		self::save_generation_state( $state );

		return false;
	}

	/**
	 * Finalize a complete feed by replacing the public file only after success.
	 *
	 * @param array<string, mixed> $settings  Feed settings.
	 * @param array<string, mixed> $state     Generation state.
	 * @param string               $temp_file Temporary feed file.
	 * @param array<string, int>   $health    Feed health.
	 * @return bool
	 */
	private static function complete_generation( array $settings, array $state, string $temp_file, array $health ): bool {
		if ( ! self::write_feed_chunk( $temp_file, self::build_xml_footer() ) ) {
			return self::fail_generation( $settings, $state, __( 'Temporary feed file could not be finalized.', 'devpsoft-fb-pixel-capi' ) );
		}

		$path = self::get_feed_file_path( (string) $settings['token'] );
		if ( ! self::replace_feed_file( $temp_file, $path ) ) {
			return self::fail_generation( $settings, $state, __( 'Feed file could not be replaced safely.', 'devpsoft-fb-pixel-capi' ) );
		}

		$settings['last_generated_at'] = current_time( 'mysql' );
		$settings['last_error']        = '';
		$settings['health']            = $health;
		self::save_settings( $settings );

		$state['status']     = 'complete';
		$state['updated_at'] = current_time( 'mysql' );
		self::save_generation_state( $state );

		wp_clear_scheduled_hook( self::BATCH_CRON_HOOK );

		return true;
	}

	/**
	 * Schedule the next safe feed batch.
	 *
	 * @return void
	 */
	private static function schedule_generation_continuation(): void {
		if ( false === wp_next_scheduled( self::BATCH_CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::BATCH_CRON_HOOK );
		}

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron( time() + 1 );
		}
	}

	/**
	 * Estimate total products to process.
	 *
	 * @return int
	 */
	private static function estimate_product_total(): int {
		$result = wc_get_products(
			array(
				'status'   => 'publish',
				'type'     => self::get_feed_product_types(),
				'limit'    => 1,
				'page'     => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);

		if ( is_object( $result ) && isset( $result->total ) ) {
			return absint( $result->total );
		}

		return 0;
	}

	/**
	 * Collect feed items from WooCommerce products.
	 *
	 * @param array<string, mixed> $settings Feed settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function collect_feed_items( array $settings ): array {
		$items         = array();
		$page          = 1;
		$limit         = 200;
		$product_types = self::get_feed_product_types();

		do {
			$products = wc_get_products(
				array(
					'status' => 'publish',
					'type'   => $product_types,
					'limit'  => $limit,
					'page'   => $page,
					'return' => 'objects',
				)
			);

			foreach ( $products as $product ) {
				if ( ! $product instanceof WC_Product || ! self::should_include_product( $product, $settings ) ) {
					continue;
				}

				$items[] = self::build_feed_item( $product, $settings );
			}

			++$page;
			$product_count = is_array( $products ) ? count( $products ) : 0;
		} while ( $product_count === $limit );

		return $items;
	}

	/**
	 * Get product types that match the configured variation identifier mode.
	 *
	 * @return array<int, string>
	 */
	private static function get_feed_product_types(): array {
		$use_parent_for_id = (bool) DPFB_Utils::setting( 'variable_use_parent_id', 0 );

		return $use_parent_for_id
			? array( 'simple', 'variable', 'external' )
			: array( 'simple', 'variation', 'external' );
	}

	/**
	 * Check whether a product should be included in the feed.
	 *
	 * @param WC_Product           $product  Product object.
	 * @param array<string, mixed> $settings Feed settings.
	 * @return bool
	 */
	private static function should_include_product( WC_Product $product, array $settings ): bool {
		if ( ! $product->is_visible() && ! $product instanceof WC_Product_Variation ) {
			return false;
		}

		if ( ! empty( $settings['exclude_out_of_stock'] ) && ! $product->is_in_stock() ) {
			return false;
		}

		$category_ids       = self::get_product_category_ids( $product );
		$include_categories = is_array( $settings['include_categories'] ) ? array_map( 'absint', $settings['include_categories'] ) : self::parse_id_list( (string) $settings['include_categories'] );
		$exclude_categories = self::parse_id_list( (string) $settings['exclude_categories'] );

		if ( ! empty( $include_categories ) && empty( array_intersect( $category_ids, $include_categories ) ) ) {
			return false;
		}

		if ( ! empty( $exclude_categories ) && ! empty( array_intersect( $category_ids, $exclude_categories ) ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Build one Meta catalog feed item.
	 *
	 * @param WC_Product           $product  Product object.
	 * @param array<string, mixed> $settings Feed settings.
	 * @return array<string, mixed>
	 */
	private static function build_feed_item( WC_Product $product, array $settings ): array {
		$parent_product = $product instanceof WC_Product_Variation ? wc_get_product( $product->get_parent_id() ) : null;
		$base_product   = $parent_product instanceof WC_Product ? $parent_product : $product;
		$title          = self::clean_text( $product->get_name() );
		$description    = self::clean_text( $base_product->get_description() ? $base_product->get_description() : $base_product->get_short_description() );
		$identifier     = self::get_catalog_item_identifier( $product );
		$regular_price  = self::format_price( (float) wc_get_price_to_display( $product, array( 'price' => (float) $product->get_regular_price() ) ) );
		$current_price  = self::format_price( (float) wc_get_price_to_display( $product ) );
		$image_url      = self::get_product_image_url( $product, $base_product );
		$brand          = self::get_brand( $product, $base_product );
		$gtin           = self::get_meta_value( $product, array( '_gtin', '_wpm_gtin_code', '_alg_ean' ) );
		$mpn            = self::get_meta_value( $product, array( '_mpn', '_wpm_mpn' ) );

		if ( '' === $regular_price ) {
			$regular_price = $current_price;
		}

		$item = array(
			'id'                        => $identifier,
			'title'                     => $title,
			'description'               => $description,
			'availability'              => $product->is_in_stock() ? 'in stock' : 'out of stock',
			'condition'                 => 'new',
			'price'                     => $regular_price,
			'sale_price'                => $product->is_on_sale() ? $current_price : '',
			'link'                      => get_permalink( $base_product->get_id() ),
			'image_link'                => $image_url,
			'additional_image_link'     => self::get_additional_image_urls( $base_product ),
			'brand'                     => $brand,
			'gtin'                      => $gtin,
			'mpn'                       => $mpn,
			'google_product_category'   => self::clean_text( (string) $settings['google_category'] ),
			'facebook_product_category' => self::clean_text( (string) $settings['facebook_category'] ),
			'item_group_id'             => $product instanceof WC_Product_Variation ? self::get_catalog_group_identifier( $base_product ) : '',
		);

		if ( ! empty( $settings['variant_attributes'] ) ) {
			$item['color']    = self::get_attribute_value( $product, $base_product, array( 'color', 'colour', 'pa_color', 'pa_colour' ) );
			$item['size']     = self::get_attribute_value( $product, $base_product, array( 'size', 'pa_size' ) );
			$item['material'] = self::get_attribute_value( $product, $base_product, array( 'material', 'pa_material' ) );
			$item['pattern']  = self::get_attribute_value( $product, $base_product, array( 'pattern', 'pa_pattern' ) );
			$item['gender']   = self::get_attribute_value( $product, $base_product, array( 'gender', 'pa_gender' ) );
		}

		return $item;
	}

	/**
	 * Get a unique catalog item ID for Meta feed uploads.
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	private static function get_catalog_item_identifier( WC_Product $product ): string {
		return DPFB_Utils::get_product_identifier( $product );
	}

	/**
	 * Get catalog item group ID for product variants.
	 *
	 * @param WC_Product $product Parent product object.
	 * @return string
	 */
	private static function get_catalog_group_identifier( WC_Product $product ): string {
		return DPFB_Utils::get_product_identifier( $product );
	}

	/**
	 * Build feed health data.
	 *
	 * @param array<int, array<string, mixed>> $items Feed items.
	 * @return array<string, int>
	 */
	private static function build_health( array $items ): array {
		$health = self::get_empty_health();

		foreach ( $items as $item ) {
			self::update_health_from_item( $health, $item );
		}

		return $health;
	}

	/**
	 * Get empty feed health structure.
	 *
	 * @return array<string, int>
	 */
	private static function get_empty_health(): array {
		return array(
			'total_products'     => 0,
			'missing_image'      => 0,
			'missing_price'      => 0,
			'missing_text'       => 0,
			'missing_identifier' => 0,
		);
	}

	/**
	 * Update feed health from one item.
	 *
	 * @param array<string, int>   $health Feed health.
	 * @param array<string, mixed> $item   Feed item.
	 * @return void
	 */
	private static function update_health_from_item( array &$health, array $item ): void {
		++$health['total_products'];

		if ( empty( $item['image_link'] ) ) {
			++$health['missing_image'];
		}
		if ( empty( $item['price'] ) ) {
			++$health['missing_price'];
		}
		if ( empty( $item['title'] ) || empty( $item['description'] ) ) {
			++$health['missing_text'];
		}
		if ( empty( $item['brand'] ) && empty( $item['gtin'] ) && empty( $item['mpn'] ) ) {
			++$health['missing_identifier'];
		}
	}

	/**
	 * Build XML feed document.
	 *
	 * @param array<int, array<string, mixed>> $items Feed items.
	 * @return string
	 */
	private static function build_xml( array $items ): string {
		$xml = self::build_xml_header();

		foreach ( $items as $item ) {
			$xml .= self::build_xml_item( $item );
		}

		$xml .= self::build_xml_footer();

		return $xml;
	}

	/**
	 * Build XML feed header.
	 *
	 * @return string
	 */
	private static function build_xml_header(): string {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n";
		$xml .= "\t<channel>\n";
		$xml .= "\t\t<title>" . esc_html( get_bloginfo( 'name' ) ) . "</title>\n";
		$xml .= "\t\t<link>" . esc_url( home_url( '/' ) ) . "</link>\n";
		$xml .= "\t\t<description>" . esc_html__( 'WooCommerce catalog feed for Facebook and Instagram ads.', 'devpsoft-fb-pixel-capi' ) . "</description>\n";

		return $xml;
	}

	/**
	 * Build XML for one feed item.
	 *
	 * @param array<string, mixed> $item Feed item.
	 * @return string
	 */
	private static function build_xml_item( array $item ): string {
		$xml = "\t\t<item>\n";

		foreach ( $item as $key => $value ) {
			if ( '' === $value || array() === $value ) {
				continue;
			}

			if ( is_array( $value ) ) {
				foreach ( $value as $child_value ) {
					$xml .= self::xml_node( $key, (string) $child_value );
				}
				continue;
			}

			$xml .= self::xml_node( $key, (string) $value );
		}

		$xml .= "\t\t</item>\n";

		return $xml;
	}

	/**
	 * Build XML feed footer.
	 *
	 * @return string
	 */
	private static function build_xml_footer(): string {
		return "\t</channel>\n" . '</rss>';
	}

	/**
	 * Build one XML node.
	 *
	 * @param string $key   Node key.
	 * @param string $value Node value.
	 * @return string
	 */
	private static function xml_node( string $key, string $value ): string {
		$value   = wp_check_invalid_utf8( $value, true );
		$cleaned = preg_replace( '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );
		$value   = is_string( $cleaned ) ? $cleaned : '';

		return "\t\t\t<g:" . sanitize_key( $key ) . '>' . esc_html( $value ) . '</g:' . sanitize_key( $key ) . ">\n";
	}

	/**
	 * Write feed file with WordPress filesystem API.
	 *
	 * @param string $path File path.
	 * @param string $xml  XML content.
	 * @return bool
	 */
	private static function write_feed_file( string $path, string $xml ): bool {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$dir = dirname( $path );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		global $wp_filesystem;
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->put_contents( trailingslashit( $dir ) . 'index.html', '', FS_CHMOD_FILE );

			if ( $wp_filesystem->put_contents( $path, $xml, FS_CHMOD_FILE ) ) {
				return true;
			}
		}

		$uploads  = wp_upload_dir();
		$basedir  = realpath( (string) $uploads['basedir'] );
		$real_dir = realpath( $dir );

		if ( false === $basedir || false === $real_dir || 0 !== strpos( $real_dir, $basedir ) ) {
			return false;
		}

		if ( ! is_writable( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			return false;
		}

		file_put_contents( trailingslashit( $dir ) . 'index.html', '', LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return false !== file_put_contents( $path, $xml, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Append a feed chunk to the temporary feed file.
	 *
	 * @param string $path Feed file path.
	 * @param string $xml  XML chunk.
	 * @return bool
	 */
	private static function write_feed_chunk( string $path, string $xml ): bool {
		$dir = dirname( $path );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$uploads  = wp_upload_dir();
		$basedir  = realpath( (string) $uploads['basedir'] );
		$real_dir = realpath( $dir );

		if ( false === $basedir || false === $real_dir || 0 !== strpos( $real_dir, $basedir ) ) {
			return false;
		}

		if ( ! is_writable( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			return false;
		}

		return false !== file_put_contents( $path, $xml, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Safely replace the public feed file after a complete temp file exists.
	 *
	 * @param string $temp_path  Temporary feed file path.
	 * @param string $final_path Public feed file path.
	 * @return bool
	 */
	private static function replace_feed_file( string $temp_path, string $final_path ): bool {
		if ( ! file_exists( $temp_path ) ) {
			return false;
		}

		$dir = dirname( $final_path );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$uploads  = wp_upload_dir();
		$basedir  = realpath( (string) $uploads['basedir'] );
		$real_dir = realpath( $dir );

		if ( false === $basedir || false === $real_dir || 0 !== strpos( $real_dir, $basedir ) ) {
			return false;
		}

		$staged_path = $final_path . '.new';
		if ( ! copy( $temp_path, $staged_path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
			return false;
		}

		if ( ! rename( $staged_path, $final_path ) && ! copy( $staged_path, $final_path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.WP.AlternativeFunctions.file_system_operations_copy
			self::delete_file( $staged_path );
			return false;
		}

		self::delete_file( $staged_path );
		self::delete_file( $temp_path );

		return true;
	}

	/**
	 * Delete a generated file safely.
	 *
	 * @param string $path File path.
	 * @return void
	 */
	private static function delete_file( string $path ): void {
		if ( '' === $path || ! file_exists( $path ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		global $wp_filesystem;
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->delete( $path );
			return;
		}

		wp_delete_file( $path );
	}

	/**
	 * Get generated feed file path.
	 *
	 * @param string $token Feed token.
	 * @return string
	 */
	private static function get_feed_file_path( string $token ): string {
		unset( $token );

		$uploads = wp_upload_dir();

		return trailingslashit( $uploads['basedir'] ) . self::FEED_DIR . '/' . self::FEED_FILE;
	}

	/**
	 * Get temporary feed file path.
	 *
	 * @param string $token Feed token.
	 * @return string
	 */
	private static function get_feed_temp_file_path( string $token ): string {
		return self::get_feed_file_path( $token ) . '.tmp';
	}

	/**
	 * Get generated feed file URL.
	 *
	 * @param string $token Feed token.
	 * @return string
	 */
	private static function get_feed_url( string $token ): string {
		unset( $token );

		$uploads = wp_upload_dir();

		return trailingslashit( $uploads['baseurl'] ) . self::FEED_DIR . '/' . self::FEED_FILE;
	}

	/**
	 * Sync feed generation schedule.
	 *
	 * @return void
	 */
	private static function sync_schedule(): void {
		$settings = self::get_settings();
		$schedule = self::sanitize_schedule( (string) $settings['schedule'] );
		$next     = wp_next_scheduled( self::CRON_HOOK );

		if ( 'off' === $schedule || empty( $settings['enabled'] ) ) {
			if ( false !== $next ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			wp_clear_scheduled_hook( self::BATCH_CRON_HOOK );
			return;
		}

		if ( false === $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $schedule, self::CRON_HOOK );
		}
	}

	/**
	 * Get schedule options.
	 *
	 * @return array<string, string>
	 */
	private static function get_schedule_options(): array {
		return array(
			'off'        => __( 'Off', 'devpsoft-fb-pixel-capi' ),
			'hourly'     => __( 'Hourly', 'devpsoft-fb-pixel-capi' ),
			'twicedaily' => __( 'Twice Daily', 'devpsoft-fb-pixel-capi' ),
			'daily'      => __( 'Daily (Recommended)', 'devpsoft-fb-pixel-capi' ),
		);
	}

	/**
	 * Sanitize a schedule value.
	 *
	 * @param string $schedule Raw schedule.
	 * @return string
	 */
	private static function sanitize_schedule( string $schedule ): string {
		return array_key_exists( $schedule, self::get_schedule_options() ) ? $schedule : 'off';
	}

	/**
	 * Generate a feed token.
	 *
	 * @return string
	 */
	private static function generate_token(): string {
		return wp_generate_password( 24, false, false );
	}

	/**
	 * Validate admin action.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return void
	 */
	private static function verify_admin_action( string $nonce_action ): void {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( $nonce_action );
	}

	/**
	 * Redirect back to feed page.
	 *
	 * @param string $status Status key.
	 * @return void
	 */
	private static function redirect_with_status( string $status ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => self::PAGE_SLUG,
					'dpfb_catalog_status' => sanitize_key( $status ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Sanitize a comma-separated ID list.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function sanitize_id_list( string $value ): string {
		return implode( ',', self::parse_id_list( $value ) );
	}

	/**
	 * Sanitize an optional catalog mapping value.
	 *
	 * @param string $value Raw mapping text.
	 * @return string
	 */
	private static function sanitize_mapping_text( string $value ): string {
		return substr( sanitize_text_field( wp_unslash( $value ) ), 0, 180 );
	}

	/**
	 * Sanitize an array of IDs.
	 *
	 * @param array<int|string, mixed> $values Raw IDs.
	 * @return array<int, int>
	 */
	private static function sanitize_id_array( array $values ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', $values ) ) ) );
	}

	/**
	 * Parse a comma-separated ID list.
	 *
	 * @param string $value Raw value.
	 * @return array<int, int>
	 */
	private static function parse_id_list( string $value ): array {
		$raw_ids = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		$ids     = array_map( 'absint', false === $raw_ids ? array() : $raw_ids );

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Get product category IDs.
	 *
	 * @param WC_Product $product Product object.
	 * @return array<int, int>
	 */
	private static function get_product_category_ids( WC_Product $product ): array {
		$post_id = $product instanceof WC_Product_Variation ? $product->get_parent_id() : $product->get_id();
		$terms   = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) );

		return is_wp_error( $terms ) ? array() : array_map( 'absint', $terms );
	}

	/**
	 * Get product image URL.
	 *
	 * @param WC_Product $product      Product object.
	 * @param WC_Product $base_product Parent/base product object.
	 * @return string
	 */
	private static function get_product_image_url( WC_Product $product, WC_Product $base_product ): string {
		$image_id = $product->get_image_id();
		if ( ! $image_id ) {
			$image_id = $base_product->get_image_id();
		}

		$url = $image_id ? wp_get_attachment_url( $image_id ) : '';

		return $url ? esc_url_raw( $url ) : '';
	}

	/**
	 * Get additional image URLs.
	 *
	 * @param WC_Product $product Product object.
	 * @return array<int, string>
	 */
	private static function get_additional_image_urls( WC_Product $product ): array {
		$urls = array();

		foreach ( array_slice( $product->get_gallery_image_ids(), 0, 10 ) as $image_id ) {
			$url = wp_get_attachment_url( absint( $image_id ) );
			if ( $url ) {
				$urls[] = esc_url_raw( $url );
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Get brand value.
	 *
	 * @param WC_Product $product      Product object.
	 * @param WC_Product $base_product Parent/base product object.
	 * @return string
	 */
	private static function get_brand( WC_Product $product, WC_Product $base_product ): string {
		$brand = self::get_meta_value( $product, array( '_brand', 'brand' ) );
		if ( '' === $brand ) {
			$brand = self::get_meta_value( $base_product, array( '_brand', 'brand' ) );
		}
		if ( '' === $brand && taxonomy_exists( 'product_brand' ) ) {
			$terms = wp_get_post_terms( $base_product->get_id(), 'product_brand', array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				$brand = (string) reset( $terms );
			}
		}

		return '' !== $brand ? self::clean_text( $brand ) : self::clean_text( get_bloginfo( 'name' ) );
	}

	/**
	 * Get first available product meta value.
	 *
	 * @param WC_Product         $product Product object.
	 * @param array<int, string> $keys    Meta keys.
	 * @return string
	 */
	private static function get_meta_value( WC_Product $product, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = $product->get_meta( $key, true );
			if ( '' !== $value ) {
				return self::clean_text( (string) $value );
			}
		}

		return '';
	}

	/**
	 * Get a product or variation attribute value for Meta variant fields.
	 *
	 * @param WC_Product         $product      Product object.
	 * @param WC_Product         $base_product Parent/base product object.
	 * @param array<int, string> $keys         Attribute keys to try.
	 * @return string
	 */
	private static function get_attribute_value( WC_Product $product, WC_Product $base_product, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = $product->get_attribute( $key );
			if ( '' === $value ) {
				$value = $base_product->get_attribute( $key );
			}
			if ( '' !== $value ) {
				return self::clean_text( (string) $value );
			}
		}

		return '';
	}

	/**
	 * Format product price for Meta feeds.
	 *
	 * @param float $price Price value.
	 * @return string
	 */
	private static function format_price( float $price ): string {
		if ( $price <= 0 ) {
			return '';
		}

		return number_format( $price, 2, '.', '' ) . ' ' . DPFB_Utils::get_currency();
	}

	/**
	 * Clean feed text.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function clean_text( string $text ): string {
		$text = wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, get_bloginfo( 'charset' ) ) );
		$text = preg_replace( '/\s+/', ' ', $text );

		return trim( (string) $text );
	}
}
