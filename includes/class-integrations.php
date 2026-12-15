<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Knowledge base: what each plugin means for consent, plus one-click fixes.
 * Keys are plugin folder slugs.
 */
final class Integrations {

	private static bool $compat_inited = false;

	public static function init_compat(): void {
		if ( self::$compat_inited ) {
			return;
		}
		self::$compat_inited = true;
		// Keep the runtime out of JS delay / combine / defer features of optimisation plugins (standalone & JT Suite).
		$js_path = trim( (string) wp_parse_url( JTC_URL . 'assets/js', PHP_URL_PATH ), '/' );
		$tokens  = [ 'jtc-runtime', 'jtc-config', 'JTC_CONFIG', 'JTConsent', $js_path, 'jt-consent/assets/js', 'jt-suite/modules/jt-consent/assets/js' ];
		add_filter( 'rocket_delay_js_exclusions', static fn( $l ) => array_merge( (array) $l, $tokens ) );
		add_filter( 'rocket_exclude_js', static fn( $l ) => array_merge( (array) $l, [ '/' . $js_path . '/(.*).js' ] ) );
		add_filter( 'rocket_excluded_inline_js_content', static fn( $l ) => array_merge( (array) $l, $tokens ) );
		add_filter( 'litespeed_optm_js_defer_exc', static fn( $l ) => array_merge( (array) $l, $tokens ) );
		add_filter( 'litespeed_optimize_js_excludes', static fn( $l ) => array_merge( (array) $l, $tokens ) );
		add_filter( 'autoptimize_filter_js_exclude', static fn( $s ) => trim( (string) $s . ', jtc-runtime, JTC_CONFIG, ' . $js_path, ', ' ) );
		add_filter( 'sgo_javascript_combine_excluded_inline_content', static fn( $l ) => array_merge( (array) $l, $tokens ) );

		// Purge page caches whenever the banner/config changes so visitors never get a stale config.
		add_action( 'jtc_settings_saved', [ __CLASS__, 'purge_caches' ] );
		add_action( 'jtc_services_saved', [ __CLASS__, 'purge_caches' ] );
	}

	public static function purge_caches(): void {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( class_exists( '\autoptimizeCache' ) ) {
			\autoptimizeCache::clearall();
		}
		do_action( 'litespeed_purge_all' );
		do_action( 'jtc_purge_caches' );
	}

	private static function opt( string $name, string $key = '' ) {
		$v = get_option( $name );
		if ( '' === $key ) {
			return $v;
		}
		return is_array( $v ) ? ( $v[ $key ] ?? null ) : null;
	}

