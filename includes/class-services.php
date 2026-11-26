<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Service catalog + per-site state (enabled, category override, where it was found).
 */
final class Services {

	const STATE  = 'jtc_services';
	const CUSTOM = 'jtc_custom_services';

	private static ?array $catalog = null;

	/** All known services: custom first (so they can override), then built-in, then filtered. */
	public static function catalog(): array {
		if ( null === self::$catalog ) {
			$builtin = require JTC_DIR . 'includes/catalog.php';
			$custom  = get_option( self::CUSTOM, [] );
			$custom  = is_array( $custom ) ? $custom : [];
			foreach ( $custom as &$c ) {
				$c['custom'] = true;
			}
			unset( $c );
			$all = apply_filters( 'jtc_catalog', $custom + $builtin );
			foreach ( $all as $id => &$def ) {
				$def = self::normalize( (string) $id, (array) $def );
			}
			unset( $def );
			self::$catalog = $all;
		}
		return self::$catalog;
	}

	public static function flush(): void {
		self::$catalog = null;
	}

	private static function normalize( string $id, array $def ): array {
		$def = wp_parse_args( $def, [
			'name'       => $id,
			'provider'   => '',
			'country'    => '',
			'category'   => 'marketing',
			'privacy'    => '',
			'src'        => [],
			'inline'     => [],
			'cookies'    => [],
			'purpose'    => '',
			'purpose_en' => '',
			'ph'         => false,
			'font'       => false,
			'note'       => '',
		] );
		$def['id']  = $id;
		$def['src'] = array_values( array_filter( array_map( 'strtolower', array_map( 'trim', (array) $def['src'] ) ) ) );
		if ( ! in_array( $def['category'], Settings::categories(), true ) ) {
			$def['category'] = 'marketing';
		}
		return $def;
	}

	public static function get( string $id ): ?array {
		return self::catalog()[ $id ] ?? null;
	}

	public static function state(): array {
		$s = get_option( self::STATE, [] );
		return is_array( $s ) ? $s : [];
	}

	public static function save_state( array $state ): void {
		update_option( self::STATE, $state, false );
	}

	/** Effective category (admin override beats catalog). */
	public static function category( string $id ): string {
		$state = self::state();
		$cat   = $state[ $id ]['category'] ?? '';
		if ( $cat && in_array( $cat, Settings::categories(), true ) ) {
			return $cat;
		}
		return self::get( $id )['category'] ?? 'marketing';
	}

	/** Services shown in the banner / cookie list. */
	public static function enabled(): array {
		$out   = [];
		$state = self::state();
		foreach ( self::catalog() as $id => $def ) {
			if ( ! empty( $state[ $id ]['enabled'] ) ) {
				$def['category'] = self::category( $id );
				$out[ $id ]      = $def;
			}
		}
		return $out;
	}

	/**
	 * Enable a service. $source: plugin|content|html|runtime|manual. Never re-enables a service
	 * the admin explicitly disabled.
	 */
	public static function detect( string $id, string $source, string $where = '' ): bool {
		if ( ! self::get( $id ) ) {
			return false;
		}
		$state = self::state();
		$entry = $state[ $id ] ?? [];
		$new   = empty( $entry );
		if ( ! empty( $entry['dismissed'] ) ) {
			return false;
		}
		$entry['enabled']           = 1;
		$entry['sources'][ $source ] = $where ?: ( $entry['sources'][ $source ] ?? '' );
		$entry['first_seen']        = $entry['first_seen'] ?? time();
		$entry['last_seen']         = time();
		$state[ $id ]               = $entry;
		self::save_state( $state );
		return $new;
	}

	public static function match_url( string $url ): ?string {
		$url = strtolower( $url );
		if ( '' === $url ) {
			return null;
		}
		foreach ( self::catalog() as $id => $def ) {
			foreach ( $def['src'] as $p ) {
				if ( str_contains( $url, $p ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	/** Host-only match (resource hints like dns-prefetch carry no path). */
	public static function match_host( string $host ): ?string {
		$host = strtolower( trim( $host, '/. ' ) );
		if ( '' === $host ) {
			return null;
		}
		foreach ( self::catalog() as $id => $def ) {
			foreach ( $def['src'] as $p ) {
				$h = ltrim( explode( '/', $p )[0], '.' );
				if ( '' !== $h && str_contains( $h, '.' ) && ! str_ends_with( $h, '.' ) && ( $host === $h || str_ends_with( $host, '.' . $h ) ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	public static function match_inline( string $code ): ?string {
		if ( '' === trim( $code ) ) {
			return null;
		}
		foreach ( self::catalog() as $id => $def ) {
			foreach ( (array) $def['inline'] as $p ) {
				if ( '' !== $p && str_contains( $code, $p ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	/** Hosts that never get blocked in strict mode. */
	public static function allowed_hosts(): array {
		$hosts = [];
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $home ) {
			$hosts[] = strtolower( $home );
			$hosts[] = preg_replace( '/^www\./', '', strtolower( $home ) );
		}
		$extra = preg_split( '/[\s,]+/', (string) Settings::get( 'allow_hosts', '' ) );
		foreach ( $extra as $h ) {
			$h = strtolower( trim( $h ) );
			if ( $h ) {
				$hosts[] = $h;
			}
		}
		return array_values( array_unique( apply_filters( 'jtc_allowed_hosts', $hosts ) ) );
	}

	public static function host_allowed( string $host ): bool {
		$host = strtolower( $host );
		foreach ( self::allowed_hosts() as $h ) {
			if ( $host === $h || str_ends_with( $host, '.' . $h ) ) {
				return true;
			}
		}
		return false;
	}

	/** Compact map for the browser. Every catalog service is sent so blocking works even before a scan. */
	public static function client_map(): array {
		$map     = [];
		$enabled = self::enabled();
		$de      = Settings::is_german();
		foreach ( self::catalog() as $id => $def ) {
			$row = [
				'n' => $def['name'],
				'c' => self::category( $id ),
				'p' => $def['src'],
				'pr' => $def['provider'],
				'k' => array_values( (array) $def['cookies'] ),
				'l' => $def['privacy'],
				'u' => $def['purpose'] && $de ? $def['purpose'] : ( $def['purpose_en'] ?: $def['purpose'] ),
			];
			if ( isset( $enabled[ $id ] ) ) {
				$row['e'] = 1;
			}
			if ( $def['ph'] ) {
				$row['ph'] = 1;
			}
			$map[ $id ] = $row;
		}
		return $map;
	}
}
