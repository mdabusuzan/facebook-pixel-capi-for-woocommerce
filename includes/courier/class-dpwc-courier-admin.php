<?php
/**
 * Order protection settings and administration.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order protection admin controller.
 */
final class DPWC_Courier_Admin {
	/**
	 * Admin page slug.
	 */
	private const PAGE_SLUG = 'dpwc-courier';

	/**
	 * Plugin admin page slug.
	 */
	private const PARENT_PAGE_SLUG = 'devpsoft-fb-pixel-capi';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 22 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'current_screen', array( __CLASS__, 'suppress_external_notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_dpwc_clear_intelligence_cache', array( __CLASS__, 'handle_clear_cache' ) );
	}

	/**
	 * Add plugin submenu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! DPFB_License_Manager::is_active() ) {
			return;
		}

		add_submenu_page(
			self::PARENT_PAGE_SLUG,
			__( 'Order Control', 'devpsoft-fb-pixel-capi' ),
			__( 'Order Control', 'devpsoft-fb-pixel-capi' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register module settings.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		register_setting(
			'dpwc_courier_settings_group',
			DPWC_Courier_Manager::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => DPWC_Courier_Manager::defaults(),
			)
		);
	}

	/**
	 * Keep the Order Control page focused by hiding unrelated admin notices.
	 *
	 * @param WP_Screen|mixed $screen Current admin screen.
	 * @return void
	 */
	public static function suppress_external_notices( $screen ): void {
		unset( $screen );

		$page = sanitize_key( (string) filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * Enqueue existing plugin admin styling.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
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

		wp_enqueue_script( 'jquery' );
		wp_add_inline_script(
			'jquery',
			'jQuery(function($){function rows(textarea){return String(textarea.val()||"").split(/\r?\n/).map(function(line){return $.trim(line);}).filter(Boolean);}function sync(textarea,values){textarea.val(values.join("\n"));}$(document).on("click",".dpwc-blocklist-delete",function(){var btn=$(this),item=btn.closest(".dpwc-blocklist-row"),card=btn.closest(".dpwc-blocklist-item"),textarea=card.find("textarea"),value=String(btn.data("value")||"");sync(textarea,rows(textarea).filter(function(line){return line!==value;}));item.remove();if(!card.find(".dpwc-blocklist-row").length){card.find(".dpwc-blocklist-empty").prop("hidden",false);}});$(document).on("click",".dpwc-blocklist-add",function(){var btn=$(this),card=btn.closest(".dpwc-blocklist-item"),input=card.find(".dpwc-blocklist-input"),textarea=card.find("textarea"),value=$.trim(input.val());if(input.prop("hidden")){input.prop("hidden",false).trigger("focus");return;}if(!value){input.trigger("focus");return;}var values=rows(textarea);if($.inArray(value,values)===-1){values.push(value);sync(textarea,values);card.find(".dpwc-blocklist-empty").prop("hidden",true);card.find(".dpwc-blocklist-rows").append($("<div/>",{"class":"dpwc-blocklist-row"}).append($("<input/>",{type:"checkbox","aria-label":value})).append($("<span/>").text(value)).append($("<button/>",{type:"button","class":"dpwc-blocklist-delete","data-value":value,"aria-label":"Remove block",text:"×"})));}input.val("").prop("hidden",true);});});'
		);
	}

	/**
	 * Sanitize module settings.
	 *
	 * Blank secret fields preserve the previously saved secret.
	 *
	 * @param mixed $input Raw settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ): array {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return DPWC_Courier_Manager::settings();
		}

		$input    = is_array( $input ) ? $input : array();
		$current  = DPWC_Courier_Manager::settings();
		$defaults = DPWC_Courier_Manager::defaults();
		$clean    = $current;

		$checkboxes = array(
			'enabled',
			'enable_history_verification',
			'enable_duplicate_check',
			'enable_courier_dispatch',
			'enable_block_list',
			'enable_phone_block',
			'enable_email_block',
			'enable_ip_block',
			'enable_invoice_print',
			'enable_steadfast',
			'enable_pathao',
			'enable_redx',
		);

		foreach ( $checkboxes as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}

		if ( array_key_exists( 'history_api_provider', $input ) ) {
			$history_provider              = sanitize_key( (string) $input['history_api_provider'] );
			$clean['history_api_provider'] = in_array( $history_provider, array( 'fraudbd', 'fraud_dot_bd', 'custom' ), true ) ? $history_provider : 'fraudbd';
		}

		$history_api_key = isset( $input['history_api_key'] ) ? trim( sanitize_text_field( (string) $input['history_api_key'] ) ) : '';
		if ( ! empty( $input['remove_history_api_key'] ) ) {
			$clean['history_api_key'] = '';
		} elseif ( '' !== $history_api_key ) {
			$clean['history_api_key'] = $history_api_key;
		}

		$history_api_secret = isset( $input['history_api_secret'] ) ? trim( sanitize_text_field( (string) $input['history_api_secret'] ) ) : '';
		if ( ! empty( $input['remove_history_api_secret'] ) ) {
			$clean['history_api_secret'] = '';
		} elseif ( '' !== $history_api_secret ) {
			$clean['history_api_secret'] = $history_api_secret;
		}

		if ( array_key_exists( 'history_custom_endpoint', $input ) ) {
			$endpoint                         = esc_url_raw( trim( (string) $input['history_custom_endpoint'] ) );
			$clean['history_custom_endpoint'] = 0 === strpos( strtolower( $endpoint ), 'https://' ) ? $endpoint : '';
		}

		foreach ( array( 'steadfast_api_key', 'steadfast_secret_key', 'pathao_client_id', 'pathao_client_secret', 'redx_api_token' ) as $secret_key ) {
			$value      = isset( $input[ $secret_key ] ) ? trim( sanitize_text_field( (string) $input[ $secret_key ] ) ) : '';
			$remove_key = 'remove_' . $secret_key;
			if ( ! empty( $input[ $remove_key ] ) ) {
				$clean[ $secret_key ] = '';
			} elseif ( '' !== $value ) {
				$clean[ $secret_key ] = $value;
			}
		}

		foreach ( array( 'pathao_store_id', 'pathao_city_id', 'pathao_zone_id', 'pathao_area_id' ) as $numeric_key ) {
			if ( array_key_exists( $numeric_key, $input ) ) {
				$clean[ $numeric_key ] = (string) absint( $input[ $numeric_key ] );
			}
		}

		if ( array_key_exists( 'pathao_base_url', $input ) ) {
			$pathao_base_url          = esc_url_raw( trim( (string) $input['pathao_base_url'] ) );
			$clean['pathao_base_url'] = 0 === strpos( strtolower( $pathao_base_url ), 'https://' ) ? untrailingslashit( $pathao_base_url ) : $defaults['pathao_base_url'];
		}

		if ( array_key_exists( 'redx_base_url', $input ) ) {
			$redx_base_url          = esc_url_raw( trim( (string) $input['redx_base_url'] ) );
			$clean['redx_base_url'] = 0 === strpos( strtolower( $redx_base_url ), 'https://' ) ? untrailingslashit( $redx_base_url ) : $defaults['redx_base_url'];
		}

		foreach ( array( 'invoice_logo_url', 'invoice_website_url' ) as $url_key ) {
			if ( array_key_exists( $url_key, $input ) ) {
				$url               = esc_url_raw( trim( (string) $input[ $url_key ] ) );
				$clean[ $url_key ] = '' === $url || 0 === strpos( strtolower( $url ), 'https://' ) ? $url : '';
			}
		}

		if ( array_key_exists( 'invoice_brand_color', $input ) ) {
			$color                        = sanitize_hex_color( (string) $input['invoice_brand_color'] );
			$clean['invoice_brand_color'] = $color ? $color : $defaults['invoice_brand_color'];
		}

		foreach ( array( 'invoice_store_name', 'invoice_phone', 'invoice_email', 'invoice_business_id', 'invoice_thank_you' ) as $text_key ) {
			if ( array_key_exists( $text_key, $input ) ) {
				$clean[ $text_key ] = sanitize_text_field( (string) $input[ $text_key ] );
			}
		}

		foreach ( array( 'invoice_address', 'invoice_return_policy' ) as $textarea_key ) {
			if ( array_key_exists( $textarea_key, $input ) ) {
				$clean[ $textarea_key ] = sanitize_textarea_field( (string) $input[ $textarea_key ] );
			}
		}

		$blocklist_types = array(
			'blocked_phones' => 'phone',
			'blocked_emails' => 'email',
			'blocked_ips'    => 'ip',
		);

		foreach ( $blocklist_types as $key => $type ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = self::sanitize_blocklist_values( $type, (string) $input[ $key ] );
			}
		}

		$obsolete_keys = array_diff( array_keys( $current ), array_keys( $defaults ) );
		foreach ( $obsolete_keys as $key ) {
			unset( $clean[ $key ] );
		}

		return $clean;
	}

	/**
	 * Sanitize and validate blocklist values.
	 *
	 * @param string $type Value type.
	 * @param string $raw  Raw newline list.
	 * @return string
	 */
	private static function sanitize_blocklist_values( string $type, string $raw ): string {
		$lines  = preg_split( '/\R+/', $raw );
		$values = array();

		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$value = trim( (string) $line );

			if ( 'phone' === $type ) {
				$value = preg_replace( '/[^\d+]+/', '', $value );
				$value = is_string( $value ) && preg_match( '/^\+?\d{7,15}$/', $value ) ? $value : '';
			} elseif ( 'email' === $type ) {
				$value = sanitize_email( $value );
				$value = is_email( $value ) ? strtolower( $value ) : '';
			} elseif ( 'ip' === $type ) {
				$value = self::sanitize_ip_or_cidr( $value );
			} else {
				$value = '';
			}

			if ( '' !== $value ) {
				$values[] = $value;
			}
		}

		return implode( "\n", array_values( array_unique( $values ) ) );
	}

	/**
	 * Validate an IPv4, IPv6, or CIDR value.
	 *
	 * @param string $value Raw IP.
	 * @return string
	 */
	private static function sanitize_ip_or_cidr( string $value ): string {
		$value = trim( $value );

		if ( false !== filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return $value;
		}

		if ( ! preg_match( '/^(.+)\/(\d{1,3})$/', $value, $matches ) ) {
			return '';
		}

		$ip     = trim( (string) $matches[1] );
		$prefix = absint( $matches[2] );

		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		$max_prefix = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? 32 : 128;

		return $prefix <= $max_prefix ? $ip . '/' . $prefix : '';
	}

	/**
	 * Render courier administration page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage courier settings.', 'devpsoft-fb-pixel-capi' ) );
		}

		$tab      = self::current_tab();
		$settings = DPWC_Courier_Manager::settings();
		?>
		<div class="wrap dpfb-admin-wrap dpwc-admin-wrap">
			<div class="dpfb-page-header">
				<div>
					<p class="dpfb-eyebrow"><?php esc_html_e( 'WooCommerce Protection', 'devpsoft-fb-pixel-capi' ); ?></p>
					<h1><?php esc_html_e( 'Order Control', 'devpsoft-fb-pixel-capi' ); ?></h1>
					<p><?php esc_html_e( 'Verify courier history, detect duplicates, and block configured customer identifiers.', 'devpsoft-fb-pixel-capi' ); ?></p>
				</div>
			</div>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Order protection sections', 'devpsoft-fb-pixel-capi' ); ?>">
				<?php foreach ( self::tabs() as $key => $label ) : ?>
					<a class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::tab_url( $key ) ); ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php self::render_notice(); ?>

			<?php
			switch ( $tab ) {
				case 'courier':
					self::render_courier_tab( $settings );
					break;
				case 'verification':
					self::render_verification_tab( $settings );
					break;
				case 'blocklist':
					self::render_blocklist_tab( $settings );
					break;
				case 'invoice':
					self::render_invoice_tab( $settings );
					break;
				default:
					self::render_settings_tab( $settings );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render core module settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_settings_tab( array $settings ): void {
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'dpwc_courier_settings_group' ); ?>
			<div class="dpfb-card">
				<h2><?php esc_html_e( 'Order Control Settings', 'devpsoft-fb-pixel-capi' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( 'enabled', __( 'Enable Order Control Module', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_history_verification', __( 'Enable Courier History Check', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_duplicate_check', __( 'Enable Duplicate Order Detector', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_courier_dispatch', __( 'Enable Send To Courier Buttons', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_block_list', __( 'Enable Block List Feature', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_phone_block', __( 'Enable Phone Number Block', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_email_block', __( 'Enable Email Block', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_ip_block', __( 'Enable IP Address Block', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::checkbox_row( 'enable_invoice_print', __( 'Enable Invoice Print', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
				</table>
			</div>
			<?php submit_button( __( 'Save Order Control Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render courier dispatch API settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_courier_tab( array $settings ): void {
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'dpwc_courier_settings_group' ); ?>
			<div class="dpfb-card">
				<h2><?php esc_html_e( 'Courier API', 'devpsoft-fb-pixel-capi' ); ?></h2>
				<p><?php esc_html_e( 'Configure official courier credentials for server-side order dispatch. API keys are never sent to the browser.', 'devpsoft-fb-pixel-capi' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( 'enable_courier_dispatch', __( 'Enable Send To Courier', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
				</table>
				<div class="dpwc-provider-grid">
					<section class="dpwc-provider-card">
						<h3><?php esc_html_e( 'Steadfast', 'devpsoft-fb-pixel-capi' ); ?></h3>
						<?php self::provider_checkbox( 'enable_steadfast', __( 'Enable Steadfast', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						<?php self::secret_field( 'steadfast_api_key', __( 'API Key', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						<?php self::secret_field( 'steadfast_secret_key', __( 'Secret Key', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					</section>
					<section class="dpwc-provider-card">
						<h3><?php esc_html_e( 'Pathao', 'devpsoft-fb-pixel-capi' ); ?></h3>
						<?php self::provider_checkbox( 'enable_pathao', __( 'Enable Pathao', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						<label><?php esc_html_e( 'API Base URL', 'devpsoft-fb-pixel-capi' ); ?></label>
						<input class="regular-text code" type="url" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[pathao_base_url]" value="<?php echo esc_attr( (string) $settings['pathao_base_url'] ); ?>">
						<?php self::secret_field( 'pathao_client_id', __( 'Client ID', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						<?php self::secret_field( 'pathao_client_secret', __( 'Client Secret', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						<label><?php esc_html_e( 'Store ID', 'devpsoft-fb-pixel-capi' ); ?></label>
						<input class="regular-text" type="number" min="0" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[pathao_store_id]" value="<?php echo esc_attr( (string) $settings['pathao_store_id'] ); ?>">
						<label><?php esc_html_e( 'Default City ID', 'devpsoft-fb-pixel-capi' ); ?></label>
						<input class="regular-text" type="number" min="0" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[pathao_city_id]" value="<?php echo esc_attr( (string) $settings['pathao_city_id'] ); ?>">
						<label><?php esc_html_e( 'Default Zone ID', 'devpsoft-fb-pixel-capi' ); ?></label>
						<input class="regular-text" type="number" min="0" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[pathao_zone_id]" value="<?php echo esc_attr( (string) $settings['pathao_zone_id'] ); ?>">
						<label><?php esc_html_e( 'Default Area ID', 'devpsoft-fb-pixel-capi' ); ?></label>
						<input class="regular-text" type="number" min="0" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[pathao_area_id]" value="<?php echo esc_attr( (string) $settings['pathao_area_id'] ); ?>">
					</section>
					<section class="dpwc-provider-card">
						<h3><?php esc_html_e( 'RedX', 'devpsoft-fb-pixel-capi' ); ?></h3>
						<?php self::provider_checkbox( 'enable_redx', __( 'Enable RedX', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						<label><?php esc_html_e( 'API Base URL', 'devpsoft-fb-pixel-capi' ); ?></label>
						<input class="regular-text code" type="url" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[redx_base_url]" value="<?php echo esc_attr( (string) $settings['redx_base_url'] ); ?>">
						<?php self::secret_field( 'redx_api_token', __( 'API Key / Token', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					</section>
				</div>
			</div>
			<?php submit_button( __( 'Save Courier API Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render courier history verification settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_verification_tab( array $settings ): void {
		$provider = sanitize_key( (string) ( $settings['history_api_provider'] ?? 'fraudbd' ) );
		$provider = in_array( $provider, array( 'fraudbd', 'fraud_dot_bd', 'custom' ), true ) ? $provider : 'fraudbd';
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'dpwc_courier_settings_group' ); ?>
			<div class="dpfb-card dpwc-history-settings">
				<h2><?php esc_html_e( 'Courier History Verification', 'devpsoft-fb-pixel-capi' ); ?></h2>
				<p><?php esc_html_e( 'Configure an authorized third-party API before checking customer courier history from an order.', 'devpsoft-fb-pixel-capi' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( 'enable_history_verification', __( 'Enable Courier History Check', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<tr>
						<th scope="row"><label for="dpwc-history-api-provider"><?php esc_html_e( 'API Provider', 'devpsoft-fb-pixel-capi' ); ?></label></th>
						<td>
							<select id="dpwc-history-api-provider" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[history_api_provider]">
								<option value="fraudbd" <?php selected( $provider, 'fraudbd' ); ?>>FraudBD</option>
								<option value="fraud_dot_bd" <?php selected( $provider, 'fraud_dot_bd' ); ?>>Fraud.bd</option>
								<option value="custom" <?php selected( $provider, 'custom' ); ?>><?php esc_html_e( 'Custom API', 'devpsoft-fb-pixel-capi' ); ?></option>
							</select>
							<p class="description" data-dpwc-provider-description="fraudbd" <?php echo 'fraudbd' === $provider ? '' : 'hidden'; ?>>
								<?php esc_html_e( 'FraudBD requires an API Key. Create and manage your account only at:', 'devpsoft-fb-pixel-capi' ); ?>
								<a href="https://fraudbd.com/" target="_blank" rel="noopener noreferrer">https://fraudbd.com/</a>
							</p>
							<p class="description" data-dpwc-provider-description="fraud_dot_bd" <?php echo 'fraud_dot_bd' === $provider ? '' : 'hidden'; ?>>
								<?php esc_html_e( 'Fraud.bd requires a Public API Key and Secret Key. Create and manage your account only at:', 'devpsoft-fb-pixel-capi' ); ?>
								<a href="https://www.fraud.bd" target="_blank" rel="noopener noreferrer">https://www.fraud.bd</a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dpwc-history-api-key"><?php esc_html_e( 'API Key', 'devpsoft-fb-pixel-capi' ); ?></label></th>
						<td>
							<input id="dpwc-history-api-key" class="regular-text" type="password" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[history_api_key]" value="" placeholder="<?php echo ! empty( $settings['history_api_key'] ) ? '************' : ''; ?>" autocomplete="new-password">
							<?php if ( ! empty( $settings['history_api_key'] ) ) : ?>
								<p class="description"><?php esc_html_e( 'API key is saved. It is never displayed or sent to the browser.', 'devpsoft-fb-pixel-capi' ); ?></p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[remove_history_api_key]" value="1">
									<?php esc_html_e( 'Remove saved API Key', 'devpsoft-fb-pixel-capi' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
					<tr data-dpwc-fraud-dot-bd-secret <?php echo 'fraud_dot_bd' === $provider ? '' : 'hidden'; ?>>
						<th scope="row"><label for="dpwc-history-api-secret"><?php esc_html_e( 'Secret Key', 'devpsoft-fb-pixel-capi' ); ?></label></th>
						<td>
							<input id="dpwc-history-api-secret" class="regular-text" type="password" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[history_api_secret]" value="" placeholder="<?php echo ! empty( $settings['history_api_secret'] ) ? '************' : ''; ?>" autocomplete="new-password">
							<?php if ( ! empty( $settings['history_api_secret'] ) ) : ?>
								<p class="description"><?php esc_html_e( 'Secret key is saved. It is never displayed or sent to the browser.', 'devpsoft-fb-pixel-capi' ); ?></p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[remove_history_api_secret]" value="1">
									<?php esc_html_e( 'Remove saved Secret Key', 'devpsoft-fb-pixel-capi' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
					<tr data-dpwc-custom-endpoint <?php echo 'custom' === $provider ? '' : 'hidden'; ?>>
						<th scope="row"><label for="dpwc-history-custom-endpoint"><?php esc_html_e( 'Custom API Endpoint', 'devpsoft-fb-pixel-capi' ); ?></label></th>
						<td>
							<input id="dpwc-history-custom-endpoint" class="regular-text code" type="url" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[history_custom_endpoint]" value="<?php echo esc_attr( (string) ( $settings['history_custom_endpoint'] ?? '' ) ); ?>" placeholder="https://example.com/courier-history">
							<p class="description"><?php esc_html_e( 'Must accept a JSON POST with a phone field and return delivered, cancelled, and returned integer fields. Bearer authentication is used.', 'devpsoft-fb-pixel-capi' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
			<?php submit_button( __( 'Save Verification Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render block list settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_blocklist_tab( array $settings ): void {
		?>
		<style>
			.dpwc-admin-wrap .dpwc-blocklist-card{max-width:1080px!important;padding:20px!important;border:1px solid #e5e7eb!important;border-radius:18px!important;background:#f8fafc!important}
			.dpwc-admin-wrap .nav-tab-wrapper{margin-bottom:24px!important}
			.dpwc-admin-wrap .dpwc-blocklist-head{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:18px!important;margin:0 0 18px!important;padding:0!important;border:0!important}
			.dpwc-admin-wrap .dpwc-blocklist-grid,.dpwc-admin-wrap .dpwc-blocklist-listbox{display:block!important}
			.dpwc-admin-wrap .dpwc-blocklist-listbox{overflow:hidden!important;border:1px solid #e5e7eb!important;border-radius:18px!important;background:#fff!important;box-shadow:0 10px 24px rgba(15,23,42,.04)!important}
			.dpwc-admin-wrap .dpwc-blocklist-item{display:block!important;margin:0!important;padding:0!important;overflow:hidden!important;border:0!important;border-radius:0!important;background:#fff!important;box-shadow:none!important}
			.dpwc-admin-wrap .dpwc-blocklist-item:not(:last-child){border-bottom:1px solid #e5e7eb!important}
			.dpwc-admin-wrap .dpwc-blocklist-item__head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:16px!important;padding:16px 20px!important;border-bottom:1px solid #e5e7eb!important;background:#fbfdff!important}
			.dpwc-admin-wrap .dpwc-blocklist-title{display:inline-flex!important;align-items:center!important;gap:10px!important;margin:0!important;color:#0f172a!important;font-size:15px!important;font-weight:800!important}
			.dpwc-admin-wrap .dpwc-blocklist-title input[type="checkbox"],.dpwc-admin-wrap .dpwc-blocklist-row input[type="checkbox"]{width:18px!important;height:18px!important;margin:0!important;border-color:#d1d5db!important;border-radius:4px!important}
			.dpwc-admin-wrap .dpwc-blocklist-add{color:#4f46e5!important;font-size:13px!important;font-weight:800!important;text-decoration:none!important}
			.dpwc-admin-wrap .dpwc-blocklist-rows{display:block!important;max-height:320px!important;overflow:auto!important}
			.dpwc-admin-wrap .dpwc-blocklist-row{display:grid!important;grid-template-columns:22px minmax(0,1fr) 34px!important;align-items:center!important;gap:12px!important;min-height:50px!important;padding:10px 20px!important;border-bottom:1px solid #eef2f7!important;background:#fff!important}
			.dpwc-admin-wrap .dpwc-blocklist-row:hover{background:#f8fafc!important}
			.dpwc-admin-wrap .dpwc-blocklist-row span{overflow:hidden!important;color:#111827!important;font-size:14px!important;font-weight:600!important;text-overflow:ellipsis!important;white-space:nowrap!important}
			.dpwc-admin-wrap .dpwc-blocklist-delete{display:inline-grid!important;place-items:center!important;width:32px!important;height:32px!important;margin-left:auto!important;padding:0!important;border:0!important;border-radius:8px!important;background:transparent!important;color:#dc2626!important;font-size:22px!important;font-weight:700!important;line-height:1!important;cursor:pointer!important}
			.dpwc-admin-wrap .dpwc-blocklist-delete:hover,.dpwc-admin-wrap .dpwc-blocklist-delete:focus{background:#fef2f2!important;color:#b91c1c!important}
			.dpwc-admin-wrap .dpwc-blocklist-empty{margin:0!important;padding:16px 20px!important;border:0!important;color:#6b7280!important;background:#fff!important;font-size:13px!important}
			.dpwc-admin-wrap .dpwc-blocklist-input{width:100%!important;max-width:none!important;min-height:42px!important;padding:9px 20px!important;border:0!important;border-top:1px solid #e5e7eb!important;border-radius:0!important;background:#f9fafb!important;box-shadow:none!important}
			.dpwc-admin-wrap .dpwc-blocklist-input[hidden],.dpwc-admin-wrap .dpwc-blocklist-storage{display:none!important}
		</style>
		<form method="post" action="options.php">
			<?php settings_fields( 'dpwc_courier_settings_group' ); ?>
			<div class="dpfb-card dpwc-blocklist-card">
				<div class="dpwc-blocklist-head">
					<div>
						<h2><?php esc_html_e( 'Block List', 'devpsoft-fb-pixel-capi' ); ?></h2>
						<p><?php esc_html_e( 'Control risky phone, email, and IP access with compact newline lists.', 'devpsoft-fb-pixel-capi' ); ?></p>
					</div>
					<div class="dpwc-blocklist-switches">
						<?php self::compact_checkbox( 'enable_block_list', __( 'Module', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					</div>
				</div>
				<div class="dpwc-blocklist-listbox">
					<?php self::blocklist_card( 'blocked_phones', 'enable_phone_block', __( 'Blocked Phones', 'devpsoft-fb-pixel-capi' ), __( '+ Add phone block', 'devpsoft-fb-pixel-capi' ), 'phone', $settings ); ?>
					<?php self::blocklist_card( 'blocked_emails', 'enable_email_block', __( 'Blocked Emails', 'devpsoft-fb-pixel-capi' ), __( '+ Add email block', 'devpsoft-fb-pixel-capi' ), 'email', $settings ); ?>
					<?php self::blocklist_card( 'blocked_ips', 'enable_ip_block', __( 'Blocked IPs', 'devpsoft-fb-pixel-capi' ), __( '+ Add IP block', 'devpsoft-fb-pixel-capi' ), 'ip', $settings ); ?>
				</div>
			</div>
			<?php submit_button( __( 'Save Block List Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render invoice settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function render_invoice_tab( array $settings ): void {
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'dpwc_courier_settings_group' ); ?>
			<div class="dpfb-card">
				<h2><?php esc_html_e( 'Invoice', 'devpsoft-fb-pixel-capi' ); ?></h2>
				<p><?php esc_html_e( 'Enable a secure invoice print action in the WooCommerce orders table.', 'devpsoft-fb-pixel-capi' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( 'enable_invoice_print', __( 'Enable Invoice Print', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::text_row( 'invoice_logo_url', __( 'Logo URL', 'devpsoft-fb-pixel-capi' ), $settings, 'url' ); ?>
					<?php self::text_row( 'invoice_brand_color', __( 'Brand Header Color', 'devpsoft-fb-pixel-capi' ), $settings, 'color' ); ?>
					<?php self::text_row( 'invoice_store_name', __( 'Store Name', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::text_row( 'invoice_website_url', __( 'Website URL', 'devpsoft-fb-pixel-capi' ), $settings, 'url' ); ?>
					<?php self::text_row( 'invoice_phone', __( 'Phone / WhatsApp', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::text_row( 'invoice_email', __( 'Email', 'devpsoft-fb-pixel-capi' ), $settings, 'email' ); ?>
					<?php self::textarea_row( 'invoice_address', __( 'Address', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::text_row( 'invoice_business_id', __( 'BIN / TIN / Trade License', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::textarea_row( 'invoice_return_policy', __( 'Return / Exchange Policy', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
					<?php self::text_row( 'invoice_thank_you', __( 'Thank You Note', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
				</table>
			</div>
			<?php submit_button( __( 'Save Invoice Settings', 'devpsoft-fb-pixel-capi' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Render maintenance tools.
	 *
	 * @return void
	 */
	private static function render_tools_tab(): void {
		?>
		<div class="dpfb-card">
			<h2><?php esc_html_e( 'Tools', 'devpsoft-fb-pixel-capi' ); ?></h2>
			<p><?php esc_html_e( 'Clear cached duplicate-order matches after importing or correcting orders.', 'devpsoft-fb-pixel-capi' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="dpwc_clear_intelligence_cache">
				<?php wp_nonce_field( 'dpwc_clear_intelligence_cache' ); ?>
				<?php submit_button( __( 'Clear Intelligence Cache', 'devpsoft-fb-pixel-capi' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Clear module transients.
	 *
	 * @return void
	 */
	public static function handle_clear_cache(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to clear courier caches.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpwc_clear_intelligence_cache' );
		DPWC_Order_Intelligence::clear_all_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => self::PAGE_SLUG,
					'tab'          => 'tools',
					'dpwc_status'  => 'success',
					'dpwc_message' => __( 'Intelligence cache cleared.', 'devpsoft-fb-pixel-capi' ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render a checkbox row.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function checkbox_row( string $key, string $label, array $settings ): void {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label class="dpfb-toggle">
					<input type="hidden" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="0">
					<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?>>
					<span aria-hidden="true"></span>
				</label>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render a compact provider checkbox inside a card.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $label    Field label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function provider_checkbox( string $key, string $label, array $settings ): void {
		?>
		<label class="dpwc-provider-toggle">
			<input type="hidden" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="0">
			<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?>>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	/**
	 * Render a compact checkbox.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function compact_checkbox( string $key, string $label, array $settings ): void {
		?>
		<label class="dpwc-compact-toggle">
			<input type="hidden" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="0">
			<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?>>
			<span><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * Render a compact blocklist card.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $toggle   Toggle setting key.
	 * @param string               $label    Label.
	 * @param string               $button   Add button label.
	 * @param string               $type     Entry type.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function blocklist_card( string $key, string $toggle, string $label, string $button, string $type, array $settings ): void {
		$raw_values = preg_split( '/\R+/', (string) ( $settings[ $key ] ?? '' ) );
		$values     = array_values(
			array_filter(
				array_map( 'trim', is_array( $raw_values ) ? $raw_values : array() )
			)
		);
		?>
		<section class="dpwc-blocklist-item" data-block-type="<?php echo esc_attr( $type ); ?>">
			<div class="dpwc-blocklist-item__head">
				<label class="dpwc-blocklist-title" for="dpwc-toggle-<?php echo esc_attr( $toggle ); ?>">
					<input id="dpwc-toggle-<?php echo esc_attr( $toggle ); ?>" type="hidden" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $toggle ); ?>]" value="0">
					<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $toggle ); ?>]" value="1" <?php checked( ! empty( $settings[ $toggle ] ) ); ?>>
					<strong><?php echo esc_html( $label ); ?></strong>
					<span title="<?php esc_attr_e( 'Block matching checkout access.', 'devpsoft-fb-pixel-capi' ); ?>">ⓘ</span>
				</label>
				<button type="button" class="button-link dpwc-blocklist-add"><?php echo esc_html( $button ); ?></button>
			</div>
			<div class="dpwc-blocklist-rows">
				<p class="dpwc-blocklist-empty" <?php echo empty( $values ) ? '' : 'hidden'; ?>><?php esc_html_e( 'No blocked entries found.', 'devpsoft-fb-pixel-capi' ); ?></p>
				<?php foreach ( $values as $value ) : ?>
					<div class="dpwc-blocklist-row">
						<input type="checkbox" aria-label="<?php echo esc_attr( $value ); ?>">
						<span><?php echo esc_html( $value ); ?></span>
						<button type="button" class="dpwc-blocklist-delete" data-value="<?php echo esc_attr( $value ); ?>" aria-label="<?php esc_attr_e( 'Remove block', 'devpsoft-fb-pixel-capi' ); ?>">×</button>
					</div>
				<?php endforeach; ?>
			</div>
			<input class="regular-text dpwc-blocklist-input" type="text" placeholder="<?php esc_attr_e( 'Enter value, then click Add again', 'devpsoft-fb-pixel-capi' ); ?>" hidden>
			<textarea id="dpwc-<?php echo esc_attr( $key ); ?>" class="dpwc-blocklist-storage" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" hidden aria-hidden="true"><?php echo esc_textarea( (string) ( $settings[ $key ] ?? '' ) ); ?></textarea>
		</section>
		<?php
	}

	/**
	 * Render a text input row.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $type     Input type.
	 * @return void
	 */
	private static function text_row( string $key, string $label, array $settings, string $type = 'text' ): void {
		?>
		<tr>
			<th scope="row"><label for="dpwc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input id="dpwc-<?php echo esc_attr( $key ); ?>" class="regular-text" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) ( $settings[ $key ] ?? '' ) ); ?>">
			</td>
		</tr>
		<?php
	}

	/**
	 * Render a textarea row.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function textarea_row( string $key, string $label, array $settings ): void {
		?>
		<tr>
			<th scope="row"><label for="dpwc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<textarea id="dpwc-<?php echo esc_attr( $key ); ?>" class="large-text" rows="4" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( (string) ( $settings[ $key ] ?? '' ) ); ?></textarea>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render a masked secret field that preserves saved values when blank.
	 *
	 * @param string               $key      Setting key.
	 * @param string               $label    Field label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private static function secret_field( string $key, string $label, array $settings ): void {
		$has_value = ! empty( $settings[ $key ] );
		?>
		<label><?php echo esc_html( $label ); ?></label>
		<input class="regular-text" type="password" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="" placeholder="<?php echo $has_value ? '************' : ''; ?>" autocomplete="new-password">
		<?php if ( $has_value ) : ?>
			<p class="description"><?php esc_html_e( 'Saved - leave blank to keep.', 'devpsoft-fb-pixel-capi' ); ?></p>
			<label class="dpwc-remove-secret">
				<input type="checkbox" name="<?php echo esc_attr( DPWC_Courier_Manager::OPTION_NAME ); ?>[remove_<?php echo esc_attr( $key ); ?>]" value="1">
				<?php esc_html_e( 'Remove saved value', 'devpsoft-fb-pixel-capi' ); ?>
			</label>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render an admin result notice.
	 *
	 * @return void
	 */
	private static function render_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice parameters.
		$status  = isset( $_GET['dpwc_status'] ) ? sanitize_key( wp_unslash( $_GET['dpwc_status'] ) ) : '';
		$message = isset( $_GET['dpwc_message'] ) ? sanitize_text_field( wp_unslash( $_GET['dpwc_message'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $message || ! in_array( $status, array( 'success', 'error' ), true ) ) {
			return;
		}
		?>
		<div class="notice notice-<?php echo esc_attr( $status ); ?> is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
		<?php
	}

	/**
	 * Get available page tabs.
	 *
	 * @return array<string, string>
	 */
	private static function tabs(): array {
		return array(
			'settings'     => __( 'Settings', 'devpsoft-fb-pixel-capi' ),
			'courier'      => __( 'Courier API', 'devpsoft-fb-pixel-capi' ),
			'verification' => __( 'History Verification', 'devpsoft-fb-pixel-capi' ),
			'blocklist'    => __( 'Block List', 'devpsoft-fb-pixel-capi' ),
			'invoice'      => __( 'Invoice', 'devpsoft-fb-pixel-capi' ),
		);
	}

	/**
	 * Resolve current tab.
	 *
	 * @return string
	 */
	private static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation parameter.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';

		return array_key_exists( $tab, self::tabs() ) ? $tab : 'settings';
	}

	/**
	 * Build a tab URL.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private static function tab_url( string $tab ): string {
		return add_query_arg(
			array(
				'page' => self::PAGE_SLUG,
				'tab'  => sanitize_key( $tab ),
			),
			admin_url( 'admin.php' )
		);
	}
}
