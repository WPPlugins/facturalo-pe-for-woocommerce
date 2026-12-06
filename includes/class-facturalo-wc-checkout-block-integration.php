<?php
/**
 * Registers the compiled checkout block assets with WooCommerce Blocks.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Loads build/checkout-block.js into the checkout block context.
 */
class Facturalo_WC_Checkout_Block_Integration implements IntegrationInterface {

	/**
	 * Integration name.
	 */
	public function get_name() {
		return 'facturalo-comprobante';
	}

	/**
	 * Register the script(s) from the compiled build.
	 */
	public function initialize() {
		$this->register( 'facturalo-checkout-block', 'checkout-block' );
		$this->register( 'facturalo-checkout-block-editor', 'checkout-block-editor' );
	}

	/**
	 * Register one compiled script (build/{file}.js) with its dependencies and translations.
	 *
	 * @param string $handle Script handle.
	 * @param string $file   Build file name without extension.
	 */
	private function register( string $handle, string $file ): void {
		$asset_file = FACTURALO_WC_PATH . 'build/' . $file . '.asset.php';
		$asset      = file_exists( $asset_file )
			? require $asset_file
			: array(
				'dependencies' => array(),
				'version'      => FACTURALO_WC_VERSION,
			);

		wp_register_script(
			$handle,
			FACTURALO_WC_URL . 'build/' . $file . '.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			// Translations come from translate.wordpress.org (wp-content/languages/plugins).
			wp_set_script_translations( $handle, 'facturalo-pe-for-woocommerce' );
		}
	}

	/**
	 * Script handles for the frontend.
	 */
	public function get_script_handles() {
		return array( 'facturalo-checkout-block' );
	}

	/**
	 * Script handles for the block editor.
	 */
	public function get_editor_script_handles() {
		return array( 'facturalo-checkout-block', 'facturalo-checkout-block-editor' );
	}

	/**
	 * Inline data for the script.
	 */
	public function get_script_data() {
		return array();
	}
}
