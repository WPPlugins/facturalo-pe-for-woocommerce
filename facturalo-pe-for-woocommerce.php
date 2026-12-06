<?php
/**
 * Plugin Name:       Facturalo.pe for WooCommerce
 * Plugin URI:        https://docs.facturalo.pe/woocommerce
 * Description:       Issues Peruvian SUNAT electronic invoices and receipts (factura / boleta) through the Facturalo.pe API v3 when a WooCommerce order is completed. Adds the receipt-type choice and the DNI/RUC at checkout, and a document download link in the customer account.
 * Version:           1.0.7
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Facturalo.pe
 * Author URI:        https://facturalo.pe
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       facturalo-pe-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 6.0
 * WC tested up to:   11.3
 *
 * This plugin connects to an external service: the Facturalo.pe API (https://api.facturalo.pe).
 * See the "External services" section of readme.txt for what is sent and when.
 * Terms: https://facturalo.pe/terminos - Privacy: https://facturalo.pe/privacidad
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FACTURALO_WC_VERSION', '1.0.7' );
define( 'FACTURALO_WC_FILE', __FILE__ );
define( 'FACTURALO_WC_PATH', plugin_dir_path( __FILE__ ) );
define( 'FACTURALO_WC_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load plugin classes once WooCommerce is known to be available.
 */
function facturalo_wc_bootstrap(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'facturalo_wc_missing_wc_notice' );
		return;
	}

	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-settings.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-api-client.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-document-builder.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-checkout-fields.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-emitter.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-account.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-documents-page.php';
	require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-settings-page.php';

	Facturalo_WC_Settings::init();
	Facturalo_WC_Settings_Page::init();
	Facturalo_WC_Checkout_Fields::init();
	Facturalo_WC_Emitter::init();
	Facturalo_WC_Account::init();
	Facturalo_WC_Documents_Page::init();

	add_action( 'wp_enqueue_scripts', 'facturalo_wc_checkout_css' );
}
add_action( 'plugins_loaded', 'facturalo_wc_bootstrap' );

/**
 * Remove the api.log file that versions up to 1.0.4 could write to the uploads
 * folder in debug mode, because it contained customer data. Runs once.
 */
function facturalo_wc_remove_old_log(): void {
	if ( get_option( 'facturalo_wc_old_log_removed' ) ) {
		return;
	}

	$file = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'facturalo-pe-for-woocommerce/api.log';
	if ( file_exists( $file ) ) {
		wp_delete_file( $file );
	}
	// Try again on the next visit if the file could not be deleted.
	if ( ! file_exists( $file ) ) {
		update_option( 'facturalo_wc_old_log_removed', '1', true );
	}
}
add_action( 'admin_init', 'facturalo_wc_remove_old_log' );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FACTURALO_WC_FILE, true );
		}
	}
);

/**
 * Minimal CSS for the checkout block's receipt-type <select> so it matches the
 * theme's text inputs (WooCommerce styles its own select components but the
 * plain <select> we render for the dropdown needs a nudge).
 */
function facturalo_wc_checkout_css(): void {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
		return;
	}
	wp_register_style( 'facturalo-checkout', false, array(), FACTURALO_WC_VERSION );
	wp_enqueue_style( 'facturalo-checkout' );
	wp_add_inline_style(
		'facturalo-checkout',
		'.facturalo-comprobante-block{margin:24px 0}' .
		'.facturalo-comprobante-block .wc-block-components-title{margin-bottom:12px}' .
		'.facturalo-receipt-field{position:relative;margin-bottom:16px}' .
		'.facturalo-receipt-field>label{display:block;font-size:14px;line-height:1.3;margin:0 0 4px;color:#40464d}' .
		'.facturalo-receipt-field>select{' .
			'display:block;width:100%;box-sizing:border-box;height:auto;min-height:0;' .
			'margin:0;padding:12px 40px 12px 16px;' .
			'font-family:inherit;font-size:16px;font-weight:400;line-height:1.375;' .
			'color:#1e1e1e;background-color:#fff;' .
			'border:1px solid #8d96a0;border-radius:4px;box-shadow:none;' .
			'-webkit-appearance:none;-moz-appearance:none;appearance:none;' .
			"background-image:url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2020%2020%22%20fill%3D%22%23616161%22%3E%3Cpath%20d%3D%22M14.7%207.7L10%2011.4%205.3%207.7l-.8%201%205.5%204.3%205.5-4.3z%22%2F%3E%3C%2Fsvg%3E');" .
			'background-repeat:no-repeat;background-position:right 14px center;background-size:18px}' .
		'.facturalo-receipt-field>select:focus{border-color:#1e1e1e;outline:2px solid transparent;box-shadow:0 0 0 1px #1e1e1e}' .
		'.facturalo-receipt-field>select::-ms-expand{display:none}' .
		// Field spacing; the inline error keeps WooCommerce's default tight gap.
		'.facturalo-comprobante-block .wc-block-components-text-input{margin-top:16px}'
	);
}

/**
 * Admin notice shown when WooCommerce is not active.
 */
function facturalo_wc_missing_wc_notice(): void {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Facturalo.pe for WooCommerce requires WooCommerce to be installed and active.', 'facturalo-pe-for-woocommerce' );
	echo '</p></div>';
}

/**
 * Settings link on the plugins list.
 *
 * @param array $links Existing action links.
 * @return array
 */
function facturalo_wc_action_links( array $links ): array {
	$url = admin_url( 'admin.php?page=facturalo-panel' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'facturalo-pe-for-woocommerce' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'facturalo_wc_action_links' );
