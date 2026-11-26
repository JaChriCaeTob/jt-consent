<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Proof of consent (Art. 7 (1) GDPR). Stores no IP address and no user agent: only the random
 * consent ID kept in the visitor's own cookie, the choice, the config version and a timestamp.
 */
final class Consent_Log {

	const DB_VERSION = '1';
	const PURGE_HOOK = 'jtc_purge_log';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'jtc_consent_log';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta( "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			consent_id CHAR(36) NOT NULL,
			action VARCHAR(20) NOT NULL,
			categories VARCHAR(191) NOT NULL DEFAULT '',
			services TEXT NULL,
			version INT UNSIGNED NOT NULL DEFAULT 1,
			url VARCHAR(191) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
		) {$charset};" );
		update_option( 'jtc_db_version', self::DB_VERSION, false );
		if ( ! wp_next_scheduled( self::PURGE_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::PURGE_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::PURGE_HOOK );
	}

	public static function init(): void {
		if ( get_option( 'jtc_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( self::PURGE_HOOK, [ __CLASS__, 'purge' ] );
	}

	public static function routes(): void {
		register_rest_route( 'jtc/v1', '/consent', [
			'methods'             => 'POST',
			'permission_callback' => '__return_true', // Public by design: cached pages carry no nonce.
			'callback'            => [ __CLASS__, 'store' ],
		] );
	}

	public static function store( \WP_REST_Request $req ) {
		if ( ! Settings::get( 'log' ) ) {
			return new \WP_REST_Response( null, 204 );
		}
		$body = json_decode( (string) $req->get_body(), true );
		if ( ! is_array( $body ) || strlen( (string) $req->get_body() ) > 4096 ) {
			return new \WP_Error( 'jtc_bad_request', 'Bad request', [ 'status' => 400 ] );
		}
		$id = strtolower( (string) ( $body['id'] ?? '' ) );
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id ) ) {
			return new \WP_Error( 'jtc_bad_id', 'Bad id', [ 'status' => 400 ] );
		}
		$action = in_array( $body['a'] ?? '', [ 'accept_all', 'reject_all', 'custom', 'service' ], true ) ? $body['a'] : 'custom';
		$cats   = array_values( array_intersect( (array) ( $body['c'] ?? [] ), Settings::categories() ) );
		$svcs   = [];
		foreach ( (array) ( $body['s'] ?? [] ) as $k => $v ) {
			$k = sanitize_key( (string) $k );
			if ( $k && Services::get( $k ) ) {
				$svcs[ $k ] = (bool) $v;
			}
		}

		// Light flood protection without storing IPs: max 20 writes per consent ID per hour.
		$key   = 'jtc_rl_' . md5( $id );
		$count = (int) get_transient( $key );
		if ( $count > 20 ) {
			return new \WP_REST_Response( null, 429 );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		global $wpdb;
		$wpdb->insert( self::table(), [
			'consent_id' => $id,
			'action'     => $action,
			'categories' => implode( ',', $cats ),
			'services'   => $svcs ? wp_json_encode( $svcs ) : null,
			'version'    => max( 1, (int) ( $body['v'] ?? 1 ) ),
			'url'        => substr( sanitize_text_field( (string) ( $body['u'] ?? '' ) ), 0, 190 ),
			'created_at' => current_time( 'mysql', true ),
		] );
		return new \WP_REST_Response( null, 204 );
	}

	public static function purge(): void {
		global $wpdb;
		$days = max( 30, (int) Settings::get( 'log_days', 1095 ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)', $days ) ); // phpcs:ignore
	}

	public static function stats( int $days = 30 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT action, COUNT(*) n FROM ' . self::table() . ' WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY) GROUP BY action', // phpcs:ignore
			$days
		), ARRAY_A );
		$out = [ 'accept_all' => 0, 'reject_all' => 0, 'custom' => 0, 'service' => 0 ];
		foreach ( (array) $rows as $r ) {
			$out[ $r['action'] ] = (int) $r['n'];
		}
		$cats = $wpdb->get_col( $wpdb->prepare(
			'SELECT categories FROM ' . self::table() . ' WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)', // phpcs:ignore
			$days
		) );
		$per = array_fill_keys( Settings::categories(), 0 );
		foreach ( (array) $cats as $c ) {
			foreach ( array_filter( explode( ',', (string) $c ) ) as $k ) {
				if ( isset( $per[ $k ] ) ) {
					$per[ $k ]++;
				}
			}
		}
		return [ 'actions' => $out, 'categories' => $per, 'total' => array_sum( $out ) ];
	}

	public static function recent( int $limit = 50, string $search = '' ): array {
		global $wpdb;
		if ( $search ) {
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE consent_id = %s ORDER BY id DESC LIMIT %d', strtolower( $search ), $limit ), ARRAY_A ); // phpcs:ignore
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore
	}

	public static function export_csv(): void {
		global $wpdb;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=jt-consent-log-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, [ 'id', 'consent_id', 'action', 'categories', 'services', 'version', 'url', 'created_at_utc' ] );
		$offset = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' ORDER BY id LIMIT %d, 1000', $offset ), ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $r ) {
				fputcsv( $out, $r );
			}
			$offset += 1000;
		} while ( count( $rows ) === 1000 );
		fclose( $out ); // phpcs:ignore
		exit;
	}
}
