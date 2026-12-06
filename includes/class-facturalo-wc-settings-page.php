<?php
/**
 * Custom, designed settings screen under WooCommerce > Facturalo > Ajustes.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and saves the plugin settings on a dedicated admin page.
 */
class Facturalo_WC_Settings_Page {

	const SLUG   = 'facturalo-panel';
	const ACTION = 'facturalo_wc_save_settings';
	const NONCE  = 'facturalo_wc_settings_nonce';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 61 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Add the single submenu entry.
	 */
	public static function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Facturalo.pe', 'facturalo-pe-for-woocommerce' ),
			__( 'Facturalo.pe', 'facturalo-pe-for-woocommerce' ),
			'edit_shop_orders',
			self::SLUG,
			array( __CLASS__, 'render_panel' )
		);
	}

	/**
	 * Which tab is active.
	 *
	 * @return string 'ajustes' | 'documentos'
	 */
	protected static function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'ajustes'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'documentos' === $tab ? 'documentos' : 'ajustes';
	}

	/**
	 * Render the tabbed panel shell and dispatch to the active tab.
	 */
	public static function render_panel(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'facturalo-pe-for-woocommerce' ) );
		}

		$tab    = self::current_tab();
		$env    = Facturalo_WC_Settings::environment();
		$is_adm = current_user_can( 'manage_woocommerce' );

		echo '<div class="wrap fac-wrap">';

		echo '<div class="fac-head">';
		echo '<h1>Facturalo.pe</h1>';
		echo '<span class="fac-badge ' . ( 'live' === $env ? 'is-live' : 'is-demo' ) . '"><span class="dot"></span>';
		echo esc_html( 'live' === $env ? __( 'Production', 'facturalo-pe-for-woocommerce' ) : __( 'Test (Demo)', 'facturalo-pe-for-woocommerce' ) );
		echo '</span>';
		echo '</div>';

		$base = admin_url( 'admin.php?page=' . self::SLUG );
		echo '<h2 class="nav-tab-wrapper">';
		if ( $is_adm ) {
			printf(
				'<a href="%s" class="nav-tab %s">%s</a>',
				esc_url( $base . '&tab=ajustes' ),
				'ajustes' === $tab ? 'nav-tab-active' : '',
				esc_html__( 'Settings', 'facturalo-pe-for-woocommerce' )
			);
		}
		printf(
			'<a href="%s" class="nav-tab %s">%s</a>',
			esc_url( $base . '&tab=documentos' ),
			'documentos' === $tab ? 'nav-tab-active' : '',
			esc_html__( 'Documents', 'facturalo-pe-for-woocommerce' )
		);
		echo '</h2>';

		$show_docs = ( 'documentos' === $tab || ! $is_adm );
		echo '<div class="fac-tab-body ' . ( $show_docs ? 'is-documentos' : 'is-ajustes' ) . '">';
		if ( $show_docs ) {
			Facturalo_WC_Documents_Page::render();
		} else {
			self::render_settings();
		}
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Load the stylesheet only on this page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_register_style( 'facturalo-wc-admin', false, array(), FACTURALO_WC_VERSION );
		wp_enqueue_style( 'facturalo-wc-admin' );
		wp_add_inline_style( 'facturalo-wc-admin', self::inline_css() );
	}

	/**
	 * Admin CSS for the settings and documents screens.
	 */
	public static function inline_css(): string {
		return '
		.fac-wrap{max-width:1600px}
		.fac-head{display:flex;align-items:center;gap:16px;margin:16px 0 8px}
		.fac-head h1{margin:0;font-size:23px}
		.fac-wrap .nav-tab-wrapper{margin:12px 0 20px}
		/* Ajustes: ancho de lectura para los formularios. Documentos: full width. */
		.fac-tab-body.is-ajustes{max-width:880px}
		.fac-tab-body.is-documentos{max-width:none}
		.fac-tab-body .widefat{margin-top:8px}
		.fac-tab-body .widefat td,.fac-tab-body .widefat th{padding:10px 12px}
		.fac-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;letter-spacing:.02em;text-transform:uppercase}
		.fac-badge.is-demo{background:#fff3cd;color:#8a6d00}
		.fac-badge.is-live{background:#d6f2dd;color:#0a6b2e}
		.fac-badge .dot{width:8px;height:8px;border-radius:50%;background:currentColor}
		.fac-intro{color:#50575e;margin:0 0 20px}
		.fac-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:0;margin:0 0 20px;box-shadow:0 1px 2px rgba(0,0,0,.04)}
		.fac-card > h2{margin:0;padding:16px 20px;font-size:15px;border-bottom:1px solid #f0f0f1;display:flex;align-items:center;gap:8px}
		.fac-card > h2 .dashicons{color:#2271b1}
		.fac-card-body{padding:8px 20px 18px}
		.fac-row{padding:14px 0;border-bottom:1px solid #f6f7f7;display:grid;grid-template-columns:220px 1fr;gap:20px;align-items:start}
		.fac-row:last-child{border-bottom:0}
		.fac-row label.fac-label{font-weight:600;padding-top:6px}
		.fac-row .fac-req{color:#d63638;margin-left:3px}
		.fac-field input[type=text],.fac-field input[type=url],.fac-field input[type=password],.fac-field select{width:100%;max-width:420px}
		.fac-field .description{margin:6px 0 0;color:#646970;font-size:12.5px}
		.fac-toggle{display:flex;align-items:center;gap:10px}
		.fac-notice{border-left:4px solid #dba617;background:#fcf9e8;padding:12px 16px;margin:0 0 20px;border-radius:4px}
		.fac-notice.ok{border-color:#00a32a;background:#edfaef}
		.fac-notice.err{border-color:#d63638;background:#fcf0f1}
		.fac-actions{margin:8px 0 40px}
		.fac-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px;max-width:420px}
		.fac-grid-2 .fac-mini label{display:block;font-size:12px;font-weight:600;color:#646970;margin-bottom:4px}
		';
	}

	/**
	 * Order statuses as slug => label (without the wc- prefix).
	 *
	 * @return array
	 */
	protected static function order_statuses(): array {
		$out = array();
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$out[ str_replace( 'wc-', '', $slug ) ] = $label;
		}
		return $out;
	}

	/**
	 * Render the "Settings" tab.
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'facturalo-pe-for-woocommerce' ) );
		}

		$env      = Facturalo_WC_Settings::environment();
		$s        = static function ( $k, $d = '' ) {
			return Facturalo_WC_Settings::get( $k, $d );
		};
		$saved    = isset( $_GET['fac_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
		$has_key  = '' !== Facturalo_WC_Settings::api_key();
		$statuses = self::order_statuses();

		echo '<p class="fac-intro">' . esc_html__( 'Automatically issues the SUNAT electronic boleta or factura when an order changes to the status you choose. Order data is sent to Facturalo.pe to generate the document.', 'facturalo-pe-for-woocommerce' ) . '</p>';

		if ( $saved ) {
			echo '<div class="fac-notice ok">' . esc_html__( 'Changes saved.', 'facturalo-pe-for-woocommerce' ) . '</div>';
		}
		if ( 'yes' === $s( 'enabled', 'no' ) && ! $has_key ) {
			echo '<div class="fac-notice err">' . esc_html__( 'Automatic emission is enabled but no API key is set for the current environment. No document will be issued until you enter one.', 'facturalo-pe-for-woocommerce' ) . '</div>';
		}

		if ( Facturalo_WC_Checkout_Fields::is_classic_checkout() ) {
			echo '<div class="fac-notice">' . esc_html__( 'Your Checkout page does not use the WooCommerce Checkout block, so customers will not see the boleta/factura fields.', 'facturalo-pe-for-woocommerce' ) . '</div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION, self::NONCE );

		// ── Card 1: connection ────────────────────────────────────────────
		self::card_open( __( 'Facturalo.pe connection', 'facturalo-pe-for-woocommerce' ), 'admin-links' );

		self::row_toggle(
			'enabled',
			__( 'Automatic emission', 'facturalo-pe-for-woocommerce' ),
			__( 'Issue the boleta or factura when the order reaches the status set below.', 'facturalo-pe-for-woocommerce' ),
			'yes' === $s( 'enabled', 'no' )
		);

		self::row_select(
			'environment',
			__( 'Environment', 'facturalo-pe-for-woocommerce' ),
			array(
				'demo' => __( 'Test (Demo) - sk_test_ key', 'facturalo-pe-for-woocommerce' ),
				'live' => __( 'Production - sk_live_ key', 'facturalo-pe-for-woocommerce' ),
			),
			$env,
			__( 'Use "Test" while you validate the integration. In "Production" the documents are sent to SUNAT for real. Each environment uses its own key and its own numbering.', 'facturalo-pe-for-woocommerce' )
		);

		self::row_text(
			'api_base_url',
			__( 'API URL', 'facturalo-pe-for-woocommerce' ),
			Facturalo_WC_Settings::api_base_url(),
			__( 'Leave it as https://api.facturalo.pe unless you use your own server. Only https:// URLs are accepted; any other value is replaced by the default.', 'facturalo-pe-for-woocommerce' ),
			'url'
		);

		self::row_text(
			'api_key_demo',
			__( 'API key - Test', 'facturalo-pe-for-woocommerce' ),
			$s( 'api_key_demo' ),
			__( 'Token starting with sk_test_. Get it from your Facturalo.pe dashboard.', 'facturalo-pe-for-woocommerce' ),
			'password'
		);

		self::row_text(
			'api_key_live',
			__( 'API key - Production', 'facturalo-pe-for-woocommerce' ),
			$s( 'api_key_live' ),
			__( 'Token starting with sk_live_. Only used when the environment is "Production".', 'facturalo-pe-for-woocommerce' ),
			'password'
		);

		self::row_select(
			'trigger_status',
			__( 'Issue when the order is', 'facturalo-pe-for-woocommerce' ),
			$statuses,
			$s( 'trigger_status', 'completed' ),
			__( 'Usually "Completed". The document is generated only once per order.', 'facturalo-pe-for-woocommerce' )
		);

		self::card_close();

		// ── Card 2: numbering ─────────────────────────────────────────────
		self::card_open( __( 'Series and numbering', 'facturalo-pe-for-woocommerce' ), 'list-view' );
		echo '<div class="fac-row"><div></div><div class="fac-field"><p class="description">' .
			esc_html__( 'This plugin keeps the numbering (correlativo), starting at 1. Use series reserved for the store (for example FF01 / BB01 in test) so you do not clash with documents issued from another system.', 'facturalo-pe-for-woocommerce' ) .
			'</p></div></div>';

		self::row_text( 'factura_series_demo', __( 'Factura series (Test)', 'facturalo-pe-for-woocommerce' ), $s( 'factura_series_demo', 'FF01' ), '' );
		self::row_text( 'boleta_series_demo', __( 'Boleta series (Test)', 'facturalo-pe-for-woocommerce' ), $s( 'boleta_series_demo', 'BB01' ), '' );
		self::row_text( 'factura_series_live', __( 'Factura series (Production)', 'facturalo-pe-for-woocommerce' ), $s( 'factura_series_live', 'F001' ), '' );
		self::row_text( 'boleta_series_live', __( 'Boleta series (Production)', 'facturalo-pe-for-woocommerce' ), $s( 'boleta_series_live', 'B001' ), '' );

		self::card_close();

		// ── Card 3: tax defaults ─────────────────────────────────────────
		self::card_open( __( 'Taxes and options', 'facturalo-pe-for-woocommerce' ), 'admin-settings' );

		self::row_select(
			'igv_percent',
			__( 'IGV', 'facturalo-pe-for-woocommerce' ),
			array(
				'company' => __( 'Company rate in Facturalo.pe (recommended)', 'facturalo-pe-for-woocommerce' ),
				'restaurant' => __( 'Restaurants and hotels: 10.5% in 2026, 15% in 2027', 'facturalo-pe-for-woocommerce' ),
			),
			Facturalo_WC_Settings::igv_option( $s( 'igv_percent', 'company' ) ),
			__( 'The company rate is 18% unless you change it in Facturalo.pe, under Companies > IGV.', 'facturalo-pe-for-woocommerce' )
		);

		$catalogos = Facturalo_WC_Api_Client::catalogos();
		$igv_opts  = self::catalog_options( $catalogos, 'tiposIgv' );
		$op_opts   = self::catalog_options( $catalogos, 'tiposOperacion' );

		if ( $igv_opts ) {
			self::row_select(
				'igv_type',
				__( 'IGV type', 'facturalo-pe-for-woocommerce' ),
				$igv_opts,
				(string) $s( 'igv_type', '10' ),
				__( 'How IGV affects each product. For a normal sale: "Gravado - Operacion onerosa".', 'facturalo-pe-for-woocommerce' )
			);
		} else {
			self::row_text( 'igv_type', __( 'IGV type', 'facturalo-pe-for-woocommerce' ), $s( 'igv_type', '10' ), __( 'SUNAT catalog 07 code. 10 = Gravado - Operacion onerosa.', 'facturalo-pe-for-woocommerce' ) );
		}

		if ( $op_opts ) {
			self::row_select(
				'sunat_transaccion',
				__( 'SUNAT operation type', 'facturalo-pe-for-woocommerce' ),
				$op_opts,
				(string) $s( 'sunat_transaccion', '0101' ),
				__( 'For an online store it is almost always "Venta interna".', 'facturalo-pe-for-woocommerce' )
			);
		} else {
			self::row_text( 'sunat_transaccion', __( 'SUNAT operation type', 'facturalo-pe-for-woocommerce' ), $s( 'sunat_transaccion', '0101' ), __( 'Operation code. 0101 = Venta interna.', 'facturalo-pe-for-woocommerce' ) );
		}

		self::row_toggle(
			'notify_customer_email',
			__( 'E-mail the PDF to the customer', 'facturalo-pe-for-woocommerce' ),
			__( 'Facturalo.pe will e-mail the document to the order address, in addition to the link shown in "My account".', 'facturalo-pe-for-woocommerce' ),
			'yes' === $s( 'notify_customer_email', 'yes' )
		);

		self::card_close();

		echo '<p class="fac-actions">';
		submit_button( __( 'Save changes', 'facturalo-pe-for-woocommerce' ), 'primary', 'submit', false );
		echo ' <a class="button button-secondary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=documentos' ) ) . '">' .
			esc_html__( 'View issued documents', 'facturalo-pe-for-woocommerce' ) . '</a>';
		echo '</p>';

		echo '</form>';
	}

	/**
	 * Turn a catalog list from the API into a value => "code — label" map.
	 *
	 * @param array  $catalogos Full catalogs payload.
	 * @param string $key       Which list.
	 * @return array
	 */
	protected static function catalog_options( array $catalogos, string $key ): array {
		if ( empty( $catalogos[ $key ] ) || ! is_array( $catalogos[ $key ] ) ) {
			return array();
		}
		$out = array();
		foreach ( $catalogos[ $key ] as $row ) {
			if ( ! isset( $row['codigo'] ) ) {
				continue;
			}
			$code         = (string) $row['codigo'];
			$desc         = isset( $row['descripcion'] ) ? ucwords( strtolower( (string) $row['descripcion'] ) ) : $code;
			$out[ $code ] = $code . ' — ' . $desc;
		}
		return $out;
	}

	/* ── Rendering helpers ─────────────────────────────────────────────── */

	/**
	 * Open a card.
	 *
	 * @param string $title Card title.
	 * @param string $icon  Dashicon slug (without the "dashicons-" prefix).
	 */
	protected static function card_open( string $title, string $icon ): void {
		echo '<div class="fac-card"><h2><span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span>' . esc_html( $title ) . '</h2><div class="fac-card-body">';
	}

	/**
	 * Close a card.
	 */
	protected static function card_close(): void {
		echo '</div></div>';
	}

	/**
	 * Text/url/password field row.
	 *
	 * @param string $name  Option key.
	 * @param string $label Label.
	 * @param string $value Current value.
	 * @param string $help  Description.
	 * @param string $type  Input type.
	 */
	protected static function row_text( string $name, string $label, $value, string $help, string $type = 'text' ): void {
		echo '<div class="fac-row">';
		echo '<label class="fac-label" for="fac_' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<div class="fac-field">';
		printf(
			'<input type="%s" id="fac_%s" name="%s" value="%s" class="regular-text" autocomplete="off" />',
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( $name ),
			esc_attr( (string) $value )
		);
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Select field row.
	 *
	 * @param string $name    Option key.
	 * @param string $label   Label.
	 * @param array  $options value => label.
	 * @param string $current Selected value.
	 * @param string $help    Description.
	 */
	protected static function row_select( string $name, string $label, array $options, string $current, string $help ): void {
		echo '<div class="fac-row">';
		echo '<label class="fac-label" for="fac_' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<div class="fac-field">';
		echo '<select id="fac_' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $val => $text ) {
			echo '<option value="' . esc_attr( $val ) . '" ' . selected( $current, (string) $val, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Checkbox ("toggle") row.
	 *
	 * @param string $name    Option key.
	 * @param string $label   Label.
	 * @param string $help    Description.
	 * @param bool   $checked Current state.
	 */
	protected static function row_toggle( string $name, string $label, string $help, bool $checked ): void {
		echo '<div class="fac-row">';
		echo '<label class="fac-label" for="fac_' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<div class="fac-field"><div class="fac-toggle">';
		echo '<input type="checkbox" id="fac_' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="yes" ' . checked( $checked, true, false ) . ' />';
		echo '<span>' . esc_html( $help ) . '</span>';
		echo '</div></div></div>';
	}

	/* ── Save ──────────────────────────────────────────────────────────── */

	/**
	 * admin-post handler.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'facturalo-pe-for-woocommerce' ) );
		}
		check_admin_referer( self::ACTION, self::NONCE );

		$environment    = isset( $_POST['environment'] ) ? sanitize_key( wp_unslash( $_POST['environment'] ) ) : 'demo';
		$api_base_url   = isset( $_POST['api_base_url'] ) ? Facturalo_WC_Settings::sanitize_api_base_url( sanitize_text_field( wp_unslash( $_POST['api_base_url'] ) ) ) : Facturalo_WC_Settings::DEFAULT_API_BASE_URL;
		$trigger_status = isset( $_POST['trigger_status'] ) ? sanitize_key( wp_unslash( $_POST['trigger_status'] ) ) : 'completed';

		$clean = array(
			'enabled'               => isset( $_POST['enabled'] ) ? 'yes' : 'no',
			'environment'           => 'live' === $environment ? 'live' : 'demo',
			'api_base_url'          => $api_base_url,
			'api_key_demo'          => isset( $_POST['api_key_demo'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key_demo'] ) ) : '',
			'api_key_live'          => isset( $_POST['api_key_live'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key_live'] ) ) : '',
			'trigger_status'        => array_key_exists( $trigger_status, self::order_statuses() ) ? $trigger_status : 'completed',
			'factura_series_demo'   => isset( $_POST['factura_series_demo'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['factura_series_demo'] ) ) ) : 'FF01',
			'boleta_series_demo'    => isset( $_POST['boleta_series_demo'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['boleta_series_demo'] ) ) ) : 'BB01',
			'factura_series_live'   => isset( $_POST['factura_series_live'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['factura_series_live'] ) ) ) : 'F001',
			'boleta_series_live'    => isset( $_POST['boleta_series_live'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['boleta_series_live'] ) ) ) : 'B001',
			'igv_percent'           => Facturalo_WC_Settings::igv_option( isset( $_POST['igv_percent'] ) ? sanitize_text_field( wp_unslash( $_POST['igv_percent'] ) ) : 'company' ),
			'igv_type'              => isset( $_POST['igv_type'] ) ? sanitize_text_field( wp_unslash( $_POST['igv_type'] ) ) : '10',
			'sunat_transaccion'     => isset( $_POST['sunat_transaccion'] ) ? sanitize_text_field( wp_unslash( $_POST['sunat_transaccion'] ) ) : '0101',
			'notify_customer_email' => isset( $_POST['notify_customer_email'] ) ? 'yes' : 'no',
		);

		$existing = get_option( Facturalo_WC_Settings::OPTION_KEY, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}
		update_option( Facturalo_WC_Settings::OPTION_KEY, array_merge( $existing, $clean ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => self::SLUG,
					'tab'       => 'ajustes',
					'fac_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
