<?php
/**
 * Plugin configuration: option accessors. The settings UI lives in
 * Facturalo_WC_Settings_Page (a dedicated admin page).
 *
 * @package FacturaloWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin configuration.
 */
class Facturalo_WC_Settings {

	/** Default API URL (HTTPS only). */
	const DEFAULT_API_BASE_URL = 'https://api.facturalo.pe';

	const OPTION_KEY = 'facturalo_wc_settings';

	/**
	 * Nothing to hook here; kept for API symmetry with the other classes.
	 */
	public static function init(): void {}

	/**
	 * Return one stored setting with a default.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( string $key, $default = '' ) {
		$all = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Persist one setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 */
	public static function set( string $key, $value ): void {
		$all = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $key ] = $value;
		update_option( self::OPTION_KEY, $all );
	}

	/**
	 * Active environment: "demo" or "live".
	 */
	public static function environment(): string {
		$env = (string) self::get( 'environment', 'demo' );
		return 'live' === $env ? 'live' : 'demo';
	}

	/**
	 * API base URL. Shared by both environments (the token prefix selects
	 * demo/prod on the backend), but kept configurable.
	 *
	 * Only HTTPS is allowed: the API key and customer data are sent to this URL.
	 * Any other value (e.g. an old http:// setting) falls back to the default.
	 */
	public static function api_base_url(): string {
		return untrailingslashit( self::sanitize_api_base_url( (string) self::get( 'api_base_url', self::DEFAULT_API_BASE_URL ) ) );
	}

	/**
	 * Returns the URL if it is a valid https:// URL, otherwise the default API URL.
	 */
	public static function sanitize_api_base_url( string $url ): string {
		$url = esc_url_raw( trim( $url ), array( 'https' ) );
		if ( '' === $url || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return self::DEFAULT_API_BASE_URL;
		}
		return $url;
	}

	/**
	 * API key for the active environment.
	 * demo -> sk_test_... ; live -> sk_live_...
	 */
	public static function api_key(): string {
		$key = 'live' === self::environment()
			? self::get( 'api_key_live', '' )
			: self::get( 'api_key_demo', '' );
		return trim( (string) $key );
	}

	/**
	 * Whether automatic emission on order completion is enabled.
	 */
	public static function is_enabled(): bool {
		return 'yes' === self::get( 'enabled', 'no' );
	}

	/**
	 * Order status (without the wc- prefix) that triggers emission.
	 */
	public static function trigger_status(): string {
		return (string) self::get( 'trigger_status', 'completed' );
	}

	/**
	 * Series configured for facturas, per active environment.
	 */
	public static function factura_series(): string {
		$key = 'live' === self::environment() ? 'factura_series_live' : 'factura_series_demo';
		$default = 'live' === self::environment() ? 'F001' : 'FF01';
		return strtoupper( trim( (string) self::get( $key, $default ) ) );
	}

	/**
	 * Series configured for boletas, per active environment.
	 */
	public static function boleta_series(): string {
		$key = 'live' === self::environment() ? 'boleta_series_live' : 'boleta_series_demo';
		$default = 'live' === self::environment() ? 'B001' : 'BB01';
		return strtoupper( trim( (string) self::get( $key, $default ) ) );
	}

	/**
	 * SUNAT operation type code (sunatTransaccion) for regular sales.
	 */
	public static function sunat_transaccion(): string {
		return (string) self::get( 'sunat_transaccion', '0101' );
	}

	/**
	 * IGV type code applied to line items (SUNAT catalog 07).
	 */
	public static function igv_type(): string {
		return (string) self::get( 'igv_type', '10' );
	}

	/**
	 * IGV percentage to send, or null to use the rate set for the company in Facturalo.pe.
	 *
	 * The restaurant and hotel rate (Ley 31556 / Ley 32219) depends on the year of issue:
	 * 10.5% in 2026, 15% in 2027 and the general 18% from 2028. SUNAT rejects a rate that is
	 * not the one in force on the issue date (error 2993), so it is chosen here by date.
	 */
	public static function igv_percent(): ?float {
		if ( 'restaurant' !== self::igv_option( self::get( 'igv_percent', 'company' ) ) ) {
			return null;
		}
		$year = (int) wp_date( 'Y', null, new DateTimeZone( 'America/Lima' ) );
		$by_year = array(
			2026 => 10.5,
			2027 => 15.0,
		);
		return $by_year[ $year ] ?? null;
	}

	/**
	 * Valid IGV option: "company" or "restaurant".
	 *
	 * Up to 1.0.3 the options were "18" (the default, now the company rate) and "10" (the special
	 * regime until 2025); later "10.5" (2026). The old values map to "restaurant", which follows
	 * the rate of the year of issue.
	 *
	 * @param mixed $value Saved or submitted value.
	 */
	public static function igv_option( $value ): string {
		return in_array( (string) $value, array( '10', '10.5', 'restaurant' ), true ) ? 'restaurant' : 'company';
	}

	/**
	 * Whether to ask Facturalo to email the document to the customer.
	 */
	public static function notify_customer_email(): bool {
		return 'yes' === self::get( 'notify_customer_email', 'yes' );
	}
}
