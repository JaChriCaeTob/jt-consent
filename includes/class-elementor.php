<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor integration & Standard Kit design-token resolver:
 * - Never block inside an authenticated Elementor editor / preview iframe.
 * - Pulls colours, typography, button colours, and button border-radius directly from Elementor's active Standard Kit
 *   (with automatic WCAG contrast protection so e.g. white global headings on dark hero headers never produce
 *   unreadable white-on-white banner text).
 * - Ensures the active Kit CSS file is loaded even on non-Elementor WordPress archive/404 pages.
 */
final class Elementor {

	public static function init(): void {
		// Ensure Elementor's Standard Kit CSS variables (--e-global-*) are available on every front-end page.
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_kit_css' ], 5 );
		// Purge cached pages when the active Kit design changes in Elementor.
		add_action( 'elementor/core/files/clear_cache', [ Integrations::class, 'purge_caches' ] );
	}

	public static function active(): bool {
		return did_action( 'elementor/loaded' ) > 0;
	}

	public static function kit_id(): int {
		return (int) get_option( 'elementor_active_kit', 0 );
	}

	/**
	 * Resolves the site logo from Elementor Site Settings (`site_logo`) or WordPress Site Identity (`custom_logo`).
	 * Returns null when no logo is configured so the banner degrades cleanly without a broken image.
	 *
	 * @return array{id:int,url:string,alt:string,width:int,height:int}|null
	 */
	public static function site_logo(): ?array {
		$logo_id = 0;
		$kit_id  = self::kit_id();
		if ( $kit_id > 0 ) {
			$meta = get_post_meta( $kit_id, '_elementor_page_settings', true );
			if ( is_array( $meta ) && ! empty( $meta['site_logo']['id'] ) ) {
				$logo_id = (int) $meta['site_logo']['id'];
			}
		}
		if ( ! $logo_id ) {
			$logo_id = (int) get_theme_mod( 'custom_logo', 0 );
		}
		if ( $logo_id <= 0 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $logo_id, 'medium' );
		if ( is_array( $src ) && ! empty( $src[0] ) ) {
			$url = (string) $src[0];
			$w   = (int) ( $src[1] ?? 0 );
			$h   = (int) ( $src[2] ?? 0 );
		} else {
			$url = (string) wp_get_attachment_url( $logo_id );
			$w   = 0;
			$h   = 0;
		}
		if ( '' === $url ) {
			return null;
		}
		$alt = trim( (string) get_post_meta( $logo_id, '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			$alt = (string) get_bloginfo( 'name' );
		}
		return [
			'id'     => $logo_id,
			'url'    => $url,
			'alt'    => $alt,
			'width'  => $w,
			'height' => $h,
		];
	}

	public static function enqueue_kit_css(): void {
		if ( ! self::active() || is_admin() ) {
			return;
		}
		$kit_id = self::kit_id();
		if ( $kit_id > 0 && class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				$css = \Elementor\Core\Files\CSS\Post::create( $kit_id );
				if ( $css && method_exists( $css, 'enqueue' ) ) {
					$css->enqueue();
				}
			} catch ( \Throwable $e ) { // phpcs:ignore
			}
		}
	}

