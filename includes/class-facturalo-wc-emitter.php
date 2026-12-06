<?php
/**
 * Emission orchestration: listens for the trigger status and calls the API.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emits the SUNAT document for an order exactly once.
 */
class Facturalo_WC_Emitter {

	const META_STATUS     = '_facturalo_status';       // pending|accepted|rejected|error.
	const META_UUID       = '_facturalo_uuid';
	const META_SERIE      = '_facturalo_serie';
	const META_CORRELATIVO = '_facturalo_correlativo';
	const META_PDF_URL    = '_facturalo_pdf_url';
	const META_XML_URL    = '_facturalo_xml_url';
	const META_CDR_URL    = '_facturalo_cdr_url';
	const META_MESSAGE    = '_facturalo_message';
	const META_LOCK       = '_facturalo_lock';
	const META_ENV        = '_facturalo_env';        // demo|live.
	const META_DOC_KIND   = '_facturalo_doc_kind';   // factura|boleta.
	const META_EMITTED_AT = '_facturalo_emitted_at';
	const META_SUNAT_CODE = '_facturalo_sunat_code';

	const COUNTER_OPTION_PREFIX = 'facturalo_wc_counter_';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		// Emit before WooCommerce sends the status email (WC_Emails hooks this same action at
		// priority 10), so the customer's "order complete" email already carries the PDF link.
		add_action( 'woocommerce_order_status_' . Facturalo_WC_Settings::trigger_status(), array( __CLASS__, 'emit_before_email' ), 5, 2 );
		// Fallback for status changes that skip the per-status action. emit() is idempotent.
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'maybe_emit' ), 20, 4 );
		add_action( 'wp_ajax_facturalo_wc_retry', array( __CLASS__, 'ajax_retry' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Human-readable label for an internal status code.
	 *
	 * @param string $status pending|accepted|rejected|error|''.
	 * @return string
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'accepted' => __( 'Accepted by SUNAT', 'facturalo-pe-for-woocommerce' ),
			'pending'  => __( 'In progress', 'facturalo-pe-for-woocommerce' ),
			'rejected' => __( 'Rejected by SUNAT', 'facturalo-pe-for-woocommerce' ),
			'error'    => __( 'Emission error', 'facturalo-pe-for-woocommerce' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : __( 'Not issued', 'facturalo-pe-for-woocommerce' );
	}

	/**
	 * "Factura" / "Boleta" label for a document kind.
	 *
	 * @param string $kind factura|boleta|''.
	 * @return string
	 */
	public static function kind_label( string $kind ): string {
		if ( 'factura' === $kind ) {
			return __( 'Factura', 'facturalo-pe-for-woocommerce' );
		}
		if ( 'boleta' === $kind ) {
			return __( 'Boleta', 'facturalo-pe-for-woocommerce' );
		}
		return '—';
	}

	/**
	 * Emission on woocommerce_order_status_{trigger}, before the status email is sent.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 */
	public static function emit_before_email( $order_id, $order = null ): void {
		self::maybe_emit( $order_id, '', Facturalo_WC_Settings::trigger_status(), $order );
	}

	/**
	 * Emit when the order reaches the trigger status.
	 *
	 * @param int           $order_id   Order ID.
	 * @param string        $old_status Previous status.
	 * @param string        $new_status New status.
	 * @param WC_Order|null $order      Order.
	 */
	public static function maybe_emit( $order_id, $old_status, $new_status, $order ): void {
		if ( ! Facturalo_WC_Settings::is_enabled() ) {
			return;
		}
		if ( $new_status !== Facturalo_WC_Settings::trigger_status() ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		self::emit( $order );
	}

	/**
	 * Perform the emission. Idempotent: skips if already accepted or in progress.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function emit( WC_Order $order ) {
		$status = $order->get_meta( self::META_STATUS );
		if ( in_array( $status, array( 'accepted', 'pending' ), true ) ) {
			return true;
		}

		// Simple lock to avoid double emission under concurrent status writes.
		if ( $order->get_meta( self::META_LOCK ) ) {
			return new WP_Error( 'facturalo_locked', __( 'An emission is already in progress for this order.', 'facturalo-pe-for-woocommerce' ) );
		}
		$order->update_meta_data( self::META_LOCK, time() );
		$order->save();

		$result = self::do_emit( $order );

		$order = wc_get_order( $order->get_id() ); // Reload.
		$order->delete_meta_data( self::META_LOCK );
		$order->save();

		return $result;
	}

	/**
	 * Inner emission routine.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	protected static function do_emit( WC_Order $order ) {
		$env        = Facturalo_WC_Settings::environment();
		$doc_type   = $order->get_meta( Facturalo_WC_Document_Builder::META_DOC_TYPE );
		$is_factura = 'ruc' === $doc_type;
		$serie      = $is_factura ? Facturalo_WC_Settings::factura_series() : Facturalo_WC_Settings::boleta_series();

		$correlativo = self::next_correlativo( $env, $serie );

		$payload = Facturalo_WC_Document_Builder::build( $order, $serie, (string) $correlativo );
		if ( is_wp_error( $payload ) ) {
			self::record_error( $order, $payload->get_error_message() );
			self::release_correlativo( $env, $serie, $correlativo );
			return $payload;
		}

		$order->update_meta_data( self::META_ENV, $env );
		$order->update_meta_data( self::META_DOC_KIND, $is_factura ? 'factura' : 'boleta' );
		// Store the exact payload sent, so a failure can be replayed in Postman.
		$order->update_meta_data( '_facturalo_last_payload', wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		$order->save();

		$response = Facturalo_WC_Api_Client::enviar( $payload );

		if ( is_wp_error( $response ) ) {
			$detail = $response->get_error_message();
			$errors = $response->get_error_data();
			if ( is_array( $errors ) && ! empty( $errors['errors'] ) ) {
				$detail .= ' ' . wp_json_encode( $errors['errors'], JSON_UNESCAPED_UNICODE );
			}
			$order->update_meta_data( '_facturalo_last_response', wp_json_encode( $errors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			self::record_error( $order, $detail );
			self::release_correlativo( $env, $serie, $correlativo );
			return $response;
		}

		$order->update_meta_data( '_facturalo_last_response', wp_json_encode( $response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

		self::record_response( $order, $response, $serie, (string) $correlativo );
		return true;
	}

	/**
	 * Reserve and return the next correlativo for a series.
	 *
	 * @param string $serie Series.
	 * @return int
	 */
	protected static function next_correlativo( string $env, string $serie ): int {
		$option  = self::counter_key( $env, $serie );
		$current = (int) get_option( $option, 0 );
		$next    = $current + 1;
		update_option( $option, $next, false );
		return $next;
	}

	/**
	 * Option name for a per-environment, per-series counter.
	 *
	 * @param string $env   demo|live.
	 * @param string $serie Series.
	 * @return string
	 */
	public static function counter_key( string $env, string $serie ): string {
		return self::COUNTER_OPTION_PREFIX . sanitize_key( $env . '_' . $serie );
	}

	/**
	 * Roll a counter back when the reserved correlativo was not consumed.
	 * Only rolls back if no newer number was taken in the meantime.
	 *
	 * @param string $serie       Series.
	 * @param int    $correlativo Reserved value.
	 */
	protected static function release_correlativo( string $env, string $serie, int $correlativo ): void {
		$option  = self::counter_key( $env, $serie );
		$current = (int) get_option( $option, 0 );
		if ( $current === $correlativo ) {
			update_option( $option, $correlativo - 1, false );
		}
	}

	/**
	 * Store a failed attempt.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $message Error message.
	 */
	protected static function record_error( WC_Order $order, string $message ): void {
		$order->update_meta_data( self::META_STATUS, 'error' );
		$order->update_meta_data( self::META_MESSAGE, $message );
		$order->save();
		$order->add_order_note(
			/* translators: %s: error message. */
			sprintf( __( 'Facturalo.pe: emission failed. %s', 'facturalo-pe-for-woocommerce' ), $message )
		);
	}

	/**
	 * Store a successful API response.
	 *
	 * @param WC_Order $order       Order.
	 * @param array    $response    Decoded API response.
	 * @param string   $serie       Series used.
	 * @param string   $correlativo Correlativo used.
	 */
	protected static function record_response( WC_Order $order, array $response, string $serie, string $correlativo ): void {
		$data     = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
		$doc      = isset( $data['documento'] ) && is_array( $data['documento'] ) ? $data['documento'] : array();
		$enlaces  = isset( $data['enlaces'] ) && is_array( $data['enlaces'] ) ? $data['enlaces'] : array();
		$sunat    = isset( $data['sunat'] ) && is_array( $data['sunat'] ) ? $data['sunat'] : array();

		$uuid  = isset( $doc['id'] ) ? sanitize_text_field( (string) $doc['id'] ) : '';
		$estado = isset( $data['estado'] ) ? strtoupper( (string) $data['estado'] ) : ( isset( $doc['estado'] ) ? strtoupper( (string) $doc['estado'] ) : '' );

		$map = array(
			'ACEPTADA'   => 'accepted',
			'EN_PROCESO' => 'pending',
			'PROCESANDO' => 'pending',
			'ENVIADA'    => 'pending',
			'RECHAZADA'  => 'rejected',
		);
		$status = isset( $map[ $estado ] ) ? $map[ $estado ] : 'pending';

		$order->update_meta_data( self::META_STATUS, $status );
		$order->update_meta_data( self::META_UUID, $uuid );
		$order->update_meta_data( self::META_SERIE, $serie );
		$order->update_meta_data( self::META_CORRELATIVO, $correlativo );
		$order->update_meta_data( self::META_EMITTED_AT, current_time( 'mysql' ) );
		if ( isset( $sunat['codigo'] ) && '' !== (string) $sunat['codigo'] ) {
			$order->update_meta_data( self::META_SUNAT_CODE, sanitize_text_field( (string) $sunat['codigo'] ) );
		}

		self::store_links( $order, $enlaces );

		$message = isset( $sunat['mensaje'] ) ? (string) $sunat['mensaje'] : ( isset( $response['message'] ) ? (string) $response['message'] : '' );
		$order->update_meta_data( self::META_MESSAGE, sanitize_text_field( $message ) );
		$order->save();

		$order->add_order_note(
			sprintf(
				/* translators: 1: series-correlativo, 2: SUNAT state, 3: message. */
				__( 'Facturalo.pe: %1$s issued. State: %2$s. %3$s', 'facturalo-pe-for-woocommerce' ),
				$serie . '-' . $correlativo,
				$estado ? $estado : 'N/A',
				$message
			)
		);
	}

	/**
	 * Persist pdf/xml/cdr links from an "enlaces" node.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $enlaces Links node.
	 */
	protected static function store_links( WC_Order $order, array $enlaces ): void {
		foreach ( array(
			self::META_PDF_URL => 'pdf',
			self::META_XML_URL => 'xml',
			self::META_CDR_URL => 'cdr',
		) as $meta_key => $link_key ) {
			if ( ! empty( $enlaces[ $link_key ] ) ) {
				$order->update_meta_data( $meta_key, esc_url_raw( (string) $enlaces[ $link_key ] ) );
			}
		}
	}

	/**
	 * Re-query SUNAT state for an already-issued order.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error [ estado, mensaje ] on success.
	 */
	public static function refresh_state( WC_Order $order ) {
		$uuid = (string) $order->get_meta( self::META_UUID );
		if ( '' === $uuid ) {
			return new WP_Error( 'facturalo_no_uuid', __( 'This order has no Facturalo.pe document yet.', 'facturalo-pe-for-woocommerce' ) );
		}

		$response = Facturalo_WC_Api_Client::estado( $uuid );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data    = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
		$doc     = isset( $data['documento'] ) && is_array( $data['documento'] ) ? $data['documento'] : array();
		$enlaces = isset( $data['enlaces'] ) && is_array( $data['enlaces'] ) ? $data['enlaces'] : array();
		$sunat   = isset( $data['sunat'] ) && is_array( $data['sunat'] ) ? $data['sunat'] : array();

		$estado = isset( $data['estado'] ) ? strtoupper( (string) $data['estado'] ) : ( isset( $doc['estado'] ) ? strtoupper( (string) $doc['estado'] ) : '' );

		$map = array(
			'ACEPTADA'   => 'accepted',
			'ANULADA'    => 'accepted',
			'EN_PROCESO' => 'pending',
			'PROCESANDO' => 'pending',
			'ENVIADA'    => 'pending',
			'NO_ENVIADA' => 'error',
			'RECHAZADA'  => 'rejected',
		);
		$status = isset( $map[ $estado ] ) ? $map[ $estado ] : $order->get_meta( self::META_STATUS );

		$order->update_meta_data( self::META_STATUS, $status );
		self::store_links( $order, $enlaces );
		$message = isset( $sunat['mensaje'] ) ? (string) $sunat['mensaje'] : '';
		if ( '' !== $message ) {
			$order->update_meta_data( self::META_MESSAGE, sanitize_text_field( $message ) );
		}
		if ( isset( $sunat['codigo'] ) && '' !== (string) $sunat['codigo'] ) {
			$order->update_meta_data( self::META_SUNAT_CODE, sanitize_text_field( (string) $sunat['codigo'] ) );
		}
		$order->save();

		return array(
			'estado'  => $estado,
			'mensaje' => $message,
		);
	}

	/**
	 * Screen ID of the order edit page (HPOS or legacy storage).
	 */
	protected static function order_screen_id(): string {
		return function_exists( 'wc_get_page_screen_id' )
			? (string) wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';
	}

	/**
	 * Load the "Issue now" script only on the order screen.
	 */
	public static function enqueue_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || self::order_screen_id() !== $screen->id ) {
			return;
		}

		wp_enqueue_script(
			'facturalo-wc-order',
			FACTURALO_WC_URL . 'assets/js/order-metabox.js',
			array(),
			FACTURALO_WC_VERSION,
			true
		);
		wp_localize_script(
			'facturalo-wc-order',
			'facturaloWcOrder',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'working' => __( 'Working...', 'facturalo-pe-for-woocommerce' ),
					'done'    => __( 'Done.', 'facturalo-pe-for-woocommerce' ),
					'failed'  => __( 'The request failed. Please try again.', 'facturalo-pe-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Admin meta box registration.
	 */
	public static function add_meta_box(): void {
		$screen = self::order_screen_id();

		add_meta_box(
			'facturalo_wc_box',
			__( 'Facturalo.pe', 'facturalo-pe-for-woocommerce' ),
			array( __CLASS__, 'render_meta_box' ),
			$screen,
			'side',
			'default'
		);
	}

	/**
	 * Render the admin meta box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post or order object.
	 */
	public static function render_meta_box( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		$status = $order->get_meta( self::META_STATUS );
		$serie  = $order->get_meta( self::META_SERIE );
		$corr   = $order->get_meta( self::META_CORRELATIVO );
		$pdf    = $order->get_meta( self::META_PDF_URL );
		$msg    = $order->get_meta( self::META_MESSAGE );

		echo '<p>';
		if ( $status ) {
			echo '<strong>' . esc_html__( 'Status', 'facturalo-pe-for-woocommerce' ) . ':</strong> ' . esc_html( self::status_label( (string) $status ) );
			if ( $serie && $corr ) {
				echo '<br>' . esc_html( $serie . '-' . $corr );
			}
			if ( $msg ) {
				echo '<br><em>' . esc_html( $msg ) . '</em>';
			}
		} else {
			echo esc_html__( 'Not issued yet.', 'facturalo-pe-for-woocommerce' );
		}
		echo '</p>';

		if ( $pdf ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( $pdf ) . '">' . esc_html__( 'Download PDF', 'facturalo-pe-for-woocommerce' ) . '</a></p>';
		}

		if ( in_array( $status, array( '', 'error', 'rejected' ), true ) ) {
			$nonce = wp_create_nonce( 'facturalo_wc_retry_' . $order->get_id() );
			echo '<p><button type="button" class="button button-primary" id="facturalo-wc-retry" data-order="' . esc_attr( $order->get_id() ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html__( 'Issue now', 'facturalo-pe-for-woocommerce' ) . '</button></p>';
		}

		// Debug detail for reproducing a call in Postman.
		$payload  = $order->get_meta( '_facturalo_last_payload' );
		$resp_raw = $order->get_meta( '_facturalo_last_response' );
		if ( $payload || $resp_raw ) {
			$pretty = static function ( $json ) {
				$d = json_decode( (string) $json, true );
				return ( JSON_ERROR_NONE === json_last_error() )
					? wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
					: (string) $json;
			};
			echo '<details style="margin-top:8px"><summary style="cursor:pointer">' . esc_html__( 'Technical detail (Postman)', 'facturalo-pe-for-woocommerce' ) . '</summary>';
			echo '<p style="margin:6px 0 2px"><code>POST ' . esc_html( Facturalo_WC_Settings::api_base_url() ) . '/api/v3/documentos/enviar</code></p>';
			echo '<p style="margin:2px 0"><small>' . esc_html__( 'Header', 'facturalo-pe-for-woocommerce' ) . ': Authorization: ' .
				esc_html( 'demo' === Facturalo_WC_Settings::environment() ? 'sk_test_…' : 'sk_live_…' ) . '</small></p>';
			if ( $payload ) {
				echo '<p style="margin:6px 0 2px"><strong>' . esc_html__( 'Payload sent', 'facturalo-pe-for-woocommerce' ) . ':</strong></p>';
				echo '<textarea readonly rows="8" style="width:100%;font-family:monospace;font-size:11px">' . esc_textarea( $pretty( $payload ) ) . '</textarea>';
			}
			if ( $resp_raw ) {
				echo '<p style="margin:6px 0 2px"><strong>' . esc_html__( 'Response', 'facturalo-pe-for-woocommerce' ) . ':</strong></p>';
				echo '<textarea readonly rows="8" style="width:100%;font-family:monospace;font-size:11px">' . esc_textarea( $pretty( $resp_raw ) ) . '</textarea>';
			}
			echo '</details>';
		}
	}

	/**
	 * AJAX handler for the manual "Issue now" button.
	 */
	public static function ajax_retry(): void {
		$order_id = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$nonce    = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! $order_id || ! wp_verify_nonce( $nonce, 'facturalo_wc_retry_' . $order_id ) ) {
			wp_send_json_error( __( 'Invalid request.', 'facturalo-pe-for-woocommerce' ), 400 );
		}
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'facturalo-pe-for-woocommerce' ), 403 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( __( 'Order not found.', 'facturalo-pe-for-woocommerce' ), 404 );
		}

		// Allow a fresh attempt after a previous failure.
		if ( in_array( $order->get_meta( self::META_STATUS ), array( 'error', 'rejected' ), true ) ) {
			$order->delete_meta_data( self::META_STATUS );
			$order->save();
		}

		$result = self::emit( $order );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}
		wp_send_json_success( __( 'Document issued.', 'facturalo-pe-for-woocommerce' ) );
	}
}
