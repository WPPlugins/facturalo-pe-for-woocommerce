<?php
/**
 * Customer-facing document link (My account > Orders / order detail).
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the "Download invoice" link for customers.
 */
class Facturalo_WC_Account {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_detail_link' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'orders_list_action' ), 10, 2 );
		add_filter( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_link' ), 10, 4 );
	}

	/**
	 * Public PDF URL for an order, or empty string.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function pdf_url( WC_Order $order ): string {
		$url = (string) $order->get_meta( Facturalo_WC_Emitter::META_PDF_URL );
		if ( '' !== $url ) {
			return $url;
		}
		// Fall back to building it from the UUID (the PDF route is public).
		$uuid = (string) $order->get_meta( Facturalo_WC_Emitter::META_UUID );
		if ( '' === $uuid ) {
			return '';
		}
		return Facturalo_WC_Settings::api_base_url() . '/api/v3/documentos/' . rawurlencode( $uuid ) . '.pdf';
	}

	/**
	 * Link under the order table on the order detail page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_detail_link( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$url = self::pdf_url( $order );
		if ( '' === $url ) {
			return;
		}
		$serie = $order->get_meta( Facturalo_WC_Emitter::META_SERIE );
		$corr  = $order->get_meta( Facturalo_WC_Emitter::META_CORRELATIVO );
		echo '<p class="facturalo-wc-download">';
		echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">';
		if ( $serie && $corr ) {
			/* translators: %s: document number like F001-123. */
			echo esc_html( sprintf( __( 'Download document %s (PDF)', 'facturalo-pe-for-woocommerce' ), $serie . '-' . $corr ) );
		} else {
			echo esc_html__( 'Download document (PDF)', 'facturalo-pe-for-woocommerce' );
		}
		echo '</a></p>';
	}

	/**
	 * Action button on the My Account > Orders list.
	 *
	 * @param array    $actions Existing actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function orders_list_action( array $actions, $order ): array {
		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}
		$url = self::pdf_url( $order );
		if ( '' === $url ) {
			return $actions;
		}
		$actions['facturalo_pdf'] = array(
			'url'  => $url,
			'name' => __( 'Document (PDF)', 'facturalo-pe-for-woocommerce' ),
		);
		return $actions;
	}

	/**
	 * Link inside customer emails.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the email goes to admin.
	 * @param bool     $plain_text    Plain-text email flag.
	 * @param WC_Email $email         Email object.
	 */
	public static function email_link( $order, $sent_to_admin, $plain_text, $email ): void {
		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}
		$url = self::pdf_url( $order );
		if ( '' === $url ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Download your document:', 'facturalo-pe-for-woocommerce' ) . ' ' . esc_url( $url ) . "\n";
			return;
		}
		echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Download your document (PDF)', 'facturalo-pe-for-woocommerce' ) . '</a></p>';
	}
}
