<?php
/**
 * Admin page: list of issued documents.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Facturalo documents" screen under the WooCommerce menu.
 */
class Facturalo_WC_Documents_Page {

	// Kept for backwards-compatible deep links; the real page is the
	// settings page with ?tab=documentos.
	const SLUG     = 'facturalo-panel';
	const PER_PAGE = 20;

	/**
	 * Hook registration. The menu entry lives in Facturalo_WC_Settings_Page;
	 * here we only register the "refresh state" admin-post handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_facturalo_wc_refresh_state', array( __CLASS__, 'handle_refresh' ) );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( __CLASS__, 'legacy_meta_query' ), 10, 2 );
	}

	/**
	 * Legacy (posts) order storage drops meta_query from wc_get_orders(), so the
	 * list would show every order. Add our conditions back to the query.
	 *
	 * @param array $query      WP_Query args.
	 * @param array $query_vars wc_get_orders() args.
	 * @return array
	 */
	public static function legacy_meta_query( $query, $query_vars ) {
		if ( ! empty( $query_vars['facturalo_meta_query'] ) && is_array( $query_vars['facturalo_meta_query'] ) ) {
			$query['meta_query'] = array_merge( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen, low volume.
				isset( $query['meta_query'] ) ? (array) $query['meta_query'] : array(),
				$query_vars['facturalo_meta_query']
			);
		}
		return $query;
	}

	/**
	 * Query orders that have a Facturalo status, newest first.
	 *
	 * @param int    $paged  Page number.
	 * @param string $env    Environment filter ('' = all).
	 * @param string $status Status filter ('' = all).
	 * @return array [ 'orders' => WC_Order[], 'total' => int ]
	 */
	protected static function query( int $paged, string $env, string $status ): array {
		$meta_query = array(
			array(
				'key'     => Facturalo_WC_Emitter::META_STATUS,
				'compare' => 'EXISTS',
			),
		);
		if ( '' !== $env ) {
			$meta_query[] = array(
				'key'   => Facturalo_WC_Emitter::META_ENV,
				'value' => $env,
			);
		}
		if ( '' !== $status ) {
			$meta_query[] = array(
				'key'   => Facturalo_WC_Emitter::META_STATUS,
				'value' => $status,
			);
		}

		$args = array(
			'limit'      => self::PER_PAGE,
			'paged'      => max( 1, $paged ),
			'paginate'   => true,
			'orderby'    => 'date',
			'order'      => 'DESC',
			'status'     => array_keys( wc_get_order_statuses() ),
			'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen, low volume.
			// Same conditions for legacy order storage; see legacy_meta_query().
			'facturalo_meta_query' => $meta_query,
		);

		$result = wc_get_orders( $args );

		return array(
			'orders' => $result->orders,
			'total'  => (int) $result->total,
		);
	}

