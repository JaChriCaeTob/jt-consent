<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Server-side blocking. Buffers the full HTML response and neutralises every script, iframe,
 * pixel and stylesheet that belongs to a non-necessary service. The output does not depend on
 * the visitor's consent (the browser releases blocked items), so page caches stay valid.
 */
final class Blocker {

	const PIXEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

	private static bool $buffering = false;
	private static array $found    = [];
	private static array $unknown  = [];
	private static int $counter    = 0;

	public static function init(): void {
		add_action( 'template_redirect', [ __CLASS__, 'start' ], PHP_INT_MIN );
	}

	public static function is_buffering(): bool {
		return self::$buffering;
	}

	public static function should_run(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		if ( is_customize_preview() || Elementor::is_editor_request() || Scanner::is_scan_request() ) {
			return false;
		}
		if ( ! Settings::active_for_request() ) {
			return false;
		}
		return (bool) apply_filters( 'jtc_should_block', true );
	}

	public static function start(): void {
		if ( ! self::should_run() ) {
			return;
		}
		self::$buffering = true;
		ob_start( [ __CLASS__, 'process' ] );
	}

	/** Output buffer callback. */
	public static function process( string $html ): string {
		if ( '' === $html || false === stripos( $html, '<html' ) || ! self::is_html_response() ) {
			return $html;
		}
		self::$found   = [];
		self::$unknown = [];
		self::$counter = 0;
		$result        = self::rewrite( $html, true );
		self::remember();
		return $result;
	}

