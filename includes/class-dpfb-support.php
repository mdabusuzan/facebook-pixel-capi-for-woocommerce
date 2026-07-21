<?php
/**
 * Built-in support and documentation screen.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Support screen controller.
 */
class DPFB_Support {
	/**
	 * Parent admin page slug.
	 *
	 * @var string
	 */
	private const PARENT_PAGE_SLUG = 'devpsoft-fb-pixel-capi';

	/**
	 * License page slug.
	 *
	 * @var string
	 */
	private const LICENSE_PAGE_SLUG = 'devpsoft-fb-pixel-capi-license';

	/**
	 * Support page slug.
	 *
	 * @var string
	 */
	private const PAGE_SLUG = 'devpsoft-fb-pixel-capi-support';

	/**
	 * Documentation tab slug.
	 *
	 * @var string
	 */
	private const DOCS_TAB_SLUG = 'devpsoft-fb-pixel-capi-support-docs';

	/**
	 * Video tab slug.
	 *
	 * @var string
	 */
	private const VIDEO_TAB_SLUG = 'devpsoft-fb-pixel-capi-support-video';

	/**
	 * FAQ tab slug.
	 *
	 * @var string
	 */
	private const FAQ_TAB_SLUG = 'devpsoft-fb-pixel-capi-support-faq';

	/**
	 * Bug report tab slug.
	 *
	 * @var string
	 */
	private const BUG_TAB_SLUG = 'devpsoft-fb-pixel-capi-support-bug-report';

	/**
	 * Bootstrap support hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 31 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'current_screen', array( __CLASS__, 'suppress_external_notices' ) );
		add_action( 'admin_head', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'all_admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'network_admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
		add_action( 'user_admin_notices', array( __CLASS__, 'suppress_external_notices' ), 0 );
	}

	/**
	 * Register support submenu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		if ( ! DPFB_License_Manager::is_active() ) {
			return;
		}

		add_submenu_page(
			self::PARENT_PAGE_SLUG,
			__( 'Support', 'devpsoft-fb-pixel-capi' ),
			__( 'Support', 'devpsoft-fb-pixel-capi' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue support-only assets.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		$page_raw = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$page     = is_scalar( $page_raw ) ? sanitize_key( (string) $page_raw ) : '';

		if ( self::PARENT_PAGE_SLUG . '_page_' . self::PAGE_SLUG !== $hook && self::PAGE_SLUG !== $page ) {
			return;
		}

		$support_css = DPFB_PLUGIN_DIR . 'assets/css/support.css';

		wp_enqueue_style(
			'dpfb-support',
			DPFB_PLUGIN_URL . 'assets/css/support.css',
			array(),
			file_exists( $support_css ) ? (string) filemtime( $support_css ) : DPFB_VERSION
		);
	}

	/**
	 * Hide unrelated admin notices on the support screen.
	 *
	 * @param mixed $screen Current screen object when available.
	 * @return void
	 */
	public static function suppress_external_notices( $screen = null ): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page_raw          = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$page              = is_scalar( $page_raw ) ? sanitize_key( (string) $page_raw ) : '';
		$is_support_screen = self::PAGE_SLUG === $page;

		if ( ! $is_support_screen && $screen instanceof WP_Screen ) {
			$is_support_screen = self::PARENT_PAGE_SLUG . '_page_' . self::PAGE_SLUG === $screen->id;
		}

