<?php
/**
 * Browser-side tracking helpers.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.PHP.YodaConditions

/**
 * Browser tracking controller.
 */
class DPFB_Browser_Tracking {
	/**
	 * Register browser hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wp_head', array( __CLASS__, 'render_domain_verification_meta_tags' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'render_pixel_loader' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'login_head', array( __CLASS__, 'render_domain_verification_meta_tags' ), 0 );
		add_action( 'login_head', array( __CLASS__, 'render_pixel_loader' ), 1 );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue_login_assets' ) );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'inject_loop_add_to_cart_data' ), 10, 3 );
	}

	/**
	 * Render Meta domain verification tags.
	 *
	 * @return void
	 */
	public static function render_domain_verification_meta_tags(): void {
		$tokens = DPFB_Utils::get_domain_verification_tokens();
		if ( empty( $tokens ) ) {
			return;
		}

		foreach ( $tokens as $token ) {
			echo '<meta name="facebook-domain-verification" content="' . esc_attr( $token ) . '">' . "\n";
		}
	}

	/**
	 * Render pixel loader snippet.
	 *
	 * @return void
	 */
	public static function render_pixel_loader(): void {
		if ( ! DPFB_Utils::setting( 'enable_browser', 1 ) || DPFB_Utils::setting( 'pixel_id', '' ) === '' ) {
			return;
		}

		if ( ! DPFB_Utils::is_consent_allowed() ) {
			return;
		}
		?>
		<!-- DevPsoft Meta Pixel -->
		<script>
		!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
		n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
		n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
		t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
		document,'script','https://connect.facebook.net/en_US/fbevents.js');
		</script>
		<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=<?php echo esc_attr( DPFB_Utils::setting( 'pixel_id', '' ) ); ?>&ev=PageView&noscript=1" alt=""></noscript>
		<!-- /DevPsoft Meta Pixel -->
		<?php

