<?php
/**
 * Admin settings and UI screens.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.PHP.YodaConditions

/**
 * Admin settings controller.
 */
class DPFB_Admin_Settings {
	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	private const PAGE_SLUG = 'devpsoft-fb-pixel-capi';

	/**
	 * License page slug.
	 *
	 * @var string
	 */
	private const LICENSE_PAGE_SLUG = 'devpsoft-fb-pixel-capi-license';

	/**
	 * Bootstrap admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'current_screen', array( __CLASS__, 'suppress_external_notices' ) );
		add_action( 'admin_head', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'all_admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'network_admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'user_admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_dpfb_clear_logs', array( __CLASS__, 'handle_clear_logs' ) );
		add_action( 'admin_post_dpfb_reset_tracking_cache', array( __CLASS__, 'handle_reset_tracking_cache' ) );
		add_action( 'admin_post_dpfb_process_queue', array( __CLASS__, 'handle_process_queue' ) );
		add_action( 'admin_head', array( __CLASS__, 'output_menu_icon_css' ) );
	}

	/**
	 * Register admin menu entry.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'Facebook Pixel & CAPI for WooCommerce', 'devpsoft-fb-pixel-capi' ),
			__( 'FB Pixel & CAPI', 'devpsoft-fb-pixel-capi' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'none',
			55.45
		);

		if ( ! DPFB_License_Manager::is_active() ) {
			remove_submenu_page( self::PAGE_SLUG, self::PAGE_SLUG );
			return;
		}

		remove_submenu_page( self::PAGE_SLUG, self::PAGE_SLUG );
		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Facebook Pixel & CAPI for WooCommerce', 'devpsoft-fb-pixel-capi' ),
			__( 'FB Pixel & CAPI', 'devpsoft-fb-pixel-capi' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Output admin menu icon CSS.
	 *
	 * @return void
	 */
	public static function output_menu_icon_css(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$icon_path = DPFB_PLUGIN_DIR . 'assets/images/devpsoft-menu-icon.svg';
		$icon_ver  = file_exists( $icon_path ) ? (string) filemtime( $icon_path ) : DPFB_VERSION;
		$icon_url  = add_query_arg( 'ver', $icon_ver, DPFB_PLUGIN_URL . 'assets/images/devpsoft-menu-icon.svg' );
		$page_id   = 'toplevel_page_' . self::PAGE_SLUG;
		?>
		<style id="dpfb-menu-icon-css">
			#<?php echo esc_attr( $page_id ); ?> div.wp-menu-image {
				background: none;
				width: 32px;
			}