	public static function is_editor_request(): bool {
		// SECURITY: Never allow unauthenticated visitors to bypass blocking via ?elementor-preview=1 or ?action=elementor.
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			// phpcs:disable WordPress.Security.NonceVerification
			if ( isset( $_GET['elementor-preview'] ) || ( isset( $_GET['elementor_library'] ) && isset( $_GET['preview'] ) ) ) {
				return true;
			}
			if ( isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) {
				return true;
			}
			// phpcs:enable
		}
		if ( self::active() && class_exists( '\Elementor\Plugin' ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			$p = \Elementor\Plugin::$instance;
			if ( ( isset( $p->preview ) && $p->preview->is_preview_mode() ) || ( isset( $p->editor ) && $p->editor->is_edit_mode() ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------- Standard Kit design tokens */

	/**
	 * Resolves design tokens from Elementor's active Standard Kit (`_elementor_page_settings`).
	 * Returns both live CSS custom property expressions (`var(--e-global-...)`) and contrast-checked fallbacks.
	 */
	public static function kit_tokens(): array {
		$kit_id = self::kit_id();
		$meta   = $kit_id ? get_post_meta( $kit_id, '_elementor_page_settings', true ) : [];
		$meta   = is_array( $meta ) ? $meta : [];

		$palette = [];
		foreach ( [ 'system_colors', 'custom_colors' ] as $group ) {
			foreach ( (array) ( $meta[ $group ] ?? [] ) as $item ) {
				if ( is_array( $item ) && ! empty( $item['_id'] ) && ! empty( $item['color'] ) ) {
					$hex = self::normalize_hex( (string) $item['color'] );
					if ( $hex ) {
						$palette[ (string) $item['_id'] ] = $hex;
					}
				}
			}
		}

		$resolve_meta_color = static function ( string $key ) use ( $meta, $palette ): array {
			$globals = is_array( $meta['__globals__'] ?? null ) ? $meta['__globals__'] : [];
			if ( ! empty( $globals[ $key ] ) && preg_match( '/id=([a-zA-Z0-9_-]+)/', (string) $globals[ $key ], $m ) ) {
				$gid = $m[1];
				$hex = $palette[ $gid ] ?? '';
				return [ 'var' => "--e-global-color-{$gid}", 'hex' => $hex ];
			}
			$raw = (string) ( $meta[ $key ] ?? '' );
			return [ 'var' => '', 'hex' => self::normalize_hex( $raw ) ];
		};

		// 1. Surface background (Kit body background if light/dark hex is set, else clean white).
		$bg_info = $resolve_meta_color( 'body_background_color' );
		$bg_hex  = $bg_info['hex'] ?: '#ffffff';
		$bg_css  = $bg_info['var'] ? "var({$bg_info['var']}, {$bg_hex})" : $bg_hex;
		$is_dark = self::luminance( $bg_hex ) < 0.25;

		// 2. Body text colour (--e-global-color-text or Kit body_color).
		$body_info = $resolve_meta_color( 'body_color' );
		$text_hex  = $body_info['hex'] ?: ( $palette['text'] ?? '' );
		$text_var  = $body_info['var'] ?: '--e-global-color-text';
		if ( ! $text_hex || self::contrast( $bg_hex, $text_hex ) < 3.5 ) {
			$text_hex = $is_dark ? '#e2e8f0' : '#334155';
			$text_css = $palette ? $text_hex : "var({$text_var}, {$text_hex})";
		} else {
			$text_css = "var({$text_var}, {$text_hex})";
		}

		// 3. Heading colour (--e-global-color-primary, falling back to secondary or high-contrast ink).
		$pri_hex = $palette['primary'] ?? '';
		$sec_hex = $palette['secondary'] ?? '';
		if ( $pri_hex && self::contrast( $bg_hex, $pri_hex ) >= 3.0 ) {
			$head_hex = $pri_hex;
			$head_css = "var(--e-global-color-primary, {$head_hex})";
		} elseif ( $sec_hex && self::contrast( $bg_hex, $sec_hex ) >= 3.0 ) {
			$head_hex = $sec_hex;
			$head_css = "var(--e-global-color-secondary, {$head_hex})";
		} else {
			$head_hex = $is_dark ? '#f8fafc' : '#0f172a';
			$head_css = $pri_hex ? $head_hex : "var(--e-global-color-primary, {$head_hex})";
		}

		// 4. Primary / CTA Button colour (Kit Theme Style Button -> --e-global-color-accent -> --e-global-color-primary).
		$btn_bg_info = $resolve_meta_color( 'button_background_color' );
		$acc_hex     = $palette['accent'] ?? '';
		if ( $btn_bg_info['hex'] && self::contrast( $bg_hex, $btn_bg_info['hex'] ) >= 2.2 ) {
			$btn_hex = $btn_bg_info['hex'];
			$btn_css = $btn_bg_info['var'] ? "var({$btn_bg_info['var']}, {$btn_hex})" : $btn_hex;
		} elseif ( $acc_hex && self::contrast( $bg_hex, $acc_hex ) >= 2.2 ) {
			$btn_hex = $acc_hex;
			$btn_css = "var(--e-global-color-accent, {$btn_hex})";
		} elseif ( $pri_hex && self::contrast( $bg_hex, $pri_hex ) >= 2.2 ) {
			$btn_hex = $pri_hex;
			$btn_css = "var(--e-global-color-primary, {$btn_hex})";
		} else {
			$btn_hex = $head_hex;
			$btn_css = $acc_hex ? $btn_hex : "var(--e-global-color-accent, var(--e-global-color-primary, {$btn_hex}))";
		}

		// 5. Button text colour (Kit Theme Style Button text -> automatic WCAG contrast against button background).
		$btn_tx_info = $resolve_meta_color( 'button_text_color' );
		if ( $btn_tx_info['hex'] && self::contrast( $btn_hex, $btn_tx_info['hex'] ) >= 3.0 ) {
			$btn_tx_hex = $btn_tx_info['hex'];
			$btn_tx_css = $btn_tx_info['var'] ? "var({$btn_tx_info['var']}, {$btn_tx_hex})" : $btn_tx_hex;
		} else {
			$btn_tx_hex = self::contrast( $btn_hex, '#ffffff' ) >= self::contrast( $btn_hex, '#0f172a' ) ? '#ffffff' : '#0f172a';
			$btn_tx_css = $btn_tx_hex;
		}

		// 6. Button & card corner radii from Kit Theme Style Button border-radius if configured.
		$btn_radius = null;
		if ( isset( $meta['button_border_radius'] ) && is_array( $meta['button_border_radius'] ) ) {
			$br   = $meta['button_border_radius'];
			$unit = in_array( $br['unit'] ?? 'px', [ 'px', 'em', 'rem', '%' ], true ) ? ( $br['unit'] ?? 'px' ) : 'px';
			if ( isset( $br['top'] ) && '' !== (string) $br['top'] && is_numeric( $br['top'] ) ) {
				$px         = max( 0, min( 999, (float) $br['top'] ) );
				$btn_radius = $px . $unit;
			}
		}

		$btn_border_px = 2;
		if ( ! empty( $meta['button_border_border'] ) && isset( $meta['button_border_width']['top'] ) && is_numeric( $meta['button_border_width']['top'] ) ) {
			$btn_border_px = max( 1, min( 6, (int) $meta['button_border_width']['top'] ) );
		}

		return [
			'kit_id'         => $kit_id,
			'bg'             => $bg_css,
			'bg_hex'         => $bg_hex,
			'text'           => $text_css,
			'text_hex'       => $text_hex,
			'heading'        => $head_css,
			'heading_hex'    => $head_hex,
			'primary'        => $btn_css,
			'primary_hex'    => $btn_hex,
			'primary_text'   => $btn_tx_css,
			'btn_radius'     => $btn_radius,
			'btn_border_px'  => $btn_border_px,
			'font'           => 'var(--e-global-typography-text-font-family, var(--wp--preset--font-family--body, system-ui, -apple-system, sans-serif))',
			'font_weight'    => 'var(--e-global-typography-text-font-weight, 400)',
			'heading_font'   => 'var(--e-global-typography-primary-font-family, var(--e-global-typography-text-font-family, inherit))',
			'heading_weight' => 'var(--e-global-typography-primary-font-weight, 700)',
			'btn_font'       => 'var(--e-global-typography-accent-font-family, var(--e-global-typography-text-font-family, inherit))',
			'btn_weight'     => 'var(--e-global-typography-accent-font-weight, 600)',
		];
	}

	private static function normalize_hex( string $color ): string {
		$color = trim( $color );
		if ( preg_match( '/^#([0-9a-fA-F]{3})$/', $color, $m ) ) {
			$h = $m[1];
			return strtolower( '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2] );
		}
		if ( preg_match( '/^#([0-9a-fA-F]{6})([0-9a-fA-F]{2})?$/', $color, $m ) ) {
			// Ignore nearly-transparent colours.
			if ( ! empty( $m[2] ) && hexdec( $m[2] ) < 180 ) {
				return '';
			}
			return strtolower( '#' . $m[1] );
		}
		return '';
	}

	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( 6 !== strlen( $hex ) ) {
			return 1.0;
		}
		$rgb = [
			hexdec( substr( $hex, 0, 2 ) ) / 255,
			hexdec( substr( $hex, 2, 2 ) ) / 255,
			hexdec( substr( $hex, 4, 2 ) ) / 255,
		];
		foreach ( $rgb as &$c ) {
			$c = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		unset( $c );
		return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
	}

	private static function contrast( string $hex1, string $hex2 ): float {
		$l1 = self::luminance( $hex1 );
		$l2 = self::luminance( $hex2 );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/* ---------------------------------------------------------------- settings used by the scanner */

	public static function google_fonts_status(): string {
		if ( ! self::active() ) {
			return 'n/a';
		}
		if ( '0' === (string) get_option( 'elementor_google_font', '1' ) ) {
			return 'disabled';
		}
		if ( '1' === (string) get_option( 'elementor_local_google_fonts', '0' ) ) {
			return 'local';
		}
		return 'remote';
	}
}
