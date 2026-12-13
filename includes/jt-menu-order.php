<?php
/**
 * Shared by all JT plugins (JT Suite, JT Header/Footer, JT Billing, JT Consent, JT Tracking): keeps their admin menu
 * entries together, in a fixed order, at the position of the first JT entry. Ship this same file in every
 * JT plugin; the function_exists guard makes sure it only runs once.
 *
 * Matching is by menu title ("JT …"), so it works without knowing each plugin's slug or position.
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'jt_admin_menu_order' ) ) {

	function jt_admin_menu_order( $order ) {
		global $menu;
		if ( ! is_array( $order ) || ! is_array( $menu ) ) {
			return $order;
		}
		$preferred = apply_filters(
			'jt_admin_menu_order',
			[ 'jt suite', 'jt header/footer', 'jt billing', 'jt consent', 'jt tracking' ]
		);

		$titles = [];
		foreach ( $menu as $item ) {
			if ( ! empty( $item[2] ) ) {
				// Strip update bubbles like "<span class='awaiting-mod'>3</span>".
				$t                   = preg_replace( '/<span\b.*$/is', '', (string) $item[0] );
				$titles[ $item[2] ] = strtolower( trim( wp_strip_all_tags( $t ) ) );
			}
		}

		$jt = [];
		foreach ( $order as $pos => $slug ) {
			$t = $titles[ $slug ] ?? '';
			if ( str_starts_with( $t, 'jt ' ) ) {
				$rank        = array_search( $t, $preferred, true );
				$jt[ $slug ] = [ false === $rank ? 100 : $rank, $t, $pos ];
			}
		}
		if ( count( $jt ) < 2 ) {
			return $order;
		}

		uasort( $jt, static fn( $a, $b ) => [ $a[0], $a[1] ] <=> [ $b[0], $b[1] ] );
		$first = min( array_column( $jt, 2 ) );
		$rest  = array_values( array_filter( $order, static fn( $s ) => ! isset( $jt[ $s ] ) ) );
		array_splice( $rest, $first, 0, array_keys( $jt ) );
		return $rest;
	}

	add_filter( 'custom_menu_order', '__return_true' );
	add_filter( 'menu_order', 'jt_admin_menu_order', 99 );
}
