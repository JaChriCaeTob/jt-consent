<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Single option array holding all settings. Services state lives in its own option
 * (see Services) so a settings save never clobbers scan results.
 */
final class Settings {

	const OPTION              = 'jtc_settings';
	const DSGVO_MAX_COOKIE    = 180;
	const DSGVO_MIN_LOG_DAYS  = 365;
	const DSGVO_MAX_LOG_DAYS  = 1095;

	private static ?array $cache = null;

	public static function is_german(): bool {
		return str_starts_with( determine_locale(), 'de' );
	}

	public static function defaults(): array {
		$de = self::is_german();
		return [
			// DSGVO protection lock: prevents changing settings that could break GDPR/TDDDG compliance.
			'dsgvo_lock'         => 1,
			// off = nothing happens, test = banner + blocking for logged-in admins only, live = everyone.
			'mode'               => 'test',
			'layout'             => 'box',          // bar | box | modal
			'position'           => 'bottom-right', // box only: bottom-left | bottom-right
			'show_logo'          => 1,              // Pull site logo from Elementor Site Settings / WP Site Identity.
			'use_elementor_kit'  => 1,
			'color_bg'           => '#ffffff',
			'color_text'         => '#444444',
			'color_heading'      => '#01001f',
			'color_primary'      => '#01001f',
			'color_primary_text' => '#ffffff',
			'radius'             => 6,
			'btn_radius'         => 3,
			'floating_button'    => 1,
			'cookie_days'        => 180,
			'consent_version'    => 1,
			'privacy_page'       => (int) get_option( 'wp_page_for_privacy_policy' ),
			'imprint_page'       => 0,
			'gcm'                => 1,
			'log'                => 1,
			'log_days'           => 1095,
			// Strict: block every external script/iframe not on the allowlist, even if unknown.
			'strict'             => 1,
			'allow_hosts'        => '',
			'block_google_fonts' => 0,
			'disable_emojis'     => 0,
			'reload_on_revoke'   => 1,
			'scripts'            => [
				'preferences' => [ 'head' => '', 'footer' => '' ],
				'statistics'  => [ 'head' => '', 'footer' => '' ],
				'marketing'   => [ 'head' => '', 'footer' => '' ],
				'external'    => [ 'head' => '', 'footer' => '' ],
			],
			'texts'              => $de ? self::texts_de() : self::texts_en(),
		];
	}

	private static function texts_de(): array {
		return [
			'title'        => 'Wir respektieren Ihre Privatsphäre',
			'message'      => 'Wir verwenden Cookies und ähnliche Technologien. Einige sind technisch notwendig, andere helfen uns, die Website zu verbessern oder externe Inhalte anzuzeigen. Diese laden wir nur mit Ihrer Einwilligung, die Sie jederzeit widerrufen können. Mehr in unserer {privacy}.',
			'accept'       => 'Alle akzeptieren',
			'reject'       => 'Nur notwendige',
			'settings'     => 'Einstellungen',
			'save'         => 'Auswahl speichern',
			'back'         => 'Zurück',
			'privacy'      => 'Datenschutzerklärung',
			'imprint'      => 'Impressum',
			'settings_title' => 'Datenschutz-Einstellungen',
			'ph_text'      => 'Hier wird ein Inhalt von {service} geladen. Dabei werden Daten (u. a. Ihre IP-Adresse) an {provider} übertragen.',
			'ph_load'      => 'Inhalt laden',
			'ph_always'    => '{service} immer erlauben',
			'float_label'  => 'Cookie-Einstellungen',
			'cat_necessary'   => 'Notwendig',
			'cat_necessary_d' => 'Für den Betrieb der Website erforderlich (z. B. Speicherung Ihrer Einwilligung). Immer aktiv.',
			'cat_preferences'   => 'Präferenzen',
			'cat_preferences_d' => 'Speichern Einstellungen wie Sprache oder Darstellung.',
			'cat_statistics'   => 'Statistik',
			'cat_statistics_d' => 'Helfen uns zu verstehen, wie die Website genutzt wird.',
			'cat_marketing'   => 'Marketing',
			'cat_marketing_d' => 'Werden genutzt, um Werbung zu personalisieren und deren Erfolg zu messen.',
			'cat_external'   => 'Externe Medien & Dienste',
			'cat_external_d' => 'Inhalte von Drittanbietern wie Videos, Karten oder Spam-Schutz.',
			'provider'     => 'Anbieter',
			'cookies'      => 'Cookies',
			'privacy_link' => 'Datenschutz des Anbieters',
			'none'         => 'Keine',
		];
	}

