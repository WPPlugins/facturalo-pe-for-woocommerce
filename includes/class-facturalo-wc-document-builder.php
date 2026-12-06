<?php
/**
 * Builds a Facturalo API v3 document payload from a WooCommerce order.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order -> v3 payload mapper.
 */
class Facturalo_WC_Document_Builder {

	const META_DOC_TYPE   = '_facturalo_doc_type';   // "ruc" | "dni".
	const META_DOC_NUMBER = '_facturalo_doc_number';
	const META_BUSINESS_NAME = '_facturalo_business_name';
	const META_ADDRESS    = '_facturalo_fiscal_address';

	/**
	 * Build the payload.
	 *
	 * @param WC_Order $order       Order.
	 * @param string   $serie       Series to use.
	 * @param string   $correlativo Correlativo to use.
	 * @return array|WP_Error
	 */
	public static function build( WC_Order $order, string $serie, string $correlativo ) {
		$client = self::build_client( $order );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$is_factura = '6' === $client['tipoDocumento'];

		$items = self::build_items( $order );
		if ( empty( $items ) ) {
			return new WP_Error( 'facturalo_no_items', __( 'The order has no billable line items.', 'facturalo-pe-for-woocommerce' ) );
		}

		$currency = $order->get_currency();
		if ( ! in_array( $currency, array( 'PEN', 'USD' ), true ) ) {
			return new WP_Error(
				'facturalo_currency',
				/* translators: %s: currency code. */
				sprintf( __( 'Facturalo.pe only supports PEN or USD. Order currency is %s.', 'facturalo-pe-for-woocommerce' ), $currency )
			);
		}

		$documento = array(
			'sunatTransaccion' => Facturalo_WC_Settings::sunat_transaccion(),
			'tipoComprobante'  => $is_factura ? '01' : '03',
			'serie'            => $serie,
			'correlativo'      => $correlativo,
			'fechaEmision'     => self::emission_date( $order ),
			'formaPago'        => 'CONTADO',
			'moneda'           => $currency,
			'notificarCorreo'  => Facturalo_WC_Settings::notify_customer_email(),
			'cliente'          => $client,
			'items'            => $items,
			'otrosCampos'      => array(
				array(
					'label' => 'Pedido WooCommerce',
					'value' => (string) $order->get_order_number(),
				),
			),
		);

		// Without porcentajeIgv the API uses the rate set for the company.
		$igv_percent = Facturalo_WC_Settings::igv_percent();
		if ( null !== $igv_percent ) {
			$documento['porcentajeIgv'] = $igv_percent;
		}

		return array(
			'webhook'   => false,
			'documento' => $documento,
		);
	}

	/**
	 * Build the cliente node.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function build_client( WC_Order $order ) {
		$type   = (string) $order->get_meta( self::META_DOC_TYPE );
		$number = preg_replace( '/\D/', '', (string) $order->get_meta( self::META_DOC_NUMBER ) );

		$name = trim( (string) $order->get_meta( self::META_BUSINESS_NAME ) );
		if ( '' === $name ) {
			$name = trim( $order->get_formatted_billing_full_name() );
		}
		if ( '' === $name ) {
			$name = 'Cliente';
		}

		$email = sanitize_email( $order->get_billing_email() );

		// The API expects cliente.direccion for every document type. Use the
		// billing address as a sensible default for boleta.
		$billing_address = trim(
			$order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' .
			$order->get_billing_city() . ', ' . $order->get_billing_state()
		);
		$billing_address = trim( $billing_address, " ,\t\n\r\0\x0B" );
		if ( '' === $billing_address ) {
			$billing_address = '-';
		}

		if ( 'ruc' === $type ) {
			if ( 11 !== strlen( $number ) ) {
				return new WP_Error( 'facturalo_ruc', __( 'A valid 11-digit RUC is required to issue a factura.', 'facturalo-pe-for-woocommerce' ) );
			}
			$address = trim( (string) $order->get_meta( self::META_ADDRESS ) );
			if ( '' === $address ) {
				$address = trim(
					$order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' .
					$order->get_billing_city() . ', ' . $order->get_billing_state()
				);
				$address = trim( $address, " ,\t\n\r\0\x0B" );
			}
			if ( '' === $address ) {
				return new WP_Error( 'facturalo_ruc_address', __( 'A fiscal address is required to issue a factura.', 'facturalo-pe-for-woocommerce' ) );
			}

			return array(
				'tipoDocumento'   => '6',
				'numeroDocumento' => $number,
				'denominacion'    => $name,
				'direccion'       => $address,
				'correo'          => $email ? $email : null,
			);
		}

		// Boleta with DNI.
		if ( 'dni' === $type ) {
			if ( 8 !== strlen( $number ) ) {
				return new WP_Error( 'facturalo_dni', __( 'A valid 8-digit DNI is required.', 'facturalo-pe-for-woocommerce' ) );
			}
			return array(
				'tipoDocumento'   => '1',
				'numeroDocumento' => $number,
				'denominacion'    => $name,
				'direccion'       => $billing_address,
				'correo'          => $email ? $email : null,
			);
		}

		// No document provided: boleta to "varios" (SUNAT tipo 0, number 00000000).
		return array(
			'tipoDocumento'   => '0',
			'numeroDocumento' => '00000000',
			'denominacion'    => $name,
			'direccion'       => $billing_address,
			'correo'          => $email ? $email : null,
		);
	}

	/**
	 * Build the items array. Prices are sent IGV-included (precioUnitario).
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	protected static function build_items( WC_Order $order ): array {
		$igv_type = Facturalo_WC_Settings::igv_type();
		$items    = array();

		foreach ( $order->get_items() as $item ) {
			/** @var WC_Order_Item_Product $item */
			$qty = (float) $item->get_quantity();
			if ( $qty <= 0 ) {
				continue;
			}

			// Line total including tax, AFTER coupons/discounts, divided by
			// quantity => actual unit price charged, with IGV.
			$line_total_incl = (float) $order->get_line_total( $item, true, false );
			$unit_price      = round( $line_total_incl / $qty, 6 );

			$product = $item->get_product();
			$code    = $product ? $product->get_sku() : '';

			$items[] = array_filter(
				array(
					'unidadMedida'   => 'NIU',
					'codigo'         => $code ? $code : null,
					'descripcion'    => self::clean_description( $item->get_name() ),
					'cantidad'       => $qty,
					'precioUnitario' => $unit_price,
					'tipoIgv'        => $igv_type,
				),
				static function ( $v ) {
					return null !== $v;
				}
			);
		}

		// Shipping as an extra line, if any.
		$shipping_incl = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
		if ( $shipping_incl > 0 ) {
			$items[] = array(
				'unidadMedida'   => 'ZZ',
				'descripcion'    => __( 'Shipping', 'facturalo-pe-for-woocommerce' ),
				'cantidad'       => 1,
				'precioUnitario' => round( $shipping_incl, 6 ),
				'tipoIgv'        => $igv_type,
			);
		}

		return $items;
	}

	/**
	 * Trim and cap a line description to the API limit (250 chars).
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	protected static function clean_description( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( '' === $text ) {
			$text = 'Item';
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, 250 );
		}
		return substr( $text, 0, 250 );
	}

	/**
	 * Emission date (Y-m-d) in the store timezone, not in the future.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function emission_date( WC_Order $order ): string {
		$created = $order->get_date_created();
		$today   = wp_date( 'Y-m-d' );
		if ( ! $created ) {
			return $today;
		}
		$order_day = $created->date( 'Y-m-d' );
		return ( $order_day > $today ) ? $today : $order_day;
	}
}