	/**
	 * Render the documents tab content (called from the tabbed panel).
	 */
	public static function render(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'facturalo-pe-for-woocommerce' ) );
		}

		$paged  = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$env    = isset( $_GET['env'] ) ? sanitize_key( wp_unslash( $_GET['env'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['fstatus'] ) ? sanitize_key( wp_unslash( $_GET['fstatus'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$env    = in_array( $env, array( 'demo', 'live' ), true ) ? $env : '';
		$status = in_array( $status, array( 'pending', 'accepted', 'rejected', 'error' ), true ) ? $status : '';

		$data       = self::query( $paged, $env, $status );
		$total_pages = (int) ceil( $data['total'] / self::PER_PAGE );

		$notice = isset( $_GET['fmsg'] ) ? sanitize_text_field( wp_unslash( $_GET['fmsg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $notice ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
		}

		// Filters.
		echo '<form method="get" style="margin:12px 0;">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Facturalo_WC_Settings_Page::SLUG ) . '" />';
		echo '<input type="hidden" name="tab" value="documentos" />';
		echo '<select name="env"><option value="">' . esc_html__( 'All environments', 'facturalo-pe-for-woocommerce' ) . '</option>';
		foreach ( array( 'demo' => __( 'Test (Demo)', 'facturalo-pe-for-woocommerce' ), 'live' => __( 'Production', 'facturalo-pe-for-woocommerce' ) ) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $env, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		echo '<select name="fstatus"><option value="">' . esc_html__( 'All statuses', 'facturalo-pe-for-woocommerce' ) . '</option>';
		foreach ( array( 'pending', 'accepted', 'rejected', 'error' ) as $k ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $status, $k, false ) . '>' . esc_html( Facturalo_WC_Emitter::status_label( $k ) ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'facturalo-pe-for-woocommerce' ), 'secondary', '', false );
		echo '</form>';

		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		foreach ( array(
			__( 'Order', 'facturalo-pe-for-woocommerce' ),
			__( 'Type', 'facturalo-pe-for-woocommerce' ),
			__( 'Number', 'facturalo-pe-for-woocommerce' ),
			__( 'Environment', 'facturalo-pe-for-woocommerce' ),
			__( 'SUNAT status', 'facturalo-pe-for-woocommerce' ),
			__( 'Message', 'facturalo-pe-for-woocommerce' ),
			__( 'Date', 'facturalo-pe-for-woocommerce' ),
			__( 'Actions', 'facturalo-pe-for-woocommerce' ),
		) as $col ) {
			echo '<th>' . esc_html( $col ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $data['orders'] ) ) {
			echo '<tr><td colspan="8">' . esc_html__( 'No documents found.', 'facturalo-pe-for-woocommerce' ) . '</td></tr>';
		}

		foreach ( $data['orders'] as $order ) {
			self::render_row( $order );
		}

		echo '</tbody></table>';

		// Pagination.
		if ( $total_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			$base = add_query_arg(
				array(
					'page'    => Facturalo_WC_Settings_Page::SLUG,
					'tab'     => 'documentos',
					'env'     => $env,
					'fstatus' => $status,
					'paged'   => '%#%',
				),
				admin_url( 'admin.php' )
			);
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => $base,
						'format'    => '',
						'current'   => max( 1, $paged ),
						'total'     => $total_pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			);
			echo '</div></div>';
		}
	}

	/**
	 * Render one table row.
	 *
	 * @param WC_Order $order Order.
	 */
	protected static function render_row( WC_Order $order ): void {
		$status = $order->get_meta( Facturalo_WC_Emitter::META_STATUS );
		$kind   = $order->get_meta( Facturalo_WC_Emitter::META_DOC_KIND );
		$serie  = $order->get_meta( Facturalo_WC_Emitter::META_SERIE );
		$corr   = $order->get_meta( Facturalo_WC_Emitter::META_CORRELATIVO );
		$env    = $order->get_meta( Facturalo_WC_Emitter::META_ENV );
		$msg    = $order->get_meta( Facturalo_WC_Emitter::META_MESSAGE );
		$code   = $order->get_meta( Facturalo_WC_Emitter::META_SUNAT_CODE );
		$when   = $order->get_meta( Facturalo_WC_Emitter::META_EMITTED_AT );
		$uuid   = $order->get_meta( Facturalo_WC_Emitter::META_UUID );
		$pdf    = $order->get_meta( Facturalo_WC_Emitter::META_PDF_URL );
		$xml    = $order->get_meta( Facturalo_WC_Emitter::META_XML_URL );
		$cdr    = $order->get_meta( Facturalo_WC_Emitter::META_CDR_URL );

		$badge = array(
			'accepted' => '#008a20',
			'pending'  => '#b26900',
			'rejected' => '#b32d2e',
			'error'    => '#b32d2e',
		);
		$color = isset( $badge[ $status ] ) ? $badge[ $status ] : '#555';

		echo '<tr>';
		echo '<td><a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a></td>';
		echo '<td>' . esc_html( Facturalo_WC_Emitter::kind_label( (string) $kind ) ) . '</td>';
		echo '<td>' . esc_html( ( $serie && $corr ) ? $serie . '-' . $corr : '—' ) . '</td>';
		echo '<td>' . esc_html( $env ? strtoupper( $env ) : '—' ) . '</td>';
		echo '<td><span style="color:' . esc_attr( $color ) . ';font-weight:600;">' . esc_html( Facturalo_WC_Emitter::status_label( (string) $status ) ) . '</span>';
		if ( $code ) {
			echo '<br><small>' . esc_html__( 'Code', 'facturalo-pe-for-woocommerce' ) . ': ' . esc_html( $code ) . '</small>';
		}
		echo '</td>';
		echo '<td>' . esc_html( $msg ? $msg : '—' ) . '</td>';
		echo '<td>' . esc_html( $when ? $when : '—' ) . '</td>';
		echo '<td>';
		if ( $pdf ) {
			echo '<a href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener">PDF</a> ';
		}
		if ( $xml ) {
			echo '<a href="' . esc_url( $xml ) . '" target="_blank" rel="noopener">XML</a> ';
		}
		if ( $cdr ) {
			echo '<a href="' . esc_url( $cdr ) . '" target="_blank" rel="noopener">CDR</a> ';
		}
		if ( $uuid ) {
			$refresh = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'facturalo_wc_refresh_state',
						'order'  => $order->get_id(),
					),
					admin_url( 'admin-post.php' )
				),
				'facturalo_wc_refresh_' . $order->get_id()
			);
			echo '<br><a href="' . esc_url( $refresh ) . '">' . esc_html__( 'Check status', 'facturalo-pe-for-woocommerce' ) . '</a>';
		}
		echo '</td>';
		echo '</tr>';
	}

	/**
	 * admin-post handler for "Check status".
	 */
	public static function handle_refresh(): void {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;

		if ( ! $order_id
			|| ! current_user_can( 'edit_shop_orders' )
			|| ! isset( $_GET['_wpnonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'facturalo_wc_refresh_' . $order_id )
		) {
			wp_die( esc_html__( 'Invalid request.', 'facturalo-pe-for-woocommerce' ) );
		}

		$order = wc_get_order( $order_id );
		$msg   = '';
		if ( $order ) {
			$result = Facturalo_WC_Emitter::refresh_state( $order );
			$msg    = is_wp_error( $result )
				? $result->get_error_message()
				: sprintf(
					/* translators: 1: order number, 2: SUNAT state. */
					__( 'Order #%1$s: %2$s', 'facturalo-pe-for-woocommerce' ),
					$order->get_order_number(),
					$result['estado'] ? $result['estado'] : 'N/A'
				);
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => Facturalo_WC_Settings_Page::SLUG,
					'tab'  => 'documentos',
					'fmsg' => rawurlencode( $msg ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
