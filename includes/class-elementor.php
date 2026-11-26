<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor specifics:
 * - Never block inside the editor / preview iframe.
 * - Video widget (YouTube/Vimeo/Dailymotion) builds its player via JS from data-settings. The runtime
 *   holds back the player API script and Blocker adds the overlay; once released, Elementor's own
 *   loader (which polls for the API) starts the player.
 * - Any Elementor button/link pointing to #jtc-settings opens the consent settings.
 */
final class Elementor {

	public static function init(): void {
		// Video overlays are added in Blocker::cb_elementor_video() on the final HTML.
	}

	public static function active(): bool {
		return did_action( 'elementor/loaded' ) > 0;
	}

	public static function is_editor_request(): bool {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) && isset( $_GET['preview'] ) ) {
			return true;
		}
		if ( isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) {
			return true;
		}
		// phpcs:enable
		if ( self::active() && class_exists( '\Elementor\Plugin' ) ) {
			$p = \Elementor\Plugin::$instance;
			if ( ( isset( $p->preview ) && $p->preview->is_preview_mode() ) || ( isset( $p->editor ) && $p->editor->is_edit_mode() ) ) {
				return true;
			}
		}
		return false;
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
