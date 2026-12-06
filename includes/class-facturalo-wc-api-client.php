<?php
/**
 * Thin HTTP client for the Facturalo API v3.
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps wp_remote_* calls against api.facturalo.pe.
 */
class Facturalo_WC_Api_Client {

	/**
	 * Send a document for emission.
	 *
	 * POST /api/v3/documentos/enviar
	 *
	 * @param array $payload Document payload (already built).
	 * @return array|WP_Error Decoded response body on success, WP_Error otherwise.
	 */
	public static function enviar( array $payload ) {
		return self::request( 'POST', '/api/v3/documentos/enviar', $payload );
	}

	/**
	 * Fetch the public SUNAT catalogs (no auth). Cached for 12h in a transient.
	 * Nothing is requested until the store has configured an API key.
	 *
	 * @return array Empty array on failure.
	 */
	public static function catalogos(): array {
		if ( '' === Facturalo_WC_Settings::api_key() ) {
			return array();
		}

		$cached = get_transient( 'facturalo_wc_catalogos' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url      = Facturalo_WC_Settings::api_base_url() . '/api/v3/catalogos';
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$out  = ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ) ? $data['data'] : array();

		if ( ! empty( $out ) ) {
			set_transient( 'facturalo_wc_catalogos', $out, 12 * HOUR_IN_SECONDS );
		}
		return $out;
	}

	/**
	 * Query the current state of a document.
	 *
	 * GET /api/v3/documentos/{id}
	 *
	 * @param string $uuid Document UUID.
	 * @return array|WP_Error
	 */
	public static function estado( string $uuid ) {
		return self::request( 'GET', '/api/v3/documentos/' . rawurlencode( $uuid ) );
	}

	/**
	 * Perform the HTTP request.
	 *
	 * @param string     $method HTTP verb.
	 * @param string     $path   Path beginning with a slash.
	 * @param array|null $body   Optional JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( string $method, string $path, ?array $body = null ) {
		$key = Facturalo_WC_Settings::api_key();
		if ( '' === $key ) {
			return new WP_Error( 'facturalo_no_api_key', __( 'No Facturalo.pe API key configured.', 'facturalo-pe-for-woocommerce' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				// API v3 expects the raw token in Authorization, without "Bearer".
				'Authorization'      => $key,
				'Accept'             => 'application/json',
				// Lets Facturalo know the document was issued from WooCommerce.
				'X-Facturalo-Origen' => 'woocommerce',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$url      = Facturalo_WC_Settings::api_base_url() . $path;
		$response = wp_remote_request( $url, $args );

		self::log_request( $method, $response );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'facturalo_bad_response',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'Unexpected response from Facturalo.pe (HTTP %d).', 'facturalo-pe-for-woocommerce' ), $code ),
				array( 'status' => $code, 'body' => $raw )
			);
		}

		// 2xx are success (200 sync, 202 async). Anything else is an API-level error.
		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $data['message'] ) ? (string) $data['message'] : __( 'Facturalo.pe API error.', 'facturalo-pe-for-woocommerce' );
			return new WP_Error(
				'facturalo_api_error',
				$message,
				array(
					'status' => $code,
					'errors' => isset( $data['errors'] ) ? $data['errors'] : null,
				)
			);
		}

		return $data;
	}

	/**
	 * Whether request logging is on. Off unless the store turns it on with the
	 * FACTURALO_WC_DEBUG constant or the facturalo_wc_log_requests filter.
	 */
	protected static function logging_enabled(): bool {
		$on = defined( 'FACTURALO_WC_DEBUG' ) && FACTURALO_WC_DEBUG;
		return (bool) apply_filters( 'facturalo_wc_log_requests', $on );
	}

	/**
	 * Log the outcome of an API call to WooCommerce > Status > Logs.
	 *
	 * Never logs the API key, the request or response body, or the document ID
	 * (it gives access to the public PDF).
	 *
	 * @param string          $method   HTTP verb.
	 * @param array|\WP_Error $response wp_remote_* result.
	 */
	protected static function log_request( string $method, $response ): void {
		if ( ! self::logging_enabled() ) {
			return;
		}

		$outcome = is_wp_error( $response )
			? 'error ' . $response->get_error_code()
			: 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );

		wc_get_logger()->info(
			sprintf( '%s documentos: %s', $method, $outcome ),
			array( 'source' => 'facturalo-pe-for-woocommerce' )
		);
	}
}
