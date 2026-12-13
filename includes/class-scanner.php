<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Finds every third-party service the site uses, from four angles:
 *  1. active plugins (knowledge base in Integrations)
 *  2. stored content: post content, Elementor data (widgets walked as JSON), templates, widgets
 *  3. active Code Snippets
 *  4. rendered HTML of the home page and recent pages (loopback request, blocker bypassed)
 */
final class Scanner {

	const RESULT = 'jtc_scan';
	const HOOK   = 'jtc_weekly_scan';

	public static function init(): void {
		add_action( self::HOOK, [ __CLASS__, 'cron' ] );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function token(): string {
		$t = get_option( 'jtc_scan_token' );
		if ( ! $t ) {
			$t = wp_generate_password( 32, false );
			update_option( 'jtc_scan_token', $t, false );
		}
		return $t;
	}

	public static function is_scan_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification
		$t = isset( $_GET['jtc_scan'] ) ? sanitize_text_field( wp_unslash( $_GET['jtc_scan'] ) ) : '';
		return $t && hash_equals( (string) get_option( 'jtc_scan_token', '' ), $t );
	}

	public static function active_plugin_slugs(): array {
		$slugs = [];
		foreach ( (array) get_option( 'active_plugins', [] ) as $file ) {
			$slugs[] = str_contains( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
		}
		return $slugs;
	}

	public static function cron(): void {
		$res = self::run();
		if ( ! empty( $res['new'] ) ) {
			$names = array_map( static fn( $id ) => Services::get( $id )['name'] ?? $id, $res['new'] );
			wp_mail(
				get_option( 'admin_email' ),
				'[' . wp_specialchars_decode( get_bloginfo( 'name' ) ) . '] JT Consent: ' . ( Settings::is_german() ? 'neue Dienste gefunden' : 'new services found' ),
				implode( "\n", $names ) . "\n\n" . admin_url( 'admin.php?page=jt-consent' )
			);
		}
	}

	public static function run(): array {
		$before = array_keys( array_filter( Services::state(), static fn( $s ) => ! empty( $s['enabled'] ) ) );
		$found  = []; // id => [ where... ]
		$add    = static function ( ?string $id, string $where ) use ( &$found ) {
			if ( $id && ! str_starts_with( $id, 'host:' ) ) {
				$found[ $id ][] = $where;
			}
		};

		$result = [
			'time'     => time(),
			'plugins'  => self::scan_plugins( $add ),
			'content'  => self::scan_content( $add ),
			'snippets' => self::scan_snippets( $add ),
			'html'     => [],
			'unknown'  => [],
		];
		[ $result['html'], $result['unknown'] ] = self::scan_html( $add );

		$sources = [];
		foreach ( $found as $id => $wheres ) {
			$wheres = array_values( array_unique( $wheres ) );
			Services::detect( $id, 'scan', implode( ', ', array_slice( $wheres, 0, 5 ) ) );
			$sources[ $id ] = $wheres;
		}
		$result['found'] = $sources;

		// Flag auto-detected services that this scan no longer finds (manual/API ones are left alone).
		$state = Services::state();
		foreach ( $state as $id => &$st ) {
			$auto = array_diff( array_keys( (array) ( $st['sources'] ?? [] ) ), [ 'scan', 'runtime', 'content', 'html' ] ) === [];
			$st['stale'] = ( ! empty( $st['enabled'] ) && $auto && ! isset( $found[ $id ] ) ) ? 1 : 0;
		}
		unset( $st );
		Services::save_state( $state );
		$result['fonts'] = Elementor::google_fonts_status();

		$after         = array_keys( array_filter( Services::state(), static fn( $s ) => ! empty( $s['enabled'] ) ) );
		$result['new'] = array_values( array_diff( $after, $before ) );
		if ( $result['new'] && get_option( self::RESULT ) ) {
			update_option( 'jtc_new_services', 1, false );
		}

		// Merge unknown hosts into the runtime list so the admin sees everything in one place.
		$known = array_filter(
			(array) get_option( 'jtc_unknown_hosts', [] ),
			static fn( $h ) => ! Services::host_allowed( (string) $h ) && ! Services::match_host( (string) $h ),
			ARRAY_FILTER_USE_KEY
		);
		foreach ( $result['unknown'] as $host => $info ) {
			if ( ! isset( $known[ $host ] ) ) {
				$known[ $host ] = [ 'path' => $info['pages'][0] ?? '', 'time' => time() ];
			}
		}
		update_option( 'jtc_unknown_hosts', $known, false );

		update_option( self::RESULT, $result, false );
		do_action( 'jtc_services_saved' );
		return $result;
	}

	/* ---------------------------------------------------------------- 1. plugins */

	private static function scan_plugins( callable $add ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', [] );
		$map    = Integrations::map();
		$out    = [];
		foreach ( $active as $file ) {
			$slug = str_contains( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
			if ( 'jt-consent' === $slug || 'jt-suite' === $slug ) {
				continue;
			}
			$info = $all[ $file ] ?? [ 'Name' => $slug, 'Version' => '' ];
			$int  = $map[ $slug ] ?? null;
			foreach ( (array) ( $int['services'] ?? [] ) as $id ) {
				$add( $id, 'Plugin: ' . $info['Name'] );
			}
			$actions = [];
			foreach ( (array) ( $int['actions'] ?? [] ) as $aid => $a ) {
				$actions[ $aid ] = [ 'label' => $a['label'], 'applied' => (bool) ( $a['applied'] )() ];
			}
			$out[ $slug ] = [
				'name'     => $info['Name'],
				'version'  => $info['Version'],
				'known'    => null !== $int,
				'conflict' => ! empty( $int['conflict'] ),
				'services' => array_values( (array) ( $int['services'] ?? [] ) ),
				'notes'    => array_values( array_filter( (array) ( $int['notes'] ?? [] ) ) ),
				'actions'  => $actions,
			];
		}
		return $out;
	}

	/* ---------------------------------------------------------------- 2. content */

	private static function scan_content( callable $add ): array {
		global $wpdb;
		$hits  = [];
		$types = array_diff( get_post_types( [], 'names' ), [ 'revision', 'attachment', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles' ] );
		$in    = implode( ',', array_map( static fn( $t ) => "'" . esc_sql( $t ) . "'", $types ) );
		$found = static function ( ?string $id, int $post_id ) use ( &$hits, $add ) {
			if ( ! $id ) {
				return;
			}
			$hits[ $id ][ $post_id ] = true;
			$add( $id, get_the_title( $post_id ) ?: '#' . $post_id );
		};

		$offset = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','private','future') AND post_type IN ($in) ORDER BY ID LIMIT %d, 100", $offset ) );
			foreach ( $rows as $r ) {
				foreach ( self::services_in_text( $r->post_content ) as $id ) {
					$found( $id, (int) $r->ID );
				}
			}
			$offset += 100;
		} while ( count( $rows ) === 100 );

		$offset = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
				 WHERE m.meta_key = '_elementor_data' AND p.post_status IN ('publish','private','future') ORDER BY m.meta_id LIMIT %d, 50",
				$offset
			) );
			foreach ( $rows as $r ) {
				$data = json_decode( (string) $r->meta_value, true );
				if ( is_array( $data ) ) {
					foreach ( self::elementor_services( $data ) as $id ) {
						$found( $id, (int) $r->post_id );
					}
				}
				foreach ( self::services_in_text( str_replace( '\/', '/', (string) $r->meta_value ) ) as $id ) {
					$found( $id, (int) $r->post_id );
				}
			}
			$offset += 50;
		} while ( count( $rows ) === 50 );

		// Classic widgets.
		foreach ( [ 'widget_text', 'widget_custom_html', 'widget_block' ] as $opt ) {
			$blob = wp_json_encode( get_option( $opt, [] ) );
			foreach ( self::services_in_text( str_replace( '\/', '/', (string) $blob ) ) as $id ) {
				$hits[ $id ]['widget'] = true;
				$add( $id, 'Widget' );
			}
		}

		return array_map( static fn( $posts ) => array_keys( $posts ), $hits );
	}