		if ( ! $is_support_screen ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Get built-in support pages.
	 *
	 * @return array<string, array{title:string,description:string,items:array<int,string>,sections?:array<int,array{heading:string,items:array<int,string>,id?:string,html_items?:array<int,string>,table?:array<int,array{setting:string,recommended:string,guidance:string,link_url?:string,link_label?:string}>}>,email?:string,video_embed?:string}>
	 */
	private static function get_pages(): array {
		return array(
			self::DOCS_TAB_SLUG  => array(
				'title'       => __( 'Documentation', 'devpsoft-fb-pixel-capi' ),
				'description' => __( 'Professional built-in setup guide for accurate Meta Pixel, CAPI, WooCommerce events, deduplication, and clean buyer signals.', 'devpsoft-fb-pixel-capi' ),
				'items'       => array(
					__( 'Before live ads, confirm Pixel ID, CAPI token, domain verification, thank-you URL, and browser/server deduplication.', 'devpsoft-fb-pixel-capi' ),
					__( 'After installing any new plugin version, test and verify it on your own website before relying on it for live use. You are responsible for final validation and live-site decisions.', 'devpsoft-fb-pixel-capi' ),
				),
				'sections'    => array(
					array(
						'heading' => __( 'Quick Overview', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Core production summary.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Browser Pixel + CAPI', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use both channels together for stronger Meta tracking coverage.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Deduplication', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Browser and server events must share the same event_id.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'WooCommerce Signals', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Purchase, cart, checkout, registration, click, form, scroll, search, category, and customer segment events are supported.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Improve Event Match Quality', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this checklist to improve customer match coverage before scaling live ads.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Ad Click ID', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Preserve fbclid on ad landing URLs so _fbc can be created and sent when available.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Checkout / Account / Form Fields', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Collect valid email, phone, name, address, DOB, and gender fields only when available and allowed by consent.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Browser Pixel + CAPI Deduplication', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep Browser Pixel, Conversion API, and matching event_id enabled so Meta can deduplicate browser and server events.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Cache / Optimization Plugins', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Do not let cache, Delay JS, JS combine, CDN, security rules, or optimization plugins block Pixel/CAPI scripts or AJAX requests.', 'devpsoft-fb-pixel-capi' ),
								'link_url'    => '#dpfb-speed-plugin-setup',
								'link_label'  => __( 'Open Speed Plugin Setup', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Plugin Dashboard Order', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Configure in this order.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Dashboard', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 1', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review Pixel/CAPI status, retry queue, saved logs, checklist, and tracking guarantees.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Pixel Settings', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 2', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Configure Pixel ID, Browser Pixel, External ID, domain verification, advanced matching, and deduplication.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Incomplete Orders', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 3', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Configure captured carts, abandoned timing, retention, email recovery, SMS recovery, and recovered order matching.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'CAPI Settings', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 4', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Configure CAPI token, server channel, match quality, and hashing.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Event Controls', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 5', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Configure ecommerce, engagement, click, search, category, form, DOB, and segment events.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Landing Page Ad Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 6', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Configure order button tracking only for direct-response landing pages.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'WooCommerce Rules', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 7', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Configure content IDs, product handling, purchase status, and purchase value rules.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test & Debug', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 8', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Validate Meta Test Events, debug logs, retry queue, and reset actions.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Event Logs', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Step 9', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review event name, event ID, status, transport, FBP, FBC, and Meta response.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Required Before Going Live', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Complete these before live ads.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Meta Pixel ID', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add the numeric Pixel ID from Meta Events Manager.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'CAPI Access Token', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add the System User access token and keep it private.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Domain Verification', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'DNS/name server verification is best. Plugin meta tag output can be used when needed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'WooCommerce Return URL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Payment gateways must return buyers to the order-received/thank-you page.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Recommended ON/OFF Settings - Pixel Settings', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table for the recommended production Pixel settings.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Meta Pixel ID', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add the numeric Pixel ID from Meta Events Manager. Browser tracking cannot initialize without it.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Browser Pixel', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Required for browser-side Pixel events and deduplication.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Consent Gate', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF by default. Turn ON only when cookie/tracking consent is required for selected traffic.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable External ID (pbid)', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Creates a first-party browser ID and sends it as external_id for stronger match quality.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'External ID Cookie Days', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '730', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( '730 days is the recommended default when your privacy policy allows it. Use a shorter period if compliance requires shorter retention.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Verify Your Domain', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Recommended', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'DNS/name server verification is best and more permanent. Plugin meta tag output can be used when needed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Browser Advanced Matching', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Hashes available customer data and improves match quality.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Automatic Deduplication', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Prevents duplicate counting across browser and server events.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Recommended ON/OFF Settings - Conversion API Settings', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table for the recommended production Conversion API settings.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'CAPI Access Token', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add the System User access token from Meta Events Manager and keep it private.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Conversion API', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Enables server events, retry queue, and stronger match quality.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Geo-based LDU', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF by default. Turn ON only when US/CA privacy or Limited Data Use rules apply.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Server Match Quality Boost', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Sends IP, user agent, _fbp, _fbc, and fbclid fallback when available.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Server Data Hashing', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Normalizes and SHA-256 hashes user data before sending.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Event Controls', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table to decide what should stay ON, OFF, or conditional for a production ecommerce store.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'PageView', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks page entry and provides the base Meta traffic signal.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'ViewContent', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks product detail views for ecommerce optimization.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'AddToCart', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'ON for normal ecommerce stores. If Landing Page Ad Mode is ON, keep regular AddToCart OFF and fire AddToCart only from the configured order button.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'RemoveFromCart', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks real cart removals and helps cart behavior reporting.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'InitiateCheckout', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'ON for normal ecommerce stores. If Landing Page Ad Mode is ON, keep regular InitiateCheckout OFF and fire it when the customer starts entering checkout information.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks eligible WooCommerce purchases with duplicate prevention.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Login', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks successful website logins only.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'CompleteRegistration', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks new account registrations, not regular login events.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Date of Birth Matching', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Sends DOB only when the checkout or account form provides a valid date of birth with customer consent. Gender matching is also supported when billing_gender, gender, or sex provides m/f-compatible data.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'TimeOnPage', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use 30 seconds as a practical production default for engaged visitors.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'TimeOnPage Seconds', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '30', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Minimum is 5 seconds. 30 seconds is a good production default.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'PageScroll', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use 50 percent scroll depth as a practical production default.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'PageScroll Percent', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '50', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Fires PageScroll when the visitor reaches 50 percent scroll depth.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Form', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks form submissions without capturing field values.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Form Exclusions', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add comma-separated CSS selectors for forms you do not want to track, such as search or comment forms.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'OutboundClick', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks clicks to external domains.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'InternalClick', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks internal navigation clicks so store owners can understand which pages, products, or offers visitors open.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'EmailClick', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Useful for lead intent without storing the full email value.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'PhoneClick', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Useful for call intent without storing the full phone value.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Download', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks file download intent.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Auto Event Delay (ms)', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '0', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep 0 by default. Add a delay only when troubleshooting click/form server dispatch timing.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Click Exclusions', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add comma-separated URL fragments such as /wp-admin, #, or javascript: when those clicks should not be tracked.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'ViewCategory', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks WooCommerce category archive views.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Search', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks on-site search intent.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'FirstTimeBuyer', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Useful for first-time buyer audiences when the buyer has no prior eligible orders.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'ReturningCustomer', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Useful for repeat buyer audiences when the buyer has prior eligible orders.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'FrequentShopper', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks frequent shopper customer segments.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'VipClient', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks high-value customer segmentation.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'BigWhale', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks lifetime-spend based premium customer audiences.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Landing Page Ad Mode', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table for ad landing pages where an Order Now button sends visitors to WooCommerce checkout.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Enable Landing Page Ad Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only for dedicated ad landing pages. Keep OFF for normal ecommerce stores.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Landing Page Order Button ID', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'dp-order-now', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add this ID to the Order Now button, link, text, or top checkout element that should move the visitor into checkout.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Regular AddToCart', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'For normal stores keep ON. When Landing Page Ad Mode is ON, keep regular AddToCart OFF and fire AddToCart only from the configured order button click.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Regular InitiateCheckout', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'For normal stores keep ON. When Landing Page Ad Mode is ON, fire InitiateCheckout when the customer starts entering checkout or customer information.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Page Open Signal', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Do not fire AddToCart or InitiateCheckout only because a visitor opened the landing page. That creates weak buyer signals and can increase ad cost.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Purchase must still fire only from a real eligible WooCommerce order.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Before Live Ads', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Verify the button ID, checkout form behavior, and real order signal before running live campaigns.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'WooCommerce Rules & Testing', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table for WooCommerce purchase and catalog rules.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Use SKU as content_ids', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only if your Meta catalog matches products by SKU. Otherwise keep OFF.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Treat variable products like simple products', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Uses the parent product ID instead of the selected variation ID when the catalog matches parent products.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Product Tags', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF by default. Enable only for internal analytics needs.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Allow Purchase on processing', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF to avoid fake or unconfirmed purchases. Confirm first, then send Purchase when the order reaches completed status.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Allow Purchase on completed', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Tracks purchases when orders reach completed status.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase Value Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'order_total', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Best default for normal ecommerce stores.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase Value Percent', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '100', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Used only with percent_of_total mode.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase Value Fixed', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '0', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep 0 unless fixed purchase values are intentionally used.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Test & Debug Settings', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table for testing controls and live-ad safety.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Enable Test Event Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Testing Only', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only during Meta Test Events validation. Keep OFF while ads are running.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test Event Code', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Testing Only', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add the Meta test code only during testing. Do not use it for live traffic.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Debug Logging', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Testing Only', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep ON only during testing or troubleshooting. Keep OFF while ads are running.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Process Queue Now', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'When Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use when failed events need a manual retry.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Reset Tracking Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Testing Only', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use only for testing or troubleshooting. Avoid during live traffic and active ads.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Validation Checklist', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Validate only what matters before live traffic.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Pixel + CAPI', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Save Pixel ID and CAPI token, then keep Browser Pixel and Conversion API enabled.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test Event Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Testing Only', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only while validating in Meta Test Events.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'PageView', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Confirm', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Visit the site and confirm PageView.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'ViewContent', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Confirm', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Open a product and confirm ViewContent.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'AddToCart', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Confirm', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'For normal stores, add a product to cart. For Landing Page Ad Mode, click the configured order button.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'InitiateCheckout', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Confirm', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Open checkout or start customer information entry and confirm InitiateCheckout.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Confirm', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Place a test order and confirm browser/server deduplication.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Event Logs', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review status, FBP, FBC, event_id, transport, and Meta response, then turn Test Event Mode OFF.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Event Health and Event Logs', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use logs for fast production checks.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Event Name', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Shows which event fired, such as PageView, Purchase, or InternalClick.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Event ID', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Key identifier for browser/server deduplication.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Status', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Success means Meta accepted the event; failed means the Meta response should be reviewed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Transport', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Shows whether the event came from browser, server, or retry queue.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'FBP / FBC', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'FBP shows browser-session coverage. FBC appears when an ad click or fbclid is available.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Troubleshooting', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use only when an issue appears.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Browser Pixel inactive', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Confirm Pixel ID is numeric, Browser Pixel is enabled, and cache is cleared.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'CAPI failed', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Check access token, Pixel ID, server firewall, and Meta response.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase browser missing', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Confirm the payment gateway returns buyers to WooCommerce thank-you/order-received page.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Duplicate Purchase', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep Automatic Deduplication enabled and avoid repeatedly resetting/testing the same order.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Retry Queue increasing', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Inspect Meta error responses, check token permissions, then use Process Queue Now when needed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'InternalClick noisy or failed', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Check', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review click exclusions, URL fragments, AJAX/navigation conflicts, and response logs.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Best Production Configuration', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this summary table before going live.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Recommended ON', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Browser Pixel, Conversion API, Advanced Matching, Automatic Deduplication, External ID, Server Match Quality Boost, Server Data Hashing, PageView, ViewContent, RemoveFromCart, Purchase, Login, CompleteRegistration, TimeOnPage, PageScroll, Form, OutboundClick, InternalClick, EmailClick, PhoneClick, Download, ViewCategory, Search, FirstTimeBuyer, ReturningCustomer, FrequentShopper, VipClient, BigWhale, and variable products like simple products.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Recommended OFF by default', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Consent Gate, Geo-based LDU, Test Event Mode after testing, Test Event Code while ads are running, Debug Logging while ads are running, Product Tags, Landing Page Ad Mode for normal stores, and Fixed Purchase Value unless intentionally used.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'AddToCart, InitiateCheckout, SKU as content_ids, and Landing Page Ad Mode. Use each based on store structure and campaign flow.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Credentials', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Private', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep tokens private and rotate credentials immediately if they are exposed.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Final Go-Live Rule', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Follow this final order after Meta Test Events validation and before live campaigns.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Browser Pixel + CAPI', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep both channels enabled.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Automatic Deduplication', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep ON so browser and server events do not count twice.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Purchase + Checkout', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Confirm', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Verify both events in Event Logs.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Retry Queue', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Clear', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review failed events and process the queue before relying on live traffic.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed / WP Rocket', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'If a speed plugin is active, verify cache exclusions and JS settings before live ads.', 'devpsoft-fb-pixel-capi' ),
								'link_url'    => '#dpfb-speed-plugin-setup',
								'link_label'  => __( 'Open Speed Plugin Setup', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test Event Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn OFF after Meta Test Events validation is complete.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Debug Logging', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF during live ads unless troubleshooting is required.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test Event Code', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Empty', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Remove the test code before live traffic so events are not marked as test traffic.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Live Ads', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Run only after Pixel, CAPI, deduplication, checkout, purchase, logs, and test cleanup are confirmed.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Incomplete Order Recovery', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table to capture real checkout leads and recover them without creating fake orders.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Captured Carts Tab', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use this tab to capture checkout leads, review lead status, cart contents, captured time, and recovered time.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Enable Incomplete Orders', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON when the store wants checkout lead recovery. Purchase tracking remains unchanged.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Autosave Draft Order', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Auto', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Maintains one temporary WooCommerce Autosave draft per visitor session when valid contact data exists. Real Purchase events stay unchanged.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Abandoned After Minutes', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '30', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Lead becomes abandoned only if no WooCommerce order is matched after this time.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Retention Days', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '30', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Recovered, ignored, and abandoned leads older than this are cleaned automatically.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Recovered Count', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Real Order', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'A lead is recovered only when matched to a real WooCommerce order by session, phone, or email.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Auto-stop After Recovery', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Email and SMS automation stop after a lead is matched to a recovered WooCommerce order.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Analytics Cards', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review Captured Leads, Hot Leads, Contacted, Recovered, and Recovery Rate to judge recovery performance.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Lead Score / Hot Leads', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Hot Leads are score 70 or higher and should be prioritized for manual follow-up.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Lead Status Actions', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use Contacted, Ignored, Recovered, Delete, and bulk actions to keep the lead list clean.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Create Order', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Create a pending WooCommerce order from a saved lead only when manual recovery is needed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Courier Check', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Optional', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Appears only when the courier history integration is available and helps verify customer phone history.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Email Automation Tab', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use this tab to configure first and second email recovery steps, templates, test email, and email sending log.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Auto Email Follow-up', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only after WordPress mail or SMTP is ready. Use {name}, {checkout_url}, and {cart_contents} tags.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Email Delay', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '30 minutes', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Send the first recovery email after the lead becomes abandoned.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'First Email Subject / Message', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep the subject short and include {checkout_url} in the message so the buyer can return to checkout.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Second Email Delay', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '24 hours', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Send only if the lead is still not recovered after the second delay.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Second Email Subject / Message', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use a reminder message and keep {checkout_url} available for recovery.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test Email + Email Log', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Send a test email first, then review email time, status, and recovered order.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'SMS Automation Tab', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use this tab to configure SMS provider, credentials, two SMS templates, test SMS, and SMS sending log.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Auto SMS Follow-up', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only after the SMS provider credentials or webhook are configured and tested.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'SMS Provider', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Choose Custom Hook, Custom HTTPS Webhook, BulkSMSBD, Alpha SMS, Bulk SMS Dhaka, SMSinBD, Zan Comm, Twilio, Vonage, MessageBird, Plivo, or ClickSend.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'SMS Credentials', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Fill API key, sender/from, username, API secret/auth token, gateway URL, webhook URL, or webhook token based on the selected provider guide.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'First SMS Delay', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '5 minutes', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Send the first SMS after the lead becomes abandoned.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'SMS Template Step 1', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use a short message with {name}, {checkout_url}, and optional {cart_contents}.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Second SMS Delay', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '5 min / 24 hours', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Send the second SMS after the first SMS only if the lead is still not recovered.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'SMS Template Step 2', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use a reminder message and keep {checkout_url} available for recovery.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Test SMS + SMS Log', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Send a test SMS first, then review SMS count, last SMS time, status, and recovered order.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Export CSV', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use for manual follow-up, reporting, or support review.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Order Control', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table to control risky orders, courier verification, dispatch buttons, block lists, and invoice printing.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Order Control Module', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON when the store needs order risk tools. Keep OFF if only Pixel/CAPI tracking is needed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Duplicate Order Detector', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Shows duplicate warnings in WooCommerce orders by matching recent phone-based order signals.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Courier History Check', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Enable only after adding an authorized FraudBD, Fraud.bd, or custom history API credential.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Customer Access Controls', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Phone, email, and IP controls can block or restore risky customer access from order screens.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Block List', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Maintain blocked phones, emails, and IPs in compact lists. IP ranges may use CIDR when needed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Send To Courier', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Enable only after courier API credentials are saved. Supports Steadfast, Pathao, and RedX dispatch buttons.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Courier API Credentials', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Steadfast needs API key and secret. Pathao needs base URL, client credentials, store, city, zone, and area. RedX needs base URL and token.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Order Table Columns', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Auto', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'When enabled, WooCommerce orders can show Courier History, Duplicate Warning, Access, Send To Courier, and Invoice columns.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Invoice Print', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Adds a secure print action with store logo, brand color, address, contact, business ID, return policy, and thank-you note settings.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Courier Outcome History', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'History excludes autosave, current, and marked duplicate orders. Synced courier status is used when available.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Clear Courier Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use after importing, correcting, or merging orders so duplicate and history checks refresh correctly.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Security Scope', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Private', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Courier, history, and SMS/API credentials are admin-side only and must not be shared publicly.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'heading' => __( 'Catalog Feed', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table to generate a clean WooCommerce product feed for Facebook and Instagram catalog ads.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Enable Catalog Feed', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Turn ON only when the store uses Meta Commerce Manager catalog or dynamic product ads.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Feed URL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Copy the tokenized static XML feed URL into Meta Commerce Manager as a scheduled data feed.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Manual Generate Feed', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use after changing products, categories, prices, stock, or feed settings before testing in Meta.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Automatic Schedule', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep the static feed updated without generating it on every request.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Exclude Out-of-stock Products', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Recommended for ad quality so unavailable products are not exported.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Category Include List', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'As Needed', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Select WooCommerce categories to include. If none are selected, all categories are included.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Content ID Matching', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Feed health shows whether catalog IDs use SKU first then ID, or product ID only, matching WooCommerce Rules.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Variant Attributes', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Export variation attributes such as color, size, material, and pattern when available.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Advanced Category Mapping', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Optional', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add Google product category and Meta category only when catalog quality or ad policy requires them.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Feed Product Fields', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Auto', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'The feed exports title, description, link, image, price, sale price, availability, condition, brand, GTIN, MPN, and categories when available.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Brand / GTIN / MPN', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Recommended', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add brand, GTIN, or MPN when possible to improve catalog quality. Brand falls back to store name when missing.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Feed Health', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Review', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Review product count, last generated time, content ID matching, and missing catalog quality identifiers.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Security Scope', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Private', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'The feed file uses a generated token in the URL and is written as a static XML file in uploads.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
					array(
						'id'      => 'dpfb-speed-plugin-setup',
						'heading' => __( 'Speed Plugin Setup - LiteSpeed / WP Rocket', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use this table when a store uses LiteSpeed Cache, WP Rocket, or another speed plugin with WooCommerce and live ads.', 'devpsoft-fb-pixel-capi' ),
						),
						'table'   => array(
							array(
								'setting'     => __( 'Goal', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep speed optimizations without delaying Pixel/CAPI events, checkout, payment return, cart, or order recovery behavior.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Cart / Checkout Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Never cache cart, checkout, my-account, order-received, payment return, or thank-you URLs.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed Do Not Cache URIs', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add /cart/*, /checkout/*, /checkout/order-received/*, /my-account/*, /thank-you/*, /wc-api/*, /wp-json/wc/*, /wp-json/wc-admin/*, /wp-json/*, /wp-admin/admin-ajax.php, and /wp-login.php.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'WP Rocket Never Cache URLs', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Add each dynamic WooCommerce URL on its own line. Use careful regex only for known checkout or order URL groups.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed Public Cache TTL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '86400', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use 86400 seconds for normal public pages such as products, categories, landing pages, and blog pages.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed Private Cache TTL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '1800', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use 1800 seconds for private/session-related cache. Keep cart, checkout, account, and order pages excluded.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed Front Page TTL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '21600', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use 21600 seconds to keep the homepage fast without rebuilding too often.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed Feed TTL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '86400', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use 86400 seconds for RSS/feed cache because feed requests do not need checkout-level freshness.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed REST TTL', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( '300', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Use a short 300-second REST TTL. If WooCommerce, courier, verification, or recovery data becomes stale, exclude the affected REST routes.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Browser Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON / 86400', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Browser Cache can stay ON with 86400 seconds. Purge and hard refresh after plugin, CSS, JS, price, offer, or landing page changes.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'LiteSpeed Crawler', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON / 3600', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Crawler may stay ON with a 3600-second crawl interval to warm public cache without excessive server pressure.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'REST API Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Depends', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'If checkout, cart fragments, order verification, courier API, or recovery AJAX has stale data, disable REST caching or exclude affected routes.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'JS Combine', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF for safer Pixel, checkout, recovery, and payment scripts. Combining scripts can change execution order.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Delay JavaScript', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Safest setting for live ads. Delay can postpone or miss PageView, AddToCart, InitiateCheckout, Purchase, and recovery events.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'If Delay JS Must Stay ON', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Exclude', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Exclude connect.facebook.net, fbevents.js, fbq, dpfb-tracking, dpfb-incomplete-orders, dpfb-landing-page-ad-mode, checkout, and payment scripts.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'JS Minify', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Test', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Can stay ON only if Meta Test Events, Pixel Helper, checkout, payment, and recovery forms still work correctly.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'CSS Minify', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Can stay ON for speed. Retest admin UI, checkout, landing pages, and order buttons after enabling.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Guest Mode', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'ON / Test', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Can improve speed, but must be tested with Pixel/CAPI events, checkout, AddToCart, InitiateCheckout, and Purchase.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Logged-in / Admin Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Do not cache admin, login, license, order control, catalog feed admin, or support screens.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Cache Logged-in Users', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF to avoid account, checkout session, order control, and admin-state issues.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Cache Login Page', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'OFF', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Keep OFF to avoid login nonce/session issues, especially with custom login, license, or security features.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Object Cache', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Test Only', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Redis or Memcached can be used, but purge after product, price, checkout, courier, or plugin setting changes.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'After Changing Settings', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Purge all cache, hard refresh, then confirm PageView, ViewContent, AddToCart, InitiateCheckout, Purchase, and Event Logs.', 'devpsoft-fb-pixel-capi' ),
							),
							array(
								'setting'     => __( 'Live Ads Safety', 'devpsoft-fb-pixel-capi' ),
								'recommended' => __( 'Required', 'devpsoft-fb-pixel-capi' ),
								'guidance'    => __( 'Do not enable aggressive JS delay/combine during running ads unless the full funnel is retested and confirmed.', 'devpsoft-fb-pixel-capi' ),
							),
						),
					),
				),
			),
			self::VIDEO_TAB_SLUG => array(
				'title'       => __( 'Video Guide', 'devpsoft-fb-pixel-capi' ),
				'description' => __( 'Short guide with only the most important setup points.', 'devpsoft-fb-pixel-capi' ),
				'video_embed' => 'https://www.youtube.com/embed/JyGxfXlGhjg',
				'items'       => array(),
				'sections'    => array(
					array(
						'heading'    => __( 'Setup Rule', 'devpsoft-fb-pixel-capi' ),
						'items'      => array(),
						'html_items' => array(
							sprintf(
								/* translators: %s: Documentation tab URL. */
								__( 'This video covers only the important points. For complete plugin setup, follow the <a href="%s">Documentation</a> tab before going live.', 'devpsoft-fb-pixel-capi' ),
								esc_url(
									add_query_arg(
										array(
											'page'        => self::PAGE_SLUG,
											'support_tab' => self::DOCS_TAB_SLUG,
										),
										admin_url( 'admin.php' )
									)
								)
							),
						),
					),
				),
			),
			self::FAQ_TAB_SLUG   => array(
				'title'       => __( 'FAQ', 'devpsoft-fb-pixel-capi' ),
				'description' => __( 'Sales-focused answers for WooCommerce advertisers who need cleaner Meta Pixel and CAPI tracking.', 'devpsoft-fb-pixel-capi' ),
				'items'       => array(
					__( 'Use these answers to explain what clean tracking can and cannot do for ad performance.', 'devpsoft-fb-pixel-capi' ),
				),
				'sections'    => array(
					array(
						'heading' => __( 'Can this plugin help improve ad performance?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Yes, it can help improve the tracking foundation by sending cleaner Browser Pixel and Server CAPI events to Meta.', 'devpsoft-fb-pixel-capi' ),
							__( 'Better tracking data can support better ad optimization, but final results still depend on product, offer, creative, audience, budget, website speed, and campaign strategy.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'How can better tracking support more sales?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'When Meta receives accurate ViewContent, AddToCart, InitiateCheckout, and Purchase events, campaigns can learn from real buyer actions instead of weak or incomplete signals.', 'devpsoft-fb-pixel-capi' ),
							__( 'Clean tracking helps reporting, retargeting, lookalike quality, and conversion optimization over time.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Does this plugin guarantee sales?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'No. The plugin improves tracking quality only. Sales depend on product demand, offer, price, trust, creative, audience, landing page, checkout experience, and marketing strategy.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Why is accurate Purchase tracking important?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Purchase is the strongest buyer signal for Meta. Duplicate, fake, missing, failed, or test Purchase events can confuse campaign learning and reporting.', 'devpsoft-fb-pixel-capi' ),
							__( 'This plugin is designed to send clean WooCommerce Purchase events with deduplication and configured purchase-status rules.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Why use Pixel + CAPI instead of only Browser Pixel?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Browser Pixel alone can lose data because of browser restrictions, privacy settings, ad blockers, or script optimization issues.', 'devpsoft-fb-pixel-capi' ),
							__( 'Server-side CAPI gives Meta an additional server signal and helps improve reliability when browser tracking is limited.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Why do browser and server events both appear in Meta?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'This is normal. The same customer action can be sent from Browser Pixel and Server CAPI.', 'devpsoft-fb-pixel-capi' ),
							__( 'Deduplication uses matching event IDs so Meta can understand both events belong to the same action instead of counting twice.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Can this plugin reduce wasted ad spend?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'It can reduce tracking-related waste by avoiding duplicate, invalid, or missing conversion signals.', 'devpsoft-fb-pixel-capi' ),
							__( 'Ad spend efficiency still depends on campaign setup, targeting, creative quality, offer strength, and store conversion rate.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Why is Event Match Quality low?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Match quality depends on available customer data, checkout fields, consent, browser restrictions, privacy settings, and Meta processing.', 'devpsoft-fb-pixel-capi' ),
							__( 'The plugin can send available normalized and hashed data, but it cannot force Meta to rate match quality higher.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Can cache or speed plugins affect tracking?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Yes. Cache, CDN, Delay JS, JS combine, security plugins, third-party tracking plugins, or custom code can delay or block Pixel/CAPI events.', 'devpsoft-fb-pixel-capi' ),
							__( 'Follow the Speed Plugin Setup section before running live ads.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Can I use this with another Pixel plugin?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'It is not recommended. Multiple Pixel or CAPI plugins can create duplicate events, wrong event IDs, inconsistent parameters, and Meta Event Manager warnings.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'When should Reset Tracking Cache be used?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Use it only when old tracking IDs, test state, or stale browser cookies are causing a confirmed tracking issue.', 'devpsoft-fb-pixel-capi' ),
							__( 'Avoid unnecessary resets while live ads are running.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'What support is included?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Support covers plugin installation, basic setup guidance, and verified plugin-related bugs.', 'devpsoft-fb-pixel-capi' ),
							__( 'Facebook Ads consulting, full website troubleshooting, hosting/cache/CDN issues, and third-party plugin conflicts are outside standard plugin support.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'What should I send when reporting a bug?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Send your website URL, plugin version, WordPress/WooCommerce/PHP versions, sanitized screenshots of plugin settings, Meta Event Manager warnings, affected order/event details, and clear steps to reproduce.', 'devpsoft-fb-pixel-capi' ),
							__( 'Do not send access tokens, passwords, license keys, or full customer personal data.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'What is the main goal of this plugin?', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'The main goal is to help WooCommerce stores send accurate Pixel and CAPI events to Meta as cleanly as possible for reporting, campaign learning, retargeting, and conversion optimization.', 'devpsoft-fb-pixel-capi' ),
						),
					),
				),
			),
			self::BUG_TAB_SLUG   => array(
				'title'       => __( 'Bug Report', 'devpsoft-fb-pixel-capi' ),
				'description' => __( 'Report verified plugin-related bugs by email with clear technical details. No form is used on this page.', 'devpsoft-fb-pixel-capi' ),
				'email'       => 'support@devpsoft.com',
				'items'       => array(
					__( 'Send only verified plugin-related bugs or technical issues.', 'devpsoft-fb-pixel-capi' ),
					__( 'Include proper details, screenshots, video, sanitized error logs, and reproduction steps.', 'devpsoft-fb-pixel-capi' ),
					__( 'Every report is reviewed and verified before any support action is considered.', 'devpsoft-fb-pixel-capi' ),
				),
				'sections'    => array(
					array(
						'heading' => __( 'Required Report Details', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Website URL, WordPress version, WooCommerce version, PHP version, and plugin version.', 'devpsoft-fb-pixel-capi' ),
							__( 'Order email and the last 4 digits of your license key. Do not send the full license key.', 'devpsoft-fb-pixel-capi' ),
							__( 'Affected event, order, page, admin screen, or setting.', 'devpsoft-fb-pixel-capi' ),
							__( 'Meta Event Manager proof, Test Events proof, or Pixel Helper proof showing the reported tracking issue.', 'devpsoft-fb-pixel-capi' ),
							__( 'Steps to reproduce, expected result, actual result, screenshots, video, and sanitized debug/error logs.', 'devpsoft-fb-pixel-capi' ),
							__( 'Confirm the issue on the latest plugin version.', 'devpsoft-fb-pixel-capi' ),
							__( 'Do not send access tokens, license keys, passwords, or full customer personal data.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Review Policy', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Submitting a report does not guarantee an instant fix, custom solution, feature addition, compensation, priority support, full troubleshooting, personal setup assistance, or guaranteed fix.', 'devpsoft-fb-pixel-capi' ),
							__( 'Theme conflicts, third-party plugin conflicts, cache/CDN/hosting issues, custom code, Meta account issues, and user-side setup mistakes are not considered plugin defects.', 'devpsoft-fb-pixel-capi' ),
							__( 'If a plugin-side issue is confirmed, support, guidance, suggestion, or a future update may be provided based on issue type, validity, and priority.', 'devpsoft-fb-pixel-capi' ),
						),
					),
					array(
						'heading' => __( 'Support Misuse', 'devpsoft-fb-pixel-capi' ),
						'items'   => array(
							__( 'Repeated unsupported requests, unrelated troubleshooting demands, misleading plugin-defect claims, excessive messaging, unreasonable pressure, abusive behavior, or repeated training-style questioning may be treated as support misuse.', 'devpsoft-fb-pixel-capi' ),
							__( 'Support misuse may result in support limitation, delayed response, paid troubleshooting requirement, temporary suspension, or permanent support termination.', 'devpsoft-fb-pixel-capi' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Render support page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! DPFB_License_Manager::is_active() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::LICENSE_PAGE_SLUG ) );
			exit;
		}

		$active_tab_raw = filter_input( INPUT_GET, 'support_tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$active_tab     = is_scalar( $active_tab_raw ) ? sanitize_key( (string) $active_tab_raw ) : '';
		$pages          = self::get_pages();

		if ( ! array_key_exists( $active_tab, $pages ) ) {
			$active_tab = self::DOCS_TAB_SLUG;
		}

		$current_page = $pages[ $active_tab ];
		?>
		<div class="wrap dpfb-support-wrap dpfb-support-wrap--<?php echo esc_attr( $active_tab ); ?>">
			<div class="dpfb-support-shell">
				<section class="dpfb-support-panel">
					<div class="dpfb-support-header">
						<h1><?php echo esc_html( $current_page['title'] ); ?></h1>
						<p><?php echo esc_html( $current_page['description'] ); ?></p>
					</div>

					<nav class="dpfb-support-tabs" aria-label="<?php esc_attr_e( 'Support pages', 'devpsoft-fb-pixel-capi' ); ?>">
						<?php foreach ( $pages as $slug => $item ) : ?>
							<?php
							$support_tab_url = add_query_arg(
								array(
									'page'        => self::PAGE_SLUG,
									'support_tab' => $slug,
								),
								admin_url( 'admin.php' )
							);
							?>
							<a class="<?php echo esc_attr( $slug === $active_tab ? 'is-active' : '' ); ?>" href="<?php echo esc_url( $support_tab_url ); ?>">
								<?php echo esc_html( $item['title'] ); ?>
							</a>
						<?php endforeach; ?>
					</nav>

					<div class="dpfb-support-content">
						<ul>
							<?php foreach ( $current_page['items'] as $item ) : ?>
								<li><?php echo esc_html( $item ); ?></li>
							<?php endforeach; ?>
						</ul>

						<?php if ( ! empty( $current_page['sections'] ) ) : ?>
							<div class="dpfb-support-sections">
								<?php foreach ( $current_page['sections'] as $section ) : ?>
									<?php $section_id = isset( $section['id'] ) ? sanitize_html_class( (string) $section['id'] ) : ''; ?>
									<div class="dpfb-support-section" <?php echo '' !== $section_id ? 'id="' . esc_attr( $section_id ) . '"' : ''; ?>>
										<h2><?php echo esc_html( $section['heading'] ); ?></h2>
										<ul>
											<?php foreach ( $section['items'] as $item ) : ?>
												<li><?php echo esc_html( $item ); ?></li>
											<?php endforeach; ?>
											<?php if ( ! empty( $section['html_items'] ) ) : ?>
												<?php foreach ( $section['html_items'] as $item ) : ?>
													<li><?php echo wp_kses_post( $item ); ?></li>
												<?php endforeach; ?>
											<?php endif; ?>
										</ul>
										<?php if ( ! empty( $section['table'] ) ) : ?>
											<div class="dpfb-support-table-wrap">
												<table class="dpfb-support-table">
													<thead>
														<tr>
															<th><?php esc_html_e( 'Setting / Event', 'devpsoft-fb-pixel-capi' ); ?></th>
															<th><?php esc_html_e( 'Recommended', 'devpsoft-fb-pixel-capi' ); ?></th>
															<th><?php esc_html_e( 'Customer Guidance', 'devpsoft-fb-pixel-capi' ); ?></th>
														</tr>
													</thead>
													<tbody>
														<?php foreach ( $section['table'] as $row ) : ?>
															<?php $badge_class = self::get_recommended_badge_class( $row['recommended'] ); ?>
															<tr>
																<td><?php echo esc_html( $row['setting'] ); ?></td>
																<td><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $row['recommended'] ); ?></span></td>
																<td>
																	<?php echo esc_html( $row['guidance'] ); ?>
																	<?php if ( ! empty( $row['link_url'] ) && ! empty( $row['link_label'] ) ) : ?>
																		<a class="dpfb-support-inline-link" href="<?php echo esc_url( (string) $row['link_url'] ); ?>"><?php echo esc_html( $row['link_label'] ); ?></a>
																	<?php endif; ?>
																</td>
															</tr>
														<?php endforeach; ?>
													</tbody>
												</table>
											</div>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<?php self::render_video_or_note( $active_tab, $current_page ); ?>
						<?php self::render_email( $current_page ); ?>
					</div>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Get the visual badge class for a recommendation value.
	 *
	 * @param string $recommended Recommended value.
	 * @return string
	 */
	private static function get_recommended_badge_class( string $recommended ): string {
		$value = strtolower( trim( $recommended ) );
		$class = 'dpfb-support-badge dpfb-support-badge--neutral';

		if ( 'on' === $value ) {
			$class = 'dpfb-support-badge dpfb-support-badge--on';
		} elseif ( 'off' === $value ) {
			$class = 'dpfb-support-badge dpfb-support-badge--off';
		} elseif ( 'depends' === $value ) {
			$class = 'dpfb-support-badge dpfb-support-badge--depends';
		} elseif ( 'required' === $value ) {
			$class = 'dpfb-support-badge dpfb-support-badge--required';
		}

		return $class;
	}

	/**
	 * Render support video iframe or the built-in placeholder note.
	 *
	 * @param string               $active_tab   Active tab slug.
	 * @param array<string, mixed> $current_page Current support page.
	 * @return void
	 */
	private static function render_video_or_note( string $active_tab, array $current_page ): void {
		$video_embed = isset( $current_page['video_embed'] ) && is_scalar( $current_page['video_embed'] ) ? (string) $current_page['video_embed'] : '';

		if ( '' !== $video_embed ) :
			?>
			<div class="dpfb-support-video">
				<iframe src="<?php echo esc_url( $video_embed ); ?>" title="<?php esc_attr_e( 'Video Guide', 'devpsoft-fb-pixel-capi' ); ?>" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>
			</div>
			<?php
		elseif ( self::VIDEO_TAB_SLUG === $active_tab ) :
			?>
			<div class="dpfb-support-note">
				<?php esc_html_e( 'Official YouTube video embed will be shown here after the DevPsoft guide video URL is added.', 'devpsoft-fb-pixel-capi' ); ?>
			</div>
			<?php
		endif;
	}

	/**
	 * Render support email block.
	 *
	 * @param array<string, mixed> $current_page Current support page.
	 * @return void
	 */
	private static function render_email( array $current_page ): void {
		if ( empty( $current_page['email'] ) ) {
			return;
		}

		$email = is_scalar( $current_page['email'] ) ? sanitize_email( (string) $current_page['email'] ) : '';
		?>
		<div class="dpfb-support-email">
			<strong><?php esc_html_e( 'Support Email', 'devpsoft-fb-pixel-capi' ); ?></strong>
			<a href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php echo esc_html( $email ); ?></a>
		</div>
		<?php
	}
}
