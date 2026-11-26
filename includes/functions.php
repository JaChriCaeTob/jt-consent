<?php
/**
 * Public API for themes and other plugins (e.g. the upcoming JT Analytics module).
 */
defined( 'ABSPATH' ) || exit;

/**
 * Register a service so it is blocked, listed in the banner and in the privacy texts.
 *
 * jtc_register_service( 'jt-analytics', [
 *     'name' => 'JT Analytics', 'provider' => 'Betreiber dieser Website', 'country' => 'DE',
 *     'category' => 'statistics', 'src' => [ '/jt-analytics/tracker.js' ], 'inline' => [ 'jtAnalytics(' ],
 *     'cookies' => [ '_jta_id' ], 'purpose' => 'Reichweitenmessung', 'enabled' => true,
 * ] );
 */
function jtc_register_service( string $id, array $def ): void {
	$enable = ! empty( $def['enabled'] );
	unset( $def['enabled'] );
	add_filter( 'jtc_catalog', static function ( $catalog ) use ( $id, $def ) {
		return [ $id => $def ] + $catalog; // First = highest match priority.
	} );
	JTC\Services::flush();
	if ( $enable ) {
		add_action( 'init', static function () use ( $id ) {
			$state = JTC\Services::state();
			if ( empty( $state[ $id ]['enabled'] ) && empty( $state[ $id ]['dismissed'] ) ) {
				JTC\Services::detect( $id, 'plugin', 'API' );
			}
		}, 20 );
	}
}

/**
 * Print-ready script tag that only runs after consent for $service.
 * Prefer this over relying on URL matching for your own scripts.
 */
function jtc_script_tag( string $service, string $src = '', string $inline = '', array $attrs = [] ): string {
	$cat  = JTC\Services::category( $service );
	$html = '<script type="text/plain" data-jtc-service="' . esc_attr( $service ) . '" data-jtc-category="' . esc_attr( $cat ) . '"';
	if ( $src ) {
		$html .= ' data-jtc-src="' . esc_url( $src ) . '"';
	}
	foreach ( $attrs as $k => $v ) {
		$html .= ' ' . esc_attr( $k ) . ( true === $v ? '' : '="' . esc_attr( (string) $v ) . '"' );
	}
	return $html . '>' . $inline . '</script>';
}

/**
 * Server-side consent check. Only reliable on uncached responses (REST, AJAX, logged-in);
 * for page output use jtc_script_tag() so cached HTML stays consent-neutral.
 */
function jtc_has_consent( string $key ): bool {
	if ( empty( $_COOKIE['jtc_consent'] ) ) {
		return false;
	}
	$s = json_decode( wp_unslash( $_COOKIE['jtc_consent'] ), true ); // phpcs:ignore
	if ( ! is_array( $s ) || (int) ( $s['v'] ?? 0 ) !== (int) JTC\Settings::get( 'consent_version' ) ) {
		return false;
	}
	if ( JTC\Services::get( $key ) ) {
		if ( isset( $s['s'][ $key ] ) ) {
			return (bool) $s['s'][ $key ];
		}
		$key = JTC\Services::category( $key );
	}
	return 'necessary' === $key || in_array( $key, (array) ( $s['c'] ?? [] ), true );
}
