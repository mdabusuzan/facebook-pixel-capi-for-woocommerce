<?php
/**
 * Custom courier history provider.
 *
 * @package DevPsoft_FB_Pixel_CAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Configurable custom API provider.
 */
final class Courier_API_Custom extends Courier_API_Provider {
	/**
	 * Custom HTTPS endpoint.
	 *
	 * @var string
	 */
	private $endpoint;

	/**
	 * Set custom API settings.
	 *
	 * The endpoint must accept a JSON POST body containing "phone" and return
	 * delivered, cancelled, and returned integer fields, optionally under data.
	 *
	 * @param string $api_key  API key.
	 * @param string $endpoint HTTPS endpoint.
	 */
	public function __construct( string $api_key, string $endpoint ) {
		parent::__construct( $api_key );
		$this->endpoint = trim( $endpoint );
	}

	/**
	 * Retrieve courier history.
	 *
	 * @param string $phone Normalized phone.
	 * @return array<string, float|int|string>|WP_Error
	 */
	public function lookup( string $phone ) {
		return $this->request(
			$this->endpoint,
			$phone,
			array( 'Authorization' => 'Bearer ' . $this->api_key )
		);
	}
}
