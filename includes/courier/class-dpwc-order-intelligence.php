<?php
/**
 * WooCommerce focused order protection columns.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cached history verification and duplicate-order warnings.
 */
final class DPWC_Order_Intelligence {
	/**
	 * Cache version option.
	 */
	private const CACHE_VERSION_OPTION = 'dpwc_intelligence_cache_version';

	/**
	 * Register order table and invalidation hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! DPWC_Courier_Manager::is_enabled() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_columns' ), 30 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_columns' ), 30 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_legacy_column' ), 30, 2 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_hpos_column' ), 30, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_dpwc_print_invoice', array( __CLASS__, 'handle_invoice_print' ) );
		$settings = DPWC_Courier_Manager::settings();
		if ( ! empty( $settings['enable_duplicate_check'] ) ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
		}
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'invalidate_order_cache' ), 10, 1 );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'invalidate_order_cache' ), 10, 1 );
	}

	/**
	 * Register duplicate-order warnings on legacy and HPOS order screens.
	 *
	 * @return void
	 */
	public static function register_meta_box(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		foreach ( array_unique( array_filter( $screens ) ) as $screen ) {
			add_meta_box(
				'dpwc-duplicate-warning',
				__( 'Duplicate Order Warning', 'devpsoft-fb-pixel-capi' ),
				array( __CLASS__, 'render_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render duplicate-order details on an order.
	 *
	 * @param WP_Post|WC_Order|mixed $order_object Order screen object.
	 * @return void
	 */
	public static function render_meta_box( $order_object ): void {
		$order_id = is_object( $order_object ) && isset( $order_object->ID ) ? absint( $order_object->ID ) : 0;
		$order    = $order_object instanceof WC_Order ? $order_object : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		?>
		<div class="dpwc-meta-summary">
			<?php self::render_duplicates( $order ); ?>
		</div>
		<?php
	}

	/**
	 * Enqueue compact order table styles on legacy and HPOS screens.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		$css    = DPFB_PLUGIN_DIR . 'assets/css/admin.css';
		$js     = DPFB_PLUGIN_DIR . 'assets/js/order-intelligence.js';

		if ( 'woocommerce_page_wc-orders' !== $hook && 'edit-shop_order' !== $id ) {
			return;
		}

		wp_enqueue_style(
			'dpfb-admin',
			DPFB_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css ) ? (string) filemtime( $css ) : DPFB_VERSION
		);
		wp_enqueue_script(
			'dpwc-order-intelligence',
			DPFB_PLUGIN_URL . 'assets/js/order-intelligence.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : DPFB_VERSION,
			true
		);
		wp_localize_script(
			'dpwc-order-intelligence',
			'DPWCOrderAccess',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'dpwc_toggle_order_access' ),
				'sendNonce' => wp_create_nonce( 'dpwc_send_to_courier' ),
				'error'     => __( 'Unable to update customer access.', 'devpsoft-fb-pixel-capi' ),
				'sendError' => __( 'Unable to send order to courier.', 'devpsoft-fb-pixel-capi' ),
			)
		);
	}

	/**
	 * Add compact order intelligence columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_columns( array $columns ): array {
		$settings = DPWC_Courier_Manager::settings();
		$added    = array();

		foreach ( $columns as $key => $label ) {
			$added[ $key ] = $label;

			if ( 'order_status' !== $key ) {
				continue;
			}

			if ( ! empty( $settings['enable_history_verification'] ) ) {
				$added['dpwc_customer_history'] = __( 'Courier History', 'devpsoft-fb-pixel-capi' );
			}
			if ( ! empty( $settings['enable_duplicate_check'] ) ) {
				$added['dpwc_duplicate'] = __( 'Duplicate Warning', 'devpsoft-fb-pixel-capi' );
			}
			if ( ! empty( $settings['enable_block_list'] ) && ( ! empty( $settings['enable_phone_block'] ) || ! empty( $settings['enable_email_block'] ) || ! empty( $settings['enable_ip_block'] ) ) ) {
				$added['dpwc_access'] = __( 'Access', 'devpsoft-fb-pixel-capi' );
			}
			if ( ! empty( $settings['enable_courier_dispatch'] ) ) {
				$added['dpwc_send_courier'] = __( 'Send To Courier', 'devpsoft-fb-pixel-capi' );
			}
			if ( ! empty( $settings['enable_invoice_print'] ) ) {
				$added['dpwc_invoice_print'] = __( 'Invoice', 'devpsoft-fb-pixel-capi' );
			}
		}

		return $added;
	}

	/**
	 * Render legacy order table content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Order post ID.
	 * @return void
	 */
	public static function render_legacy_column( string $column, int $post_id ): void {
		self::render_column( $column, wc_get_order( $post_id ) );
	}

	/**
	 * Render HPOS order table content.
	 *
	 * @param string         $column Column key.
	 * @param WC_Order|mixed $order  Order object.
	 * @return void
	 */
	public static function render_hpos_column( string $column, $order ): void {
		self::render_column( $column, $order instanceof WC_Order ? $order : wc_get_order( absint( $order ) ) );
	}

	/**
	 * Invalidate cached intelligence after an order change.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function invalidate_order_cache( int $order_id ): void {
		if ( $order_id < 1 ) {
			return;
		}

		self::clear_all_cache();
	}

	/**
	 * Increment the cache namespace.
	 *
	 * @return void
	 */
	public static function clear_all_cache(): void {
		update_option( self::CACHE_VERSION_OPTION, (string) microtime( true ), false );
	}

	/**
	 * Render one module column.
	 *
	 * @param string         $column Column key.
	 * @param WC_Order|false $order  Order.
	 * @return void
	 */
	private static function render_column( string $column, $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( 'dpwc_customer_history' === $column ) {
			DPWC_Courier_History_Verification::render_list_button( $order );
		} elseif ( 'dpwc_duplicate' === $column ) {
			self::render_duplicates( $order );
		} elseif ( 'dpwc_access' === $column ) {
			DPWC_Order_Blocklist::render_access_controls( $order );
		} elseif ( 'dpwc_invoice_print' === $column ) {
			self::render_invoice_print_button( $order );
		} elseif ( 'dpwc_send_courier' === $column ) {
			DPWC_Courier_Dispatch::render_buttons( $order );
		}
	}

	/**
	 * Render secure invoice print action.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_invoice_print_button( WC_Order $order ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'dpwc_print_invoice',
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'dpwc_print_invoice_' . $order->get_id()
		);

		printf(
			'<a class="button button-small dpwc-invoice-print" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( $url ),
			esc_html__( 'Print', 'devpsoft-fb-pixel-capi' )
		);
	}

	/**
	 * Print a compact invoice in a separate admin window.
	 *
	 * @return void
	 */
	public static function handle_invoice_print(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to print invoices.', 'devpsoft-fb-pixel-capi' ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		if ( $order_id < 1 ) {
			wp_die( esc_html__( 'Invalid order selected.', 'devpsoft-fb-pixel-capi' ) );
		}

		check_admin_referer( 'dpwc_print_invoice_' . $order_id );

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'devpsoft-fb-pixel-capi' ) );
		}

		$settings      = DPWC_Courier_Manager::settings();
		$store_name    = '' !== trim( (string) $settings['invoice_store_name'] ) ? (string) $settings['invoice_store_name'] : get_bloginfo( 'name' );
		$store_address = '' !== trim( (string) $settings['invoice_address'] ) ? (string) $settings['invoice_address'] : (string) get_option( 'woocommerce_store_address', '' );
		$store_email   = '' !== trim( (string) $settings['invoice_email'] ) ? (string) $settings['invoice_email'] : get_option( 'admin_email' );
		$brand_color   = sanitize_hex_color( (string) $settings['invoice_brand_color'] );
		$brand_color   = $brand_color ? $brand_color : '#11ecf5';
		$logo_url      = esc_url( (string) $settings['invoice_logo_url'] );
		$website_url   = esc_url( '' !== trim( (string) $settings['invoice_website_url'] ) ? (string) $settings['invoice_website_url'] : home_url( '/' ) );
		$is_cod        = 'cod' === $order->get_payment_method();
		$paid_total    = self::get_invoice_paid_total( $order, $is_cod );
		$due_total     = max( 0, (float) $order->get_total() - $paid_total );
		$due_label     = $is_cod && $due_total > 0 ? __( 'Payable on delivery', 'devpsoft-fb-pixel-capi' ) : __( 'Due', 'devpsoft-fb-pixel-capi' );
		$courier_name  = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_name', true ) );
		$tracking_id   = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_tracking_id', true ) );
		$consignment   = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_consignment_id', true ) );
		$shipping_html = $order->get_formatted_shipping_address();

		nocache_headers();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title>
			<?php
			echo esc_html(
				sprintf(
				/* translators: %s: WooCommerce order number. */
					__( 'Invoice #%s', 'devpsoft-fb-pixel-capi' ),
					$order->get_order_number()
				)
			);
			?>
			</title>
			<style>
				:root{--dpwc-navy:#092143;--dpwc-cyan:<?php echo esc_html( $brand_color ); ?>;--dpwc-border:#dbe3ec;--dpwc-muted:#64748b}
				*{box-sizing:border-box}
				body{margin:0;background:#eef3f8;color:var(--dpwc-navy);font:13px/1.35 Arial,sans-serif}
				.dpwc-invoice{width:min(820px,100%);margin:24px auto;padding:32px;background:#fff;border:1px solid var(--dpwc-border);border-radius:16px;box-shadow:0 18px 45px rgba(9,33,67,.12)}
				.dpwc-invoice__top{display:flex;justify-content:space-between;gap:20px;margin-bottom:18px;padding-bottom:16px;border-bottom:3px solid var(--dpwc-cyan)}
				.dpwc-brand{display:flex;gap:14px;align-items:flex-start}.dpwc-logo{max-width:92px;max-height:64px;object-fit:contain}
				.dpwc-invoice h1,.dpwc-invoice h2{margin:0;color:var(--dpwc-navy)}
				.dpwc-invoice h1{font-size:24px}.dpwc-invoice h2{font-size:14px}
				.dpwc-muted{color:var(--dpwc-muted)}
				.dpwc-meta{text-align:right}.dpwc-meta div{margin-bottom:4px}
				.dpwc-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px}
				.dpwc-grid--three{grid-template-columns:repeat(3,1fr)}
				.dpwc-card{padding:12px;border:1px solid var(--dpwc-border);border-radius:10px;background:#f8fafc}
				table{width:100%;border-collapse:collapse;margin-top:8px}
				th,td{padding:8px 8px;border-bottom:1px solid var(--dpwc-border);text-align:left;vertical-align:top}
				th{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--dpwc-muted);background:#f8fafc}
				td:last-child,th:last-child{text-align:right}
				.dpwc-total{margin-left:auto;width:min(300px,100%);margin-top:10px}
				.dpwc-total div{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid var(--dpwc-border)}
				.dpwc-total strong{font-size:16px}
				.dpwc-note{margin-top:14px;padding-top:12px;border-top:1px solid var(--dpwc-border);display:grid;grid-template-columns:1fr 180px;gap:18px}
				.dpwc-note p{margin:6px 0}
				.dpwc-signature{padding-top:30px;text-align:center;border-top:1px solid var(--dpwc-border);align-self:end}
				.dpwc-footer{margin-top:12px;padding-top:10px;border-top:1px solid var(--dpwc-border);font-size:11px;color:var(--dpwc-muted);text-align:center}
				.dpwc-actions{margin:24px auto 0;width:min(820px,100%);text-align:right}
				.dpwc-print-btn{padding:10px 18px;border:0;border-radius:8px;background:var(--dpwc-navy);color:#fff;font-weight:700;cursor:pointer}
				@media print{@page{size:A4 portrait;margin:8mm}html,body{width:210mm;background:#fff;font-size:11px;line-height:1.25}body{-webkit-print-color-adjust:exact;print-color-adjust:exact}.dpwc-invoice{margin:0 auto;width:100%;max-width:none;min-height:0;padding:8mm;border:0;border-radius:0;box-shadow:none}.dpwc-actions{display:none}.dpwc-invoice__top{margin-bottom:10px;padding-bottom:10px}.dpwc-logo{max-width:70px;max-height:46px}.dpwc-invoice h1{font-size:20px}.dpwc-invoice h2{font-size:12px}.dpwc-card{padding:8px;border-radius:8px}.dpwc-grid{gap:8px;margin-bottom:9px}.dpwc-grid--three{grid-template-columns:repeat(3,1fr)}table{margin-top:6px}th,td{padding:5px 6px}.dpwc-total{margin-top:7px}.dpwc-total div{padding:4px 0}.dpwc-note{margin-top:9px;padding-top:8px;gap:14px;page-break-inside:avoid}.dpwc-signature{padding-top:24px}.dpwc-footer{margin-top:8px;padding-top:7px;font-size:10px}a[href]:after{content:""}}
				@media (max-width:640px){.dpwc-invoice__top,.dpwc-grid,.dpwc-grid--three,.dpwc-note{grid-template-columns:1fr;display:grid}.dpwc-meta{text-align:left}.dpwc-invoice{margin:0;border-radius:0}}
			</style>
		</head>
		<body>
			<div class="dpwc-actions">
				<button type="button" class="dpwc-print-btn" onclick="window.print()"><?php esc_html_e( 'Print Invoice', 'devpsoft-fb-pixel-capi' ); ?></button>
			</div>
			<main class="dpwc-invoice">
				<header class="dpwc-invoice__top">
					<div class="dpwc-brand">
						<?php if ( '' !== $logo_url ) : ?>
							<img class="dpwc-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $store_name ); ?>">
						<?php endif; ?>
						<div>
							<h1><?php esc_html_e( 'Invoice', 'devpsoft-fb-pixel-capi' ); ?></h1>
							<div class="dpwc-muted"><?php echo esc_html( $store_name ); ?></div>
							<?php if ( '' !== (string) $settings['invoice_phone'] ) : ?>
								<div><?php echo esc_html( (string) $settings['invoice_phone'] ); ?></div>
							<?php endif; ?>
							<?php if ( '' !== $store_email ) : ?>
								<div><?php echo esc_html( $store_email ); ?></div>
							<?php endif; ?>
						</div>
					</div>
					<div class="dpwc-meta">
						<div><strong><?php echo esc_html( '#' . $order->get_order_number() ); ?></strong></div>
						<div><?php esc_html_e( 'Invoice Date:', 'devpsoft-fb-pixel-capi' ); ?> <?php echo esc_html( current_time( get_option( 'date_format' ) ) ); ?></div>
						<div><?php esc_html_e( 'Order Date:', 'devpsoft-fb-pixel-capi' ); ?> <?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '' ); ?></div>
						<div><?php esc_html_e( 'Status:', 'devpsoft-fb-pixel-capi' ); ?> <?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></div>
					</div>
				</header>

				<?php if ( '' !== $store_address || '' !== (string) $settings['invoice_business_id'] || '' !== $website_url ) : ?>
					<section class="dpwc-card" style="margin-bottom:18px">
						<?php echo nl2br( esc_html( $store_address ) ); ?>
						<?php
						if ( '' !== (string) $settings['invoice_business_id'] ) :
							?>
							<br><?php echo esc_html( (string) $settings['invoice_business_id'] ); ?><?php endif; ?>
						<?php
						if ( '' !== $website_url ) :
							?>
							<br><a href="<?php echo esc_url( $website_url ); ?>"><?php echo esc_html( $website_url ); ?></a><?php endif; ?>
					</section>
				<?php endif; ?>

				<section class="dpwc-grid">
					<div class="dpwc-card">
						<h2><?php esc_html_e( 'Customer', 'devpsoft-fb-pixel-capi' ); ?></h2>
						<strong><?php echo esc_html( trim( $order->get_formatted_billing_full_name() ) ); ?></strong><br>
						<?php if ( $order->get_billing_phone() ) : ?>
							<span><?php echo esc_html( $order->get_billing_phone() ); ?></span><br>
						<?php endif; ?>
						<?php if ( $order->get_billing_email() ) : ?>
							<span><?php echo esc_html( $order->get_billing_email() ); ?></span>
						<?php endif; ?>
					</div>
					<div class="dpwc-card">
						<h2><?php esc_html_e( 'Billing Address', 'devpsoft-fb-pixel-capi' ); ?></h2>
						<?php echo wp_kses_post( $order->get_formatted_billing_address() ? $order->get_formatted_billing_address() : esc_html__( 'No billing address.', 'devpsoft-fb-pixel-capi' ) ); ?>
					</div>
				</section>

				<section class="dpwc-grid dpwc-grid--three">
					<div class="dpwc-card">
						<h2><?php esc_html_e( 'Shipping Address', 'devpsoft-fb-pixel-capi' ); ?></h2>
						<?php echo wp_kses_post( $shipping_html ? $shipping_html : esc_html__( 'Same as billing.', 'devpsoft-fb-pixel-capi' ) ); ?>
					</div>
					<div class="dpwc-card">
						<h2><?php esc_html_e( 'Payment', 'devpsoft-fb-pixel-capi' ); ?></h2>
						<?php echo esc_html( $order->get_payment_method_title() ? $order->get_payment_method_title() : __( 'N/A', 'devpsoft-fb-pixel-capi' ) ); ?>
					</div>
					<div class="dpwc-card">
						<h2><?php esc_html_e( 'Courier', 'devpsoft-fb-pixel-capi' ); ?></h2>
						<?php echo esc_html( '' !== $courier_name ? ucfirst( $courier_name ) : __( 'N/A', 'devpsoft-fb-pixel-capi' ) ); ?><br>
						<?php
						if ( '' !== $tracking_id ) :
							?>
							<?php esc_html_e( 'Tracking:', 'devpsoft-fb-pixel-capi' ); ?> <?php echo esc_html( $tracking_id ); ?><br><?php endif; ?>
						<?php
						if ( '' !== $consignment ) :
							?>
							<?php esc_html_e( 'Consignment:', 'devpsoft-fb-pixel-capi' ); ?> <?php echo esc_html( $consignment ); ?><?php endif; ?>
					</div>
				</section>

				<table>
					<thead>
						<tr>
							<th><?php esc_html_e( 'Item', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'SKU', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Unit', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Qty', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Tax', 'devpsoft-fb-pixel-capi' ); ?></th>
							<th><?php esc_html_e( 'Total', 'devpsoft-fb-pixel-capi' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $order->get_items() as $item ) : ?>
							<?php
							if ( ! $item instanceof WC_Order_Item_Product ) {
								continue;
							}

							$product    = $item->get_product();
							$quantity   = max( 1, (int) $item->get_quantity() );
							$unit_total = (float) $item->get_total() / $quantity;
							$sku        = $product instanceof WC_Product ? $product->get_sku() : '';
							?>
							<tr>
								<td><?php echo esc_html( $item->get_name() ); ?></td>
								<td><?php echo esc_html( $sku ); ?></td>
								<td><?php echo wp_kses_post( wc_price( $unit_total, array( 'currency' => $order->get_currency() ) ) ); ?></td>
								<td><?php echo esc_html( (string) $item->get_quantity() ); ?></td>
								<td><?php echo wp_kses_post( wc_price( (float) $item->get_total_tax(), array( 'currency' => $order->get_currency() ) ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( (float) $item->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<div class="dpwc-total">
					<div><span><?php esc_html_e( 'Subtotal', 'devpsoft-fb-pixel-capi' ); ?></span><span><?php echo wp_kses_post( wc_price( (float) $order->get_subtotal(), array( 'currency' => $order->get_currency() ) ) ); ?></span></div>
					<?php if ( (float) $order->get_discount_total() > 0 ) : ?>
						<div><span><?php esc_html_e( 'Discount', 'devpsoft-fb-pixel-capi' ); ?></span><span><?php echo wp_kses_post( wc_price( (float) $order->get_discount_total(), array( 'currency' => $order->get_currency() ) ) ); ?></span></div>
					<?php endif; ?>
					<?php if ( (float) $order->get_shipping_total() > 0 ) : ?>
						<div><span><?php esc_html_e( 'Shipping', 'devpsoft-fb-pixel-capi' ); ?></span><span><?php echo wp_kses_post( wc_price( (float) $order->get_shipping_total(), array( 'currency' => $order->get_currency() ) ) ); ?></span></div>
					<?php endif; ?>
					<?php if ( (float) $order->get_total_tax() > 0 ) : ?>
						<div><span><?php esc_html_e( 'Tax / VAT', 'devpsoft-fb-pixel-capi' ); ?></span><span><?php echo wp_kses_post( wc_price( (float) $order->get_total_tax(), array( 'currency' => $order->get_currency() ) ) ); ?></span></div>
					<?php endif; ?>
					<div><strong><?php esc_html_e( 'Total', 'devpsoft-fb-pixel-capi' ); ?></strong><strong><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong></div>
					<div><span><?php esc_html_e( 'Paid', 'devpsoft-fb-pixel-capi' ); ?></span><span><?php echo wp_kses_post( wc_price( $paid_total, array( 'currency' => $order->get_currency() ) ) ); ?></span></div>
					<div><span><?php echo esc_html( $due_label ); ?></span><span><?php echo wp_kses_post( wc_price( $due_total, array( 'currency' => $order->get_currency() ) ) ); ?></span></div>
					<div><span><?php esc_html_e( 'Payment', 'devpsoft-fb-pixel-capi' ); ?></span><span><?php echo esc_html( $order->get_payment_method_title() ? $order->get_payment_method_title() : __( 'N/A', 'devpsoft-fb-pixel-capi' ) ); ?></span></div>
				</div>

				<section class="dpwc-note">
					<div>
						<?php if ( '' !== (string) $settings['invoice_return_policy'] ) : ?>
							<h2><?php esc_html_e( 'Return / Exchange Policy', 'devpsoft-fb-pixel-capi' ); ?></h2>
							<p><?php echo nl2br( esc_html( (string) $settings['invoice_return_policy'] ) ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== (string) $settings['invoice_thank_you'] ) : ?>
							<p><strong><?php echo esc_html( (string) $settings['invoice_thank_you'] ); ?></strong></p>
						<?php endif; ?>
						<p class="dpwc-muted"><?php esc_html_e( 'Product warranty/service is subject to manufacturer or store policy.', 'devpsoft-fb-pixel-capi' ); ?></p>
					</div>
					<div class="dpwc-signature"><?php esc_html_e( 'Authorized Signature', 'devpsoft-fb-pixel-capi' ); ?></div>
				</section>

				<footer class="dpwc-footer">
					<?php esc_html_e( 'This is a computer-generated invoice.', 'devpsoft-fb-pixel-capi' ); ?>
					<?php esc_html_e( 'Subject to store return/refund policy.', 'devpsoft-fb-pixel-capi' ); ?><br>
					<?php echo esc_html( $store_name ); ?>
					<?php
					if ( '' !== $website_url ) :
						?>
						| <?php echo esc_html( $website_url ); ?><?php endif; ?>
					<?php
					if ( '' !== (string) $settings['invoice_phone'] ) :
						?>
						| <?php echo esc_html( (string) $settings['invoice_phone'] ); ?><?php endif; ?>
					<?php
					if ( '' !== (string) $settings['invoice_business_id'] ) :
						?>
						| <?php echo esc_html( (string) $settings['invoice_business_id'] ); ?><?php endif; ?>
				</footer>
			</main>
			<script>window.addEventListener('load',function(){window.print();});</script>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Get invoice paid amount, including safe partial-payment meta fallbacks.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $is_cod Whether payment method is COD.
	 * @return float
	 */
	private static function get_invoice_paid_total( WC_Order $order, bool $is_cod ): float {
		$total = (float) $order->get_total();
		$paid  = $is_cod ? 0.0 : ( $order->is_paid() ? $total : 0.0 );

		foreach ( self::partial_payment_meta_keys() as $meta_key ) {
			$value = $order->get_meta( $meta_key, true );
			if ( is_numeric( $value ) && (float) $value > 0 ) {
				$paid = (float) $value;
				break;
			}
		}

		/**
		 * Allows stores to map their own partial-payment plugin amount to invoices.
		 *
		 * @param float    $paid  Paid amount.
		 * @param WC_Order $order Order.
		 * @param bool     $is_cod Whether payment method is COD.
		 */
		$paid = (float) apply_filters( 'dpwc_invoice_paid_total', $paid, $order, $is_cod );

		return max( 0.0, min( $total, $paid ) );
	}

	/**
	 * Common partial/advance payment meta keys used by WooCommerce stores.
	 *
	 * @return array<int, string>
	 */
	private static function partial_payment_meta_keys(): array {
		return array(
			'_dpwc_invoice_paid_amount',
			'_partial_payment_paid_amount',
			'_partial_paid_amount',
			'_advance_payment_amount',
			'_advance_paid_amount',
			'_deposit_paid_amount',
			'_deposit_amount',
			'_wc_deposits_deposit_amount',
			'_wc_deposits_deposit_paid',
		);
	}

	/**
	 * Get cached customer order history.
	 *
	 * @param WC_Order $order Current order.
	 * @return array<string, mixed>
	 */
	private static function customer_history( WC_Order $order ): array {
		$phone      = self::normalize_phone( $order->get_billing_phone() );
		$email      = sanitize_email( $order->get_billing_email() );
		$identifier = '' !== $phone ? 'phone:' . $phone : 'email:' . strtolower( $email );

		if ( 'email:' === $identifier ) {
			return self::empty_history();
		}

		$cache_key = self::cache_key( 'history-v2', $identifier . ':exclude:' . $order->get_id() );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( '' !== $phone ) {
			$orders = self::orders_by_phone( $phone, 100 );
		} else {
			$orders = wc_get_orders(
				array(
					'limit'         => 100,
					'orderby'       => 'date',
					'order'         => 'DESC',
					'return'        => 'objects',
					'status'        => array_keys( wc_get_order_statuses() ),
					'billing_email' => $email,
				)
			);
		}

		$history = self::summarize_orders( is_array( $orders ) ? $orders : array(), $order->get_id() );
		set_transient( $cache_key, $history, 15 * MINUTE_IN_SECONDS );

		return $history;
	}

	/**
	 * Summarize WooCommerce orders.
	 *
	 * @param array<int, WC_Order> $orders           Orders.
	 * @param int                  $current_order_id Current order ID.
	 * @return array<string, mixed>
	 */
	private static function summarize_orders( array $orders, int $current_order_id ): array {
		$history = self::empty_history();
		$latest  = null;

		foreach ( $orders as $customer_order ) {
			if ( ! $customer_order instanceof WC_Order ) {
				continue;
			}
			if ( $customer_order->get_id() === $current_order_id || self::is_excluded_history_order( $customer_order ) ) {
				continue;
			}

			$outcome = self::order_outcome( $customer_order );
			$courier = self::verified_courier_key( $customer_order );

			if ( 'received' === $outcome ) {
				++$history['total'];
				++$history['successful'];
				++$history['couriers'][ $courier ]['total'];
				++$history['couriers'][ $courier ]['received'];
			} elseif ( 'cancelled' === $outcome ) {
				++$history['total'];
				++$history['cancelled'];
				++$history['couriers'][ $courier ]['total'];
				++$history['couriers'][ $courier ]['cancelled'];
			} elseif ( 'returned' === $outcome ) {
				++$history['total'];
				++$history['returned'];
				++$history['couriers'][ $courier ]['total'];
				++$history['couriers'][ $courier ]['returned'];
			} elseif ( 'failed' === $outcome ) {
				++$history['failed'];
			} else {
				++$history['pending'];
			}

			if ( in_array( $outcome, array( 'received', 'cancelled', 'returned' ), true ) ) {
				$history['spend'] += (float) $customer_order->get_total();
			}

			if ( 'cod' === $customer_order->get_payment_method() ) {
				++$history['cod_total'];
				if ( 'received' === $outcome ) {
					++$history['cod_successful'];
				}
			}

			if ( null === $latest ) {
				$latest = $customer_order;
			}
		}

		$finalized               = $history['successful'] + $history['cancelled'] + $history['returned'];
		$history['finalized']    = $finalized;
		$history['success_rate'] = $finalized > 0 ? round( ( $history['successful'] / $finalized ) * 100, 1 ) : 0;
		$history['cod_rate']     = $history['cod_total'] > 0 ? round( ( $history['cod_successful'] / $history['cod_total'] ) * 100, 1 ) : 0;

		if ( $latest instanceof WC_Order ) {
			$date                  = $latest->get_date_created();
			$history['last_order'] = $date ? $date->date_i18n( get_option( 'date_format' ) ) : '';
			$history['latest']     = array(
				'name'     => trim( $latest->get_formatted_billing_full_name() ),
				'phone'    => $latest->get_billing_phone(),
				'email'    => $latest->get_billing_email(),
				'address'  => trim( $latest->get_billing_address_1() . ' ' . $latest->get_billing_address_2() ),
				'city'     => $latest->get_billing_city(),
				'state'    => $latest->get_billing_state(),
				'postcode' => $latest->get_billing_postcode(),
				'courier'  => $latest->get_meta( '_dpwc_courier_name', true ),
			);
		}

		return $history;
	}

	/**
	 * Return an empty history structure.
	 *
	 * @return array<string, mixed>
	 */
	private static function empty_history(): array {
		return array(
			'total'          => 0,
			'successful'     => 0,
			'cancelled'      => 0,
			'returned'       => 0,
			'failed'         => 0,
			'pending'        => 0,
			'finalized'      => 0,
			'spend'          => 0.0,
			'cod_total'      => 0,
			'cod_successful' => 0,
			'success_rate'   => 0.0,
			'cod_rate'       => 0.0,
			'last_order'     => '',
			'latest'         => array(),
			'couriers'       => array(
				'steadfast'    => self::empty_courier_history(),
				'pathao'       => self::empty_courier_history(),
				'redx'         => self::empty_courier_history(),
				'not_assigned' => self::empty_courier_history(),
			),
		);
	}

	/**
	 * Return an empty courier outcome structure.
	 *
	 * @return array<string, int>
	 */
	private static function empty_courier_history(): array {
		return array(
			'total'     => 0,
			'received'  => 0,
			'cancelled' => 0,
			'returned'  => 0,
			'pending'   => 0,
		);
	}

	/**
	 * Accept a courier assignment only when provider identifiers were stored.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function verified_courier_key( WC_Order $order ): string {
		$courier       = sanitize_key( (string) $order->get_meta( '_dpwc_courier_name', true ) );
		$consignment   = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_consignment_id', true ) );
		$tracking      = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_tracking_id', true ) );
		$known_courier = in_array( $courier, array( 'steadfast', 'pathao', 'redx' ), true );

		return $known_courier && ( '' !== $consignment || '' !== $tracking ) ? $courier : 'not_assigned';
	}

	/**
	 * Exclude temporary and explicitly marked duplicate orders from history.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function is_excluded_history_order( WC_Order $order ): bool {
		return $order->has_status( array( 'checkout-draft', 'dpfb-autosave' ) )
			|| 'yes' === $order->get_meta( '_dpfb_incomplete_autosave', true )
			|| 'yes' === $order->get_meta( '_dpwc_duplicate_order', true );
	}

	/**
	 * Normalize a finalized customer order outcome.
	 *
	 * Courier status is preferred because it represents the delivery result.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function order_outcome( WC_Order $order ): string {
		$courier_status = sanitize_key( (string) $order->get_meta( '_dpwc_courier_status', true ) );
		if ( 'not_assigned' !== self::verified_courier_key( $order ) ) {
			if ( in_array( $courier_status, array( 'delivered', 'completed', 'success' ), true ) ) {
				return 'received';
			}
			if ( 'returned' === $courier_status ) {
				return 'returned';
			}
			if ( 'cancelled' === $courier_status ) {
				return 'cancelled';
			}
		}

		$status = $order->get_status();
		if ( 'completed' === $status ) {
			return 'received';
		}
		if ( 'refunded' === $status ) {
			return 'returned';
		}
		if ( 'cancelled' === $status ) {
			return 'cancelled';
		}
		if ( 'failed' === $status ) {
			return 'failed';
		}

		return 'pending';
	}

	/**
	 * Detect recent duplicate signals.
	 *
	 * @param WC_Order $order Current order.
	 * @return array<int, string>
	 */
	private static function duplicate_signals( WC_Order $order ): array {
		$signals = array();

		foreach ( self::duplicate_matches( $order ) as $match ) {
			$signals = array_merge( $signals, $match['signals'] );
		}

		return array_values( array_unique( $signals ) );
	}

	/**
	 * Find recent matching orders and their duplicate signals.
	 *
	 * @param WC_Order $order Current order.
	 * @return array<int, array{id:int, signals:array<int, string>}>
	 */
	private static function duplicate_matches( WC_Order $order ): array {
		if ( self::is_excluded_history_order( $order ) ) {
			return array();
		}

		$phone = self::normalize_phone( $order->get_billing_phone() );
		if ( '' === $phone ) {
			return array();
		}

		$cache_key = self::cache_key( 'duplicate-matches-v2', $phone . ':' . $order->get_id() );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$matches = self::orders_by_phone( $phone, 50 );
		$results = array();

		foreach ( $matches as $match ) {
			if ( ! $match instanceof WC_Order ) {
				continue;
			}
			if ( $match->get_id() === $order->get_id() ) {
				continue;
			}
			if ( self::is_excluded_history_order( $match ) ) {
				continue;
			}

			$signals = array( __( 'Duplicate Phone', 'devpsoft-fb-pixel-capi' ) );

			if ( '' !== $order->get_billing_email() && strtolower( $order->get_billing_email() ) === strtolower( $match->get_billing_email() ) ) {
				$signals[] = __( 'Duplicate Email', 'devpsoft-fb-pixel-capi' );
			}
			if ( '' !== $order->get_customer_ip_address() && $order->get_customer_ip_address() === $match->get_customer_ip_address() ) {
				$signals[] = __( 'Duplicate IP', 'devpsoft-fb-pixel-capi' );
			}
			if ( abs( (float) $order->get_total() - (float) $match->get_total() ) < 0.01 && 'cod' === $order->get_payment_method() ) {
				$signals[] = __( 'Repeat COD', 'devpsoft-fb-pixel-capi' );
			}

			$results[] = array(
				'id'      => $match->get_id(),
				'signals' => array_values( array_unique( $signals ) ),
			);
		}

		set_transient( $cache_key, $results, 15 * MINUTE_IN_SECONDS );

		return $results;
	}

	/**
	 * Calculate a deterministic risk score.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	private static function risk( WC_Order $order ): array {
		$history    = self::customer_history( $order );
		$duplicates = self::duplicate_signals( $order );
		$score      = 0;
		$reasons    = array();

		if ( $history['cancelled'] > 0 ) {
			$points    = min( 30, absint( $history['cancelled'] ) * 10 );
			$score    += $points;
			$reasons[] = sprintf(
				/* translators: %d: cancelled order count. */
				_n( '%d previous cancelled order', '%d previous cancelled orders', absint( $history['cancelled'] ), 'devpsoft-fb-pixel-capi' ),
				absint( $history['cancelled'] )
			);
		}

		if ( $history['returned'] > 0 ) {
			$score    += min( 25, absint( $history['returned'] ) * 12 );
			$reasons[] = sprintf(
				/* translators: %d: returned order count. */
				_n( '%d previous returned order', '%d previous returned orders', absint( $history['returned'] ), 'devpsoft-fb-pixel-capi' ),
				absint( $history['returned'] )
			);
		}

		if ( $history['failed'] > 0 ) {
			$score    += min( 15, absint( $history['failed'] ) * 5 );
			$reasons[] = __( 'Previous failed orders', 'devpsoft-fb-pixel-capi' );
		}

		if ( ! empty( $duplicates ) ) {
			$score    += min( 25, count( $duplicates ) * 8 );
			$reasons[] = __( 'Recent duplicate order signals', 'devpsoft-fb-pixel-capi' );
		}

		if ( (float) $order->get_total() >= 10000 && 0 === absint( $history['successful'] ) ) {
			$score    += 20;
			$reasons[] = __( 'High-value order with no successful history', 'devpsoft-fb-pixel-capi' );
		}

		$score = min( 100, $score );

		if ( $score > 65 ) {
			$level = 'high';
		} elseif ( $score > 30 ) {
			$level = 'medium';
		} else {
			$level = 'low';
		}

		return array(
			'score'   => $score,
			'level'   => $level,
			'reasons' => $reasons,
		);
	}

	/**
	 * Render customer history.
	 *
	 * @param array<string, mixed> $history History.
	 * @return void
	 */
	private static function render_history( array $history ): void {
		$dialog_id = wp_unique_id( 'dpwc-history-dialog-' );
		$couriers  = is_array( $history['couriers'] ) ? $history['couriers'] : array();
		?>
		<div class="dpwc-history">
			<?php /* translators: %d: total previous customer orders. */ ?>
			<strong><?php echo esc_html( sprintf( __( 'Total Orders: %d', 'devpsoft-fb-pixel-capi' ), absint( $history['total'] ) ) ); ?></strong>
			<?php /* translators: %s: customer delivery success percentage. */ ?>
			<span><?php echo esc_html( sprintf( __( 'Ratio: %s%%', 'devpsoft-fb-pixel-capi' ), number_format_i18n( (float) $history['success_rate'], 1 ) ) ); ?></span>
			<div class="dpwc-progress"><i style="width:<?php echo esc_attr( (string) min( 100, (float) $history['success_rate'] ) ); ?>%"></i></div>
			<button type="button" class="button button-small dpwc-history-check" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $dialog_id ); ?>">
				<?php esc_html_e( 'Check', 'devpsoft-fb-pixel-capi' ); ?>
			</button>
			<div id="<?php echo esc_attr( $dialog_id ); ?>" class="dpwc-history-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $dialog_id ); ?>-title" style="display:none" hidden>
				<div class="dpwc-history-dialog__panel">
					<div class="dpwc-history-dialog__header">
						<div>
							<h2 id="<?php echo esc_attr( $dialog_id ); ?>-title"><?php esc_html_e( 'Customer Order History', 'devpsoft-fb-pixel-capi' ); ?></h2>
							<p><?php esc_html_e( 'Autosave, current, and marked duplicate orders are excluded. Synced courier status is used when available.', 'devpsoft-fb-pixel-capi' ); ?></p>
						</div>
						<button type="button" class="dpwc-history-dialog__close" aria-label="<?php esc_attr_e( 'Close', 'devpsoft-fb-pixel-capi' ); ?>">&times;</button>
					</div>
					<div class="dpwc-history-metrics">
						<?php self::render_history_metric( __( 'Total Orders', 'devpsoft-fb-pixel-capi' ), absint( $history['total'] ) ); ?>
						<?php self::render_history_metric( __( 'Received', 'devpsoft-fb-pixel-capi' ), absint( $history['successful'] ) ); ?>
						<?php self::render_history_metric( __( 'Cancelled', 'devpsoft-fb-pixel-capi' ), absint( $history['cancelled'] ) ); ?>
						<?php self::render_history_metric( __( 'Returned / Refunded', 'devpsoft-fb-pixel-capi' ), absint( $history['returned'] ) ); ?>
						<?php self::render_history_metric( __( 'Pending Excluded', 'devpsoft-fb-pixel-capi' ), absint( $history['pending'] ) + absint( $history['failed'] ) ); ?>
						<?php self::render_history_metric( __( 'Total Spend', 'devpsoft-fb-pixel-capi' ), wp_strip_all_tags( wc_price( (float) $history['spend'] ) ) ); ?>
					</div>
					<div class="dpwc-history-dialog__section">
						<h3><?php esc_html_e( 'Courier Breakdown', 'devpsoft-fb-pixel-capi' ); ?></h3>
						<div class="dpwc-history-couriers">
							<?php if ( empty( $couriers ) ) : ?>
								<p class="dpwc-muted"><?php esc_html_e( 'No courier history available.', 'devpsoft-fb-pixel-capi' ); ?></p>
							<?php else : ?>
								<?php foreach ( $couriers as $courier => $counts ) : ?>
									<div class="dpwc-history-courier">
										<strong><?php echo esc_html( self::courier_label( (string) $courier ) ); ?></strong>
										<span>
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: total, 2: received, 3: cancelled, 4: returned. */
													__( 'Total %1$d | Received %2$d | Cancelled %3$d | Returned %4$d', 'devpsoft-fb-pixel-capi' ),
													absint( $counts['total'] ?? 0 ),
													absint( $counts['received'] ?? 0 ),
													absint( $counts['cancelled'] ?? 0 ),
													absint( $counts['returned'] ?? 0 )
												)
											);
											?>
										</span>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one customer history metric.
	 *
	 * @param string     $label Metric label.
	 * @param int|string $value Metric value.
	 * @return void
	 */
	private static function render_history_metric( string $label, $value ): void {
		?>
		<div class="dpwc-history-metric">
			<span><?php echo esc_html( $label ); ?></span>
			<strong><?php echo esc_html( (string) $value ); ?></strong>
		</div>
		<?php
	}

	/**
	 * Get a readable courier label.
	 *
	 * @param string $courier Courier key.
	 * @return string
	 */
	private static function courier_label( string $courier ): string {
		$labels = array(
			'steadfast'    => 'Steadfast',
			'pathao'       => 'Pathao',
			'redx'         => 'RedX',
			'not_assigned' => __( 'Not Assigned', 'devpsoft-fb-pixel-capi' ),
		);

		return isset( $labels[ $courier ] ) ? $labels[ $courier ] : ucfirst( str_replace( array( '-', '_' ), ' ', $courier ) );
	}

	/**
	 * Render previous customer information.
	 *
	 * @param array<string, mixed> $history History.
	 * @return void
	 */
	private static function render_saved_info( array $history ): void {
		$latest = is_array( $history['latest'] ) ? $history['latest'] : array();
		if ( empty( $latest ) ) {
			echo '<span class="dpwc-muted">' . esc_html__( 'No history', 'devpsoft-fb-pixel-capi' ) . '</span>';
			return;
		}

		$details = array_filter(
			array(
				$latest['name'] ?? '',
				$latest['phone'] ?? '',
				$latest['email'] ?? '',
				trim( (string) ( $latest['address'] ?? '' ) . ', ' . (string) ( $latest['city'] ?? '' ) ),
				$latest['postcode'] ?? '',
				$latest['courier'] ?? '',
			)
		);

		echo '<span class="dpwc-badge dpwc-badge--neutral" title="' . esc_attr( implode( ' | ', $details ) ) . '">' . esc_html__( 'Available', 'devpsoft-fb-pixel-capi' ) . '</span>';
	}

	/**
	 * Render risk badge.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_risk( WC_Order $order ): void {
		$risk   = self::risk( $order );
		$labels = array(
			'low'    => __( 'Low', 'devpsoft-fb-pixel-capi' ),
			'medium' => __( 'Medium', 'devpsoft-fb-pixel-capi' ),
			'high'   => __( 'High', 'devpsoft-fb-pixel-capi' ),
		);
		$title  = empty( $risk['reasons'] ) ? __( 'No material risk signals found.', 'devpsoft-fb-pixel-capi' ) : implode( ' | ', $risk['reasons'] );

		echo '<span class="dpwc-badge dpwc-badge--' . esc_attr( (string) $risk['level'] ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $labels[ $risk['level'] ] ) . ' ' . esc_html( (string) absint( $risk['score'] ) ) . '</span>';
	}

	/**
	 * Render duplicate badges.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_duplicates( WC_Order $order ): void {
		$matches = self::duplicate_matches( $order );
		if ( empty( $matches ) ) {
			echo '<span class="dpwc-badge dpwc-badge--low">' . esc_html__( 'Clear', 'devpsoft-fb-pixel-capi' ) . '</span>';
			return;
		}

		echo '<span class="dpwc-badge dpwc-badge--high">' . esc_html( (string) count( $matches ) ) . ' ' . esc_html__( 'warning', 'devpsoft-fb-pixel-capi' ) . '</span>';
		echo '<div class="dpwc-duplicate-links">';

		foreach ( $matches as $match ) {
			$matched_order = wc_get_order( absint( $match['id'] ) );
			if ( ! $matched_order instanceof WC_Order ) {
				continue;
			}

			echo '<a href="' . esc_url( $matched_order->get_edit_order_url() ) . '" title="' . esc_attr( implode( ' | ', $match['signals'] ) ) . '">#' . esc_html( (string) $matched_order->get_id() ) . '</a> ';
		}

		echo '</div>';
	}

	/**
	 * Render selected courier.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_courier( WC_Order $order ): void {
		$courier = sanitize_key( (string) $order->get_meta( '_dpwc_courier_name', true ) );
		if ( '' === $courier ) {
			echo '<span class="dpwc-muted">' . esc_html__( 'Not assigned', 'devpsoft-fb-pixel-capi' ) . '</span>';
			return;
		}

		echo '<span class="dpwc-badge dpwc-badge--neutral">' . esc_html( self::courier_label( $courier ) ) . '</span>';
	}

	/**
	 * Render courier status.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_courier_status( WC_Order $order ): void {
		$status = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_status', true ) );
		echo '' !== $status ? esc_html( $status ) : '<span class="dpwc-muted">' . esc_html__( 'Not sent', 'devpsoft-fb-pixel-capi' ) . '</span>';
	}

	/**
	 * Render this customer's finalized delivery success ratio.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_courier_ratio( WC_Order $order ): void {
		$history = self::customer_history( $order );
		if ( 0 === absint( $history['finalized'] ) ) {
			echo '<span class="dpwc-muted">--</span>';
			return;
		}

		$tooltip = sprintf(
			/* translators: 1: received, 2: cancelled, 3: returned. */
			__( 'Received: %1$d | Cancelled: %2$d | Returned: %3$d', 'devpsoft-fb-pixel-capi' ),
			absint( $history['successful'] ),
			absint( $history['cancelled'] ),
			absint( $history['returned'] )
		);

		echo '<span class="dpwc-badge dpwc-badge--neutral" title="' . esc_attr( $tooltip ) . '">' . esc_html( number_format_i18n( (float) $history['success_rate'], 1 ) ) . '%</span>';
	}

	/**
	 * Render tracking type.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_tracking_type( WC_Order $order ): void {
		$tracking_id = sanitize_text_field( (string) $order->get_meta( '_dpwc_courier_tracking_id', true ) );
		$type        = sanitize_text_field( (string) $order->get_meta( '_dpwc_tracking_type', true ) );

		if ( '' === $type ) {
			$type = '' !== $tracking_id ? __( 'Courier API', 'devpsoft-fb-pixel-capi' ) : __( 'Not tracked', 'devpsoft-fb-pixel-capi' );
		}

		echo '<span title="' . esc_attr( $tracking_id ) . '">' . esc_html( $type ) . '</span>';
	}

	/**
	 * Render source or origin.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private static function render_origin( WC_Order $order ): void {
		$source = esc_url_raw( (string) $order->get_meta( '_dpfb_source_url', true ) );
		if ( '' === $source ) {
			echo '<span class="dpwc-muted">' . esc_html__( 'Direct / Unknown', 'devpsoft-fb-pixel-capi' ) . '</span>';
			return;
		}

		$query      = wp_parse_url( $source, PHP_URL_QUERY );
		$query_args = array();
		if ( is_string( $query ) ) {
			parse_str( $query, $query_args );
		}
		$utm_source = isset( $query_args['utm_source'] ) ? sanitize_text_field( (string) $query_args['utm_source'] ) : '';
		$host       = (string) wp_parse_url( $source, PHP_URL_HOST );
		$label      = '' !== $utm_source ? $utm_source : $host;

		echo '<span title="' . esc_attr( $source ) . '">' . esc_html( '' !== $label ? $label : __( 'Direct', 'devpsoft-fb-pixel-capi' ) ) . '</span>';
	}

	/**
	 * Normalize Bangladesh and international phone identifiers.
	 *
	 * @param string $phone Raw phone.
	 * @return string
	 */
	private static function normalize_phone( string $phone ): string {
		$phone = preg_replace( '/\D+/', '', $phone );
		$phone = is_string( $phone ) ? $phone : '';

		if ( 13 === strlen( $phone ) && 0 === strpos( $phone, '880' ) ) {
			$phone = '0' . substr( $phone, 3 );
		} elseif ( 10 === strlen( $phone ) && '1' === substr( $phone, 0, 1 ) ) {
			$phone = '0' . $phone;
		}

		return $phone;
	}

	/**
	 * Query common stored variants of a normalized phone number.
	 *
	 * Results are de-duplicated because merchants may store local and
	 * international formats across older orders.
	 *
	 * @param string $phone Normalized phone.
	 * @param int    $limit Maximum combined orders.
	 * @param int    $after Optional minimum timestamp.
	 * @return array<int, WC_Order>
	 */
	private static function orders_by_phone( string $phone, int $limit, int $after = 0 ): array {
		$variants = array( $phone );

		if ( 11 === strlen( $phone ) && '0' === substr( $phone, 0, 1 ) ) {
			$variants[] = '88' . $phone;
			$variants[] = '+88' . $phone;
		}

		$orders = array();
		foreach ( array_unique( $variants ) as $variant ) {
			$args = array(
				'limit'         => $limit,
				'orderby'       => 'date',
				'order'         => 'DESC',
				'return'        => 'objects',
				'status'        => array_keys( wc_get_order_statuses() ),
				'billing_phone' => $variant,
			);

			if ( $after > 0 ) {
				$args['date_created'] = '>=' . wp_date( 'Y-m-d H:i:s', $after );
			}

			foreach ( wc_get_orders( $args ) as $customer_order ) {
				if ( $customer_order instanceof WC_Order ) {
					$orders[ $customer_order->get_id() ] = $customer_order;
				}
			}
		}

		usort(
			$orders,
			static function ( WC_Order $left, WC_Order $right ): int {
				$left_date  = $left->get_date_created();
				$right_date = $right->get_date_created();
				$left_time  = $left_date ? $left_date->getTimestamp() : 0;
				$right_time = $right_date ? $right_date->getTimestamp() : 0;

				return $right_time <=> $left_time;
			}
		);

		return array_slice( $orders, 0, max( 1, $limit ) );
	}

	/**
	 * Build a versioned transient key.
	 *
	 * @param string $type       Cache type.
	 * @param string $identifier Cache identifier.
	 * @return string
	 */
	private static function cache_key( string $type, string $identifier ): string {
		$version = (string) get_option( self::CACHE_VERSION_OPTION, '1' );

		return 'dpwc_' . sanitize_key( $type ) . '_' . md5( $version . '|' . $identifier );
	}
}