	private static function is_html_response(): bool {
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'text/html' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Rewrite an HTML string. Public so other components (shortcodes, AJAX-loaded fragments) can use it.
	 */
	public static function rewrite( string $html, bool $inject_head = false ): string {
		$prev = ini_get( 'pcre.backtrack_limit' );
		@ini_set( 'pcre.backtrack_limit', '50000000' ); // phpcs:ignore

		$out = $html;
		$out = self::pass( '#<noscript\b[^>]*>(.*?)</noscript>#is', $out, [ __CLASS__, 'cb_noscript' ] );
		$out = self::pass( '#<script\b([^>]*)>(.*?)</script>#is', $out, [ __CLASS__, 'cb_script' ] );

		// Park script bodies so the following passes never touch markup inside JS strings.
		$parked = [];
		$tmp    = preg_replace_callback(
			'#<script\b[^>]*>.*?</script>#is',
			static function ( $m ) use ( &$parked ) {
				$parked[] = $m[0];
				return '<!--jtc-parked-' . ( count( $parked ) - 1 ) . '-->';
			},
			$out
		);
		if ( is_string( $tmp ) ) {
			$out = $tmp;
		}

		$out = self::pass( '#<iframe\b([^>]*)>(.*?)</iframe>#is', $out, [ __CLASS__, 'cb_iframe' ] );
		$out = self::pass( '#<div\b([^>]*\bdata-widget_type=["\']video\.default["\'][^>]*)>((?:(?!data-element_type=).){0,2500})#is', $out, [ __CLASS__, 'cb_elementor_video' ] );
		$out = self::pass( '#<img\b([^>]*?)/?>#i', $out, [ __CLASS__, 'cb_img' ] );
		$out = self::pass( '#<link\b([^>]*?)/?>#i', $out, [ __CLASS__, 'cb_link' ] );

		if ( $parked ) {
			$tmp = preg_replace_callback(
				'#<!--jtc-parked-(\d+)-->#',
				static fn( $m ) => $parked[ (int) $m[1] ] ?? '',
				$out
			);
			if ( is_string( $tmp ) ) {
				$out = $tmp;
			}
		}

		if ( $inject_head ) {
			$head = Frontend::head_markup();
			$out2 = preg_replace( '#<head\b[^>]*>#i', '$0' . str_replace( [ '\\', '$' ], [ '\\\\', '\$' ], $head ), $out, 1 );
			$out  = is_string( $out2 ) ? $out2 : $out;
		}

		@ini_set( 'pcre.backtrack_limit', (string) $prev ); // phpcs:ignore
		return $out;
	}

	private static function pass( string $re, string $html, callable $cb ): string {
		$r = preg_replace_callback( $re, $cb, $html );
		return is_string( $r ) ? $r : $html; // On PCRE failure keep going with the previous state.
	}

	/* ---------------------------------------------------------------- callbacks */

	private static function cb_noscript( array $m ): string {
		if ( preg_match_all( '#(?:src|href)\s*=\s*["\']([^"\']+)#i', $m[1], $urls ) ) {
			foreach ( $urls[1] as $u ) {
				$id = Services::match_url( $u );
				if ( $id && 'necessary' !== Services::category( $id ) ) {
					self::$found[ $id ] = true;
					return '';
				}
			}
		}
		return $m[0];
	}

	private static function cb_script( array $m ): string {
		$attrs = self::parse_attrs( $m[1] );
		if ( isset( $attrs['data-jtc-skip'] ) || isset( $attrs['data-jtc-service'] ) ) {
			return $m[0];
		}
		$type = strtolower( trim( $attrs['type']['v'] ?? '' ) );
		if ( '' !== $type && ! in_array( $type, [ 'text/javascript', 'application/javascript', 'module', 'text/ecmascript' ], true ) ) {
			return $m[0]; // JSON-LD, templates, import maps, speculation rules, already blocked...
		}
		$src = html_entity_decode( $attrs['src']['v'] ?? '' );
		[ $id, $cat ] = $src ? self::classify_url( $src, true ) : self::classify_inline( $m[2] );
		if ( ! $id ) {
			return $m[0];
		}
		if ( 'module' === $type ) {
			$attrs['data-jtc-type'] = [ 'v' => 'module', 'q' => '"' ];
		}
		unset( $attrs['type'] );
		if ( $src ) {
			$attrs['data-jtc-src'] = $attrs['src'];
			unset( $attrs['src'] );
		}
		$attrs = [ 'type' => [ 'v' => 'text/plain', 'q' => '"' ] ] + $attrs;
		$attrs['data-jtc-service']  = [ 'v' => $id, 'q' => '"' ];
		$attrs['data-jtc-category'] = [ 'v' => $cat, 'q' => '"' ];
		return '<script' . self::build_attrs( $attrs ) . '>' . $m[2] . '</script>';
	}

	private static function cb_iframe( array $m ): string {
		$attrs = self::parse_attrs( $m[1] );
		if ( isset( $attrs['data-jtc-skip'] ) || isset( $attrs['data-jtc-service'] ) ) {
			return $m[0];
		}
		$key = isset( $attrs['src'] ) ? 'src' : ( isset( $attrs['data-src'] ) ? 'data-src' : '' );
		if ( ! $key ) {
			return $m[0];
		}
		$src         = html_entity_decode( $attrs[ $key ]['v'] );
		[ $id, $cat ] = self::classify_url( $src, true );
		if ( ! $id ) {
			return $m[0];
		}
		$uid                        = 'jtc' . ( ++self::$counter );
		$attrs['data-jtc-src']      = $attrs[ $key ];
		$attrs['data-jtc-service']  = [ 'v' => $id, 'q' => '"' ];
		$attrs['data-jtc-category'] = [ 'v' => $cat, 'q' => '"' ];
		$attrs['data-jtc-id']       = [ 'v' => $uid, 'q' => '"' ];
		unset( $attrs['src'], $attrs['data-src'] );
		$attrs['class'] = [ 'v' => trim( ( $attrs['class']['v'] ?? '' ) . ' jtc-hidden' ), 'q' => '"' ];

		$w = (int) ( $attrs['width']['v'] ?? 0 );
		$h = (int) ( $attrs['height']['v'] ?? 0 );
		return Frontend::placeholder_html( $id, $uid, $w, $h ) . '<iframe' . self::build_attrs( $attrs ) . '>' . $m[2] . '</iframe>';
	}

	/**
	 * Elementor video widget: when built via JS from data-settings (no server-rendered <iframe>),
	 * add a single click-to-load overlay. If cb_iframe already added a placeholder inside the widget,
	 * skip so we never render two stacked placeholders.
	 */
	private static function cb_elementor_video( array $m ): string {
		$attrs = self::parse_attrs( $m[1] );
		$inner = $m[2] ?? '';
		if ( isset( $attrs['data-jtc-service'] ) || str_contains( $inner, 'data-jtc-for=' ) || str_contains( $inner, 'jtc-ph' ) ) {
			return $m[0];
		}
		$settings = json_decode( html_entity_decode( (string) ( $attrs['data-settings']['v'] ?? '' ), ENT_QUOTES ), true );
		$type     = is_array( $settings ) ? ( $settings['video_type'] ?? 'youtube' ) : 'youtube';
		$id       = [ 'youtube' => 'youtube', 'vimeo' => 'vimeo', 'dailymotion' => 'dailymotion' ][ $type ] ?? null;
		if ( ! $id || 'necessary' === Services::category( $id ) ) {
			return $m[0];
		}
		self::$found[ $id ]        = true;
		$attrs['class']            = [ 'v' => trim( ( $attrs['class']['v'] ?? '' ) . ' jtc-has-ph' ), 'q' => '"' ];
		$attrs['data-jtc-service'] = [ 'v' => $id, 'q' => '"' ];
		return '<div' . self::build_attrs( $attrs ) . '>' . Frontend::placeholder_html( $id, '', 0, 0, 'jtc-ph--el' ) . $inner;
	}

	private static function cb_img( array $m ): string {
		$attrs = self::parse_attrs( $m[1] );
		if ( empty( $attrs['src']['v'] ) || isset( $attrs['data-jtc-skip'] ) ) {
			return $m[0];
		}
		[ $id, $cat ] = self::classify_url( html_entity_decode( $attrs['src']['v'] ), false );
		if ( ! $id ) {
			return $m[0];
		}
		$attrs['data-jtc-src']      = $attrs['src'];
		$attrs['src']               = [ 'v' => self::PIXEL, 'q' => '"' ];
		$attrs['data-jtc-service']  = [ 'v' => $id, 'q' => '"' ];
		$attrs['data-jtc-category'] = [ 'v' => $cat, 'q' => '"' ];
		if ( isset( $attrs['srcset'] ) ) {
			$attrs['data-jtc-srcset'] = $attrs['srcset'];
			unset( $attrs['srcset'] );
		}
		return '<img' . self::build_attrs( $attrs ) . '>';
	}

	private static function cb_link( array $m ): string {
		$attrs = self::parse_attrs( $m[1] );
		$href  = html_entity_decode( $attrs['href']['v'] ?? '' );
		if ( ! $href || isset( $attrs['data-jtc-skip'] ) ) {
			return $m[0];
		}
		$rel  = strtolower( $attrs['rel']['v'] ?? '' );
		$hint = (bool) preg_match( '/\b(preconnect|dns-prefetch|preload|prefetch|prerender|modulepreload)\b/', $rel );
		$id   = Services::match_url( $href );
		if ( ! $id && $hint ) {
			$hid = Services::match_host( (string) wp_parse_url( str_starts_with( $href, '//' ) ? 'https:' . $href : $href, PHP_URL_HOST ) );
			if ( ( $hid && 'necessary' !== Services::category( $hid ) ) || ( ! $hid && Settings::get( 'strict' ) && self::external_host( $href ) ) ) {
				return '';
			}
			return $m[0];
		}
		if ( ! $id ) {
			return $m[0];
		}
		$def = Services::get( $id );
		$cat = Services::category( $id );
		self::$found[ $id ] = true;
		if ( 'necessary' === $cat ) {
			return $m[0];
		}
		if ( ! empty( $def['font'] ) && ! Settings::get( 'block_google_fonts' ) ) {
			return $m[0]; // Reported in the scan; blocking fonts would break the design.
		}
		if ( $hint ) {
			return '';
		}
		if ( str_contains( $rel, 'stylesheet' ) ) {
			$attrs['data-jtc-href']     = $attrs['href'];
			unset( $attrs['href'] );
			$attrs['data-jtc-service']  = [ 'v' => $id, 'q' => '"' ];
			$attrs['data-jtc-category'] = [ 'v' => $cat, 'q' => '"' ];
			return '<link' . self::build_attrs( $attrs ) . '>';
		}
		return $m[0];
	}

	/* ---------------------------------------------------------------- classification */

	/** @return array{0:?string,1:string} [service id or null, category] */
	public static function classify_url( string $url, bool $strict_applies ): array {
		$url = trim( $url );
		if ( '' === $url || preg_match( '#^(data|blob|about|javascript):#i', $url ) ) {
			return [ null, '' ];
		}
		$id = Services::match_url( $url );
		if ( $id ) {
			self::$found[ $id ] = true;
			$cat = Services::category( $id );
			return 'necessary' === $cat ? [ null, '' ] : [ $id, $cat ];
		}
		if ( $strict_applies && Settings::get( 'strict' ) ) {
			$host = self::external_host( $url );
			if ( $host ) {
				self::$unknown[ $host ] = true;
				return [ 'host:' . $host, 'marketing' ];
			}
		}
		return [ null, '' ];
	}

	private static function classify_inline( string $code ): array {
		$id = Services::match_inline( $code );
		if ( ! $id ) {
			return [ null, '' ];
		}
		self::$found[ $id ] = true;
		$cat = Services::category( $id );
		return 'necessary' === $cat ? [ null, '' ] : [ $id, $cat ];
	}

	public static function external_host( string $url ): ?string {
		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return null;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host || Services::host_allowed( $host ) ) {
			return null;
		}
		return $host;
	}