			#<?php echo esc_attr( $page_id ); ?> div.wp-menu-image:before {
				content: "\f304";
				display: block;
				width: 20px;
				height: 20px;
				margin: 0 0 0 5px;
				padding: 7px 0;
				color: #a7aaad;
				font-family: dashicons;
				font-size: 20px;
				font-weight: 400;
				line-height: 1;
				text-align: center;
			}

			#<?php echo esc_attr( $page_id ); ?>.current div.wp-menu-image,
			#<?php echo esc_attr( $page_id ); ?>.wp-has-current-submenu div.wp-menu-image,
			#<?php echo esc_attr( $page_id ); ?>.wp-menu-open div.wp-menu-image,
			#<?php echo esc_attr( $page_id ); ?>:hover div.wp-menu-image {
				background: none;
			}

			#<?php echo esc_attr( $page_id ); ?>.current div.wp-menu-image:before,
			#<?php echo esc_attr( $page_id ); ?>.wp-has-current-submenu div.wp-menu-image:before,
			#<?php echo esc_attr( $page_id ); ?>.wp-menu-open div.wp-menu-image:before,
			#<?php echo esc_attr( $page_id ); ?>:hover div.wp-menu-image:before {
				color: #ffffff;
			}

			#<?php echo esc_attr( $page_id ); ?> .wp-menu-name {
				padding-left: 32px;
				white-space: nowrap;
			}

			#<?php echo esc_attr( $page_id ); ?> .wp-submenu a {
				font-family: "Segoe UI", Roboto, Arial, sans-serif;
				font-size: 13px;
				font-weight: 500;
				letter-spacing: 0.005em;
			}

			#<?php echo esc_attr( $page_id ); ?> .wp-submenu li.current a,
			#<?php echo esc_attr( $page_id ); ?> .wp-submenu a:focus,
			#<?php echo esc_attr( $page_id ); ?> .wp-submenu a:hover {
				font-weight: 700;
			}
		</style>
		<?php
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		$allowed_hooks = array(
			'toplevel_page_' . self::PAGE_SLUG,
			self::PAGE_SLUG . '_page_' . self::LICENSE_PAGE_SLUG,
			'woocommerce_page_devpsoft-fb-pixel-capi-incomplete-orders',
		);
		$page          = sanitize_key( (string) filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		if ( ! in_array( $hook, $allowed_hooks, true ) && ! in_array( $page, array( self::LICENSE_PAGE_SLUG, 'devpsoft-fb-pixel-capi-incomplete-orders' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'dpfb-admin',
			DPFB_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			DPFB_VERSION
		);

		wp_register_script( 'dpfb-admin-ui', '', array(), DPFB_VERSION, true );
		wp_enqueue_script( 'dpfb-admin-ui' );
		wp_add_inline_script( 'dpfb-admin-ui', self::get_notice_suppression_script() );
		wp_add_inline_script( 'dpfb-admin-ui', self::get_navigation_state_script() );
		wp_add_inline_script( 'dpfb-admin-ui', self::get_tracking_cache_reset_script() );
		wp_add_inline_script( 'dpfb-admin-ui', self::get_bulk_select_script() );
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		register_setting( 'dpfb_settings_group', 'dpfb_settings', array( __CLASS__, 'sanitize_settings' ) );
	}

	/**
	 * Resolve CAPI requirements.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return array<string, bool>
	 */
	protected static function get_capi_requirements( array $settings ): array {

		return array(
			'enabled'              => ! empty( $settings['enable_capi'] ),
			'has_pixel_id'         => ! empty( $settings['pixel_id'] ),
			'has_access_token'     => ! empty( $settings['access_token'] ),
			'missing_pixel_id'     => empty( $settings['pixel_id'] ),
			'missing_access_token' => empty( $settings['access_token'] ),
		);
	}

	/**
	 * Build CAPI gate message.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return string
	 */
	protected static function get_capi_gate_message( array $settings ): string {
		$requirements = self::get_capi_requirements( $settings );
		if ( ! $requirements['enabled'] ) {
			return '';
		}

		$missing = array();

		if ( $requirements['missing_pixel_id'] ) {
			$missing[] = __( 'Pixel ID', 'devpsoft-fb-pixel-capi' );
		}

		if ( $requirements['missing_access_token'] ) {
			$missing[] = __( 'Access Token', 'devpsoft-fb-pixel-capi' );
		}

		if ( empty( $missing ) ) {
			return '';
		}

		return sprintf(
			/* translators: %s: missing CAPI requirements */
			__( 'Conversion API is enabled, but server-side events cannot be sent until these fields are added: %s.', 'devpsoft-fb-pixel-capi' ),
			implode( ', ', $missing )
		);
	}

	/**
	 * Build navigation state script.
	 *
	 * @return string
	 */
	public static function get_navigation_state_script(): string {
		return <<<'JS'
(function(){
    if (!document.body || !document.body.classList.contains('toplevel_page_devpsoft-fb-pixel-capi')) {
        return;
    }

    var nav = document.querySelector('.dpfb-nav');
    if (!nav) {
        return;
    }

    var links = Array.prototype.slice.call(nav.querySelectorAll('a[href^="#"]'));
    if (!links.length) {
        return;
    }

    var sections = links.map(function(link){
        var id = link.getAttribute('href');
        return id ? document.querySelector(id) : null;
    }).filter(Boolean);

    function setActiveById(id) {
        links.forEach(function(link){
            var active = link.getAttribute('href') === '#' + id;
            link.classList.toggle('is-active', active);
            if (active) {
                link.setAttribute('aria-current', 'true');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    function updateFromScroll() {
        var current = sections[0] ? sections[0].id : '';
        var offset = 150;
        sections.forEach(function(section){
            if (section.getBoundingClientRect().top - offset <= 0) {
                current = section.id;
            }
        });
        if (current) {
            setActiveById(current);
        }
    }

    links.forEach(function(link){
        link.addEventListener('click', function(){
            var id = this.getAttribute('href').replace('#', '');
            setActiveById(id);
        });
    });

    window.addEventListener('scroll', updateFromScroll, { passive: true });
    window.addEventListener('hashchange', updateFromScroll);
    updateFromScroll();
})();
JS;
	}

	/**
	 * Build tracking cache reset browser cleanup script.
	 *
	 * @return string
	 */
	public static function get_tracking_cache_reset_script(): string {
		return <<<'JS'
(function(){
    if (!document.body || !document.body.classList.contains('toplevel_page_devpsoft-fb-pixel-capi')) {
        return;
    }

    var form = document.getElementById('dpfb-reset-tracking-cache-form');
    if (!form) {
        return;
    }

    var storageKeys = [
        'dpfb_pending_events',
        'dpfb_fbc',
        'dpfb_advanced_user_data',
        'dpfb_pending_addtocart_payload',
        'dpfb_pending_addtocart_context',
        'dpfb_pending_removefromcart_payload',
        'dpfb_last_viewcontent_payload',
        'dpfb_registration_user_data',
        'dpfb_registration_event_data',
        'dpfb_sent_addtocart_ids',
        'dpfb_sent_purchase_ids',
        'dpfb_sent_login_ids'
    ];

    function removeFromStorage(storage) {
        if (!storage) {
            return;
        }

        storageKeys.forEach(function(key){
            try {
                storage.removeItem(key);
            } catch (error) {}
        });
    }

    form.addEventListener('submit', function(){
        removeFromStorage(window.localStorage);
        removeFromStorage(window.sessionStorage);
    });
})();
JS;
	}

	/**
	 * Suppress external notices on plugin screen.
	 *
	 * @param mixed $screen Current screen or hook suffix.
	 * @return void
	 */
	public static function suppress_external_notices( $screen = null ): void {
		if ( ! $screen instanceof WP_Screen && function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
		}

		$page = '';
		if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen detection.
			$page = sanitize_key( wp_unslash( (string) $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen detection.
		}

		$is_plugin_screen = is_object( $screen )
			&& ! empty( $screen->id )
			&& 'toplevel_page_' . self::PAGE_SLUG === $screen->id;

		$is_license_screen = self::LICENSE_PAGE_SLUG === $page;

		if ( ! $is_plugin_screen && ! $is_license_screen ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Build notice suppression script.
	 *
	 * @return string
	 */
	public static function get_notice_suppression_script(): string {
		return <<<'JS'
(function(){
    var params = new URLSearchParams(window.location.search || '');
    var page = params.get('page') || '';
    var isDevpsoftScreen = document.body
        && (
            document.body.classList.contains('toplevel_page_devpsoft-fb-pixel-capi')
            || page === 'devpsoft-fb-pixel-capi'
            || page === 'devpsoft-fb-pixel-capi-license'
        );

    if (!isDevpsoftScreen) {
        return;
    }

    function hideNoticeElement(element) {
        if (!element || element.nodeType !== 1) {
            return;
        }

        if (!element.matches('.notice, .updated, .error, .update-nag')) {
            return;
        }

        if (element.classList.contains('dpfb-admin-allow-notice')) {
            return;
        }

        element.style.display = 'none';
    }

    function scan(root) {
        if (!root || root.nodeType !== 1) {
            return;
        }

        hideNoticeElement(root);

        var notices = root.querySelectorAll('.notice, .updated, .error, .update-nag');
        notices.forEach(hideNoticeElement);
    }

    var container = document.getElementById('wpbody-content');
    if (!container) {
        return;
    }

    scan(container);

    var observer = new MutationObserver(function(mutations){
        mutations.forEach(function(mutation){
            mutation.addedNodes.forEach(function(node){
                if (node && node.nodeType === 1) {
                    scan(node);
                }
            });
        });
    });

    observer.observe(container, { childList: true, subtree: true });
})();
JS;
	}

	/**
	 * Build incomplete order bulk select script.
	 *
	 * @return string
	 */
	public static function get_bulk_select_script(): string {
		return <<<'JS'
(function(){
    var params = new URLSearchParams(window.location.search || '');
    if (!document.body || params.get('page') !== 'devpsoft-fb-pixel-capi-incomplete-orders') {
        return;
    }

    document.addEventListener('change', function(event){
        var target = event.target;
        if (!target || !target.classList || !target.classList.contains('dpfb-select-all-leads')) {
            return;
        }

        var table = target.closest('table');
        if (!table) {
            return;
        }

        table.querySelectorAll('tbody input[name="lead_ids[]"]').forEach(function(checkbox){
            checkbox.checked = target.checked;
        });
    });
})();
JS;
	}

	/**
	 * Sanitize settings payload.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( array $input ): array {
		if ( ! DPFB_License_Manager::is_active() ) {
			add_settings_error(
				'dpfb_settings',
				'dpfb_license_locked',
				DPFB_License_Manager::get_lock_message(),
				'error'
			);

			return DPFB_Utils::get_settings();
		}

		$defaults = DPFB_Utils::get_default_settings();
		$current  = DPFB_Utils::get_settings();
		$clean    = wp_parse_args( $current, $defaults );

		if ( array_key_exists( 'pixel_id', $input ) ) {
			$clean['pixel_id'] = preg_replace( '/[^0-9]/', '', (string) $input['pixel_id'] );
		}
		if ( array_key_exists( 'access_token', $input ) ) {
			$clean['access_token'] = sanitize_text_field( (string) $input['access_token'] );
		}
		if ( array_key_exists( 'verify_meta_tag', $input ) ) {
			$clean['verify_meta_tag'] = DPFB_Utils::sanitize_verification_meta_tags( $input['verify_meta_tag'] );
		}
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_browser' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_capi' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_consent_gate' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_geo_ldu' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_external_id' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_dob_advanced_matching' );
		self::sanitize_textarea_if_present( $input, $clean, 'dob_field_selectors' );
		self::sanitize_textarea_if_present( $input, $clean, 'gender_field_selectors' );
		if ( array_key_exists( 'external_id_expire_days', $input ) ) {
			$external_days = absint( $input['external_id_expire_days'] );
			if ( $external_days < 1 ) {
				$external_days = 1;
			}
			if ( $external_days > 1825 ) {
				$external_days = 1825;
			}
			$clean['external_id_expire_days'] = $external_days;
		}
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_pageview' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_viewcontent' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_addtocart' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_removefromcart' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_initiatecheckout' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_purchase' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_completeregistration' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_login' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_timeonpage' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_pagescroll' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_form' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_outboundclick' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_internalclick' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_viewcategory' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_search' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_emailclick' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_phoneclick' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_download' );
		if ( array_key_exists( 'time_on_page_seconds', $input ) ) {
			$time_on_page = absint( $input['time_on_page_seconds'] );
			if ( $time_on_page < 5 ) {
				$time_on_page = 5;
			}
			if ( $time_on_page > 600 ) {
				$time_on_page = 600;
			}
			$clean['time_on_page_seconds'] = $time_on_page;
		}

		if ( array_key_exists( 'page_scroll_percent', $input ) ) {
			$page_scroll = absint( $input['page_scroll_percent'] );
			if ( $page_scroll < 10 ) {
				$page_scroll = 10;
			}
			if ( $page_scroll > 95 ) {
				$page_scroll = 95;
			}
			$clean['page_scroll_percent'] = $page_scroll;
		}
		if ( array_key_exists( 'auto_event_delay_ms', $input ) ) {
			$auto_delay = absint( $input['auto_event_delay_ms'] );
			if ( $auto_delay > 2000 ) {
				$auto_delay = 2000;
			}
			$clean['auto_event_delay_ms'] = $auto_delay;
		}

		if ( array_key_exists( 'landing_page_order_button_id', $input ) ) {
			$landing_button_id = sanitize_text_field( (string) $input['landing_page_order_button_id'] );
			$landing_button_id = ltrim( $landing_button_id, "# \t\n\r\0\x0B" );
			$landing_button_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $landing_button_id );
			if ( '' === $landing_button_id ) {
				$landing_button_id = 'dp-order-now';
			}
			$clean['landing_page_order_button_id'] = $landing_button_id;
		}
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_landing_page_ad_mode' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_incomplete_orders' );
		if ( array_key_exists( 'incomplete_order_abandon_minutes', $input ) ) {
			$abandon_minutes = absint( $input['incomplete_order_abandon_minutes'] );
			if ( $abandon_minutes < 5 ) {
				$abandon_minutes = 5;
			}
			if ( $abandon_minutes > 1440 ) {
				$abandon_minutes = 1440;
			}
			$clean['incomplete_order_abandon_minutes'] = $abandon_minutes;
		}
		if ( array_key_exists( 'incomplete_order_retention_days', $input ) ) {
			$retention_days = absint( $input['incomplete_order_retention_days'] );
			if ( $retention_days < 1 ) {
				$retention_days = 1;
			}
			if ( $retention_days > 365 ) {
				$retention_days = 365;
			}
			$clean['incomplete_order_retention_days'] = $retention_days;
		}

		self::sanitize_checkbox_if_present( $input, $clean, 'incomplete_order_auto_email' );
		self::sanitize_checkbox_if_present( $input, $clean, 'incomplete_order_auto_sms' );
		self::sanitize_delay_setting( $input, $clean, 'incomplete_order_email_delay', 30, 'minutes' );
		self::sanitize_delay_setting( $input, $clean, 'incomplete_order_email_step2_delay', 24, 'hours' );
		self::sanitize_delay_setting( $input, $clean, 'incomplete_order_sms_step1_delay', 5, 'minutes' );
		self::sanitize_delay_setting( $input, $clean, 'incomplete_order_sms_step2_delay', 24, 'hours' );

		if ( array_key_exists( 'incomplete_order_sms_provider', $input ) ) {
			$sms_provider                           = sanitize_key( (string) $input['incomplete_order_sms_provider'] );
			$clean['incomplete_order_sms_provider'] = in_array( $sms_provider, array_keys( DPFB_Incomplete_Orders::get_sms_providers() ), true ) ? $sms_provider : 'hook';
		}

		self::sanitize_url_if_present( $input, $clean, 'incomplete_order_sms_webhook_url' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_sms_webhook_token' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_sms_api_key' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_sms_api_secret' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_sms_sender_id' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_sms_username' );
		self::sanitize_url_if_present( $input, $clean, 'incomplete_order_sms_gateway_url' );
		self::sanitize_textarea_if_present( $input, $clean, 'incomplete_order_sms_template_1' );
		self::sanitize_textarea_if_present( $input, $clean, 'incomplete_order_sms_template_2' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_email_subject' );
		self::sanitize_text_if_present( $input, $clean, 'incomplete_order_email_subject_2' );
		self::sanitize_textarea_if_present( $input, $clean, 'incomplete_order_recovery_message' );
		self::sanitize_textarea_if_present( $input, $clean, 'incomplete_order_recovery_message_2' );
		self::sanitize_textarea_if_present( $input, $clean, 'click_exclusions' );
		self::sanitize_textarea_if_present( $input, $clean, 'form_exclusions' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_firsttimebuyer' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_returningcustomer' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_frequentshopper' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_vipclient' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_bigwhale' );
		self::sanitize_checkbox_if_present( $input, $clean, 'use_sku' );
		self::sanitize_checkbox_if_present( $input, $clean, 'variable_use_parent_id' );
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_product_tags' );
		self::sanitize_checkbox_if_present( $input, $clean, 'track_processing' );
		self::sanitize_checkbox_if_present( $input, $clean, 'track_completed' );
		$allowed_modes = array(
			'order_total',
			'subtotal',
			'subtotal_minus_shipping',
			'subtotal_minus_tax',
			'percent_of_total',
			'fixed_value',
		);
		if ( array_key_exists( 'purchase_value_mode', $input ) ) {
			$mode = sanitize_key( (string) $input['purchase_value_mode'] );
			if ( ! in_array( $mode, $allowed_modes, true ) ) {
				$mode = 'order_total';
			}
			$clean['purchase_value_mode'] = $mode;
		}
		if ( array_key_exists( 'purchase_value_percent', $input ) ) {
			$percent = absint( $input['purchase_value_percent'] );
			if ( $percent < 1 ) {
				$percent = 1;
			}
			if ( $percent > 100 ) {
				$percent = 100;
			}
			$clean['purchase_value_percent'] = $percent;
		}
		if ( array_key_exists( 'purchase_value_fixed', $input ) ) {
			$fixed = (float) $input['purchase_value_fixed'];
			if ( $fixed < 0 ) {
				$fixed = 0;
			}
			$clean['purchase_value_fixed'] = $fixed;
		}
		self::sanitize_checkbox_if_present( $input, $clean, 'enable_test_mode' );
		self::sanitize_text_if_present( $input, $clean, 'test_event_code' );
		self::sanitize_checkbox_if_present( $input, $clean, 'debug_enabled' );

		$capi_gate_message = self::get_capi_gate_message( $clean );
		if ( '' !== $capi_gate_message ) {
			add_settings_error(
				'dpfb_settings',
				'dpfb_capi_not_ready',
				$capi_gate_message,
				'warning'
			);
		}

		return $clean;
	}

	/**
	 * Sanitize a checkbox only when it is present in the submitted form.
	 *
	 * Split admin tabs do not submit fields from other tabs, so absent
	 * checkboxes must preserve their previously saved value.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 * @param array<string, mixed> $clean Clean settings.
	 * @param string               $key   Setting key.
	 * @return void
	 */
	private static function sanitize_checkbox_if_present( array $input, array &$clean, string $key ): void {
		if ( ! array_key_exists( $key, $input ) ) {
			return;
		}

		$clean[ $key ] = DPFB_Utils::sanitize_checkbox( $input[ $key ] );
	}

	/**
	 * Sanitize a text setting only when it is present in the submitted form.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 * @param array<string, mixed> $clean Clean settings.
	 * @param string               $key   Setting key.
	 * @return void
	 */
	private static function sanitize_text_if_present( array $input, array &$clean, string $key ): void {
		if ( ! array_key_exists( $key, $input ) ) {
			return;
		}

		$clean[ $key ] = sanitize_text_field( (string) $input[ $key ] );
	}

	/**
	 * Sanitize a textarea setting only when it is present in the submitted form.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 * @param array<string, mixed> $clean Clean settings.
	 * @param string               $key   Setting key.
	 * @return void
	 */
	private static function sanitize_textarea_if_present( array $input, array &$clean, string $key ): void {
		if ( ! array_key_exists( $key, $input ) ) {
			return;
		}

		$clean[ $key ] = sanitize_textarea_field( (string) $input[ $key ] );
	}

	/**
	 * Sanitize a URL setting only when it is present in the submitted form.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 * @param array<string, mixed> $clean Clean settings.
	 * @param string               $key   Setting key.
	 * @return void
	 */
	private static function sanitize_url_if_present( array $input, array &$clean, string $key ): void {
		if ( ! array_key_exists( $key, $input ) ) {
			return;
		}

		$clean[ $key ] = esc_url_raw( (string) $input[ $key ] );
	}

	/**
	 * Sanitize delay value and unit settings.
	 *
	 * @param array<string, mixed> $input        Submitted settings.
	 * @param array<string, mixed> $clean        Clean settings.
	 * @param string               $prefix       Delay setting prefix.
	 * @param int                  $default_value Default delay value.
	 * @param string               $default_unit Default delay unit.
	 * @return void
	 */
	private static function sanitize_delay_setting( array $input, array &$clean, string $prefix, int $default_value, string $default_unit ): void {
		$value_key     = $prefix . '_value';
		$unit_key      = $prefix . '_unit';
		$allowed_units = array( 'minutes', 'hours', 'days' );

		if ( ! array_key_exists( $value_key, $input ) && ! array_key_exists( $unit_key, $input ) ) {
			return;
		}

		$value = absint( array_key_exists( $value_key, $input ) ? $input[ $value_key ] : ( $clean[ $value_key ] ?? $default_value ) );
		$unit  = sanitize_key( array_key_exists( $unit_key, $input ) ? (string) $input[ $unit_key ] : (string) ( $clean[ $unit_key ] ?? $default_unit ) );

		if ( ! in_array( $unit, $allowed_units, true ) ) {
			$unit = $default_unit;
		}
		$max_value = 'days' === $unit ? 30 : ( 'hours' === $unit ? 720 : 43200 );
		if ( $value < 1 ) {
			$value = 1;
		}
		if ( $value > $max_value ) {
			$value = $max_value;
		}

		$clean[ $value_key ] = $value;
		$clean[ $unit_key ]  = $unit;
	}

	/**
	 * Handle log clear action.
	 *
	 * @return void
	 */
	public static function handle_clear_logs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_clear_logs' );
		self::redirect_to_license_if_locked();
		DPFB_Utils::clear_logs();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&dpfb-logs-cleared=1' ) );
		exit;
	}

	/**
	 * Handle tracking cache reset.
	 *
	 * @return void
	 */
	public static function handle_reset_tracking_cache(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_reset_tracking_cache' );
		self::redirect_to_license_if_locked();
		DPFB_Utils::clear_tracking_cache();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&dpfb-cache-reset=1' ) );
		exit;
	}

	/**
	 * Handle manual queue processing.
	 *
	 * @return void
	 */
	public static function handle_process_queue(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpfb_process_queue' );
		self::redirect_to_license_if_locked();
		DPFB_Server_CAPI::process_queue();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&dpfb-queue-processed=1' ) );
		exit;
	}

	/**
	 * Get queued event count.
	 *
	 * @return int
	 */
	public static function get_queue_count(): int {
		$queue = get_option( 'dpfb_event_queue', array() );

		return is_array( $queue ) ? count( $queue ) : 0;
	}

	/**
	 * Redirect locked admin requests to the license page.
	 *
	 * @return void
	 */
	private static function redirect_to_license_if_locked(): void {
		if ( DPFB_License_Manager::is_active() ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::LICENSE_PAGE_SLUG ) );
		exit;
	}

	/**
	 * Render a status pill element.
	 *
	 * @param string $label  Label text.
	 * @param bool   $active Whether the status is active.
	 * @param string $tone   UI tone.
	 * @return void
	 */
	public static function render_status_pill( string $label, bool $active = true, string $tone = 'neutral' ): void {
		$classes = 'dpfb-pill dpfb-pill--' . sanitize_html_class( $tone );
		if ( ! $active ) {
			$classes .= ' is-off';
		}
		?>
		<span class="<?php echo esc_attr( $classes ); ?>"><?php echo esc_html( $label ); ?></span>
		<?php
	}

	/**
	 * Render a metric card element.
	 *
	 * @param string $title   Title text.
	 * @param string $value   Value text.
	 * @param string $context Context text.
	 * @param string $tone    UI tone.
	 * @return void
	 */
	public static function render_metric_card( string $title, string $value, string $context, string $tone = 'blue' ): void {
		?>
		<div class="dpfb-metric dpfb-metric--<?php echo esc_attr( $tone ); ?>">
			<span class="dpfb-metric__label"><?php echo esc_html( $title ); ?></span>
			<strong class="dpfb-metric__value"><?php echo esc_html( $value ); ?></strong>
			<span class="dpfb-metric__context"><?php echo esc_html( $context ); ?></span>
		</div>
		<?php
	}

	/**
	 * Render a setup step item.
	 *
	 * @param string $title       Step title.
	 * @param string $description Step description.
	 * @param bool   $done        Whether the step is done.
	 * @return void
	 */
	public static function render_step( string $title, string $description, bool $done = false ): void {
		?>
		<div class="dpfb-step<?php echo $done ? ' is-complete' : ''; ?>">
			<span class="dpfb-step__marker"><?php echo $done ? '&#10003;' : '&#9675;'; ?></span>
			<div class="dpfb-step__copy">
				<h3><?php echo esc_html( $title ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a text field.
	 *
	 * @param string               $name        Field name.
	 * @param string               $label       Label text.
	 * @param string               $description Description text.
	 * @param array<string, mixed> $settings    Settings array.
	 * @param string               $placeholder Placeholder text.
	 * @param string               $type        Input type.
	 * @return void
	 */
	public static function render_text_field( string $name, string $label, string $description, array $settings, string $placeholder = '', string $type = 'text' ): void {
		$value = isset( $settings[ $name ] ) ? $settings[ $name ] : '';
		?>
		<div class="dpfb-setting-card">
			<div class="dpfb-setting-card__copy">
				<h3><?php echo esc_html( $label ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
			<div class="dpfb-setting-card__control">
				<input
					type="<?php echo esc_attr( $type ); ?>"
					class="regular-text"
					name="dpfb_settings[<?php echo esc_attr( $name ); ?>]"
					value="<?php echo esc_attr( $value ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					autocomplete="off"
				>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a textarea field.
	 *
	 * @param string               $name        Field name.
	 * @param string               $label       Label text.
	 * @param string               $description Description text.
	 * @param array<string, mixed> $settings    Settings array.
	 * @param string               $placeholder Placeholder text.
	 * @return void
	 */
	public static function render_textarea_field( string $name, string $label, string $description, array $settings, string $placeholder = '' ): void {
		$value = isset( $settings[ $name ] ) ? $settings[ $name ] : '';
		?>
		<div class="dpfb-setting-card dpfb-setting-card--wide">
			<div class="dpfb-setting-card__copy">
				<h3><?php echo esc_html( $label ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
			<div class="dpfb-setting-card__control">
				<textarea
					class="large-text"
					rows="4"
					name="dpfb_settings[<?php echo esc_attr( $name ); ?>]"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					spellcheck="false"
				><?php echo esc_textarea( $value ); ?></textarea>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a select field.
	 *
	 * @param string                $name          Field name.
	 * @param string                $label         Label text.
	 * @param string                $description   Description text.
	 * @param array<string, mixed>  $settings      Settings array.
	 * @param array<string, string> $options       Select options.
	 * @param string                $default_value Default value.
	 * @return void
	 */
	public static function render_select_field( string $name, string $label, string $description, array $settings, array $options, string $default_value = '' ): void {
		$value = isset( $settings[ $name ] ) ? (string) $settings[ $name ] : $default_value;
		?>
		<div class="dpfb-setting-card">
			<div class="dpfb-setting-card__copy">
				<h3><?php echo esc_html( $label ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
			<div class="dpfb-setting-card__control">
				<select class="regular-text" name="dpfb_settings[<?php echo esc_attr( $name ); ?>]">
					<?php foreach ( $options as $option_value => $option_label ) : ?>
						<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>>
							<?php echo esc_html( $option_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a toggle field.
	 *
	 * @param string               $name        Field name.
	 * @param string               $label       Label text.
	 * @param string               $description Description text.
	 * @param array<string, mixed> $settings    Settings array.
	 * @return void
	 */
	public static function render_toggle_field( string $name, string $label, string $description, array $settings ): void {
		?>
		<label class="dpfb-setting-card dpfb-setting-card--toggle" for="dpfb-<?php echo esc_attr( $name ); ?>">
			<div class="dpfb-setting-card__copy">
				<h3><?php echo esc_html( $label ); ?></h3>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
			<div class="dpfb-setting-card__control">
				<span class="dpfb-switch">
					<input type="hidden" name="dpfb_settings[<?php echo esc_attr( $name ); ?>]" value="0">
					<input id="dpfb-<?php echo esc_attr( $name ); ?>" type="checkbox" name="dpfb_settings[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( ! empty( $settings[ $name ] ) ); ?>>
					<span class="dpfb-switch__slider"></span>
				</span>
			</div>
		</label>
		<?php
	}

	/**
	 * Render a feature chip.
	 *
	 * @param string $label Label text.
	 * @param string $tone  UI tone.
	 * @return void
	 */
	public static function render_feature_chip( string $label, string $tone = 'neutral' ): void {
		?>
		<span class="dpfb-feature-chip dpfb-feature-chip--<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $label ); ?></span>
		<?php
	}

	/**
	 * Render log response output.
	 *
	 * @param string $response Response payload.
	 * @return void
	 */
	public static function render_log_response( string $response ): void {
		$response = is_scalar( $response ) ? (string) $response : '';
		$summary  = $response;
		$decoded  = json_decode( $response, true );

		if ( is_array( $decoded ) ) {
			$parts = array();

			if ( isset( $decoded['events_received'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: number of events received */
					__( 'Events received: %s', 'devpsoft-fb-pixel-capi' ),
					absint( $decoded['events_received'] )
				);
			}

			if ( ! empty( $decoded['messages'] ) && is_array( $decoded['messages'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: number of messages */
					__( 'Messages: %s', 'devpsoft-fb-pixel-capi' ),
					count( $decoded['messages'] )
				);
			}

			if ( ! empty( $parts ) ) {
				$summary = implode( ' | ', $parts );
			}
		}

		?>
		<div class="dpfb-log-response">
			<span class="dpfb-log-response__summary"><?php echo esc_html( $summary ); ?></span>
			<?php if ( '' !== $response && $summary !== $response ) : ?>
				<details class="dpfb-log-response__details">
					<summary><?php esc_html_e( 'View raw', 'devpsoft-fb-pixel-capi' ); ?></summary>
					<code><?php echo esc_html( $response ); ?></code>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Resolve a query flag value.
	 *
	 * @param string $key      Query key.
	 * @param string $expected Expected value.
	 * @return bool
	 */
	protected static function get_query_flag( string $key, string $expected = '1' ): bool {
		$key      = sanitize_key( (string) $key );
		$expected = sanitize_text_field( (string) $expected );

		if ( '' === $key ) {
			return false;
		}

		$value = filter_input( INPUT_GET, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$value = is_string( $value ) ? sanitize_text_field( wp_unslash( $value ) ) : '';

		return $expected === $value;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::redirect_to_license_if_locked();

		/** Settings array. @var array<string, mixed> $settings */
		$settings = DPFB_Utils::get_settings();
		/** Log rows. @var array<int, array<string, mixed>> $logs */
		$logs              = DPFB_Utils::get_logs();
		$queue_count       = self::get_queue_count();
		$log_count         = count( $logs );
		$browser_active    = ! empty( $settings['enable_browser'] ) && ! empty( $settings['pixel_id'] );
		$capi_active       = ! empty( $settings['enable_capi'] ) && ! empty( $settings['pixel_id'] ) && ! empty( $settings['access_token'] );
		$capi_gate_message = self::get_capi_gate_message( $settings );
		$test_mode_active  = ! empty( $settings['enable_test_mode'] ) && ! empty( $settings['test_event_code'] );
		$last_log          = ! empty( $logs[0] ) ? $logs[0] : array();
		$settings_saved    = self::get_query_flag( 'settings-updated', 'true' );
		$logs_cleared      = self::get_query_flag( 'dpfb-logs-cleared', '1' );
		$cache_reset       = self::get_query_flag( 'dpfb-cache-reset', '1' );
		$queue_processed   = self::get_query_flag( 'dpfb-queue-processed', '1' );
		?>
		<div class="wrap dpfb-admin-wrap">
			<div class="dpfb-shell">
				<header class="dpfb-hero">
					<div class="dpfb-hero__brand">
						<img src="<?php echo esc_url( DPFB_PLUGIN_URL . 'assets/images/devpsoft-logo.gif' ); ?>" alt="<?php esc_attr_e( 'DevPsoft logo', 'devpsoft-fb-pixel-capi' ); ?>">
					</div>
					<div class="dpfb-hero__copy">
						<p class="dpfb-eyebrow"><?php esc_html_e( 'DevPsoft Meta Tracking Suite', 'devpsoft-fb-pixel-capi' ); ?></p>
						<h1><?php esc_html_e( 'Facebook Pixel & CAPI for WooCommerce', 'devpsoft-fb-pixel-capi' ); ?></h1>
						<p class="dpfb-hero__lead"><?php esc_html_e( 'Advanced browser + server-side Meta tracking for WooCommerce with SHA-256 matching, strict event deduplication, retry queue, and testing controls.', 'devpsoft-fb-pixel-capi' ); ?></p>
						<div class="dpfb-hero__chips">
							<?php self::render_feature_chip( __( 'Browser Advanced Matching', 'devpsoft-fb-pixel-capi' ), 'blue' ); ?>
							<?php self::render_feature_chip( __( 'Server CAPI', 'devpsoft-fb-pixel-capi' ), 'green' ); ?>
							<?php self::render_feature_chip( __( 'Event Deduplication', 'devpsoft-fb-pixel-capi' ), 'purple' ); ?>
							<?php self::render_feature_chip( __( 'Retry Queue', 'devpsoft-fb-pixel-capi' ), 'amber' ); ?>
							<?php self::render_feature_chip( __( 'WooCommerce Dynamic Ads Data', 'devpsoft-fb-pixel-capi' ), 'slate' ); ?>
						</div>
					</div>
					<div class="dpfb-hero__status">
						<?php self::render_status_pill( $browser_active ? __( 'Browser Live', 'devpsoft-fb-pixel-capi' ) : __( 'Browser Off', 'devpsoft-fb-pixel-capi' ), $browser_active, 'blue' ); ?>
						<?php self::render_status_pill( $capi_active ? __( 'CAPI Live', 'devpsoft-fb-pixel-capi' ) : __( 'CAPI Off', 'devpsoft-fb-pixel-capi' ), $capi_active, 'green' ); ?>
						<?php self::render_status_pill( $test_mode_active ? __( 'Test Mode On', 'devpsoft-fb-pixel-capi' ) : __( 'Test Mode Off', 'devpsoft-fb-pixel-capi' ), $test_mode_active, 'amber' ); ?>
					</div>
				</header>

				<?php if ( $settings_saved ) : ?>
					<div class="dpfb-inline-message dpfb-inline-message--success" role="status">
						<?php esc_html_e( 'Settings saved.', 'devpsoft-fb-pixel-capi' ); ?>
					</div>
				<?php endif; ?>
				<?php if ( $logs_cleared ) : ?>
					<div class="dpfb-inline-message dpfb-inline-message--success" role="status">
						<?php esc_html_e( 'Event logs cleared.', 'devpsoft-fb-pixel-capi' ); ?>
					</div>
				<?php endif; ?>
				<?php if ( $cache_reset ) : ?>
					<div class="dpfb-inline-message dpfb-inline-message--success" role="status">
						<?php esc_html_e( 'Tracking cache reset.', 'devpsoft-fb-pixel-capi' ); ?>
					</div>
				<?php endif; ?>
				<?php if ( $queue_processed ) : ?>
					<div class="dpfb-inline-message dpfb-inline-message--success" role="status">
						<?php esc_html_e( 'Retry queue processed.', 'devpsoft-fb-pixel-capi' ); ?>
					</div>
				<?php endif; ?>
				<?php if ( '' !== $capi_gate_message ) : ?>
					<div class="dpfb-inline-message dpfb-inline-message--warning dpfb-admin-allow-notice" role="alert">
						<?php echo esc_html( $capi_gate_message ); ?>
					</div>
				<?php endif; ?>

				<nav class="dpfb-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'devpsoft-fb-pixel-capi' ); ?>">
					<a href="#dpfb-dashboard"><?php esc_html_e( 'Dashboard', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-pixel"><?php esc_html_e( 'Pixel Settings', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-capi"><?php esc_html_e( 'CAPI Settings', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-events"><?php esc_html_e( 'Event Controls', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-landing-ad-mode"><?php esc_html_e( 'Landing Page Ad Mode', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-woocommerce"><?php esc_html_e( 'WooCommerce Rules', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-debug"><?php esc_html_e( 'Test & Debug', 'devpsoft-fb-pixel-capi' ); ?></a>
					<a href="#dpfb-logs"><?php esc_html_e( 'Event Logs', 'devpsoft-fb-pixel-capi' ); ?></a>
				</nav>

				<section id="dpfb-dashboard" class="dpfb-panel">
					<div class="dpfb-panel__header">
						<div>
							<h2><?php esc_html_e( 'Overview', 'devpsoft-fb-pixel-capi' ); ?></h2>
							<p><?php esc_html_e( 'A quick operational snapshot of tracking, queue retries, and the latest event health.', 'devpsoft-fb-pixel-capi' ); ?></p>
						</div>
					</div>

					<div class="dpfb-metrics-grid">
						<?php self::render_metric_card( __( 'Browser Pixel', 'devpsoft-fb-pixel-capi' ), $browser_active ? __( 'Active', 'devpsoft-fb-pixel-capi' ) : __( 'Inactive', 'devpsoft-fb-pixel-capi' ), __( 'Pixel ID required', 'devpsoft-fb-pixel-capi' ), 'blue' ); ?>
						<?php self::render_metric_card( __( 'Conversion API', 'devpsoft-fb-pixel-capi' ), $capi_active ? __( 'Connected', 'devpsoft-fb-pixel-capi' ) : __( 'Not Ready', 'devpsoft-fb-pixel-capi' ), __( 'Access token + Pixel ID', 'devpsoft-fb-pixel-capi' ), 'green' ); ?>
						<?php self::render_metric_card( __( 'Retry Queue', 'devpsoft-fb-pixel-capi' ), (string) $queue_count, __( 'Failed events waiting for retry', 'devpsoft-fb-pixel-capi' ), 'amber' ); ?>
						<?php self::render_metric_card( __( 'Saved Logs', 'devpsoft-fb-pixel-capi' ), (string) $log_count, __( 'Last 50 events retained', 'devpsoft-fb-pixel-capi' ), 'purple' ); ?>
					</div>

					<div class="dpfb-dashboard-grid">
						<div class="dpfb-card dpfb-card--steps">
							<div class="dpfb-card__header">
								<h3><?php esc_html_e( 'Get Started Checklist', 'devpsoft-fb-pixel-capi' ); ?></h3>
								<p><?php esc_html_e( 'These milestones keep browser + server tracking aligned with your original prompt.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
							<div class="dpfb-steps">
								<?php self::render_step( __( 'Connect Meta Pixel', 'devpsoft-fb-pixel-capi' ), __( 'Add a valid Pixel ID so browser tracking can initialize with eventID support.', 'devpsoft-fb-pixel-capi' ), ! empty( $settings['pixel_id'] ) ); ?>
								<?php self::render_step( __( 'Connect Conversion API', 'devpsoft-fb-pixel-capi' ), __( 'Add the access token and enable CAPI so server events can be sent and retried.', 'devpsoft-fb-pixel-capi' ), $capi_active ); ?>
								<?php self::render_step( __( 'Enable Hybrid Tracking', 'devpsoft-fb-pixel-capi' ), __( 'Keep both Browser Pixel and CAPI enabled for strong match quality and deduplication.', 'devpsoft-fb-pixel-capi' ), $browser_active && $capi_active ); ?>
								<?php self::render_step( __( 'Verify Purchase Rules', 'devpsoft-fb-pixel-capi' ), __( 'Purchase fires only for eligible processing/completed orders with value greater than zero.', 'devpsoft-fb-pixel-capi' ), ! empty( $settings['track_processing'] ) || ! empty( $settings['track_completed'] ) ); ?>
							</div>
						</div>

						<div class="dpfb-card dpfb-card--insights">
							<div class="dpfb-card__header">
								<h3><?php esc_html_e( 'Tracking Guarantees', 'devpsoft-fb-pixel-capi' ); ?></h3>
								<p><?php esc_html_e( 'These core mechanics stay aligned with your prompt and remain enabled by design.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
							<div class="dpfb-insight-list">
								<div><strong><?php esc_html_e( 'Advanced Matching', 'devpsoft-fb-pixel-capi' ); ?></strong><span><?php esc_html_e( 'SHA-256 hashing for browser and server user data.', 'devpsoft-fb-pixel-capi' ); ?></span></div>
								<div><strong><?php esc_html_e( 'Strict Deduplication', 'devpsoft-fb-pixel-capi' ); ?></strong><span><?php esc_html_e( 'Same event_id is used across browser and server events.', 'devpsoft-fb-pixel-capi' ); ?></span></div>
								<div><strong><?php esc_html_e( 'Dynamic Ads Data', 'devpsoft-fb-pixel-capi' ); ?></strong><span><?php esc_html_e( 'content_ids, content_category, value, currency, and num_items are mapped for WooCommerce.', 'devpsoft-fb-pixel-capi' ); ?></span></div>
								<div><strong><?php esc_html_e( 'User Match Quality', 'devpsoft-fb-pixel-capi' ); ?></strong><span><?php esc_html_e( 'IP, user agent, _fbp, _fbc, and fbclid fallback are included on server events.', 'devpsoft-fb-pixel-capi' ); ?></span></div>
								<div><strong><?php esc_html_e( 'Retry Safety', 'devpsoft-fb-pixel-capi' ); ?></strong><span><?php esc_html_e( 'Failed CAPI events are queued and retried automatically.', 'devpsoft-fb-pixel-capi' ); ?></span></div>
								<div><strong><?php esc_html_e( 'Registration + Cart Removal', 'devpsoft-fb-pixel-capi' ); ?></strong><span><?php esc_html_e( 'CompleteRegistration and RemoveFromCart use strict event_id deduplication when enabled.', 'devpsoft-fb-pixel-capi' ); ?></span></div>
							</div>
							<div class="dpfb-latest-log">
								<span class="dpfb-latest-log__label"><?php esc_html_e( 'Latest Log', 'devpsoft-fb-pixel-capi' ); ?></span>
								<strong><?php echo esc_html( ! empty( $last_log['event'] ) ? $last_log['event'] : __( 'No events yet', 'devpsoft-fb-pixel-capi' ) ); ?></strong>
								<span><?php echo esc_html( ! empty( $last_log['status'] ) ? $last_log['status'] : __( 'Waiting for first event', 'devpsoft-fb-pixel-capi' ) ); ?></span>
							</div>
						</div>
					</div>
				</section>

				<form method="post" action="options.php" class="dpfb-form-shell">
					<?php settings_fields( 'dpfb_settings_group' ); ?>

					<section id="dpfb-pixel" class="dpfb-panel">
						<div class="dpfb-panel__header">
							<div>
								<h2><?php esc_html_e( 'Pixel Settings', 'devpsoft-fb-pixel-capi' ); ?></h2>
								<p><?php esc_html_e( 'Control the browser-side Meta Pixel, advanced matching, and base event delivery.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
						</div>
						<div class="dpfb-settings-grid">
							<?php self::render_text_field( 'pixel_id', __( 'Meta Pixel ID', 'devpsoft-fb-pixel-capi' ), __( 'Numeric Pixel ID used for PageView, ViewContent, AddToCart, InitiateCheckout, and Purchase.', 'devpsoft-fb-pixel-capi' ), $settings, '123456789012345' ); ?>
							<?php self::render_toggle_field( 'enable_browser', __( 'Enable Browser Pixel', 'devpsoft-fb-pixel-capi' ), __( 'Loads Meta Pixel in the browser and fires deduplicated browser events with eventID.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_consent_gate', __( 'Enable Consent Gate', 'devpsoft-fb-pixel-capi' ), __( 'No consent = no tracking. Meta events fire only after the visitor explicitly grants consent.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_external_id', __( 'Enable External ID (pbid)', 'devpsoft-fb-pixel-capi' ), __( 'Creates a first-party browser ID and uses it as external_id for stronger match quality. Consent-gated.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'external_id_expire_days', __( 'External ID Cookie Days', 'devpsoft-fb-pixel-capi' ), __( 'Days before the external_id cookie expires (1-1825). Recommended default is 730 when your privacy policy allows it.', 'devpsoft-fb-pixel-capi' ), $settings, '730', 'number' ); ?>
							<?php self::render_textarea_field( 'verify_meta_tag', __( 'Verify Your Domain', 'devpsoft-fb-pixel-capi' ), __( 'Protect your brand signals and improve Meta reliability by adding your official domain verification code here. You can paste the verification code or the full meta tag, and DevPsoft will securely output the required verification meta tag in your site head. One entry per line is supported.', 'devpsoft-fb-pixel-capi' ), $settings, __( 'Paste Meta verification code or full meta tag', 'devpsoft-fb-pixel-capi' ) ); ?>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Browser Advanced Matching', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Email, phone, first name, and last name are normalized and SHA-256 hashed before fbq init.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Automatic Deduplication', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Every browser event uses a strict event_id so browser and server traffic stay deduplicated.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
						</div>
					</section>

					<section id="dpfb-capi" class="dpfb-panel">
						<div class="dpfb-panel__header">
							<div>
								<h2><?php esc_html_e( 'Conversion API Settings', 'devpsoft-fb-pixel-capi' ); ?></h2>
								<p><?php esc_html_e( 'Configure the server channel that powers match quality, retries, and backend event delivery.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
						</div>
						<div class="dpfb-settings-grid">
							<?php self::render_text_field( 'access_token', __( 'CAPI Access Token', 'devpsoft-fb-pixel-capi' ), __( 'System User access token from Meta Events Manager used to send server-side events.', 'devpsoft-fb-pixel-capi' ), $settings, __( 'Paste access token', 'devpsoft-fb-pixel-capi' ), 'password' ); ?>
							<?php self::render_toggle_field( 'enable_capi', __( 'Enable Conversion API', 'devpsoft-fb-pixel-capi' ), __( 'Sends server-side events with retry queue, logging, and Purchase safeguards.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_geo_ldu', __( 'Enable Geo-based LDU', 'devpsoft-fb-pixel-capi' ), __( 'Applies Limited Data Use only for US/CA regions. Other countries remain unaffected even when enabled.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php if ( '' !== $capi_gate_message ) : ?>
								<div class="dpfb-setting-card dpfb-setting-card--feature dpfb-setting-card--wide">
									<div class="dpfb-setting-card__copy">
										<h3><?php esc_html_e( 'CAPI Readiness Notice', 'devpsoft-fb-pixel-capi' ); ?></h3>
										<p><?php echo esc_html( $capi_gate_message ); ?></p>
									</div>
								</div>
							<?php endif; ?>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Server Match Quality Boost', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Server events include client IP, user agent, _fbp, _fbc, and fbclid fallback when available.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Server Data Hashing', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Email, phone, first name, last name, city, state, ZIP, country, gender, and DOB are normalized before matching data is sent.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
						</div>
					</section>

					<section id="dpfb-events" class="dpfb-panel">
						<div class="dpfb-panel__header">
							<div>
								<h2><?php esc_html_e( 'Event Controls', 'devpsoft-fb-pixel-capi' ); ?></h2>
								<p><?php esc_html_e( 'Enable or disable each standard event while preserving eventID-based deduplication.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
						</div>
						<div class="dpfb-settings-grid">
							<?php self::render_toggle_field( 'enable_pageview', __( 'Track PageView', 'devpsoft-fb-pixel-capi' ), __( 'Sends PageView from the browser and server for deduplicated page entry tracking.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_viewcontent', __( 'Track ViewContent', 'devpsoft-fb-pixel-capi' ), __( 'Tracks product detail page views with content_ids, category, value, and currency.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_addtocart', __( 'Track AddToCart', 'devpsoft-fb-pixel-capi' ), __( 'Tracks product add-to-cart actions using shared event_id across browser and server.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_removefromcart', __( 'Track RemoveFromCart', 'devpsoft-fb-pixel-capi' ), __( 'Tracks real WooCommerce cart removals using shared event_id across browser and server.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_initiatecheckout', __( 'Track InitiateCheckout', 'devpsoft-fb-pixel-capi' ), __( 'Tracks checkout entry using cart value, currency, categories, and multi-product content_ids.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_purchase', __( 'Track Purchase', 'devpsoft-fb-pixel-capi' ), __( 'Tracks Purchase for eligible WooCommerce orders with duplicate prevention.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_login', __( 'Track Login', 'devpsoft-fb-pixel-capi' ), __( 'Tracks real WordPress website logins once per successful login using a shared event_id across browser and server.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_completeregistration', __( 'Track CompleteRegistration', 'devpsoft-fb-pixel-capi' ), __( 'Tracks real WordPress and WooCommerce account registrations. Never fires on login.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_timeonpage', __( 'Track TimeOnPage', 'devpsoft-fb-pixel-capi' ), __( 'Tracks a timed engagement ping after visitors stay on a page for a short duration.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'time_on_page_seconds', __( 'TimeOnPage Seconds', 'devpsoft-fb-pixel-capi' ), __( 'Seconds before TimeOnPage fires (minimum 5).', 'devpsoft-fb-pixel-capi' ), $settings, '30' ); ?>
							<?php self::render_toggle_field( 'enable_pagescroll', __( 'Track PageScroll', 'devpsoft-fb-pixel-capi' ), __( 'Tracks scroll depth engagement once per page load.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'page_scroll_percent', __( 'PageScroll Percent', 'devpsoft-fb-pixel-capi' ), __( 'Scroll depth percentage that triggers the PageScroll event.', 'devpsoft-fb-pixel-capi' ), $settings, '50' ); ?>
							<?php self::render_toggle_field( 'enable_form', __( 'Track Form', 'devpsoft-fb-pixel-capi' ), __( 'Tracks form submissions from popular form plugins and generic HTML forms without capturing field values.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_textarea_field( 'form_exclusions', __( 'Form Exclusions', 'devpsoft-fb-pixel-capi' ), __( 'Comma-separated CSS selectors to skip form tracking (e.g. .search-form, #commentform).', 'devpsoft-fb-pixel-capi' ), $settings, '3' ); ?>
							<?php self::render_toggle_field( 'enable_outboundclick', __( 'Track OutboundClick', 'devpsoft-fb-pixel-capi' ), __( 'Tracks outbound link clicks to external domains.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_internalclick', __( 'Track InternalClick', 'devpsoft-fb-pixel-capi' ), __( 'Tracks internal navigation link clicks on your domain.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_emailclick', __( 'Track EmailClick', 'devpsoft-fb-pixel-capi' ), __( 'Tracks clicks on mailto: links without storing the full email address.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_phoneclick', __( 'Track PhoneClick', 'devpsoft-fb-pixel-capi' ), __( 'Tracks clicks on tel: links without storing full phone numbers.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_download', __( 'Track Download', 'devpsoft-fb-pixel-capi' ), __( 'Tracks file download link clicks based on common file extensions or the download attribute.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'auto_event_delay_ms', __( 'Auto Event Delay (ms)', 'devpsoft-fb-pixel-capi' ), __( 'Delay server-side dispatch for auto events (clicks/forms) to reduce race conditions. Set 0 to disable.', 'devpsoft-fb-pixel-capi' ), $settings, '0', 'number' ); ?>
							<?php self::render_textarea_field( 'click_exclusions', __( 'Click Exclusions', 'devpsoft-fb-pixel-capi' ), __( 'Comma-separated URL fragments to skip click tracking (e.g. /wp-admin, #, javascript:).', 'devpsoft-fb-pixel-capi' ), $settings, '3' ); ?>
							<?php self::render_toggle_field( 'enable_dob_advanced_matching', __( 'Enable Date of Birth Matching', 'devpsoft-fb-pixel-capi' ), __( 'Optional. Enable only when your checkout or account form collects date of birth with customer consent. Supported fields: billing_dob, billing_date_of_birth, date_of_birth, dob, and birthday. Empty or invalid DOB is never sent.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_viewcategory', __( 'Track ViewCategory', 'devpsoft-fb-pixel-capi' ), __( 'Tracks WooCommerce category archive views.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_search', __( 'Track Search', 'devpsoft-fb-pixel-capi' ), __( 'Tracks on-site search queries on search result pages.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_firsttimebuyer', __( 'Track FirstTimeBuyer', 'devpsoft-fb-pixel-capi' ), __( 'Fires as a separate Purchase-based customer event when the buyer has no prior eligible orders.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_returningcustomer', __( 'Track ReturningCustomer', 'devpsoft-fb-pixel-capi' ), __( 'Fires as a separate Purchase-based customer event when the buyer has prior eligible orders.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_frequentshopper', __( 'Track FrequentShopper', 'devpsoft-fb-pixel-capi' ), __( 'Fires as a separate Purchase-based customer event when the buyer reaches the frequent shopper threshold.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_vipclient', __( 'Track VipClient', 'devpsoft-fb-pixel-capi' ), __( 'Fires as a separate Purchase-based customer event when VIP order count and average order thresholds are met.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_bigwhale', __( 'Track BigWhale', 'devpsoft-fb-pixel-capi' ), __( 'Fires as a separate Purchase-based customer event when lifetime spend reaches the BigWhale threshold.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
						</div>
					</section>

					<section id="dpfb-landing-ad-mode" class="dpfb-panel">
						<div class="dpfb-panel__header">
							<div>
								<h2><?php esc_html_e( 'Landing Page Ad Mode', 'devpsoft-fb-pixel-capi' ); ?></h2>
								<p><?php esc_html_e( 'Use this only for ad landing pages where an Order Now button sends visitors to WooCommerce checkout.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
						</div>
						<div class="dpfb-settings-grid">
							<?php self::render_toggle_field( 'enable_landing_page_ad_mode', __( 'Enable Landing Page Ad Mode', 'devpsoft-fb-pixel-capi' ), __( 'Separates landing page view, Order Now click, checkout field start, and real WooCommerce Purchase intent.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'landing_page_order_button_id', __( 'Landing Page Order Button ID', 'devpsoft-fb-pixel-capi' ), __( 'Add this ID to your landing page Order Now button or link. Default: dp-order-now.', 'devpsoft-fb-pixel-capi' ), $settings, 'dp-order-now' ); ?>
							<div class="dpfb-setting-card dpfb-setting-card--feature dpfb-setting-card--wide">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Landing Page Setup Note', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Turn this on only for ad landing pages that send visitors to WooCommerce checkout.', 'devpsoft-fb-pixel-capi' ); ?></p>
									<p><?php esc_html_e( 'Add this ID to the Order Now button or link: dp-order-now', 'devpsoft-fb-pixel-capi' ); ?></p>
									<p><strong><?php esc_html_e( 'Example:', 'devpsoft-fb-pixel-capi' ); ?></strong></p>
									<code><?php echo esc_html( '<a href="https://yourdomain.com/checkout/" id="dp-order-now">Order Now</a>' ); ?></code>
									<p><?php esc_html_e( 'Keep this option off for normal ecommerce stores.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
						</div>
					</section>

					<section id="dpfb-woocommerce" class="dpfb-panel">
						<div class="dpfb-panel__header">
							<div>
								<h2><?php esc_html_e( 'WooCommerce Rules', 'devpsoft-fb-pixel-capi' ); ?></h2>
								<p><?php esc_html_e( 'Control catalog mapping, content IDs, and purchase-status rules for WooCommerce event data.', 'devpsoft-fb-pixel-capi' ); ?></p>
							</div>
						</div>
						<div class="dpfb-settings-grid">
							<?php self::render_toggle_field( 'use_sku', __( 'Use SKU as content_ids', 'devpsoft-fb-pixel-capi' ), __( 'Turn this on only if your Meta catalog or product feed matches products by SKU. If you do not use a Facebook catalog, keep this off.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'variable_use_parent_id', __( 'Treat variable products like simple products', 'devpsoft-fb-pixel-capi' ), __( 'Use the parent product identifier instead of the selected variation identifier.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'enable_product_tags', __( 'Enable Product Tags (Custom Data)', 'devpsoft-fb-pixel-capi' ), __( 'Adds up to 5 WooCommerce product tags as clean custom_data for internal analytics. Disabled by default.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'track_processing', __( 'Allow Purchase on processing', 'devpsoft-fb-pixel-capi' ), __( 'Purchase is valid for orders that reach processing status with value greater than zero.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_toggle_field( 'track_completed', __( 'Allow Purchase on completed', 'devpsoft-fb-pixel-capi' ), __( 'Purchase is valid for orders that reach completed status with value greater than zero.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'purchase_value_mode', __( 'Purchase Value Mode', 'devpsoft-fb-pixel-capi' ), __( 'Use order_total, subtotal, subtotal_minus_shipping, subtotal_minus_tax, percent_of_total, or fixed_value.', 'devpsoft-fb-pixel-capi' ), $settings, 'order_total' ); ?>
							<?php self::render_text_field( 'purchase_value_percent', __( 'Purchase Value Percent', 'devpsoft-fb-pixel-capi' ), __( 'Used only when Purchase Value Mode is percent_of_total (1-100).', 'devpsoft-fb-pixel-capi' ), $settings, '100', 'number' ); ?>
							<?php self::render_text_field( 'purchase_value_fixed', __( 'Purchase Value Fixed', 'devpsoft-fb-pixel-capi' ), __( 'Used only when Purchase Value Mode is fixed_value. Set to 0 to disable.', 'devpsoft-fb-pixel-capi' ), $settings, '0', 'number' ); ?>
							<div class="dpfb-woocommerce-notes">
								<div class="dpfb-setting-card dpfb-setting-card--feature dpfb-setting-card--wide">
									<div class="dpfb-setting-card__copy">
										<h3><?php esc_html_e( 'Purchase Return Flow Notice', 'devpsoft-fb-pixel-capi' ); ?></h3>
										<p><?php esc_html_e( 'For the strongest browser Purchase deduplication, payment gateways should return the buyer to WooCommerce order-received or thank-you pages. If your gateway uses redirects such as PayPal, auto-return or the final return URL should stay enabled and point back to WooCommerce.', 'devpsoft-fb-pixel-capi' ); ?></p>
										<p><?php esc_html_e( 'Exclude WooCommerce checkout, order-received, and thank-you URLs from page cache or HTML cache. Cached thank-you pages can reuse old event IDs and break Purchase deduplication.', 'devpsoft-fb-pixel-capi' ); ?></p>
										<p><?php esc_html_e( 'If browser Purchase rows are missing while server Purchase succeeds, verify the final payment return flow first before changing event rules or deduplication logic.', 'devpsoft-fb-pixel-capi' ); ?></p>
									</div>
								</div>
							</div>
						</div>
					</section>

					<section id="dpfb-debug" class="dpfb-panel">
						<div class="dpfb-panel__header">
						<div>
							<h2><?php esc_html_e( 'Test & Debug', 'devpsoft-fb-pixel-capi' ); ?></h2>
							<p><?php esc_html_e( 'Use Meta Test Events, retry queue visibility, and retained logs to validate all event flows.', 'devpsoft-fb-pixel-capi' ); ?></p>
						</div>
						<div class="dpfb-panel__actions">
							<button
								type="submit"
								class="button button-secondary"
								form="dpfb-process-queue-form"
							>
								<?php esc_html_e( 'Process Queue Now', 'devpsoft-fb-pixel-capi' ); ?>
							</button>
							<button
								type="submit"
								class="button button-secondary"
								form="dpfb-reset-tracking-cache-form"
							>
								<?php esc_html_e( 'Reset Tracking Cache', 'devpsoft-fb-pixel-capi' ); ?>
							</button>
						</div>
					</div>
						<div class="dpfb-settings-grid">
							<?php self::render_toggle_field( 'enable_test_mode', __( 'Enable Test Event Mode', 'devpsoft-fb-pixel-capi' ), __( 'When active, the test event code is added to every server event sent to Meta.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<?php self::render_text_field( 'test_event_code', __( 'Test Event Code', 'devpsoft-fb-pixel-capi' ), __( 'Meta Test Events code used for validation without affecting live reporting.', 'devpsoft-fb-pixel-capi' ), $settings, __( 'TEST12345', 'devpsoft-fb-pixel-capi' ) ); ?>
							<?php self::render_toggle_field( 'debug_enabled', __( 'Enable Debug Logging', 'devpsoft-fb-pixel-capi' ), __( 'Stores the last 50 events with transport, status, and response details.', 'devpsoft-fb-pixel-capi' ), $settings ); ?>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Retry Queue Behavior', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'If Meta rejects or the request fails, the plugin stores the event and retries automatically without dropping the event_id.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Test Mode Note', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Use Test Event Mode only while validating events in Meta Test Events. Disable it after testing to keep production reporting clean.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
							<div class="dpfb-setting-card dpfb-setting-card--feature">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Reset Tracking Cache Note', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'Use Reset Tracking Cache only for testing or troubleshooting. It clears temporary browser/session tracking identifiers but preserves the External ID cookie, so avoid using it during normal live traffic.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
							<div class="dpfb-setting-card dpfb-setting-card--feature dpfb-setting-card--wide">
								<div class="dpfb-setting-card__copy">
									<h3><?php esc_html_e( 'Purchase Recovery Debug Note', 'devpsoft-fb-pixel-capi' ); ?></h3>
									<p><?php esc_html_e( 'If a payment gateway leaves WooCommerce and comes back through an internal redirect, the plugin keeps a short-lived Purchase recovery snapshot to help the browser fire the same Purchase event_id safely once.', 'devpsoft-fb-pixel-capi' ); ?></p>
									<p><?php esc_html_e( 'If browser Purchase is still missing, check the gateway return URL, thank-you page load, and Event Logs before changing Purchase settings.', 'devpsoft-fb-pixel-capi' ); ?></p>
								</div>
							</div>
						</div>
					</section>

					<div class="dpfb-form-actions">
						<?php submit_button( __( 'Save Settings', 'devpsoft-fb-pixel-capi' ), 'primary', 'submit', false ); ?>
					</div>
				</form>

				<section id="dpfb-logs" class="dpfb-panel">
					<div class="dpfb-panel__header">
						<div>
							<h2><?php esc_html_e( 'Event Logs', 'devpsoft-fb-pixel-capi' ); ?></h2>
							<p><?php esc_html_e( 'Review the latest event attempts, transport source, and Meta responses. The plugin keeps the last 50 entries.', 'devpsoft-fb-pixel-capi' ); ?></p>
							<p><?php esc_html_e( 'FBP and FBC columns show whether each server event included those identifiers at send time, making Click ID and browser-session coverage easier to audit.', 'devpsoft-fb-pixel-capi' ); ?></p>
						</div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'dpfb_clear_logs' ); ?>
							<input type="hidden" name="action" value="dpfb_clear_logs">
							<?php submit_button( __( 'Clear Logs', 'devpsoft-fb-pixel-capi' ), 'secondary', 'submit', false ); ?>
						</form>
					</div>
					<div class="dpfb-log-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Time', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Event', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Event ID', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Status', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Transport', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Source URL', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Attempt', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Order ID', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'HTTP Code', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Events Received', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Action Source', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Order Status', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Queue Retry Time', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'FBP', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'FBC', 'devpsoft-fb-pixel-capi' ); ?></th>
									<th><?php esc_html_e( 'Response', 'devpsoft-fb-pixel-capi' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $logs ) ) : ?>
									<tr>
										<td colspan="16"><?php esc_html_e( 'No events logged yet.', 'devpsoft-fb-pixel-capi' ); ?></td>
									</tr>
								<?php else : ?>
									<?php foreach ( $logs as $log ) : ?>
										<?php $context = isset( $log['context'] ) && is_array( $log['context'] ) ? $log['context'] : array(); ?>
										<tr>
											<td><?php echo esc_html( isset( $log['time'] ) ? $log['time'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $log['event'] ) ? $log['event'] : '' ); ?></td>
											<td><code><?php echo esc_html( isset( $log['event_id'] ) ? $log['event_id'] : '' ); ?></code></td>
											<td><?php echo esc_html( isset( $log['status'] ) ? $log['status'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $log['transport'] ) ? $log['transport'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['source_url'] ) ? $context['source_url'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['attempt'] ) ? $context['attempt'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['order_id'] ) ? $context['order_id'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['http_code'] ) ? $context['http_code'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['events_received'] ) ? $context['events_received'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['action_source'] ) ? $context['action_source'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['order_status'] ) ? $context['order_status'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $context['queue_retry_time'] ) ? $context['queue_retry_time'] : '' ); ?></td>
											<?php $fbp_present = isset( $context['fbp_present'] ) ? (string) $context['fbp_present'] : ''; ?>
											<?php $fbc_present = isset( $context['fbc_present'] ) ? (string) $context['fbc_present'] : ''; ?>
											<td>
												<span class="dpfb-presence-badge <?php echo esc_attr( 'Yes' === $fbp_present ? 'is-present' : 'is-missing' ); ?>">
													<?php echo esc_html( $fbp_present ); ?>
												</span>
											</td>
											<td>
												<span class="dpfb-presence-badge <?php echo esc_attr( 'Yes' === $fbc_present ? 'is-present' : 'is-missing' ); ?>">
													<?php echo esc_html( $fbc_present ); ?>
												</span>
											</td>
											<td><?php self::render_log_response( isset( $log['response'] ) ? $log['response'] : '' ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</section>

				<form id="dpfb-process-queue-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
					<?php wp_nonce_field( 'dpfb_process_queue' ); ?>
					<input type="hidden" name="action" value="dpfb_process_queue">
				</form>
				<form id="dpfb-reset-tracking-cache-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
					<?php wp_nonce_field( 'dpfb_reset_tracking_cache' ); ?>
					<input type="hidden" name="action" value="dpfb_reset_tracking_cache">
				</form>
			</div>
		</div>
		<?php
	}
}
