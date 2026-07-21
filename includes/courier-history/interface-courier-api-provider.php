<?php
/**
 * Courier history provider contract.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract for external courier history providers.
 */
interface Courier_API_Provider_Interface {
	/**
	 * Retrieve normalized courier history for a phone number.
	 *
	 * @param string $phone Normalized Bangladesh phone number.
	 * @return array<string, float|int|string>|WP_Error
	 */
	public function lookup( string $phone );
}