	/** @return array<string,array> */
	public static function map(): array {
		$de = Settings::is_german();
		$t  = static fn( $d, $e ) => $de ? $d : $e;
		$conflict = $t(
			'Weiteres Consent-Tool aktiv. Vor dem Live-Schalten von JT Consent deaktivieren, sonst erscheinen zwei Banner und Skripte werden doppelt blockiert.',
			'Another consent tool is active. Deactivate it before switching JT Consent live, otherwise visitors get two banners and double blocking.'
		);
		$cache_note = $t( 'Cache wird nach jeder Änderung an JT Consent automatisch geleert. Blockierung ist cache-kompatibel (HTML hängt nicht von der Einwilligung ab).', 'Cache is purged automatically after JT Consent changes. Blocking is cache-safe (HTML does not depend on consent).' );
		$optim_note = $t( 'JT Consent schließt seine Skripte automatisch von „JS verzögern/kombinieren“ aus.', 'JT Consent excludes its scripts from JS delay/combine automatically.' );
		$none       = $t( 'Keine Frontend-Dienste – kein Handlungsbedarf.', 'No front-end services – nothing to do.' );

		$map = [
			// Consent tools (conflicts)
			'complianz-gdpr'                => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'complianz-gdpr-premium'        => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'cookie-notice'                 => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'cookie-law-info'               => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'borlabs-cookie'                => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'real-cookie-banner'            => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'gdpr-cookie-compliance'        => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'cookiebot'                     => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'iubenda-cookie-law-solution'   => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'uk-cookie-consent'             => [ 'conflict' => true, 'notes' => [ $conflict ] ],
			'cookie-script-com'             => [ 'conflict' => true, 'notes' => [ $conflict ] ],

			// Builders
			'elementor'     => [
				'notes'   => [ self::elementor_fonts_note() ],
				'actions' => [
					'elementor_local_fonts' => [
						'label'   => $t( 'Elementor: Google Fonts lokal laden', 'Elementor: load Google Fonts locally' ),
						'applied' => static fn() => 'remote' !== Elementor::google_fonts_status(),
						'apply'   => static fn() => update_option( 'elementor_local_google_fonts', '1' ),
					],
				],
				'content' => true,
			],
			'elementor-pro' => [
				'services' => array_filter( [
					( self::opt( 'elementor_pro_recaptcha_site_key' ) || self::opt( 'elementor_pro_recaptcha_v3_site_key' ) ) ? 'google-recaptcha' : null,
					self::opt( 'elementor_pro_facebook_app_id' ) ? 'facebook-social' : null,
				] ),
				'notes'    => [ $t( 'Formulare mit reCAPTCHA, Facebook-Widgets und Custom Code werden erkannt und blockiert.', 'Forms with reCAPTCHA, Facebook widgets and custom code are detected and blocked.' ) ],
			],

			// Forms
			'contact-form-7' => [
				'services' => ( self::opt( 'wpcf7', 'recaptcha' ) ) ? [ 'google-recaptcha' ] : [],
				'notes'    => [ $t( 'Ohne reCAPTCHA keine Drittanbieter. Formulardaten in der Datenschutzerklärung erwähnen.', 'No third parties without reCAPTCHA. Mention form data in the privacy policy.' ) ],
			],
			'wpforms-lite'   => [ 'services' => self::wpforms_captcha(), 'notes' => [] ],
			'wpforms'        => [ 'services' => self::wpforms_captcha(), 'notes' => [] ],
			'gravityforms'   => [ 'services' => self::opt( 'rg_gforms_captcha_public_key' ) ? [ 'google-recaptcha' ] : [], 'notes' => [] ],
			'fluentform'     => [ 'services' => [], 'notes' => [ $t( 'reCAPTCHA/hCaptcha/Turnstile werden beim HTML-Scan erkannt.', 'reCAPTCHA/hCaptcha/Turnstile are detected by the HTML scan.' ) ] ],

			// Shop
			'woocommerce' => [
				'notes'   => [ $t( 'Warenkorb-/Session-Cookies sind notwendig. Die „Bestellzuordnung“ (sbjs_* Cookies) ist Tracking und sollte ohne Einwilligung aus sein.', 'Cart/session cookies are essential. "Order attribution" (sbjs_* cookies) is tracking and should be off without consent.' ) ],
				'actions' => [
					'wc_order_attribution' => [
						'label'   => $t( 'WooCommerce: Bestellzuordnung (Sourcebuster) deaktivieren', 'WooCommerce: disable order attribution (Sourcebuster)' ),
						'applied' => static fn() => 'no' === get_option( 'woocommerce_feature_order_attribution_enabled', 'yes' ),
						'apply'   => static fn() => update_option( 'woocommerce_feature_order_attribution_enabled', 'no' ),
					],
				],
			],
			'woocommerce-payments'            => [ 'services' => [ 'stripe' ] ],
			'woocommerce-gateway-stripe'      => [ 'services' => [ 'stripe' ] ],
			'woocommerce-paypal-payments'     => [ 'services' => [ 'paypal' ] ],

			// Analytics / marketing
			'google-site-kit'                    => [ 'services' => [ 'google-analytics' ], 'notes' => [ $t( 'Site Kit respektiert Google Consent Mode – JT Consent setzt die Standardwerte.', 'Site Kit respects Google Consent Mode – JT Consent sets the defaults.' ) ] ],
			'google-analytics-for-wordpress'     => [ 'services' => [ 'google-analytics' ] ],
			'google-analytics-dashboard-for-wp'  => [ 'services' => [ 'google-analytics' ] ],
			'ga-google-analytics'                => [ 'services' => [ 'google-analytics' ] ],
			'woocommerce-google-analytics-integration' => [ 'services' => [ 'google-analytics' ] ],
			'duracelltomi-google-tag-manager'    => [ 'services' => [ 'google-tag-manager' ] ],
			'official-facebook-pixel'            => [ 'services' => [ 'facebook-pixel' ] ],
			'pixelyoursite'                      => [ 'services' => [ 'facebook-pixel' ] ],
			'facebook-for-woocommerce'           => [ 'services' => [ 'facebook-pixel' ] ],
			'matomo'                             => [ 'services' => [ 'matomo' ] ],
			'wp-piwik'                           => [ 'services' => [ 'matomo' ] ],
			'jetpack'                            => [ 'services' => ( class_exists( '\Jetpack' ) && method_exists( '\Jetpack', 'is_module_active' ) && \Jetpack::is_module_active( 'stats' ) ) ? [ 'jetpack-stats' ] : [] ],
			'wp-statistics'                      => [ 'notes' => [ $t( 'Lokale Statistik. In WP Statistics IP-Anonymisierung und „Do Not Track“ aktivieren.', 'Local analytics. Enable IP anonymisation and Do Not Track in WP Statistics.' ) ] ],
			'koko-analytics'                     => [ 'notes' => [ $t( 'Cookielose lokale Statistik.', 'Cookieless local analytics.' ) ] ],
			'leadin'                             => [ 'services' => [ 'hubspot' ] ],
			'mailchimp-for-wp'                   => [ 'notes' => [ $t( 'Datenübertragung an Mailchimp erst beim Absenden – in der Datenschutzerklärung erwähnen.', 'Data goes to Mailchimp only on submit – mention it in the privacy policy.' ) ] ],
			'addtoany'                           => [ 'services' => [ 'addtoany' ] ],
			'shariff'                            => [ 'notes' => [ $t( 'Datenschutzfreundliche Share-Buttons.', 'Privacy-friendly share buttons.' ) ] ],

			// Embeds / feeds / maps / chat
			'instagram-feed'          => [ 'services' => [ 'instagram' ] ],
			'custom-facebook-feed'    => [ 'services' => [ 'facebook-social' ] ],
			'feeds-for-youtube'       => [ 'services' => [ 'youtube' ] ],
			'wp-google-maps'          => [ 'services' => [ 'google-maps' ] ],
			'wp-google-map-plugin'    => [ 'services' => [ 'google-maps' ] ],
			'google-maps-easy'        => [ 'services' => [ 'google-maps' ] ],
			'leaflet-map'             => [ 'services' => [ 'openstreetmap' ] ],
			'osm'                     => [ 'services' => [ 'openstreetmap' ] ],
			'tawkto-live-chat'        => [ 'services' => [ 'tawk' ] ],
			'crisp'                   => [ 'services' => [ 'crisp' ] ],
			'trustpilot-reviews'      => [ 'services' => [ 'trustpilot' ] ],

			// SEO / logging
			'seo-by-rank-math' => [
				'services' => self::opt( 'rank_math_google_analytic_options', 'install_code' ) ? [ 'google-analytics' ] : [],
				'notes'    => [ $t( 'Falls das Rank-Math-Analytics-Modul den GA-Code einfügt, wird er erkannt und blockiert.', 'If the Rank Math Analytics module inserts the GA tag, it is detected and blocked.' ) ],
			],
			'redirection' => [
				'notes'   => [ $t( 'Redirection protokolliert IP-Adressen in 404-/Weiterleitungs-Logs.', 'Redirection logs IP addresses in 404/redirect logs.' ) ],
				'actions' => [
					'redirection_ip' => [
						'label'   => $t( 'Redirection: IP-Adressen nur anonymisiert speichern', 'Redirection: store anonymised IPs only' ),
						'applied' => static fn() => in_array( (int) self::opt( 'redirection_options', 'ip_logging' ), [ 0, 2 ], true ),
						'apply'   => static function () {
							$o               = (array) get_option( 'redirection_options', [] );
							$o['ip_logging'] = 2;
							update_option( 'redirection_options', $o );
						},
					],
				],
			],
			'akismet'  => [ 'notes' => [ $t( 'Kommentardaten gehen zur Spamprüfung an Automattic (USA) – in der Datenschutzerklärung erwähnen.', 'Comment data is sent to Automattic (USA) for spam checks – mention it in the privacy policy.' ) ] ],
			'wordfence' => [ 'notes' => [ $t( 'Sicherheits-Cookies sind notwendig. Wordfence überträgt IPs an Defiant (USA) – in der Datenschutzerklärung erwähnen.', 'Security cookies are essential. Wordfence sends IPs to Defiant (USA) – mention it in the privacy policy.' ) ] ],

			// Fonts
			'local-google-fonts' => [ 'notes' => [ $t( 'Google Fonts werden lokal gehostet ✓', 'Google Fonts are hosted locally ✓' ) ] ],
			'host-webfonts-local' => [ 'notes' => [ $t( 'Google Fonts werden lokal gehostet ✓', 'Google Fonts are hosted locally ✓' ) ] ],

			// Caching / optimisation
			'wp-super-cache'   => [ 'notes' => [ $cache_note ] ],
			'wp-rocket'        => [ 'notes' => [ $cache_note, $optim_note ] ],
			'litespeed-cache'  => [ 'notes' => [ $cache_note, $optim_note ] ],
			'w3-total-cache'   => [ 'notes' => [ $cache_note ] ],
			'autoptimize'      => [ 'notes' => [ $optim_note ] ],
			'sg-cachepress'    => [ 'notes' => [ $optim_note ] ],
			'redis-cache'      => [ 'notes' => [ $none ] ],

			// Admin-only tools
			'code-snippets' => [ 'notes' => [ $t( 'Aktive Snippets werden beim Scan auf Tracking-Code geprüft.', 'Active snippets are checked for tracking code during the scan.' ) ] ],
			'wp-umbrella'   => [ 'notes' => [ $none ] ],
			'angie'         => [ 'notes' => [ $none ] ],
			'wp-reset'      => [ 'notes' => [ $none ] ],
			'wp-sweep'      => [ 'notes' => [ $none ] ],
			'duplicate-page'   => [ 'notes' => [ $none ] ],
			'jt-consent'       => [ 'notes' => [] ],
			'jt-suite'         => [ 'notes' => [ $t( 'JT Suite aktiv – alle aktivierten Module laufen lokal ohne externe Aufrufe ✓', 'JT Suite active – all enabled modules run locally with no external calls ✓' ) ] ],
			'jt-header-footer' => [ 'notes' => [ $t( 'Lokale Elementor Header-/Footer-Templates ohne externe Dienste ✓', 'Local Elementor header/footer templates with no external services ✓' ) ] ],
			'jt-tracking'      => [ 'notes' => [ $t( 'Selbst gehostete Webanalyse – Stufe 1 cookielos, Stufe 2 automatisch mit JT Consent verknüpft ✓', 'Self-hosted analytics – Tier 1 cookieless, Tier 2 automatically linked to JT Consent ✓' ) ] ],
			'jt-billing'       => [ 'notes' => [ $none ] ],
		];

		return apply_filters( 'jtc_integrations', $map );
	}