	/* ---------------------------------------------------------------- attributes */

	/** @return array<string,array{v:?string,q:string}> name => [value, quote]. Values stay HTML-encoded. */
	public static function parse_attrs( string $s ): array {
		$out = [];
		if ( preg_match_all( '/([^\s=\/"\'>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $s, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $a ) {
				$name = strtolower( $a[1] );
				if ( isset( $a[2] ) && '' !== $a[2] ) {
					$out[ $name ] = [ 'v' => $a[2], 'q' => '"' ];
				} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
					$out[ $name ] = [ 'v' => $a[3], 'q' => "'" ];
				} elseif ( isset( $a[4] ) && '' !== $a[4] ) {
					$out[ $name ] = [ 'v' => $a[4], 'q' => '"' ];
				} elseif ( str_contains( $a[0], '=' ) ) {
					$out[ $name ] = [ 'v' => '', 'q' => '"' ];
				} else {
					$out[ $name ] = [ 'v' => null, 'q' => '' ]; // boolean attribute
				}
			}
		}
		return $out;
	}

	public static function build_attrs( array $attrs ): string {
		$s = '';
		foreach ( $attrs as $name => $a ) {
			if ( null === $a['v'] ) {
				$s .= ' ' . $name;
				continue;
			}
			$v = (string) $a['v'];
			$q = str_contains( $v, '"' ) ? "'" : '"';
			if ( "'" === $q && str_contains( $v, "'" ) ) {
				$v = str_replace( "'", '&#039;', $v );
			}
			$s .= ' ' . $name . '=' . $q . $v . $q;
		}
		return $s;
	}

	/* ---------------------------------------------------------------- self-learning */

	/** Services blocked on a real page but not yet in the banner get added automatically. */
	private static function remember(): void {
		if ( ( ! self::$found && ! self::$unknown ) || is_404() ) {
			return;
		}
		$state   = Services::state();
		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		// Strip query string so personal tokens/emails never end up in service discovery metadata.
		$clean   = (string) wp_parse_url( $raw_uri, PHP_URL_PATH );
		$path    = substr( '/' . ltrim( sanitize_text_field( $clean ), '/' ), 0, 190 );
		$added   = false;
		foreach ( array_keys( self::$found ) as $id ) {
			if ( empty( $state[ $id ] ) ) {
				$added = Services::detect( $id, 'runtime', $path ) || $added;
			}
		}
		if ( $added ) {
			update_option( 'jtc_new_services', 1, false );
		}
		if ( self::$unknown ) {
			$known = get_option( 'jtc_unknown_hosts', [] );
			$known = is_array( $known ) ? $known : [];
			$dirty = false;
			foreach ( array_keys( self::$unknown ) as $host ) {
				if ( ! isset( $known[ $host ] ) && count( $known ) < 200 ) {
					$known[ $host ] = [ 'path' => $path, 'time' => time() ];
					$dirty          = true;
				}
			}
			if ( $dirty ) {
				update_option( 'jtc_unknown_hosts', $known, false );
			}
		}
	}
}