	/** URLs and inline signatures in a chunk of text/HTML. */
	public static function services_in_text( string $text ): array {
		$ids = [];
		if ( '' === $text ) {
			return $ids;
		}
		if ( preg_match_all( '#(?:https?:)?//[^\s"\'<>\\\\)]+#i', $text, $m ) ) {
			foreach ( array_unique( $m[0] ) as $url ) {
				$id = Services::match_url( html_entity_decode( $url ) );
				if ( $id ) {
					$ids[ $id ] = true;
				}
			}
		}
		if ( str_contains( $text, '<script' ) && preg_match_all( '#<script\b[^>]*>(.*?)</script>#is', $text, $s ) ) {
			foreach ( $s[1] as $code ) {
				$id = Services::match_inline( $code );
				if ( $id ) {
					$ids[ $id ] = true;
				}
			}
		}
		return array_keys( $ids );
	}

	/** Walks Elementor's element tree for widgets that embed third parties without a literal URL. */
	private static function elementor_services( array $elements ): array {
		$ids = [];
		$walk = static function ( array $els ) use ( &$walk, &$ids ) {
			foreach ( $els as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$type = $el['widgetType'] ?? '';
				$set  = (array) ( $el['settings'] ?? [] );
				if ( 'video' === $type ) {
					$vt = $set['video_type'] ?? 'youtube';
					if ( in_array( $vt, [ 'youtube', 'vimeo', 'dailymotion' ], true ) ) {
						$ids[ $vt ] = true;
					}
				} elseif ( 'google_maps' === $type ) {
					$ids['google-maps'] = true;
				} elseif ( str_starts_with( $type, 'facebook-' ) ) {
					$ids['facebook-social'] = true;
				} elseif ( 'form' === $type ) {
					foreach ( (array) ( $set['form_fields'] ?? [] ) as $f ) {
						$ft = $f['field_type'] ?? '';
						if ( 'recaptcha' === $ft || 'recaptcha_v3' === $ft ) {
							$ids['google-recaptcha'] = true;
						}
					}
				}
				if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
					$walk( $el['elements'] );
				}
			}
		};
		$walk( $elements );
		return array_keys( $ids );
	}

	/* ---------------------------------------------------------------- 3. code snippets */

	private static function scan_snippets( callable $add ): array {
		global $wpdb;
		$out = [];
		foreach ( [ $wpdb->prefix . 'snippets', $wpdb->base_prefix . 'ms_snippets' ] as $table ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT id, name, code FROM `{$table}` WHERE active = 1" );
			foreach ( (array) $rows as $r ) {
				$code = (string) $r->code;
				$ids  = self::services_in_text( $code );
				$inl  = Services::match_inline( $code );
				if ( $inl ) {
					$ids[] = $inl;
				}
				foreach ( array_unique( $ids ) as $id ) {
					$add( $id, 'Snippet: ' . $r->name );
					$out[ $id ][] = $r->name;
				}
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------- 4. rendered HTML */

	public static function scan_urls(): array {
		$urls = [ home_url( '/' ) ];
		$q    = get_posts( [
			'post_type'      => [ 'page', 'post', 'product' ],
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'orderby'        => 'modified',
			'fields'         => 'ids',
		] );
		foreach ( $q as $id ) {
			$urls[] = get_permalink( $id );
		}
		foreach ( Frontend::legal_page_ids() as $id ) {
			if ( 'publish' === get_post_status( $id ) ) {
				$urls[] = get_permalink( $id );
			}
		}
		return array_values( array_unique( array_filter( apply_filters( 'jtc_scan_urls', $urls ) ) ) );
	}

	private static function scan_html( callable $add ): array {
		$pages   = [];
		$unknown = [];
		$token   = self::token();
		foreach ( self::scan_urls() as $url ) {
			$res = wp_remote_get( add_query_arg( 'jtc_scan', $token, $url ), [
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => [ 'Cache-Control' => 'no-cache' ],
				'user-agent'  => 'JT-Consent-Scanner/' . JTC_VERSION,
			] );
			if ( is_wp_error( $res ) ) {
				$pages[ $url ] = [ 'status' => 0, 'error' => $res->get_error_message(), 'services' => [] ];
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$html = (string) wp_remote_retrieve_body( $res );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$ids  = [];

			// Resource URLs: script/iframe/img src, link href (stylesheets, hints), data-src lazy loading.
			if ( preg_match_all( '#<(script|iframe|img|link|source|embed|object|video|audio)\b[^>]*?\s(?:src|href|data-src|data)\s*=\s*["\']([^"\']+)["\']#i', $html, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $hit ) {
					$tag = strtolower( $hit[1] );
					$u   = html_entity_decode( $hit[2] );
					$id  = Services::match_url( $u );
					if ( ! $id && 'link' === $tag && preg_match( '/\brel=["\']?[^"\'>]*\b(dns-prefetch|preconnect)\b/i', $hit[0] )
						&& Services::match_host( (string) wp_parse_url( str_starts_with( $u, '//' ) ? 'https:' . $u : $u, PHP_URL_HOST ) ) ) {
						continue; // Hint for a known service's host: not evidence on its own, and not "unknown" either.
					}
					if ( $id ) {
						$ids[ $id ] = true;
						$add( $id, $path ?: '/' );
						continue;
					}
					$host = Blocker::external_host( $u );
					if ( $host && ( 'a' !== $tag ) ) {
						$unknown[ $host ]['types'][ $tag ] = true;
						$unknown[ $host ]['pages'][]       = $path ?: '/';
						$unknown[ $host ]['sample']        = $unknown[ $host ]['sample'] ?? $u;
					}
				}
			}
			// Inline scripts.
			if ( preg_match_all( '#<script\b(?![^>]*\bsrc=)[^>]*>(.*?)</script>#is', $html, $s ) ) {
				foreach ( $s[1] as $code_block ) {
					$id = Services::match_inline( $code_block );
					if ( $id ) {
						$ids[ $id ] = true;
						$add( $id, ( $path ?: '/' ) . ' (inline)' );
					}
				}
			}
			$pages[ $url ] = [ 'status' => $code, 'error' => '', 'services' => array_keys( $ids ) ];
		}
		foreach ( $unknown as &$u ) {
			$u['types'] = array_keys( $u['types'] );
			$u['pages'] = array_values( array_unique( $u['pages'] ) );
		}
		unset( $u );
		return [ $pages, $unknown ];
	}
}