	private static function texts_en(): array {
		return [
			'title'        => 'We respect your privacy',
			'message'      => 'We use cookies and similar technologies. Some are essential, others help us improve the site or show external content. We only load those with your consent, which you can withdraw at any time. See our {privacy}.',
			'accept'       => 'Accept all',
			'reject'       => 'Essential only',
			'settings'     => 'Settings',
			'save'         => 'Save selection',
			'back'         => 'Back',
			'privacy'      => 'privacy policy',
			'imprint'      => 'Imprint',
			'settings_title' => 'Privacy settings',
			'ph_text'      => 'This content is provided by {service}. Loading it transfers data (including your IP address) to {provider}.',
			'ph_load'      => 'Load content',
			'ph_always'    => 'Always allow {service}',
			'float_label'  => 'Cookie settings',
			'cat_necessary'   => 'Essential',
			'cat_necessary_d' => 'Required for the site to work (e.g. storing your consent). Always active.',
			'cat_preferences'   => 'Preferences',
			'cat_preferences_d' => 'Remember settings such as language or display.',
			'cat_statistics'   => 'Statistics',
			'cat_statistics_d' => 'Help us understand how the site is used.',
			'cat_marketing'   => 'Marketing',
			'cat_marketing_d' => 'Used to personalise ads and measure their performance.',
			'cat_external'   => 'External media & services',
			'cat_external_d' => 'Third-party content such as videos, maps or spam protection.',
			'provider'     => 'Provider',
			'cookies'      => 'Cookies',
			'privacy_link' => 'Provider privacy policy',
			'none'         => 'None',
		];
	}

	public static function categories(): array {
		return [ 'necessary', 'preferences', 'statistics', 'marketing', 'external' ];
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, [] );
			$defaults    = self::defaults();
			$merged      = array_replace_recursive( $defaults, is_array( $stored ) ? $stored : [] );
			self::$cache = self::enforce_compliance( $merged );
		}
		return self::$cache;
	}

	public static function is_dsgvo_locked(): bool {
		return ! empty( self::all()['dsgvo_lock'] );
	}

	/** Enforces GDPR/TDDDG invariants whenever dsgvo_lock is active (defence-in-depth). */
	public static function enforce_compliance( array $s ): array {
		$s['dsgvo_lock'] = ! array_key_exists( 'dsgvo_lock', $s ) || ! empty( $s['dsgvo_lock'] ) ? 1 : 0;
		if ( $s['dsgvo_lock'] ) {
			if ( 'off' === ( $s['mode'] ?? '' ) ) {
				$s['mode'] = 'test';
			}
			$s['strict']           = 1;
			$s['reload_on_revoke'] = 1;
			$s['gcm']              = 1;
			$s['log']              = 1;
			$s['cookie_days']      = max( 1, min( self::DSGVO_MAX_COOKIE, (int) ( $s['cookie_days'] ?? 180 ) ) );
			$s['log_days']         = max( self::DSGVO_MIN_LOG_DAYS, min( self::DSGVO_MAX_LOG_DAYS, (int) ( $s['log_days'] ?? 1095 ) ) );
		} else {
			$s['cookie_days'] = max( 1, min( 395, (int) ( $s['cookie_days'] ?? 180 ) ) );
			$s['log_days']    = max( 30, min( 3650, (int) ( $s['log_days'] ?? 1095 ) ) );
		}
		return $s;
	}

	public static function get( string $key, $fallback = null ) {
		$all = self::all();
		return $all[ $key ] ?? $fallback;
	}

	public static function text( string $key ): string {
		$texts = self::get( 'texts', [] );
		return (string) ( $texts[ $key ] ?? self::defaults()['texts'][ $key ] ?? '' );
	}

	public static function update( array $values ): void {
		$current = get_option( self::OPTION, [] );
		$current = is_array( $current ) ? $current : [];
		update_option( self::OPTION, array_replace( $current, $values ), false );
		self::$cache = null;
		do_action( 'jtc_settings_saved' );
	}

	public static function bump_version(): int {
		$v = (int) self::get( 'consent_version', 1 ) + 1;
		self::update( [ 'consent_version' => $v ] );
		return $v;
	}

	/** Whether banner + blocking should run for the current request. */
	public static function active_for_request(): bool {
		$mode = self::get( 'mode' );
		if ( 'live' === $mode ) {
			return true;
		}
		if ( 'test' === $mode ) {
			return is_user_logged_in() && current_user_can( 'manage_options' );
		}
		return false;
	}

	public static function sanitize_color( $value, string $fallback ): string {
		$c = sanitize_hex_color( (string) $value );
		return $c ?: $fallback;
	}
}