	private static function wpforms_captcha(): array {
		$p = self::opt( 'wpforms_settings', 'captcha-provider' );
		return match ( $p ) {
			'recaptcha' => [ 'google-recaptcha' ],
			'hcaptcha'  => [ 'hcaptcha' ],
			'turnstile' => [ 'cloudflare-turnstile' ],
			default     => [],
		};
	}

	private static function elementor_fonts_note(): string {
		$de = Settings::is_german();
		return match ( Elementor::google_fonts_status() ) {
			'remote'   => $de ? 'Elementor lädt Google Fonts von Google-Servern (Einwilligung nötig, Abmahnrisiko). Lokal laden empfohlen.' : 'Elementor loads Google Fonts from Google servers (needs consent). Loading them locally is recommended.',
			'local'    => $de ? 'Elementor lädt Google Fonts lokal ✓' : 'Elementor loads Google Fonts locally ✓',
			'disabled' => $de ? 'Elementor-Google-Fonts deaktiviert ✓' : 'Elementor Google Fonts disabled ✓',
			default    => '',
		};
	}

	/** Site-wide checks that are not tied to one plugin. */
	public static function core_actions(): array {
		$de = Settings::is_german();
		$a  = [];
		if ( get_option( 'show_avatars' ) ) {
			$a['core_avatars'] = [
				'label'   => $de ? 'Gravatar-Avatare deaktivieren (Datenübertragung an Automattic)' : 'Disable Gravatar avatars (data transfer to Automattic)',
				'applied' => static fn() => ! get_option( 'show_avatars' ),
				'apply'   => static fn() => update_option( 'show_avatars', 0 ),
			];
		}
		$a['core_emojis'] = [
			'label'   => $de ? 'WordPress-Emoji-Skript entfernen (lädt ggf. Bilder vom WordPress.org-CDN)' : 'Remove WordPress emoji script (may load images from the WordPress.org CDN)',
			'applied' => static fn() => (bool) Settings::get( 'disable_emojis' ),
			'apply'   => static fn() => Settings::update( [ 'disable_emojis' => 1 ] ),
		];
		return $a;
	}

	/** Every available fix, flattened. */
	public static function all_actions(): array {
		$actions = self::core_actions();
		$active  = Scanner::active_plugin_slugs();
		foreach ( self::map() as $slug => $int ) {
			if ( in_array( $slug, $active, true ) ) {
				$actions += $int['actions'] ?? [];
			}
		}
		return $actions;
	}

	public static function apply_action( string $id ): bool {
		$all = self::all_actions();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		( $all[ $id ]['apply'] )();
		self::purge_caches();
		return true;
	}
}
