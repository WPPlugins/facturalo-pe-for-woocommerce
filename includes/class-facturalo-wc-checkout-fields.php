<?php
/**
 * Fiscal checkout data (boleta / factura) for the block checkout.
 *
 * The UI is a real checkout block (src/checkout-block, compiled to build/).
 * The block sends its data through the Store API extension channel under the
 * "facturalo" namespace. This class:
 *
 *   - registers the block's PHP side + the blocks integration (assets),
 *   - registers the extension data schema so the Store API accepts it,
 *   - validates it (receipt type, RUC/DNI, business name, address),
 *   - copies it into the _facturalo_* order meta the document builder reads,
 *   - shows it on the admin order screen.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fiscal checkout data handler.
 */
class Facturalo_WC_Checkout_Fields {

	/** Store API extension namespace (matches the JS). */
	const NAMESPACE = 'facturalo';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_block_type' ) );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_blocks_support' ) );

		// Validate + persist the data the block submitted through the Store API.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'update_order_from_request' ), 10, 2 );

		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_display' ) );

		// Place the block when the checkout is rendered; the page itself is never edited.
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'place_block' ) );
	}

	/**
	 * Whether the Checkout page uses the classic checkout, which doesn't show
	 * the boleta/factura fields.
	 */
	public static function is_classic_checkout(): bool {
		$page_id = (int) get_option( 'woocommerce_checkout_page_id' );
		$post    = $page_id ? get_post( $page_id ) : null;
		return $post instanceof WP_Post && ! has_block( 'woocommerce/checkout', $post );
	}

	/**
	 * Put the block right before the payment block when the checkout is rendered.
	 *
	 * Up to 1.0.4 the block was saved inside the billing address, which
	 * WooCommerce hides when it is the same as the shipping address. Customers
	 * couldn't enter the required DNI/RUC, so any saved copy is removed first.
	 *
	 * @param string $html Rendered checkout block.
	 * @return string
	 */
	public static function place_block( $html ) {
		$html    = (string) $html;
		$payment = '/<div\b[^>]*\bdata-block-name="woocommerce\/checkout-payment-block"/';
		if ( ! preg_match( $payment, $html ) ) {
			return $html;
		}

		$clean = preg_replace( '/<div\b[^>]*\bdata-block-name="facturalo\/comprobante"[^>]*>\s*<\/div>/', '', $html );
		$block = '<div data-block-name="facturalo/comprobante" class="wp-block-facturalo-comprobante"></div>';
		return (string) preg_replace( $payment, $block . '$0', (string) $clean, 1 );
	}

	/**
	 * Register the block server-side so WooCommerce recognises the
	 * <!-- wp:facturalo/comprobante /--> comment in the checkout content and
	 * renders it in place (instead of appending it as a forced block).
	 */
	public static function register_block_type(): void {
		$dir = FACTURALO_WC_PATH . 'build/checkout-block';
		if ( is_dir( $dir ) && function_exists( 'register_block_type' ) && ! \WP_Block_Type_Registry::get_instance()->is_registered( 'facturalo/comprobante' ) ) {
			register_block_type( $dir );
		}
	}

	/**
	 * Register the checkout block integration and the Store API schema.
	 */
	public static function register_blocks_support(): void {
		require_once FACTURALO_WC_PATH . 'includes/class-facturalo-wc-checkout-block-integration.php';

		add_action(
			'woocommerce_blocks_checkout_block_registration',
			static function ( $registry ) {
				$registry->register( new Facturalo_WC_Checkout_Block_Integration() );
			}
		);

		// Accept our extension payload on the checkout route (schema for input).
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
					'namespace'       => self::NAMESPACE,
					'schema_callback' => array( __CLASS__, 'extension_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}

		// Register the namespace as an "update callback" so the block's
		// extensionCartUpdate() calls are accepted and the values are kept
		// on the customer session until checkout.
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => self::NAMESPACE,
					'callback'  => array( __CLASS__, 'store_update_callback' ),
				)
			);
		}
	}

	/**
	 * Schema for the extension payload the block posts.
	 *
	 * @return array
	 */
	public static function extension_schema(): array {
		$field = static function ( $desc ) {
			return array(
				'description' => $desc,
				'type'        => array( 'string', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'arg_options' => array(
					'validate_callback' => static function ( $value ) {
						return ( is_string( $value ) || null === $value )
							? true
							: new WP_Error( 'facturalo_invalid', __( 'Invalid value.', 'facturalo-pe-for-woocommerce' ) );
					},
					'sanitize_callback' => 'sanitize_text_field',
				),
			);
		};

		return array(
			'receiptType'   => $field( 'Receipt type: boleta | factura' ),
			'dni'           => $field( 'Customer DNI (boleta)' ),
			'ruc'           => $field( 'Customer RUC (factura)' ),
			'businessName'  => $field( 'Business name (factura)' ),
			'fiscalAddress' => $field( 'Fiscal address (factura)' ),
		);
	}

	/**
	 * extensionCartUpdate() handler. Stashes the block values on the customer
	 * session so update_order_from_request() can read them at checkout even if
	 * the final POST body omits them.
	 *
	 * @param array $data Data sent by the block.
	 */
	public static function store_update_callback( $data ): void {
		if ( ! is_array( $data ) || ! WC()->session ) {
			return;
		}
		$digits = static function ( $v ) {
			return preg_replace( '/\D/', '', (string) ( $v ?? '' ) );
		};
		$receipt = isset( $data['receiptType'] ) ? sanitize_key( $data['receiptType'] ) : 'boleta';
		WC()->session->set(
			'facturalo_fields',
			array(
				'receipt' => ( 'factura' === $receipt ) ? 'factura' : 'boleta',
				'dni'     => $digits( $data['dni'] ?? '' ),
				'ruc'     => $digits( $data['ruc'] ?? '' ),
				'name'    => trim( sanitize_text_field( $data['businessName'] ?? '' ) ),
				'address' => trim( sanitize_text_field( $data['fiscalAddress'] ?? '' ) ),
			)
		);
	}

	/* ── Read + validate + persist ───────────────────────────────────── */

	/**
	 * Normalised values from the Store API request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	protected static function read_request( $request ): array {
		$ext = $request['extensions'] ?? array();
		$in  = ( is_array( $ext ) && isset( $ext[ self::NAMESPACE ] ) && is_array( $ext[ self::NAMESPACE ] ) )
			? $ext[ self::NAMESPACE ]
			: array();

		// Fall back to the values stashed by store_update_callback().
		$session = ( WC()->session ) ? WC()->session->get( 'facturalo_fields' ) : null;
		if ( empty( $in ) && is_array( $session ) ) {
			return $session;
		}

		$digits = static function ( $v ) {
			return preg_replace( '/\D/', '', (string) ( $v ?? '' ) );
		};

		$receipt = isset( $in['receiptType'] ) ? sanitize_key( $in['receiptType'] ) : 'boleta';

		return array(
			'receipt' => ( 'factura' === $receipt ) ? 'factura' : 'boleta',
			'dni'     => $digits( $in['dni'] ?? '' ),
			'ruc'     => $digits( $in['ruc'] ?? '' ),
			'name'    => trim( sanitize_text_field( $in['businessName'] ?? '' ) ),
			'address' => trim( sanitize_text_field( $in['fiscalAddress'] ?? '' ) ),
		);
	}

	/**
	 * Business rules.
	 *
	 * @param array $in Values.
	 * @return string[] Error messages (empty = valid).
	 */
	protected static function rule_errors( array $in ): array {
		$errors = array();

		if ( 'factura' === $in['receipt'] ) {
			if ( 11 !== strlen( $in['ruc'] ) ) {
				$errors[] = __( 'For a factura, the RUC is required and must have 11 digits.', 'facturalo-pe-for-woocommerce' );
			}
			if ( '' === $in['name'] ) {
				$errors[] = __( 'For a factura, the business name is required.', 'facturalo-pe-for-woocommerce' );
			}
			if ( '' === $in['address'] ) {
				$errors[] = __( 'For a factura, the fiscal address is required.', 'facturalo-pe-for-woocommerce' );
			}
		} elseif ( 8 !== strlen( $in['dni'] ) ) {
			$errors[] = __( 'For a boleta, the DNI is required and must have 8 digits.', 'facturalo-pe-for-woocommerce' );
		}

		return $errors;
	}

	/**
	 * Validate and persist onto the order.
	 *
	 * @param WC_Order         $order   Draft order.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function update_order_from_request( $order, $request ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$in     = self::read_request( $request );
		$issues = self::rule_errors( $in );

		if ( ! empty( $issues ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'facturalo_invalid_fields',
				esc_html( implode( ' ', $issues ) ),
				400
			);
		}

		// Keep the raw block values (useful for debugging / re-emitting).
		$order->update_meta_data( '_facturalo_receipt_type', $in['receipt'] );

		if ( 'factura' === $in['receipt'] ) {
			$order->update_meta_data( Facturalo_WC_Document_Builder::META_DOC_TYPE, 'ruc' );
			$order->update_meta_data( Facturalo_WC_Document_Builder::META_DOC_NUMBER, $in['ruc'] );
			$order->update_meta_data( Facturalo_WC_Document_Builder::META_BUSINESS_NAME, $in['name'] );
			$order->update_meta_data( Facturalo_WC_Document_Builder::META_ADDRESS, $in['address'] );
		} else {
			$order->update_meta_data( Facturalo_WC_Document_Builder::META_DOC_TYPE, 'dni' );
			$order->update_meta_data( Facturalo_WC_Document_Builder::META_DOC_NUMBER, $in['dni'] );
			$order->delete_meta_data( Facturalo_WC_Document_Builder::META_BUSINESS_NAME );
			$order->delete_meta_data( Facturalo_WC_Document_Builder::META_ADDRESS );
		}
	}

	/* ── Admin ───────────────────────────────────────────────────────── */

	/**
	 * Show the fiscal data on the admin order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_display( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$type   = $order->get_meta( Facturalo_WC_Document_Builder::META_DOC_TYPE );
		$number = $order->get_meta( Facturalo_WC_Document_Builder::META_DOC_NUMBER );
		if ( ! $type ) {
			return;
		}

		$labels = array(
			'ruc'    => __( 'RUC (factura)', 'facturalo-pe-for-woocommerce' ),
			'dni'    => __( 'DNI (boleta)', 'facturalo-pe-for-woocommerce' ),
			'varios' => __( 'Boleta - general public', 'facturalo-pe-for-woocommerce' ),
		);
		$label = isset( $labels[ $type ] ) ? $labels[ $type ] : strtoupper( $type );

		echo '<p><strong>' . esc_html__( 'Facturalo.pe document', 'facturalo-pe-for-woocommerce' ) . ':</strong> ';
		echo esc_html( trim( $label . ' ' . $number ) );
		$name = $order->get_meta( Facturalo_WC_Document_Builder::META_BUSINESS_NAME );
		if ( $name ) {
			echo '<br>' . esc_html( $name );
		}
		echo '</p>';
	}
}