		self::render_inline_purchase_loader();
		self::render_inline_login_loader();
	}

	/**
	 * Render inline Purchase loader on thank-you page.
	 *
	 * @return void
	 */
	private static function render_inline_purchase_loader(): void {
		if (
			! function_exists( 'is_order_received_page' )
			|| ! is_order_received_page()
			|| ! function_exists( 'wc_get_order' )
			|| ! DPFB_Utils::setting( 'enable_purchase', 1 )
		) {
			return;
		}

		$order_id = absint( get_query_var( 'order-received' ) );
		if ( ! $order_id ) {
			$order_key = DPFB_Utils::get_request_value( 'key', '' );
			if ( $order_key && function_exists( 'wc_get_order_id_by_order_key' ) ) {
				$order_id = absint( wc_get_order_id_by_order_key( sanitize_text_field( (string) $order_key ) ) );
			}
		}
		$order = $order_id ? wc_get_order( $order_id ) : null;

		if ( ! $order instanceof WC_Order || ! DPFB_Server_CAPI::is_valid_purchase_order( $order ) ) {
			return;
		}

		$event_id   = DPFB_Utils::get_or_create_purchase_event_id( $order_id );
		$source_url = DPFB_Utils::get_context_source_url( 'purchase', $order );

		if ( ! $event_id || ! $source_url ) {
			return;
		}

		$payload = array(
			'pixelId'          => DPFB_Utils::setting( 'pixel_id', '' ),
			'eventId'          => $event_id,
			'sourceUrl'        => $source_url,
			'customData'       => DPFB_Utils::build_order_custom_data( $order ),
			'advancedMatching' => DPFB_Utils::build_order_browser_advanced_matching_seed( $order ),
			'marketingEvents'  => self::get_purchase_marketing_events_payload( $order ),
			'ldu'              => DPFB_Utils::get_pixel_ldu_payload( $order ),
		);
		?>
		<script>
		(function(w,c){
			if(!c||!c.pixelId||!c.eventId){return;}
			w.__dpfbPixelInitState=w.__dpfbPixelInitState||{};
			w.__dpfbInlinePurchase=true;
			function hasSent(){
				try{
					var raw=w.sessionStorage?w.sessionStorage.getItem('dpfb_sent_purchase_ids'):'[]';
					var sent=JSON.parse(raw||'[]');
					return Array.isArray(sent)&&sent.indexOf(c.eventId)!==-1;
				}catch(e){return false;}
			}
			function rememberSent(){
				try{
					var raw=w.sessionStorage?w.sessionStorage.getItem('dpfb_sent_purchase_ids'):'[]';
					var sent=JSON.parse(raw||'[]');
					if(!Array.isArray(sent)){sent=[];}
					if(sent.indexOf(c.eventId)===-1&&w.sessionStorage){
						sent.push(c.eventId);
						w.sessionStorage.setItem('dpfb_sent_purchase_ids',JSON.stringify(sent.slice(-10)));
					}
				}catch(e){}
			}
			function emit(){
				if(typeof w.fbq!=='function'){return false;}
				if(hasSent()){w.__dpfbPurchaseQueued=true;return true;}
				w.__dpfbPurchaseQueued=true;
				if(!w.__dpfbPixelInitState[c.pixelId]){
					w.fbq('init', c.pixelId, c.advancedMatching&&Object.keys(c.advancedMatching).length?c.advancedMatching:{});
					w.__dpfbPixelInitState[c.pixelId]=1;
				}
				var payload=Object.assign({}, c.customData||{});
				payload.event_source_url=c.sourceUrl;
				if(w.document&&w.document.referrer&&!payload.referrer_url){payload.referrer_url=w.document.referrer;}
				if(c.ldu&&c.ldu.vdpo){payload.vdpo=c.ldu.vdpo;payload.dpoco=c.ldu.dpoco||0;payload.dpost=c.ldu.dpost||0;}
				w.fbq('track','Purchase',payload,{eventID:c.eventId});
				rememberSent();
				if(Array.isArray(c.marketingEvents)){w.__dpfbTrackedEventIds=w.__dpfbTrackedEventIds||{};c.marketingEvents.forEach(function(evt){if(!evt||!evt.eventName||!evt.eventId||w.__dpfbTrackedEventIds[evt.eventId]){return;}w.__dpfbTrackedEventIds[evt.eventId]=true;var extra=Object.assign({},evt.customData||{});extra.event_source_url=c.sourceUrl;if(w.document&&w.document.referrer&&!extra.referrer_url){extra.referrer_url=w.document.referrer;}if(c.ldu&&c.ldu.vdpo){extra.vdpo=c.ldu.vdpo;extra.dpoco=c.ldu.dpoco||0;extra.dpost=c.ldu.dpost||0;}w.fbq('trackCustom',evt.eventName,extra,{eventID:evt.eventId});});}
				return true;
			}
			if(emit()){return;}
			var attempts=0;
			var timer=w.setInterval(function(){
				attempts++;
				if(emit()||attempts>=8){w.clearInterval(timer);}
			},700);
		})(window, <?php echo wp_json_encode( $payload ); ?>);
		</script>
		<?php
	}

	/**
	 * Render inline Login loader.
	 *
	 * @return void
	 */
	private static function render_inline_login_loader(): void {
		if (
			! DPFB_Utils::setting( 'enable_login', 1 )
			|| ! is_user_logged_in()
		) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id || ! get_user_meta( $user_id, 'dpfb_just_login', true ) ) {
			return;
		}

		$event_id = sanitize_text_field( (string) get_user_meta( $user_id, '_dpfb_login_event_id', true ) );
		if ( $event_id === '' ) {
			$event_id = DPFB_Utils::generate_event_id( 'login' );
		}

		$source_url = DPFB_Utils::get_current_url();
		if ( $source_url === '' ) {
			$source_url = DPFB_Utils::get_tracking_source_url( (string) wp_get_referer() );
		}

		if ( DPFB_Server_CAPI::is_enabled() ) {
			DPFB_Server_CAPI::send_event(
				'login',
				$event_id,
				array(),
				DPFB_Utils::build_registered_user_data( $user_id, $source_url ),
				$source_url,
				time(),
				0,
				'login',
				true,
				array(),
				$user_id
			);
		}

		delete_user_meta( $user_id, 'dpfb_just_login' );
		delete_user_meta( $user_id, '_dpfb_login_event_id' );

		$payload = array(
			'pixelId'          => DPFB_Utils::setting( 'pixel_id', '' ),
			'eventId'          => $event_id,
			'sourceUrl'        => $source_url,
			'advancedMatching' => DPFB_Utils::get_browser_advanced_matching_seed(),
			'ldu'              => DPFB_Utils::get_pixel_ldu_payload(),
		);
		?>
		<script>
		(function(w,c){
			if(!c||!c.pixelId||!c.eventId||!w.fbq){return;}
			w.__dpfbPixelInitState=w.__dpfbPixelInitState||{};
			try{
				var raw=w.sessionStorage?w.sessionStorage.getItem('dpfb_sent_login_ids'):'[]';
				var sent=JSON.parse(raw||'[]');
				if(Array.isArray(sent)&&sent.indexOf(c.eventId)!==-1){return;}
				if(Array.isArray(sent)&&w.sessionStorage){
					sent.push(c.eventId);
					w.sessionStorage.setItem('dpfb_sent_login_ids',JSON.stringify(sent.slice(-10)));
				}
			}catch(e){}
			if(!w.__dpfbPixelInitState[c.pixelId]){
				w.fbq('init', c.pixelId, c.advancedMatching&&Object.keys(c.advancedMatching).length?c.advancedMatching:{});
				w.__dpfbPixelInitState[c.pixelId]=1;
			}
			var payload={event_source_url:c.sourceUrl};
			if(c.ldu&&c.ldu.vdpo){payload.vdpo=c.ldu.vdpo;payload.dpoco=c.ldu.dpoco||0;payload.dpost=c.ldu.dpost||0;}
			w.fbq('trackCustom','login',payload,{eventID:c.eventId});
		})(window, <?php echo wp_json_encode( $payload ); ?>);
		</script>
		<?php
	}

	/**
	 * Build marketing events payload for Purchase.
	 *
	 * @param WC_Order|null $order Order instance.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_purchase_marketing_events_payload( ?WC_Order $order ): array {
		if ( ! $order ) {
			return array();
		}

		$events  = DPFB_Utils::build_purchase_marketing_events( $order );
		$payload = array();

		foreach ( $events as $key => $event ) {
			if ( empty( $event['event_name'] ) ) {
				continue;
			}

			$payload[] = array(
				'eventName'  => sanitize_text_field( (string) $event['event_name'] ),
				'eventId'    => DPFB_Utils::get_or_create_order_event_id( $order->get_id(), 'purchase_' . $key ),
				'customData' => ! empty( $event['custom_data'] ) && is_array( $event['custom_data'] ) ? $event['custom_data'] : array(),
			);
		}

		return $payload;
	}

	/**
	 * Enqueue front-end tracking assets.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		if ( ! DPFB_Utils::setting( 'enable_browser', 1 ) || DPFB_Utils::setting( 'pixel_id', '' ) === '' ) {
			return;
		}

		if ( ! DPFB_Utils::is_consent_allowed() ) {
			return;
		}

		$data = self::get_frontend_data();

		if ( ! empty( $data['is_checkout_block'] ) && empty( $data['landing_page_ad_mode']['enabled'] ) ) {
			wp_register_script( 'dpfb-checkout-block-safe', '', array(), DPFB_VERSION, true );
			wp_enqueue_script( 'dpfb-checkout-block-safe' );
			wp_add_inline_script( 'dpfb-checkout-block-safe', self::get_checkout_block_safe_script( $data ) );
			return;
		}

		wp_enqueue_script(
			'dpfb-tracking',
			DPFB_PLUGIN_URL . 'assets/js/tracking.js',
			array(),
			self::get_asset_version( 'assets/js/tracking.js' ),
			true
		);

		if ( function_exists( 'wp_script_add_data' ) ) {
			wp_script_add_data( 'dpfb-tracking', 'strategy', 'defer' );
		}

		wp_localize_script( 'dpfb-tracking', 'DPFB', $data );

		if ( ! empty( $data['landing_page_ad_mode']['enabled'] ) ) {
			wp_enqueue_script(
				'dpfb-landing-page-ad-mode',
				DPFB_PLUGIN_URL . 'assets/js/landing-page-ad-mode.js',
				array( 'dpfb-tracking' ),
				self::get_asset_version( 'assets/js/landing-page-ad-mode.js' ),
				true
			);

			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'dpfb-landing-page-ad-mode', 'strategy', 'defer' );
			}

			wp_localize_script( 'dpfb-landing-page-ad-mode', 'DPFB_LANDING_AD_MODE', $data['landing_page_ad_mode'] );
		}
	}

	/**
	 * Get a cache-safe asset version.
	 *
	 * @param string $relative_path Asset path relative to plugin root.
	 * @return string
	 */
	private static function get_asset_version( string $relative_path ): string {
		$path = DPFB_PLUGIN_DIR . ltrim( $relative_path, '/\\' );

		if ( is_readable( $path ) ) {
			return (string) filemtime( $path );
		}

		return DPFB_VERSION;
	}

	/**
	 * Inject product tag data into loop add-to-cart links.
	 *
	 * @param string               $html    Link HTML.
	 * @param WC_Product           $product Product instance.
	 * @param array<string, mixed> $args    Link args.
	 * @return string
	 */
	public static function inject_loop_add_to_cart_data( string $html, WC_Product $product, array $args = array() ): string {
		unset( $args );

		if ( ! $product instanceof WC_Product ) {
			return $html;
		}

		$attrs = array();
		$tags  = DPFB_Utils::get_product_tags_attribute_value( $product );

		if ( $tags !== '' ) {
			$attrs[] = 'data-product_tags="' . esc_attr( $tags ) . '"';
		}

		if ( empty( $attrs ) ) {
			return $html;
		}

		return preg_replace( '/<a\b(?![^>]*\bdata-product_tags=)/i', '<a ' . implode( ' ', $attrs ), $html, 1 );
	}

	/**
	 * Enqueue login/register tracking assets.
	 *
	 * @return void
	 */
	public static function enqueue_login_assets(): void {
		if ( ! DPFB_Utils::setting( 'enable_browser', 1 ) || DPFB_Utils::setting( 'pixel_id', '' ) === '' ) {
			return;
		}

		if ( ! DPFB_Utils::is_consent_allowed() ) {
			return;
		}

		$action     = sanitize_key( (string) DPFB_Utils::get_request_value( 'action', 'login' ) );
		$checkemail = sanitize_key( (string) DPFB_Utils::get_request_value( 'checkemail', '' ) );
		$event_id   = sanitize_text_field( DPFB_Utils::get_cookie_value( '_dpfb_reg_event_id' ) );

		if ( 'register' !== $action && ( 'registered' !== $checkemail || ! $event_id ) ) {
			return;
		}

		wp_register_script( 'dpfb-login-tracking', '', array(), DPFB_VERSION, true );
		wp_enqueue_script( 'dpfb-login-tracking' );
		wp_add_inline_script(
			'dpfb-login-tracking',
			self::get_login_tracking_script(
				array(
					'pixelId'          => DPFB_Utils::setting( 'pixel_id', '' ),
					'isRegisterForm'   => 'register' === $action,
					'isRegistered'     => 'registered' === $checkemail && $event_id !== '',
					'eventId'          => $event_id,
					'sourceUrl'        => isset( $_COOKIE['_dpfb_reg_source_url'] ) ? esc_url_raw( wp_unslash( $_COOKIE['_dpfb_reg_source_url'] ) ) : '',
					'advancedMatching' => DPFB_Utils::get_browser_advanced_matching_seed(),
					'customData'       => DPFB_Utils::build_complete_registration_custom_data(),
					'ldu'              => DPFB_Utils::get_pixel_ldu_payload(),
				)
			)
		);
	}

	/**
	 * Build checkout block safe script.
	 *
	 * @param array<string, mixed> $data Front-end payload.
	 * @return string
	 */
	private static function get_checkout_block_safe_script( array $data ): string {
		$payload = array(
			'pixelId'               => isset( $data['pixel_id'] ) ? (string) $data['pixel_id'] : '',
			'trackPageView'         => ! empty( $data['events']['pageview'] ),
			'trackInitiateCheckout' => empty( $data['landing_page_ad_mode']['enabled'] ) && ! empty( $data['events']['initiatecheckout'] ),
			'pageViewId'            => isset( $data['event_ids']['pageview'] ) ? (string) $data['event_ids']['pageview'] : '',
			'checkoutId'            => isset( $data['event_ids']['initiatecheckout'] ) ? (string) $data['event_ids']['initiatecheckout'] : '',
			'pageUrl'               => isset( $data['page_url'] ) ? (string) $data['page_url'] : '',
			'checkoutUrl'           => isset( $data['checkout_url'] ) ? (string) $data['checkout_url'] : '',
			'cart'                  => ! empty( $data['cart'] ) && is_array( $data['cart'] ) ? $data['cart'] : array(),
			'advancedMatching'      => DPFB_Utils::get_browser_advanced_matching_seed(),
			'ldu'                   => DPFB_Utils::get_pixel_ldu_payload(),
		);

		return '(function(w,d,c){'
			. 'if(!c||!c.pixelId){return;}'
			. 'w.__dpfbPixelInitState=w.__dpfbPixelInitState||{};'
			. 'w.__dpfbBrowserSentEventIds=w.__dpfbBrowserSentEventIds||{};'
			. 'var fired=false;'
			. 'function mark(id){if(!id||w.__dpfbBrowserSentEventIds[id]){return false;}w.__dpfbBrowserSentEventIds[id]=1;return true;}'
			. 'function emit(){'
			. 'if(fired||typeof w.fbq!=="function"){return false;}'
			. 'fired=true;'
			. 'if(!w.__dpfbPixelInitState[c.pixelId]){w.fbq("init",c.pixelId,c.advancedMatching&&Object.keys(c.advancedMatching).length?c.advancedMatching:{});w.__dpfbPixelInitState[c.pixelId]=1;}'
			. 'if(c.trackPageView&&c.pageViewId&&mark(c.pageViewId)){var pv={event_source_url:(c.pageUrl||w.location.href)};if(d.referrer){pv.referrer_url=d.referrer;}if(c.ldu&&c.ldu.vdpo){pv.vdpo=c.ldu.vdpo;pv.dpoco=c.ldu.dpoco||0;pv.dpost=c.ldu.dpost||0;}w.fbq("track","PageView",pv, {eventID:c.pageViewId});}'
			. 'if(c.trackInitiateCheckout&&c.checkoutId&&mark(c.checkoutId)){var p=Object.assign({},c.cart||{});p.event_source_url=(c.checkoutUrl||c.pageUrl||w.location.href);if(d.referrer&&!p.referrer_url){p.referrer_url=d.referrer;}if(c.ldu&&c.ldu.vdpo){p.vdpo=c.ldu.vdpo;p.dpoco=c.ldu.dpoco||0;p.dpost=c.ldu.dpost||0;}w.fbq("track","InitiateCheckout",p, {eventID:c.checkoutId});}'
			. 'return true;'
			. '}'
			. 'function start(){'
			. 'var attempts=0;'
			. 'var timer=w.setInterval(function(){attempts++;if(emit()||attempts>=20){w.clearInterval(timer);}},250);'
			. '}'
			. 'if(d.readyState==="loading"){d.addEventListener("DOMContentLoaded",function(){w.setTimeout(start,600);},{once:true});}else{w.setTimeout(start,600);}'
			. '})(window,document,' . wp_json_encode( $payload ) . ');';
	}

	/**
	 * Build login tracking script.
	 *
	 * @param array<string, mixed> $payload Login payload.
	 * @return string
	 */
	private static function get_login_tracking_script( array $payload ): string {
		return '(function(w,d,c){'
			. 'if(!c||!c.pixelId){return;}'
			. 'w.__dpfbPixelInitState=w.__dpfbPixelInitState||{};'
			. 'function setCookie(n,v,dys){var ex="";var s=w.location.protocol==="https:"?"; Secure":"";if(dys){var dt=new Date();dt.setTime(dt.getTime()+(dys*24*60*60*1000));ex="; expires="+dt.toUTCString();}d.cookie=n+"="+encodeURIComponent(v||"")+ex+"; path=/; SameSite=Lax"+s;}'
			. 'function getCookie(n){var name=n+"=";var parts=d.cookie.split(";");for(var i=0;i<parts.length;i++){var cky=parts[i].trim();if(cky.indexOf(name)===0){return decodeURIComponent(cky.substring(name.length));}}return "";}'
			. 'function delCookie(n){d.cookie=n+"=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/; SameSite=Lax";}'
			. 'function saveRegData(v){try{if(w.sessionStorage){w.sessionStorage.setItem("dpfb_registration_user_data",JSON.stringify(v||{}));}}catch(e){}}'
			. 'function saveRegEvent(v){try{if(w.sessionStorage){w.sessionStorage.setItem("dpfb_registration_event_data",JSON.stringify(v||{}));}}catch(e){}}'
			. 'function loadRegData(){try{if(w.sessionStorage){return JSON.parse(w.sessionStorage.getItem("dpfb_registration_user_data")||"{}")||{};}}catch(e){}return {};}'
			. 'function loadRegEvent(){try{if(w.sessionStorage){return JSON.parse(w.sessionStorage.getItem("dpfb_registration_event_data")||"{}")||{};}}catch(e){}return {};}'
			. 'function clearRegData(){try{if(w.sessionStorage){w.sessionStorage.removeItem("dpfb_registration_user_data");w.sessionStorage.removeItem("dpfb_registration_event_data");}}catch(e){}}'
			. 'function normalizeGender(v){v=(v||"").toString().trim().toLowerCase().replace(/[^a-z]/g,"");if(v==="m"||v==="male"||v==="man"||v==="men"){return"m";}if(v==="f"||v==="female"||v==="woman"||v==="women"){return"f";}return"";}'
			. 'function normalize(v,t){v=(v||"").toString();if(t==="email"){return v.trim().toLowerCase();}if(t==="phone"){return v.replace(/[^0-9]/g,"");}if(t==="gender"){return normalizeGender(v);}return v.trim().toLowerCase().replace(/\s+/g," ");}'
			. 'function rr(v,a){return(v>>>a)|(v<<(32-a));}'
			. 'function sha256Fallback(ascii){var mp=Math.pow,mw=mp(2,32),l="length",i,j,res="",words=[],bitLen=ascii[l]*8,hash=sha256Fallback.h=sha256Fallback.h||[],k=sha256Fallback.k=sha256Fallback.k||[],pc=k[l],comp={};for(var cnd=2;pc<64;cnd++){if(!comp[cnd]){for(i=0;i<313;i+=cnd){comp[i]=cnd;}hash[pc]=(mp(cnd,.5)*mw)|0;k[pc++]=(mp(cnd,1/3)*mw)|0;}}ascii+="\x80";while((ascii[l]%64)-56){ascii+="\x00";}for(i=0;i<ascii[l];i++){j=ascii.charCodeAt(i);words[i>>2]|=j<<(((3-i)%4)*8);}words[words[l]]=((bitLen/mw)|0);words[words[l]]=bitLen;for(j=0;j<words[l];){var w=words.slice(j,j+=16),old=hash.slice(0);hash=hash.slice(0,8);for(i=0;i<64;i++){var w15=w[i-15],w2=w[i-2],a=hash[0],e=hash[4],t1=hash[7]+(rr(e,6)^rr(e,11)^rr(e,25))+((e&hash[5])^((~e)&hash[6]))+k[i]+(w[i]=(i<16)?w[i]:(w[i-16]+(rr(w15,7)^rr(w15,18)^(w15>>>3))+w[i-7]+(rr(w2,17)^rr(w2,19)^(w2>>>10)))|0),t2=(rr(a,2)^rr(a,13)^rr(a,22))+((a&hash[1])^(a&hash[2])^(hash[1]&hash[2]));hash=[(t1+t2)|0].concat(hash);hash[4]=(hash[4]+t1)|0;hash.pop();}for(i=0;i<8;i++){hash[i]=(hash[i]+old[i])|0;}}for(i=0;i<8;i++){for(j=3;j+1;j--){var b=(hash[i]>>(j*8))&255;res+=((b<16)?"0":"")+b.toString(16);}}return res;}'
			. 'function hashValue(v,t){var n=normalize(v,t);if(!n){return Promise.resolve("");}if(w.crypto&&w.crypto.subtle&&w.TextEncoder){return w.crypto.subtle.digest("SHA-256",new w.TextEncoder().encode(n)).then(function(buf){return Array.from(new Uint8Array(buf)).map(function(by){return by.toString(16).padStart(2,"0");}).join("");}).catch(function(){return sha256Fallback(n);});}return Promise.resolve(sha256Fallback(n));}'
			. 'function getAdvanced(){var raw=loadRegData();var base=c.advancedMatching&&typeof c.advancedMatching==="object"?Object.assign({},c.advancedMatching):{};return Promise.all([raw.email&&!base.em?hashValue(raw.email,"email"):Promise.resolve(base.em||""),raw.phone&&!base.ph?hashValue(raw.phone,"phone"):Promise.resolve(base.ph||""),raw.first_name&&!base.fn?hashValue(raw.first_name,"plain"):Promise.resolve(base.fn||""),raw.last_name&&!base.ln?hashValue(raw.last_name,"plain"):Promise.resolve(base.ln||""),raw.city&&!base.ct?hashValue(raw.city,"plain"):Promise.resolve(base.ct||""),raw.state&&!base.st?hashValue(raw.state,"plain"):Promise.resolve(base.st||""),raw.zip&&!base.zp?hashValue(raw.zip,"plain"):Promise.resolve(base.zp||""),raw.country&&!base.country?hashValue(raw.country,"plain"):Promise.resolve(base.country||""),raw.external_id&&!base.external_id?hashValue(raw.external_id,"plain"):Promise.resolve(base.external_id||""),raw.gender&&!base.ge?hashValue(raw.gender,"gender"):Promise.resolve(base.ge||"")]).then(function(vals){var adv={};if(vals[0]){adv.em=vals[0];}if(vals[1]){adv.ph=vals[1];}if(vals[2]){adv.fn=vals[2];}if(vals[3]){adv.ln=vals[3];}if(vals[4]){adv.ct=vals[4];}if(vals[5]){adv.st=vals[5];}if(vals[6]){adv.zp=vals[6];}if(vals[7]){adv.country=vals[7];}if(vals[8]){adv.external_id=vals[8];}if(vals[9]){adv.ge=vals[9];}return adv;});}'
			. 'function emit(){if(typeof w.fbq!=="function"){return false;}return getAdvanced().then(function(adv){if(!w.__dpfbPixelInitState[c.pixelId]){w.fbq("init",c.pixelId,adv);w.__dpfbPixelInitState[c.pixelId]=1;}'
			. 'if(c.isRegisterForm){var form=d.querySelector("#registerform");if(form&&!form.__dpfbBound){form.__dpfbBound=true;form.addEventListener("submit",function(){setCookie("_dpfb_reg_source_url",w.location.href,1/24);saveRegData({email:(d.querySelector("#user_email, input[name=user_email]")||{}).value||"",phone:"",first_name:(d.querySelector("#first_name, input[name=first_name]")||{}).value||"",last_name:(d.querySelector("#last_name, input[name=last_name]")||{}).value||"",city:(d.querySelector("#city, input[name=city]")||{}).value||"",state:(d.querySelector("#state, input[name=state], select[name=state]")||{}).value||"",zip:(d.querySelector("#postcode, input[name=postcode], input[name=zip]")||{}).value||"",country:(d.querySelector("#country, input[name=country], select[name=country]")||{}).value||"",gender:(d.querySelector("#gender, select[name=gender], input[name=gender], #billing_gender, select[name=billing_gender], input[name=billing_gender]")||{}).value||"",external_id:""});saveRegEvent(c.customData||{status:"completed"});},{capture:true});}}'
			. 'if(c.isRegistered&&c.eventId){var src=getCookie("_dpfb_reg_source_url")||c.sourceUrl||w.location.href;var p=Object.assign({},loadRegEvent(),c.customData||{});p.event_source_url=src;if(c.ldu&&c.ldu.vdpo){p.vdpo=c.ldu.vdpo;p.dpoco=c.ldu.dpoco||0;p.dpost=c.ldu.dpost||0;}w.fbq("track","CompleteRegistration",p,{eventID:c.eventId});delCookie("_dpfb_reg_event_id");delCookie("_dpfb_reg_source_url");clearRegData();}'
			. 'return true;});}'
			. 'if(d.readyState==="loading"){d.addEventListener("DOMContentLoaded",function(){w.setTimeout(emit,150);},{once:true});}else{w.setTimeout(emit,150);}'
			. '})(window,document,' . wp_json_encode( $payload ) . ');';
	}

	/**
	 * Build front-end data payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_frontend_data(): array {
		$data = array(
			'pixel_id'                      => DPFB_Utils::setting( 'pixel_id', '' ),
			'enable_browser'                => (bool) DPFB_Utils::setting( 'enable_browser', 1 ),
			'enable_capi'                   => DPFB_Server_CAPI::is_enabled(),
			'consent_required'              => (bool) DPFB_Utils::setting( 'enable_consent_gate', 0 ),
			'consent_granted'               => DPFB_Utils::is_consent_allowed(),
			'server_via_php'                => true,
			'ajax_url'                      => admin_url( 'admin-ajax.php' ),
			'nonce'                         => wp_create_nonce( 'dpfb_track_event' ),
			'currency'                      => DPFB_Utils::get_currency(),
			'page_url'                      => DPFB_Utils::get_current_url(),
			'cart_url'                      => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			'checkout_url'                  => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
			'order_received_url'            => '',
			'pixel_ldu'                     => DPFB_Utils::get_pixel_ldu_payload(),
			'use_sku'                       => (bool) DPFB_Utils::setting( 'use_sku', 0 ),
			'variable_use_parent_id'        => (bool) DPFB_Utils::setting( 'variable_use_parent_id', 0 ),
			'dob_advanced_matching_enabled' => DPFB_Utils::is_dob_advanced_matching_enabled(),
			'dob_field_selectors'           => DPFB_Utils::get_dob_field_selectors(),
			'gender_field_selectors'        => DPFB_Utils::get_gender_field_selectors(),
			'catalog_content_data'          => DPFB_Utils::should_send_catalog_content_data(),
			'events'                        => array(
				'pageview'             => (bool) DPFB_Utils::setting( 'enable_pageview', 1 ),
				'viewcontent'          => (bool) DPFB_Utils::setting( 'enable_viewcontent', 1 ),
				'addtocart'            => (bool) DPFB_Utils::setting( 'enable_addtocart', 1 ),
				'removefromcart'       => (bool) DPFB_Utils::setting( 'enable_removefromcart', 1 ),
				'initiatecheckout'     => (bool) DPFB_Utils::setting( 'enable_initiatecheckout', 1 ),
				'purchase'             => (bool) DPFB_Utils::setting( 'enable_purchase', 1 ),
				'completeregistration' => (bool) DPFB_Utils::setting( 'enable_completeregistration', 1 ),
				'timeonpage'           => (bool) DPFB_Utils::setting( 'enable_timeonpage', 0 ),
				'pagescroll'           => (bool) DPFB_Utils::setting( 'enable_pagescroll', 0 ),
				'form'                 => (bool) DPFB_Utils::setting( 'enable_form', 0 ),
				'outboundclick'        => (bool) DPFB_Utils::setting( 'enable_outboundclick', 0 ),
				'internalclick'        => (bool) DPFB_Utils::setting( 'enable_internalclick', 0 ),
				'viewcategory'         => (bool) DPFB_Utils::setting( 'enable_viewcategory', 0 ),
				'search'               => (bool) DPFB_Utils::setting( 'enable_search', 0 ),
				'emailclick'           => (bool) DPFB_Utils::setting( 'enable_emailclick', 0 ),
				'phoneclick'           => (bool) DPFB_Utils::setting( 'enable_phoneclick', 0 ),
				'download'             => (bool) DPFB_Utils::setting( 'enable_download', 0 ),
			),
			'event_ids'                     => array(
				'pageview'         => DPFB_Utils::get_request_event_id( 'pageview' ),
				'viewcontent'      => DPFB_Utils::get_request_event_id( 'viewcontent' ),
				'initiatecheckout' => DPFB_Utils::get_request_event_id( 'initiatecheckout' ),
				'viewcategory'     => DPFB_Utils::get_request_event_id( 'viewcategory' ),
				'search'           => DPFB_Utils::get_request_event_id( 'search' ),
			),
			'customer'                      => DPFB_Utils::get_browser_user_seed(),
			'advancedMatching'              => DPFB_Utils::get_browser_advanced_matching_seed(),
			'is_product'                    => false,
			'is_cart'                       => false,
			'is_checkout'                   => false,
			'is_checkout_block'             => DPFB_Utils::is_checkout_block(),
			'is_thankyou'                   => false,
			'product'                       => array(),
			'cart'                          => array(),
			'cart_items'                    => array(),
			'order'                         => array(),
			'order_advanced_matching'       => array(),
			'purchase_marketing_events'     => array(),
			'complete_registration_data'    => DPFB_Utils::build_complete_registration_custom_data(),
			'purchase_allowed'              => false,
			'purchase_event_id'             => '',
			'purchase_recovery'             => array(),
			'order_id'                      => 0,
			'is_category'                   => false,
			'category'                      => array(),
			'is_search'                     => false,
			'search'                        => array(),
			'time_on_page_seconds'          => max( 5, absint( DPFB_Utils::setting( 'time_on_page_seconds', 30 ) ) ),
			'page_scroll_percent'           => max( 10, absint( DPFB_Utils::setting( 'page_scroll_percent', 50 ) ) ),
			'click_exclusions'              => (string) DPFB_Utils::setting( 'click_exclusions', '' ),
			'form_exclusions'               => (string) DPFB_Utils::setting( 'form_exclusions', '' ),
			'auto_event_delay_ms'           => max( 0, min( 2000, absint( DPFB_Utils::setting( 'auto_event_delay_ms', 0 ) ) ) ),
			'landing_page_ad_mode'          => array(
				'enabled'      => (bool) DPFB_Utils::setting( 'enable_landing_page_ad_mode', 0 ),
				'button_id'    => (string) DPFB_Utils::setting( 'landing_page_order_button_id', 'dp-order-now' ),
				'url_path'     => '',
				'content_type' => 'product',
				'currency'     => DPFB_Utils::get_currency(),
				'value'        => 0,
			),
		);

		if ( function_exists( 'WC' ) && WC() && WC()->cart && ! WC()->cart->is_empty() ) {
			$data['cart_items'] = DPFB_Utils::build_cart_item_payload_map();
		}

		if ( function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			global $product;
			if ( ! $product instanceof WC_Product ) {
				$product = wc_get_product( get_the_ID() );
			}

			if ( $product instanceof WC_Product ) {
				$data['is_product'] = true;
				$data['product']    = DPFB_Utils::build_product_custom_data( $product, 1 );
			}
		}

		if ( function_exists( 'is_cart' ) && is_cart() ) {
			$data['is_cart'] = true;
		}

		if ( function_exists( 'is_search' ) && is_search() ) {
			$data['is_search'] = true;
			$data['search']    = DPFB_Utils::build_search_custom_data( get_search_query( false ) );
		}

		if (
			( function_exists( 'is_product_category' ) && is_product_category() )
			|| ( function_exists( 'is_product_tag' ) && is_product_tag() )
			|| ( function_exists( 'is_category' ) && is_category() )
			|| ( function_exists( 'is_tag' ) && is_tag() )
		) {
			$term                = get_queried_object();
			$data['is_category'] = true;
			$data['category']    = DPFB_Utils::build_category_custom_data( $term );
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() && function_exists( 'WC' ) && WC() && WC()->cart ) {
			$data['is_checkout'] = true;
			$data['cart']        = DPFB_Utils::build_cart_custom_data();
		}

		if ( ! empty( $data['landing_page_ad_mode']['enabled'] ) && empty( $data['cart']['content_ids'] ) ) {
			$checkout_default_payload = self::get_checkout_default_product_payload();
			if ( ! empty( $checkout_default_payload['content_ids'] ) ) {
				$data['is_checkout'] = true;
				$data['cart']        = $checkout_default_payload;
			}
		}

		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() && function_exists( 'wc_get_order' ) ) {
			$order_id = absint( get_query_var( 'order-received' ) );
			$order    = $order_id ? wc_get_order( $order_id ) : null;

			if ( $order instanceof WC_Order ) {
				$data['is_thankyou']               = true;
				$data['order']                     = DPFB_Utils::build_order_custom_data( $order );
				$data['order_advanced_matching']   = DPFB_Utils::build_order_browser_advanced_matching_seed( $order );
				$data['purchase_marketing_events'] = self::get_purchase_marketing_events_payload( $order );
				$data['purchase_allowed']          = DPFB_Server_CAPI::is_valid_purchase_order( $order );
				$data['purchase_event_id']         = DPFB_Utils::get_or_create_purchase_event_id( $order_id );
				$data['order_id']                  = $order_id;
				$data['order_received_url']        = method_exists( $order, 'get_checkout_order_received_url' ) ? $order->get_checkout_order_received_url() : '';
				$data['purchase_pixel_ldu']        = DPFB_Utils::get_pixel_ldu_payload( $order );
				if ( $data['purchase_allowed'] && ! empty( $data['purchase_event_id'] ) ) {
						$recovery_payload = DPFB_Utils::build_purchase_recovery_payload(
							$order,
							$data['order_received_url'] ? (string) $data['order_received_url'] : '',
							(string) $data['purchase_event_id'],
							$data['purchase_marketing_events']
						);
					if ( ! empty( $recovery_payload ) ) {
						$data['purchase_recovery'] = $recovery_payload;
						DPFB_Utils::set_json_tracking_cookie( '_dpfb_purchase_recovery', $recovery_payload, time() + ( 20 * MINUTE_IN_SECONDS ) );
					}
				}
			}
		} else {
			$recovery_payload = DPFB_Utils::get_json_tracking_cookie( '_dpfb_purchase_recovery' );
			if ( DPFB_Utils::is_valid_purchase_recovery_payload( $recovery_payload ) ) {
				$data['purchase_recovery'] = array(
					'eventId'          => sanitize_text_field( (string) $recovery_payload['eventId'] ),
					'orderId'          => isset( $recovery_payload['orderId'] ) ? absint( $recovery_payload['orderId'] ) : 0,
					'sourceUrl'        => esc_url_raw( (string) $recovery_payload['sourceUrl'] ),
					'order'            => is_array( $recovery_payload['order'] ) ? $recovery_payload['order'] : array(),
					'advancedMatching' => ! empty( $recovery_payload['advancedMatching'] ) && is_array( $recovery_payload['advancedMatching'] ) ? $recovery_payload['advancedMatching'] : array(),
					'marketingEvents'  => ! empty( $recovery_payload['marketingEvents'] ) && is_array( $recovery_payload['marketingEvents'] ) ? $recovery_payload['marketingEvents'] : array(),
				);
			}
		}

		return $data;
	}

	/**
	 * Build product payload from a checkout step default product list.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_checkout_default_product_payload(): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return array();
		}

		$checkout_products = get_post_meta( $post_id, 'wcf-checkout-products', true );
		if ( empty( $checkout_products ) || ! is_array( $checkout_products ) ) {
			return array();
		}

		$items       = array();
		$content_ids = array();
		$names       = array();
		$tags        = array();
		$total       = 0.0;
		$num_items   = 0;
		$category    = '';

		foreach ( $checkout_products as $checkout_product ) {
			if ( ! is_array( $checkout_product ) ) {
				continue;
			}

			$product_id = isset( $checkout_product['product'] ) ? absint( $checkout_product['product'] ) : 0;
			$quantity   = isset( $checkout_product['quantity'] ) ? max( 1, absint( $checkout_product['quantity'] ) ) : 1;
			$product    = $product_id ? wc_get_product( $product_id ) : null;

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$payload = DPFB_Utils::build_product_custom_data( $product, $quantity );
			if ( empty( $payload['content_ids'] ) ) {
				continue;
			}

			$content_ids = array_merge( $content_ids, (array) $payload['content_ids'] );
			$items       = array_merge( $items, isset( $payload['contents'] ) && is_array( $payload['contents'] ) ? $payload['contents'] : array() );
			$names[]     = isset( $payload['content_name'] ) ? (string) $payload['content_name'] : $product->get_name();
			$tags        = array_merge( $tags, isset( $payload['tags'] ) && is_array( $payload['tags'] ) ? $payload['tags'] : array() );
			$total      += isset( $payload['value'] ) ? (float) $payload['value'] : 0.0;
			$num_items  += $quantity;

			if ( '' === $category && ! empty( $payload['content_category'] ) ) {
				$category = (string) $payload['content_category'];
			}
		}

		if ( empty( $content_ids ) ) {
			return array();
		}

		return array(
			'value'            => round( $total, 2 ),
			'currency'         => DPFB_Utils::get_currency(),
			'content_ids'      => array_values( array_unique( array_map( 'strval', $content_ids ) ) ),
			'content_type'     => 'product',
			'contents'         => $items,
			'content_name'     => implode( ', ', array_filter( array_unique( $names ) ) ),
			'content_category' => $category,
			'num_items'        => max( 1, $num_items ),
			'tags'             => array_values( array_unique( array_filter( array_map( 'strval', $tags ) ) ) ),
		);
	}
}

// phpcs:enable WordPress.PHP.YodaConditions
