<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const SLUG = 'jt-consent';
	const CAP  = 'manage_options';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
		add_action( 'admin_notices', [ __CLASS__, 'notices' ] );
		foreach ( [ 'save', 'scan', 'fix', 'reconsent', 'export', 'service', 'host', 'dismiss', 'golive' ] as $a ) {
			add_action( 'admin_post_jtc_' . $a, [ __CLASS__, 'handle_' . $a ] );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( JTC_FILE ), static function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'jt-consent' ) . '</a>' );
			return $links;
		} );
	}

	public static function url( string $tab = 'dashboard', array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::SLUG, 'tab' => $tab ], $args ), admin_url( 'admin.php' ) );
	}

	public static function menu(): void {
		add_menu_page( 'JT Consent', 'JT Consent', self::CAP, self::SLUG, [ __CLASS__, 'render' ], 'dashicons-shield', 81 );
	}

	public static function assets( $hook ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'jtc-admin', JTC_URL . 'assets/css/admin.css', [], JTC_VERSION );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".jtc-color").wpColorPicker();});' );
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Forbidden', 403 );
		}
		check_admin_referer( 'jtc_' . $action );
	}

	private static function back( string $tab, string $msg = '' ): void {
		wp_safe_redirect( self::url( $tab, $msg ? [ 'jtc_msg' => $msg ] : [] ) );
		exit;
	}

	/* ================================================================ handlers */

	public static function handle_save(): void {
		self::guard( 'save' );
		$tab = sanitize_key( $_POST['tab'] ?? 'banner' );
		$in  = wp_unslash( $_POST['jtc'] ?? [] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$s   = Settings::all();
		$d   = Settings::defaults();
		$new = [];

		if ( 'banner' === $tab ) {
			$was_locked = Settings::is_dsgvo_locked();
			$want_lock  = ! empty( $in['dsgvo_lock'] ) ? 1 : 0;
			$confirmed  = '1' === (string) ( $in['dsgvo_unlock_confirmed'] ?? '' );
			// Server-side guard: never allow disabling DSGVO protection without explicit confirmation.
			if ( $was_locked && ! $want_lock && ! $confirmed ) {
				$want_lock = 1;
			}

			$new['dsgvo_lock']         = $want_lock;
			$new['mode']               = in_array( $in['mode'] ?? '', [ 'off', 'test', 'live' ], true ) ? $in['mode'] : $s['mode'];
			$new['layout']             = in_array( $in['layout'] ?? '', [ 'bar', 'box', 'modal' ], true ) ? $in['layout'] : 'box';
			$new['position']           = in_array( $in['position'] ?? '', [ 'bottom-left', 'bottom-right' ], true ) ? $in['position'] : 'bottom-right';
			$new['show_logo']          = empty( $in['show_logo'] ) ? 0 : 1;
			$new['use_elementor_kit']  = empty( $in['use_elementor_kit'] ) ? 0 : 1;
			$new['floating_button']    = empty( $in['floating_button'] ) ? 0 : 1;
			$new['gcm']                = $want_lock ? 1 : ( empty( $in['gcm'] ) ? 0 : 1 );
			$new['reload_on_revoke']   = $want_lock ? 1 : ( empty( $in['reload_on_revoke'] ) ? 0 : 1 );
			$new['strict']             = $want_lock ? 1 : ( empty( $in['strict'] ) ? 0 : 1 );
			$new['block_google_fonts'] = empty( $in['block_google_fonts'] ) ? 0 : 1;
			$new['disable_emojis']     = empty( $in['disable_emojis'] ) ? 0 : 1;
			$new['log']                = $want_lock ? 1 : ( empty( $in['log'] ) ? 0 : 1 );
			$new['log_days']           = (int) ( $in['log_days'] ?? $s['log_days'] ?? 1095 );
			$new['cookie_days']        = (int) ( $in['cookie_days'] ?? $s['cookie_days'] ?? 180 );
			$new['radius']             = max( 0, min( 32, (int) ( $in['radius'] ?? $d['radius'] ) ) );
			$new['privacy_page']       = absint( $in['privacy_page'] ?? 0 );
			$new['imprint_page']       = absint( $in['imprint_page'] ?? 0 );
			$new['allow_hosts']        = implode( "\n", array_filter( array_map( static fn( $h ) => preg_replace( '/[^a-z0-9.\-]/', '', strtolower( trim( $h ) ) ), preg_split( '/[\s,]+/', (string) ( $in['allow_hosts'] ?? '' ) ) ) ) );
			$new['btn_radius']         = max( 0, min( 32, (int) ( $in['btn_radius'] ?? $d['btn_radius'] ) ) );
			foreach ( [ 'color_bg', 'color_text', 'color_heading', 'color_primary', 'color_primary_text' ] as $c ) {
				$new[ $c ] = Settings::sanitize_color( $in[ $c ] ?? '', $d[ $c ] );
			}
			$texts = [];
			foreach ( array_keys( $d['texts'] ) as $k ) {
				$texts[ $k ] = sanitize_textarea_field( (string) ( $in['texts'][ $k ] ?? $s['texts'][ $k ] ) );
			}
			$new['texts'] = $texts;
			$new          = Settings::enforce_compliance( array_replace( $s, $new ) );
			Settings::update( $new );
			$msg = 'saved';
			if ( ! $was_locked && $want_lock ) {
				$msg = 'relocked';
			} elseif ( $was_locked && ! $want_lock ) {
				$msg = 'unlocked';
			}
			self::back( $tab, $msg );
		} elseif ( 'scripts' === $tab ) {
			$scripts = [];
			foreach ( array_keys( $d['scripts'] ) as $cat ) {
				foreach ( [ 'head', 'footer' ] as $w ) {
					// Admin-only (manage_options + unfiltered_html), output stays inert until consent.
					$code                    = (string) ( $in['scripts'][ $cat ][ $w ] ?? '' );
					$scripts[ $cat ][ $w ] = current_user_can( 'unfiltered_html' ) ? $code : wp_kses_post( $code );
				}
			}
			$new['scripts'] = $scripts;
		} elseif ( 'services' === $tab ) {
			$state  = Services::state();
			$locked = Settings::is_dsgvo_locked();
			$rows   = (array) ( $in['svc'] ?? [] );
			foreach ( $rows as $id => $row ) {
				$id  = sanitize_key( $id );
				$def = Services::get( $id );
				if ( ! $def ) {
					continue;
				}
				$enabled = ! empty( $row['enabled'] );
				$cat     = in_array( $row['category'] ?? '', Settings::categories(), true ) ? $row['category'] : '';
				// Under DSGVO protection lock, never allow downgrading a non-necessary service to "necessary".
				if ( $locked && 'necessary' === $cat && 'necessary' !== $def['category'] ) {
					$cat = Services::category( $id );
					if ( 'necessary' === $cat ) {
						$cat = $def['category'];
					}
				}
				$state[ $id ]['enabled']   = $enabled ? 1 : 0;
				$state[ $id ]['dismissed'] = $enabled ? 0 : 1;
				$state[ $id ]['category']  = $cat === $def['category'] ? '' : $cat;
				$state[ $id ]['sources']   = $state[ $id ]['sources'] ?? [ 'manual' => '' ];
			}
			Services::save_state( $state );
			do_action( 'jtc_services_saved' );
			self::back( $tab, 'saved' );
		}

		Settings::update( $new );
		self::back( $tab, 'saved' );
	}

	public static function handle_scan(): void {
		self::guard( 'scan' );
		@set_time_limit( 180 ); // phpcs:ignore
		Scanner::run();
		self::back( 'dashboard', 'scanned' );
	}

	public static function handle_fix(): void {
		self::guard( 'fix' );
		$ok = Integrations::apply_action( sanitize_key( $_GET['fix'] ?? '' ) );
		if ( $ok ) {
			Scanner::run();
		}
		self::back( 'dashboard', $ok ? 'fixed' : 'error' );
	}

	public static function handle_reconsent(): void {
		self::guard( 'reconsent' );
		Settings::bump_version();
		delete_option( 'jtc_new_services' );
		self::back( sanitize_key( $_GET['tab'] ?? 'dashboard' ), 'reconsent' );
	}

	public static function handle_dismiss(): void {
		self::guard( 'dismiss' );
		delete_option( 'jtc_new_services' );
		self::back( 'services' );
	}

	public static function handle_golive(): void {
		self::guard( 'golive' );
		Settings::update( [ 'mode' => 'live' ] );
		self::back( sanitize_key( $_GET['tab'] ?? 'dashboard' ), 'saved' ); // phpcs:ignore
	}

	public static function handle_export(): void {
		self::guard( 'export' );
		Consent_Log::export_csv();
	}

	/** Add or delete a custom service. */
	public static function handle_service(): void {
		self::guard( 'service' );
		$custom = (array) get_option( Services::CUSTOM, [] );
		if ( ! empty( $_POST['delete'] ) ) {
			$id = sanitize_key( wp_unslash( $_POST['delete'] ) );
			unset( $custom[ $id ] );
			update_option( Services::CUSTOM, $custom, false );
			$state = Services::state();
			unset( $state[ $id ] );
			Services::save_state( $state );
			do_action( 'jtc_services_saved' );
			self::back( 'services', 'saved' );
		}
		$in   = wp_unslash( $_POST['custom'] ?? [] ); // phpcs:ignore
		$name = sanitize_text_field( $in['name'] ?? '' );
		if ( ! $name ) {
			self::back( 'services', 'error' );
		}
		$id            = 'custom-' . sanitize_title( $name );
		$split         = static fn( $v ) => array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $v ) ) ) );
		$custom[ $id ] = [
			'name'     => $name,
			'provider' => sanitize_text_field( $in['provider'] ?? '' ),
			'country'  => sanitize_text_field( $in['country'] ?? '' ),
			'category' => in_array( $in['category'] ?? '', Settings::categories(), true ) ? $in['category'] : 'marketing',
			'privacy'  => esc_url_raw( $in['privacy'] ?? '', [ 'http', 'https' ] ),
			'src'      => array_map( 'sanitize_text_field', $split( $in['src'] ?? '' ) ),
			'inline'   => array_map( 'sanitize_text_field', $split( $in['inline'] ?? '' ) ),
			'cookies'  => array_map( 'sanitize_text_field', $split( $in['cookies'] ?? '' ) ),
			'purpose'  => sanitize_text_field( $in['purpose'] ?? '' ),
			'ph'       => ! empty( $in['ph'] ),
		];
		update_option( Services::CUSTOM, $custom, false );
		Services::flush();
		Services::detect( $id, 'manual' );
		do_action( 'jtc_services_saved' );
		self::back( 'services', 'saved' );
	}

	/** Unknown host: allow (necessary) or forget. */
	public static function handle_host(): void {
		self::guard( 'host' );
		$host  = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) wp_unslash( $_GET['host'] ?? '' ) ) );
		$do    = sanitize_key( $_GET['do'] ?? '' );
		$known = (array) get_option( 'jtc_unknown_hosts', [] );
		if ( 'allow' === $do && $host ) {
			$list   = array_filter( preg_split( '/\s+/', (string) Settings::get( 'allow_hosts', '' ) ) );
			$list[] = $host;
			Settings::update( [ 'allow_hosts' => implode( "\n", array_unique( $list ) ) ] );
		}
		unset( $known[ $host ] );
		update_option( 'jtc_unknown_hosts', $known, false );
		self::back( 'dashboard', 'saved' );
	}

	/* ================================================================ notices */

	public static function notices(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$de = Settings::is_german();
		if ( get_option( 'jtc_new_services' ) ) {
			printf(
				'<div class="notice notice-warning"><p><strong>JT Consent:</strong> %s <a class="button button-small" href="%s">%s</a> <a class="button button-small button-primary" href="%s">%s</a> <a href="%s">%s</a></p></div>',
				esc_html( $de ? 'Neue Dienste wurden erkannt und dem Banner hinzugefügt. Bisherige Einwilligungen decken sie nicht ab.' : 'New services were detected and added to the banner. Existing consents do not cover them.' ),
				esc_url( self::url( 'services' ) ),
				esc_html( $de ? 'Prüfen' : 'Review' ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=jtc_reconsent&tab=services' ), 'jtc_reconsent' ) ),
				esc_html( $de ? 'Besucher erneut fragen' : 'Ask visitors again' ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=jtc_dismiss' ), 'jtc_dismiss' ) ),
				esc_html( $de ? 'Ausblenden' : 'Dismiss' )
			);
		}
		$screen = get_current_screen();
		if ( $screen && 'toplevel_page_' . self::SLUG === $screen->id && isset( $_GET['jtc_msg'] ) ) { // phpcs:ignore
			$msgs = [
				'saved'     => [ 'success', $de ? 'Gespeichert. Seiten-Cache wurde geleert.' : 'Saved. Page cache purged.' ],
				'relocked'  => [ 'success', $de ? 'DSGVO-Schutzmodus aktiv – alle datenschutzrelevanten Einstellungen wurden auf konforme Werte gesetzt und gesperrt.' : 'GDPR protection lock enabled – compliance-critical settings were restored and locked.' ],
				'unlocked'  => [ 'warning', $de ? 'DSGVO-Schutzmodus wurde auf eigene Verantwortung deaktiviert. Bitte achte selbst auf DSGVO- und TDDDG-Konformität.' : 'GDPR protection lock disabled at your own responsibility. Ensure GDPR/TDDDG compliance manually.' ],
				'scanned'   => [ 'success', $de ? 'Scan abgeschlossen.' : 'Scan finished.' ],
				'fixed'     => [ 'success', $de ? 'Einstellung angepasst.' : 'Setting applied.' ],
				'reconsent' => [ 'success', $de ? 'Version erhöht – alle Besucher sehen den Banner erneut.' : 'Version bumped – all visitors will see the banner again.' ],
				'error'     => [ 'error', $de ? 'Aktion fehlgeschlagen.' : 'Action failed.' ],
			];
			$m = sanitize_key( $_GET['jtc_msg'] ); // phpcs:ignore
			if ( isset( $msgs[ $m ] ) ) {
				printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $msgs[ $m ][0] ), esc_html( $msgs[ $m ][1] ) );
			}
		}
	}

	/* ================================================================ render */

	public static function render(): void {
		$tab  = sanitize_key( $_GET['tab'] ?? 'dashboard' ); // phpcs:ignore
		$de   = Settings::is_german();
		$tabs = [
			'dashboard' => $de ? 'Übersicht & Scan' : 'Dashboard & scan',
			'services'  => $de ? 'Dienste' : 'Services',
			'banner'    => $de ? 'Banner & Verhalten' : 'Banner & behaviour',
			'scripts'   => $de ? 'Skript-Center' : 'Script center',
			'log'       => $de ? 'Einwilligungen' : 'Consent log',
			'help'      => $de ? 'Einbindung' : 'Integration',
		];
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';
		echo '<div class="wrap jtc-admin"><h1>JT Consent</h1>';
		self::mode_badge();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( self::url( $k ) ), $k === $tab ? 'nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav><div class="jtc-tab">';
		self::{ 'tab_' . $tab }();
		echo '</div></div>';
	}

	private static function mode_badge(): void {
		$de   = Settings::is_german();
		$mode = Settings::get( 'mode' );
		$txt  = [
			'off'  => $de ? 'Aus – nichts wird blockiert' : 'Off – nothing is blocked',
			'test' => $de ? 'Testmodus – Banner & Blockierung nur für eingeloggte Admins' : 'Test mode – banner & blocking for logged-in admins only',
			'live' => $de ? 'Live – für alle Besucher aktiv' : 'Live – active for all visitors',
		];
		$btn  = 'live' !== $mode ? ' ' . self::action_link( 'golive', [ 'tab' => sanitize_key( $_GET['tab'] ?? 'dashboard' ) ], $de ? 'Jetzt Live schalten' : 'Switch Live now', 'button button-small button-primary' ) : ''; // phpcs:ignore
		printf( '<p class="jtc-mode jtc-mode--%s">%s%s</p>', esc_attr( $mode ), esc_html( $txt[ $mode ] ?? '' ), $btn ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function post_form_open( string $action, string $tab = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="jtc_' . esc_attr( $action ) . '">';
		if ( $tab ) {
			echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		}
		wp_nonce_field( 'jtc_' . $action );
	}

	private static function action_link( string $action, array $args, string $label, string $class = 'button' ): string {
		$url = wp_nonce_url( add_query_arg( array_merge( [ 'action' => 'jtc_' . $action ], $args ), admin_url( 'admin-post.php' ) ), 'jtc_' . $action );
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/* ---------------------------------------------------------------- dashboard */

	private static function tab_dashboard(): void {
		$de   = Settings::is_german();
		$scan = get_option( Scanner::RESULT );

		echo '<div class="jtc-card jtc-card--row"><div>';
		echo '<h2>' . esc_html( $de ? 'Website scannen' : 'Scan website' ) . '</h2>';
		echo '<p>' . esc_html( $de
			? 'Prüft aktive Plugins, alle veröffentlichten Inhalte inkl. Elementor-Daten, Code Snippets und den gerenderten HTML-Code deiner wichtigsten Seiten. Läuft zusätzlich wöchentlich automatisch.'
			: 'Checks active plugins, all published content incl. Elementor data, Code Snippets and the rendered HTML of your key pages. Also runs weekly.' ) . '</p>';
		if ( $scan ) {
			echo '<p class="description">' . esc_html( ( $de ? 'Letzter Scan: ' : 'Last scan: ' ) . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scan['time'] ) ) . '</p>';
		}
		echo '</div><div>';
		self::post_form_open( 'scan' );
		submit_button( $de ? 'Jetzt scannen' : 'Scan now', 'primary', 'submit', false );
		echo '</form></div></div>';

		if ( ! $scan ) {
			return;
		}

		// Conflicts & fixes first: they need action.
		$conflicts = array_filter( $scan['plugins'], static fn( $p ) => $p['conflict'] );
		$fixes     = [];
		foreach ( Integrations::all_actions() as $id => $a ) {
			if ( ! ( $a['applied'] )() ) {
				$fixes[ $id ] = $a['label'];
			}
		}
		if ( $conflicts || $fixes ) {
			echo '<div class="jtc-card jtc-card--warn"><h2>' . esc_html( $de ? 'Handlungsbedarf' : 'Action needed' ) . '</h2><ul class="jtc-list">';
			foreach ( $conflicts as $p ) {
				echo '<li><strong>' . esc_html( $p['name'] ) . ':</strong> ' . esc_html( $p['notes'][0] ?? '' ) . ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html( $de ? 'Zu den Plugins' : 'Go to plugins' ) . '</a></li>';
			}
			foreach ( $fixes as $id => $label ) {
				echo '<li>' . esc_html( $label ) . ' ' . self::action_link( 'fix', [ 'fix' => $id ], $de ? 'Anwenden' : 'Apply', 'button button-small' ) . '</li>'; // phpcs:ignore
			}
			echo '</ul></div>';
		}

		// Found services.
		echo '<div class="jtc-card"><h2>' . esc_html( $de ? 'Gefundene Dienste' : 'Detected services' ) . '</h2>';
		if ( empty( $scan['found'] ) ) {
			echo '<p>' . esc_html( $de ? 'Keine Drittanbieter-Dienste gefunden. Der Banner zeigt nur die notwendige Kategorie – du kannst ihn trotzdem aktivieren, damit neu hinzukommende Dienste sofort abgedeckt sind.' : 'No third-party services found. The banner only shows the essential category – keep it enabled so new services are covered immediately.' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $de ? 'Dienst' : 'Service' ) . '</th><th>' . esc_html( $de ? 'Kategorie' : 'Category' ) . '</th><th>' . esc_html( $de ? 'Gefunden in' : 'Found in' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $scan['found'] as $id => $where ) {
				$def = Services::get( $id );
				if ( ! $def ) {
					continue;
				}
				echo '<tr><td><strong>' . esc_html( $def['name'] ) . '</strong>' . ( $def['note'] ? '<br><span class="description">' . esc_html( $def['note'] ) . '</span>' : '' ) . '</td>';
				echo '<td>' . esc_html( Settings::text( 'cat_' . Services::category( $id ) ) ) . '</td>';
				echo '<td>' . esc_html( implode( ', ', array_slice( $where, 0, 6 ) ) . ( count( $where ) > 6 ? ' …' : '' ) ) . '</td>';
				echo '<td>' . ( in_array( $id, $scan['new'] ?? [], true ) ? '<span class="jtc-pill">' . esc_html( $de ? 'neu' : 'new' ) . '</span>' : '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		// Unknown hosts.
		$unknown = (array) get_option( 'jtc_unknown_hosts', [] );
		if ( $unknown ) {
			echo '<div class="jtc-card"><h2>' . esc_html( $de ? 'Unbekannte externe Quellen' : 'Unknown external sources' ) . '</h2>';
			echo '<p>' . esc_html( $de
				? 'Diese Domains sind keinem bekannten Dienst zugeordnet. Im strikten Modus werden Skripte und iFrames von dort als „Marketing“ blockiert. Ist die Quelle technisch notwendig (z. B. eigenes CDN), erlaube sie – sonst lege einen eigenen Dienst an.'
				: 'These domains are not mapped to a known service. In strict mode, scripts and iframes from them are blocked as "Marketing". If a source is essential (e.g. your own CDN), allow it – otherwise create a custom service.' ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>Host</th><th>' . esc_html( $de ? 'Typ / Seite' : 'Type / page' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $unknown as $host => $info ) {
				$types = implode( ', ', (array) ( $scan['unknown'][ $host ]['types'] ?? [] ) );
				echo '<tr><td><code>' . esc_html( $host ) . '</code></td><td>' . esc_html( trim( $types . ' ' . ( $info['path'] ?? '' ) ) ) . '</td><td class="jtc-actions">';
				echo self::action_link( 'host', [ 'host' => $host, 'do' => 'allow' ], $de ? 'Als notwendig erlauben' : 'Allow as essential', 'button button-small' ); // phpcs:ignore
				echo ' <a class="button button-small" href="' . esc_url( self::url( 'services', [ 'prefill' => $host ] ) . '#jtc-custom' ) . '">' . esc_html( $de ? 'Dienst anlegen' : 'Create service' ) . '</a> ';
				echo self::action_link( 'host', [ 'host' => $host, 'do' => 'forget' ], $de ? 'Entfernen' : 'Remove', 'button-link' ); // phpcs:ignore
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}

		// Plugins.
		echo '<div class="jtc-card"><h2>' . esc_html( $de ? 'Aktive Plugins' : 'Active plugins' ) . '</h2><table class="widefat striped"><tbody>';
		foreach ( $scan['plugins'] as $slug => $p ) {
			$notes = $p['notes'];
			if ( ! $p['known'] ) {
				$notes[] = $de ? 'Nicht in der Wissensdatenbank – wird über Inhalts- und HTML-Scan sowie den strikten Modus abgedeckt.' : 'Not in the knowledge base – covered by content/HTML scan and strict mode.';
			}
			$svc = array_map( static fn( $id ) => Services::get( $id )['name'] ?? $id, $p['services'] );
			echo '<tr><td style="width:28%"><strong>' . esc_html( $p['name'] ) . '</strong> <span class="description">' . esc_html( $p['version'] ) . '</span></td><td>';
			if ( $svc ) {
				echo '<span class="jtc-pill">' . esc_html( implode( ', ', $svc ) ) . '</span> ';
			}
			echo esc_html( implode( ' ', $notes ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		// Pages scanned.
		echo '<div class="jtc-card"><h2>' . esc_html( $de ? 'Gescannte Seiten' : 'Scanned pages' ) . '</h2><table class="widefat striped"><tbody>';
		foreach ( $scan['html'] as $url => $r ) {
			$names = array_map( static fn( $id ) => Services::get( $id )['name'] ?? $id, $r['services'] );
			echo '<tr><td><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( wp_parse_url( $url, PHP_URL_PATH ) ?: '/' ) . '</a></td><td>' .
				( $r['error'] ? '<span class="jtc-err">' . esc_html( $r['error'] ) . '</span>' : esc_html( 'HTTP ' . $r['status'] ) ) . '</td><td>' . esc_html( $names ? implode( ', ', $names ) : '–' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ---------------------------------------------------------------- services */

	private static function tab_services(): void {
		$de      = Settings::is_german();
		$state   = Services::state();
		$catalog = Services::catalog();
		$cats    = Settings::categories();
		$locked  = Settings::is_dsgvo_locked();

		if ( $locked ) {
			echo '<div class="jtc-lock-note"><strong>✓ ' . esc_html( $de ? 'DSGVO-Schutzmodus aktiv:' : 'GDPR protection lock active:' ) . '</strong> ' .
				esc_html( $de ? 'Drittanbieter-Dienste können nicht als „Notwendig“ eingestuft werden (Schutz vor versehentlicher Umgehung der Blockierung).' : 'Third-party services cannot be reclassified as "Essential" (prevents accidental blocking bypass).' ) .
				' <a href="' . esc_url( self::url( 'banner' ) ) . '">' . esc_html( $de ? 'Schutzmodus verwalten' : 'Manage lock' ) . '</a></div>';
		}

		echo '<p>' . esc_html( $de
			? 'Alle bekannten Dienste werden immer blockiert – auch ohne Scan. Aktivierte Dienste erscheinen zusätzlich im Banner, in der Cookie-Liste und in den Datenschutz-Texten. Gefundene Dienste werden automatisch aktiviert.'
			: 'All known services are always blocked, even without a scan. Enabled services also appear in the banner, the cookie list and the privacy texts. Detected services are enabled automatically.' ) . '</p>';
		echo '<p>' . self::action_link( 'reconsent', [ 'tab' => 'services' ], $de ? 'Alle Besucher erneut um Einwilligung bitten' : 'Ask all visitors for consent again' ) . ' <span class="description">' . esc_html( sprintf( $de ? 'Aktuelle Version: %d' : 'Current version: %d', (int) Settings::get( 'consent_version' ) ) ) . '</span></p>'; // phpcs:ignore

		self::post_form_open( 'save', 'services' );
		echo '<table class="widefat striped jtc-services"><thead><tr><th style="width:60px">' . esc_html( $de ? 'Aktiv' : 'On' ) . '</th><th>' . esc_html( $de ? 'Dienst' : 'Service' ) . '</th><th>' . esc_html( $de ? 'Kategorie' : 'Category' ) . '</th><th>' . esc_html( $de ? 'Quelle' : 'Source' ) . '</th></tr></thead><tbody>';
		// Enabled first, then the rest.
		uksort( $catalog, static function ( $a, $b ) use ( $state ) {
			return ( empty( $state[ $b ]['enabled'] ) ? 0 : 1 ) <=> ( empty( $state[ $a ]['enabled'] ) ? 0 : 1 );
		} );
		foreach ( $catalog as $id => $def ) {
			$st  = $state[ $id ] ?? [];
			$on  = ! empty( $st['enabled'] );
			$cat = Services::category( $id );
			$src = [];
			foreach ( (array) ( $st['sources'] ?? [] ) as $k => $v ) {
				$src[] = $k . ( $v ? ': ' . $v : '' );
			}
			echo '<tr class="' . ( $on ? 'jtc-on' : '' ) . '"><td><input type="hidden" name="jtc[svc][' . esc_attr( $id ) . '][enabled]" value="0"><input type="checkbox" name="jtc[svc][' . esc_attr( $id ) . '][enabled]" value="1" ' . checked( $on, true, false ) . '></td>';
			echo '<td><strong>' . esc_html( $def['name'] ) . '</strong>' . ( ! empty( $def['custom'] ) ? ' <span class="jtc-pill">custom</span>' : '' ) . ( ! empty( $st['stale'] ) ? ' <span class="jtc-pill jtc-pill--warn">' . esc_html( $de ? 'beim letzten Scan nicht mehr gefunden' : 'not found in last scan' ) . '</span>' : '' ) . '<br><span class="description">' . esc_html( $def['provider'] ) . ' · ' . esc_html( implode( ', ', array_slice( $def['src'], 0, 3 ) ) ) . '</span></td>';
			echo '<td><select name="jtc[svc][' . esc_attr( $id ) . '][category]">';
			foreach ( $cats as $c ) {
				$dis_opt = $locked && 'necessary' === $c && 'necessary' !== $def['category'];
				echo '<option value="' . esc_attr( $c ) . '" ' . selected( $cat, $c, false ) . ( $dis_opt ? ' disabled' : '' ) . '>' . esc_html( Settings::text( 'cat_' . $c ) . ( $dis_opt ? ' 🔒' : '' ) ) . '</option>';
			}
			echo '</select></td><td class="description">' . esc_html( implode( ' | ', $src ) ?: '–' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		submit_button();
		echo '</form>';

		// Custom services.
		$custom = (array) get_option( Services::CUSTOM, [] );
		$pre    = sanitize_text_field( wp_unslash( $_GET['prefill'] ?? '' ) ); // phpcs:ignore
		echo '<div class="jtc-card" id="jtc-custom"><h2>' . esc_html( $de ? 'Eigener Dienst' : 'Custom service' ) . '</h2>';
		if ( $custom ) {
			echo '<ul class="jtc-list">';
			foreach ( $custom as $id => $c ) {
				echo '<li>';
				self::post_form_open( 'service' );
				$del_msg = $de ? 'Eigenen Dienst wirklich löschen?' : 'Really delete this custom service?';
				echo '<strong>' . esc_html( $c['name'] ) . '</strong> – ' . esc_html( implode( ', ', (array) $c['src'] ) ) . ' <button class="button-link" name="delete" value="' . esc_attr( $id ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( $del_msg ) ) . ')">' . esc_html( $de ? 'Löschen' : 'Delete' ) . '</button></form></li>';
			}
			echo '</ul>';
		}
		self::post_form_open( 'service' );
		$f = static function ( $name, $label, $val = '', $type = 'text' ) {
			echo '<p><label><span>' . esc_html( $label ) . '</span>';
			if ( 'textarea' === $type ) {
				echo '<textarea name="custom[' . esc_attr( $name ) . ']" rows="2" class="large-text code">' . esc_textarea( $val ) . '</textarea>';
			} else {
				echo '<input type="' . esc_attr( $type ) . '" name="custom[' . esc_attr( $name ) . ']" value="' . esc_attr( $val ) . '" class="regular-text">';
			}
			echo '</label></p>';
		};
		echo '<div class="jtc-grid">';
		$f( 'name', 'Name' );
		$f( 'provider', $de ? 'Anbieter' : 'Provider' );
		$f( 'country', $de ? 'Land' : 'Country' );
		$f( 'privacy', $de ? 'Datenschutz-URL' : 'Privacy URL', '', 'url' );
		echo '<p><label><span>' . esc_html( $de ? 'Kategorie' : 'Category' ) . '</span><select name="custom[category]">';
		foreach ( $cats as $c ) {
			echo '<option value="' . esc_attr( $c ) . '" ' . selected( 'marketing', $c, false ) . '>' . esc_html( Settings::text( 'cat_' . $c ) ) . '</option>';
		}
		echo '</select></label></p>';
		$f( 'purpose', $de ? 'Zweck' : 'Purpose' );
		$f( 'src', $de ? 'URL-Muster (eins pro Zeile, z. B. widget.example.com)' : 'URL patterns (one per line, e.g. widget.example.com)', $pre, 'textarea' );
		$f( 'inline', $de ? 'Inline-Code-Signaturen (optional)' : 'Inline code signatures (optional)', '', 'textarea' );
		$f( 'cookies', $de ? 'Cookies (kommagetrennt, * erlaubt)' : 'Cookies (comma separated, * allowed)', '', 'textarea' );
		echo '<p><label><input type="checkbox" name="custom[ph]" value="1"> ' . esc_html( $de ? 'Platzhalter für iFrames anzeigen' : 'Show placeholder for iframes' ) . '</label></p>';
		echo '</div>';
		submit_button( $de ? 'Dienst hinzufügen' : 'Add service', 'secondary' );
		echo '</form></div>';
	}

	/* ---------------------------------------------------------------- banner */

	private static function tab_banner(): void {
		$s      = Settings::all();
		$de     = Settings::is_german();
		$locked = ! empty( $s['dsgvo_lock'] );
		$logo   = Elementor::site_logo();
		self::post_form_open( 'save', 'banner' );
		echo '<input type="hidden" name="jtc[dsgvo_unlock_confirmed]" id="jtc-unlock-confirmed" value="' . ( $locked ? '0' : '1' ) . '">';

		// Prominent DSGVO Compliance Lock bar at the top.
		echo '<section class="jtc-lock-bar ' . ( $locked ? 'is-locked' : 'is-unlocked' ) . '" id="jtc-lock-bar">';
		echo '<div class="jtc-lock-bar__body">';
		echo '<div class="jtc-lock-bar__head"><span class="jtc-lock-badge" id="jtc-lock-badge">' . esc_html( $locked
			? ( $de ? '✓ DSGVO-Schutzmodus aktiv' : '✓ GDPR protection lock active' )
			: ( $de ? '⚠ Schutzmodus deaktiviert' : '⚠ Protection lock disabled' ) ) . '</span><h2>' . esc_html( $de ? 'DSGVO- & TDDDG-Schutzmodus' : 'GDPR & TDDDG protection lock' ) . '</h2></div>';
		echo '<p id="jtc-lock-desc">' . esc_html( $locked
			? ( $de
				? 'Gesperrt: Einstellungen, die die DSGVO-/TDDDG-Konformität gefährden können (Modus „Aus“, strikte Blockierung, Nachweis-Protokoll, Reload nach Widerruf, GCM v2, Laufzeiten über 180 Tage / 3 Jahre), sind geschützt.'
				: 'Locked: compliance-critical settings (Off mode, strict blocking, consent logging, reload on revoke, GCM v2, excessive retention) are protected against accidental changes.' )
			: ( $de
				? 'Achtung: Der Schutzmodus ist deaktiviert. Du kannst jetzt Einstellungen ändern, die rechtlich riskant sein können. Aktiviere den Schutzmodus wieder, um konforme Werte automatisch wiederherzustellen.'
				: 'Warning: Protection lock is disabled. You can now change compliance-critical settings at your own risk. Re-enable to restore compliant defaults.' ) ) . '</p>';
		echo '</div>';
		echo '<label class="jtc-lock-switch" title="' . esc_attr( $de ? 'DSGVO-Schutzmodus umschalten' : 'Toggle GDPR protection lock' ) . '">';
		echo '<input type="checkbox" id="jtc-dsgvo-lock" name="jtc[dsgvo_lock]" value="1" ' . checked( $locked, true, false ) . '>';
		echo '<span class="jtc-lock-switch__track" aria-hidden="true"></span>';
		echo '<span class="screen-reader-text">' . esc_html( $de ? 'DSGVO-Schutzmodus' : 'GDPR protection lock' ) . '</span>';
		echo '</label>';
		echo '</section>';

		$radio = static function ( $name, $options, $cur, array $disabled_vals = [] ) {
			foreach ( $options as $v => $l ) {
				$dis = in_array( $v, $disabled_vals, true );
				$attr = 'off' === $v && 'mode' === $name ? ' data-jtc-guard-off="1"' : '';
				echo '<label class="jtc-radio' . ( $dis ? ' jtc-is-locked' : '' ) . '"' . $attr . '><input type="radio" name="jtc[' . esc_attr( $name ) . ']" value="' . esc_attr( $v ) . '" ' . checked( $cur, $v, false ) . ( $dis ? ' disabled' : '' ) . '> ' . esc_html( $l ) . ( $dis ? ' <span class="jtc-lock-pill">🔒</span>' : '' ) . '</label> ';
			}
		};
		$check = static function ( $name, $label, $cur, $desc = '', bool $guarded = false ) use ( $locked, $de ) {
			$is_dis = $guarded && $locked;
			echo '<label class="' . ( $is_dis ? 'jtc-is-locked' : '' ) . '"' . ( $guarded ? ' data-jtc-guard-check="1"' : '' ) . '><input type="checkbox" name="jtc[' . esc_attr( $name ) . ']" value="1" ' . checked( (bool) $cur, true, false ) . ( $is_dis ? ' disabled' : '' ) . '> ' . esc_html( $label );
			if ( $guarded ) {
				echo ' <span class="jtc-lock-pill" ' . ( $locked ? '' : 'hidden' ) . '>' . esc_html( $de ? '🔒 Geschützt' : '🔒 Protected' ) . '</span>';
			}
			echo '</label>';
			if ( $desc ) {
				echo '<p class="description">' . esc_html( $desc ) . '</p>';
			}
			echo '<br>';
		};
		$pages = get_pages( [ 'post_status' => 'publish' ] );
		$page_select = static function ( $name, $cur ) use ( $pages ) {
			echo '<select name="jtc[' . esc_attr( $name ) . ']"><option value="0">–</option>';
			foreach ( $pages as $p ) {
				echo '<option value="' . (int) $p->ID . '" ' . selected( (int) $cur, $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
			}
			echo '</select>';
		};

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html( $de ? 'Modus' : 'Mode' ) . '</th><td>';
		$radio( 'mode', [ 'off' => $de ? 'Aus' : 'Off', 'test' => $de ? 'Test (nur Admins)' : 'Test (admins only)', 'live' => 'Live' ], $s['mode'], $locked ? [ 'off' ] : [] );
		echo '<p class="description">' . esc_html( $de ? 'Im Testmodus siehst nur du (eingeloggt) Banner und Blockierung. Erst „Live“ schalten, wenn ein anderes Consent-Plugin deaktiviert ist.' : 'In test mode only you (logged in) see the banner and blocking. Switch live after deactivating any other consent plugin.' ) . '</p></td></tr>';

		echo '<tr><th>Layout</th><td>';
		$radio( 'layout', [ 'box' => 'Box', 'bar' => $de ? 'Leiste unten' : 'Bottom bar', 'modal' => $de ? 'Zentriert (Modal)' : 'Centered modal' ], $s['layout'] );
		echo '<br>';
		$radio( 'position', [ 'bottom-left' => $de ? 'Links' : 'Left', 'bottom-right' => $de ? 'Rechts' : 'Right' ], $s['position'] );
		echo '</td></tr>';

		echo '<tr><th>' . esc_html( $de ? 'Branding & Design' : 'Branding & design' ) . '</th><td>';
		$check( 'show_logo', $de ? 'Website-Logo im Cookie-Banner anzeigen (aus den Elementor Website-Einstellungen / Website-Identität)' : 'Show site logo in the cookie banner (pulled from Elementor Site Settings / Site Identity)', $s['show_logo'], $de ? 'Standardmäßig aktiv. Wenn kein Logo in den Website-Einstellungen hinterlegt ist, wird dieser Bereich automatisch ausgeblendet.' : 'Enabled by default. Automatically omitted when no site logo is configured in Site Settings.' );
		if ( $logo ) {
			echo '<div class="jtc-logo-preview"><img src="' . esc_url( $logo['url'] ) . '" alt="' . esc_attr( $logo['alt'] ) . '"><span>' . esc_html( $de ? '✓ Aktuelles Website-Logo erkannt' : '✓ Active site logo detected' ) . '</span></div>';
		} else {
			echo '<p class="description" style="margin:-8px 0 12px">' . esc_html( $de ? 'Aktuell kein Website-Logo hinterlegt.' : 'No site logo set yet.' ) . ' <a href="' . esc_url( admin_url( 'customize.php' ) ) . '">' . esc_html( $de ? 'Website-Identität öffnen' : 'Open Site Identity' ) . '</a></p>';
		}
		$check( 'use_elementor_kit', $de ? 'Alle Farben, Schriften & Button-Stile automatisch aus dem Elementor Standard-Kit übernehmen (empfohlen)' : 'Pull all colours, fonts & button styles automatically from the Elementor Standard Kit (recommended)', $s['use_elementor_kit'], $de ? 'Übernimmt globale Farben, Schriften, Button-Stile und Radien direkt aus den Elementor Website-Einstellungen inkl. automatischer Kontrastprüfung. Die Farbfelder unten dienen nur als Fallback, wenn diese Option deaktiviert ist.' : 'Inherits global colours, fonts, button styles and radii directly from Elementor Site Settings with automatic WCAG contrast protection. The fields below only apply when unchecked.' );
		foreach ( [ 'color_bg' => $de ? 'Hintergrund' : 'Background', 'color_text' => 'Text', 'color_heading' => $de ? 'Überschrift & Links' : 'Heading & links', 'color_primary' => $de ? 'Buttons & Akzent' : 'Buttons & accent', 'color_primary_text' => $de ? 'Button-Text' : 'Button text' ] as $k => $l ) {
			echo '<span class="jtc-colorfield"><span>' . esc_html( $l ) . '</span><input type="text" class="jtc-color" name="jtc[' . esc_attr( $k ) . ']" value="' . esc_attr( $s[ $k ] ) . '"></span>';
		}
		echo '<p><label>' . esc_html( $de ? 'Eckenradius Box' : 'Box corner radius' ) . ' <input type="number" min="0" max="32" name="jtc[radius]" value="' . (int) $s['radius'] . '" class="small-text"> px</label> &nbsp; ';
		echo '<label>' . esc_html( $de ? 'Buttons' : 'Buttons' ) . ' <input type="number" min="0" max="32" name="jtc[btn_radius]" value="' . (int) $s['btn_radius'] . '" class="small-text"> px</label></p>';
		$check( 'floating_button', $de ? 'Schwebenden Button zum erneuten Öffnen anzeigen' : 'Show floating button to reopen settings', $s['floating_button'], $de ? 'Alternativ: Link mit Ziel #jtc-settings (z. B. Elementor-Button im Footer) oder Shortcode [jtc_settings].' : 'Alternatively link to #jtc-settings (e.g. an Elementor footer button) or use [jtc_settings].' );
		echo '</td></tr>';

		echo '<tr><th>' . esc_html( $de ? 'Rechtliche Seiten' : 'Legal pages' ) . '</th><td><p>' . esc_html( $de ? 'Datenschutz' : 'Privacy' ) . ' ';
		$page_select( 'privacy_page', $s['privacy_page'] );
		echo ' &nbsp; ' . esc_html( $de ? 'Impressum' : 'Imprint' ) . ' ';
		$page_select( 'imprint_page', $s['imprint_page'] );
		echo '</p><p class="description">' . esc_html( $de ? 'Auf diesen Seiten verdeckt der Banner nie den Inhalt.' : 'The banner never covers these pages.' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html( $de ? 'Blockierung' : 'Blocking' ) . '</th><td>';
		$check( 'strict', $de ? 'Strikter Modus: alle unbekannten externen Skripte & iFrames blockieren' : 'Strict mode: block all unknown external scripts & iframes', $s['strict'], $de ? 'Empfohlen. Ausnahmen unten eintragen.' : 'Recommended. Add exceptions below.', true );
		echo '<p><label>' . esc_html( $de ? 'Erlaubte Hosts (notwendig, nie blockiert)' : 'Allowed hosts (essential, never blocked)' ) . '<br><textarea name="jtc[allow_hosts]" rows="3" class="large-text code" placeholder="cdn.example.com">' . esc_textarea( $s['allow_hosts'] ) . '</textarea></label></p>';
		$font_desc = 'remote' === Elementor::google_fonts_status()
			? ( $de ? '⚠ Elementor lädt aktuell externe Google Fonts! Am besten unter Übersicht & Scan per Klick auf lokal umstellen.' : '⚠ Elementor currently loads external Google Fonts! Switch them to local under Dashboard & scan.' )
			: ( $de ? 'Besser: Fonts lokal hosten. Dann ist diese Option unnötig.' : 'Better: host fonts locally, then this is unnecessary.' );
		$check( 'block_google_fonts', $de ? 'Extern geladene Google Fonts bis zur Einwilligung blockieren' : 'Block externally loaded Google Fonts until consent', $s['block_google_fonts'], $font_desc );
		$check( 'disable_emojis', $de ? 'WordPress-Emoji-Skript entfernen' : 'Remove WordPress emoji script', $s['disable_emojis'] );
		$check( 'gcm', 'Google Consent Mode v2', $s['gcm'], $de ? 'Setzt Standardwerte „denied“ und aktualisiert sie nach der Auswahl. Google-Tags bleiben trotzdem bis zur Einwilligung blockiert.' : 'Sets "denied" defaults and updates them after the choice. Google tags still stay blocked until consent.', true );
		$check( 'reload_on_revoke', $de ? 'Seite nach Widerruf neu laden (stoppt bereits geladene Skripte)' : 'Reload page after withdrawal (stops scripts already running)', $s['reload_on_revoke'], '', true );
		echo '</td></tr>';

		echo '<tr><th>' . esc_html( $de ? 'Speicherdauer' : 'Retention' ) . '</th><td>';
		echo '<p><label>' . esc_html( $de ? 'Einwilligung gültig für' : 'Consent valid for' ) . ' <input type="number" id="jtc-cookie-days" min="1" max="' . ( $locked ? (int) Settings::DSGVO_MAX_COOKIE : 395 ) . '" name="jtc[cookie_days]" value="' . (int) $s['cookie_days'] . '" class="small-text"> ' . esc_html( $de ? 'Tage' : 'days' ) . '</label> <span class="jtc-lock-pill" id="jtc-cookie-pill" ' . ( $locked ? '' : 'hidden' ) . '>' . esc_html( sprintf( $de ? '🔒 Max. %d Tage' : '🔒 Max %d days', Settings::DSGVO_MAX_COOKIE ) ) . '</span></p>';
		$check( 'log', $de ? 'Einwilligungen protokollieren (Nachweis nach Art. 7 Abs. 1 DSGVO, ohne IP)' : 'Log consents (proof under Art. 7 (1) GDPR, no IP)', $s['log'], '', true );
		echo '<p><label>' . esc_html( $de ? 'Protokolle löschen nach' : 'Delete logs after' ) . ' <input type="number" id="jtc-log-days" min="' . ( $locked ? (int) Settings::DSGVO_MIN_LOG_DAYS : 30 ) . '" max="' . ( $locked ? (int) Settings::DSGVO_MAX_LOG_DAYS : 3650 ) . '" name="jtc[log_days]" value="' . (int) $s['log_days'] . '" class="small-text"> ' . esc_html( $de ? 'Tagen' : 'days' ) . '</label> <span class="jtc-lock-pill" id="jtc-log-pill" ' . ( $locked ? '' : 'hidden' ) . '>' . esc_html( sprintf( $de ? '🔒 %d–%d Tage' : '🔒 %d–%d days', Settings::DSGVO_MIN_LOG_DAYS, Settings::DSGVO_MAX_LOG_DAYS ) ) . '</span></p>';
		echo '</td></tr>';

		echo '<tr><th>' . esc_html( $de ? 'Texte' : 'Texts' ) . '</th><td><div class="jtc-texts">';
		foreach ( $s['texts'] as $k => $v ) {
			$long = strlen( $v ) > 70;
			echo '<label><code>' . esc_html( $k ) . '</code>';
			if ( $long ) {
				echo '<textarea name="jtc[texts][' . esc_attr( $k ) . ']" rows="3" class="large-text">' . esc_textarea( $v ) . '</textarea>';
			} else {
				echo '<input type="text" name="jtc[texts][' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '" class="large-text">';
			}
			echo '</label>';
		}
		echo '</div><p class="description">' . esc_html( $de ? 'Platzhalter: {privacy} = Link zur Datenschutzerklärung, {service}/{provider} in Platzhaltertexten.' : 'Tokens: {privacy} = privacy policy link, {service}/{provider} in placeholder texts.' ) . '</p></td></tr>';
		echo '</table>';
		submit_button();
		echo '</form>';

		// Confirmation dialog before disabling DSGVO protection lock.
		echo '<dialog id="jtc-unlock-modal" class="jtc-modal" aria-labelledby="jtc-unlock-title">';
		echo '<div class="jtc-modal__box">';
		echo '<h2 id="jtc-unlock-title">' . esc_html( $de ? '⚠ DSGVO-Schutzmodus wirklich deaktivieren?' : '⚠ Disable GDPR protection lock?' ) . '</h2>';
		echo '<p>' . esc_html( $de ? 'Wenn du den Schutzmodus ausschaltest, lassen sich Einstellungen ändern, die gegen die DSGVO oder das TDDDG verstoßen können:' : 'Disabling the protection lock allows changing settings that can break GDPR / TDDDG compliance:' ) . '</p>';
		echo '<ul class="jtc-modal__list">';
		echo '<li>' . esc_html( $de ? 'Komplettes Abschalten der Blockierung (Modus „Aus“) oder des strikten Modus' : 'Turning off blocking ("Off" mode) or strict mode' ) . '</li>';
		echo '<li>' . esc_html( $de ? 'Abschalten des Einwilligungs-Nachweises (Art. 7 Abs. 1 DSGVO) oder des Reloads nach Widerruf (Art. 7 Abs. 3 DSGVO)' : 'Disabling consent proof logging (Art. 7(1) GDPR) or reload on withdrawal (Art. 7(3) GDPR)' ) . '</li>';
		echo '<li>' . esc_html( $de ? 'Zu lange Cookie- oder Protokoll-Laufzeiten (> 180 Tage bzw. > 3 Jahre) oder Einstufung von Trackern als „Notwendig“' : 'Excessive cookie/log lifetimes (> 180 days / > 3 years) or classifying trackers as "Essential"' ) . '</li>';
		echo '</ul>';
		echo '<p class="jtc-modal__warn">' . esc_html( $de ? 'Unsachgemäße Änderungen können Abmahnungen oder Bußgelder nach sich ziehen.' : 'Improper changes may cause legal warnings or fines.' ) . '</p>';
		echo '<label class="jtc-modal__ack"><input type="checkbox" id="jtc-unlock-ack"> <span>' . esc_html( $de ? 'Ich weiß, was ich tue, und übernehme die Verantwortung für Änderungen an DSGVO-relevanten Einstellungen.' : 'I know what I am doing and take responsibility for changes to GDPR-sensitive settings.' ) . '</span></label>';
		echo '<div class="jtc-modal__actions">';
		echo '<button type="button" class="button" id="jtc-unlock-cancel">' . esc_html( $de ? 'Abbrechen (Schutz aktiv lassen)' : 'Cancel (keep protected)' ) . '</button>';
		echo '<button type="button" class="button button-primary jtc-btn-danger" id="jtc-unlock-confirm" disabled>' . esc_html( $de ? 'Schutzmodus deaktivieren & fortfahren' : 'Disable lock & proceed' ) . '</button>';
		echo '</div></div></dialog>';

		$js_cfg = wp_json_encode( [
			'maxCookie' => Settings::DSGVO_MAX_COOKIE,
			'minLog'    => Settings::DSGVO_MIN_LOG_DAYS,
			'maxLog'    => Settings::DSGVO_MAX_LOG_DAYS,
			'badgeOn'   => $de ? '✓ DSGVO-Schutzmodus aktiv' : '✓ GDPR protection lock active',
			'badgeOff'  => $de ? '⚠ Schutzmodus deaktiviert' : '⚠ Protection lock disabled',
			'descOn'    => $de ? 'Gesperrt: Einstellungen, die die DSGVO-/TDDDG-Konformität gefährden können, sind vor versehentlicher Änderung geschützt.' : 'Locked: compliance-critical settings are protected against accidental changes.',
			'descOff'   => $de ? 'Achtung: Der Schutzmodus ist deaktiviert. Klicke unten auf „Änderungen speichern“, um die Entsperrung zu übernehmen.' : 'Warning: Protection lock is disabled. Click Save Changes below to persist.',
		] );
		echo '<script>(function(K){' .
			'var cb=document.getElementById("jtc-dsgvo-lock"),bar=document.getElementById("jtc-lock-bar"),badge=document.getElementById("jtc-lock-badge"),desc=document.getElementById("jtc-lock-desc"),' .
			'conf=document.getElementById("jtc-unlock-confirmed"),dlg=document.getElementById("jtc-unlock-modal"),ack=document.getElementById("jtc-unlock-ack"),' .
			'btnOk=document.getElementById("jtc-unlock-confirm"),btnNo=document.getElementById("jtc-unlock-cancel"),' .
			'ck=document.getElementById("jtc-cookie-days"),ckP=document.getElementById("jtc-cookie-pill"),lg=document.getElementById("jtc-log-days"),lgP=document.getElementById("jtc-log-pill");' .
			'if(!cb||!dlg)return;' .
			'function apply(locked){' .
			'bar.classList.toggle("is-locked",locked);bar.classList.toggle("is-unlocked",!locked);' .
			'badge.textContent=locked?K.badgeOn:K.badgeOff;desc.textContent=locked?K.descOn:K.descOff;' .
			'if(conf)conf.value=locked?"0":"1";' .
			'document.querySelectorAll("[data-jtc-guard-check]").forEach(function(l){var i=l.querySelector("input");if(i){if(locked)i.checked=true;i.disabled=locked;}l.classList.toggle("jtc-is-locked",locked);var p=l.querySelector(".jtc-lock-pill");if(p)p.hidden=!locked;});' .
			'var offWrap=document.querySelector("[data-jtc-guard-off]");if(offWrap){var oi=offWrap.querySelector("input");if(oi){if(locked&&oi.checked){var tr=document.querySelector("input[name=\'jtc[mode]\'][value=\'test\']");if(tr)tr.checked=true;}oi.disabled=locked;}offWrap.classList.toggle("jtc-is-locked",locked);}' .
			'if(ck){ck.max=locked?String(K.maxCookie):"395";if(locked&&parseInt(ck.value,10)>K.maxCookie)ck.value=String(K.maxCookie);if(ckP)ckP.hidden=!locked;}' .
			'if(lg){lg.min=locked?String(K.minLog):"30";lg.max=locked?String(K.maxLog):"3650";if(locked){var lv=parseInt(lg.value,10)||K.maxLog;if(lv<K.minLog)lg.value=String(K.minLog);else if(lv>K.maxLog)lg.value=String(K.maxLog);}if(lgP)lgP.hidden=!locked;}' .
			'}' .
			'cb.addEventListener("change",function(){' .
			'if(!cb.checked){cb.checked=true;ack.checked=false;btnOk.disabled=true;if(dlg.showModal)dlg.showModal();else dlg.setAttribute("open","");}' .
			'else{apply(true);}' .
			'});' .
			'ack.addEventListener("change",function(){btnOk.disabled=!ack.checked;});' .
			'btnNo.addEventListener("click",function(){if(dlg.close)dlg.close();else dlg.removeAttribute("open");});' .
			'btnOk.addEventListener("click",function(){if(!ack.checked)return;cb.checked=false;apply(false);if(dlg.close)dlg.close();else dlg.removeAttribute("open");});' .
			'})(' . $js_cfg . ');</script>';
	}

	/* ---------------------------------------------------------------- scripts */

	private static function tab_scripts(): void {
		$s  = Settings::all();
		$de = Settings::is_german();
		echo '<p>' . esc_html( $de
			? 'Code, der erst nach Einwilligung in die jeweilige Kategorie ausgeführt wird. Reines JavaScript oder komplette <script>-Tags. Wird als inaktiver Block ausgegeben und erst im Browser nach Zustimmung aktiviert.'
			: 'Code that runs only after consent to its category. Plain JavaScript or complete <script> tags. Output as an inert block and activated in the browser after consent.' ) . '</p>';
		self::post_form_open( 'save', 'scripts' );
		foreach ( $s['scripts'] as $cat => $parts ) {
			echo '<div class="jtc-card"><h2>' . esc_html( Settings::text( 'cat_' . $cat ) ) . '</h2><div class="jtc-grid2">';
			foreach ( [ 'head' => '<head>', 'footer' => 'Footer' ] as $w => $label ) {
				echo '<label><strong>' . esc_html( $label ) . '</strong><textarea name="jtc[scripts][' . esc_attr( $cat ) . '][' . esc_attr( $w ) . ']" rows="6" class="large-text code" spellcheck="false">' . esc_textarea( $parts[ $w ] ?? '' ) . '</textarea></label>';
			}
			echo '</div></div>';
		}
		submit_button();
		echo '</form>';
	}

	/* ---------------------------------------------------------------- log */

	private static function tab_log(): void {
		$de     = Settings::is_german();
		$stats  = Consent_Log::stats( 30 );
		$search = sanitize_text_field( wp_unslash( $_GET['cid'] ?? '' ) ); // phpcs:ignore
		$total  = max( 1, $stats['total'] );

		echo '<div class="jtc-stats">';
		$labels = [
			'accept_all' => $de ? 'Alle akzeptiert' : 'Accepted all',
			'reject_all' => $de ? 'Nur notwendige' : 'Essential only',
			'custom'     => $de ? 'Individuell' : 'Custom',
			'service'    => $de ? 'Einzelner Dienst' : 'Single service',
		];
		foreach ( $labels as $k => $l ) {
			$n = $stats['actions'][ $k ];
			echo '<div class="jtc-stat"><span class="jtc-stat__n">' . (int) $n . '</span><span class="jtc-stat__l">' . esc_html( $l ) . ' · ' . round( 100 * $n / $total ) . '%</span></div>';
		}
		echo '</div><p class="description">' . esc_html( $de ? 'Letzte 30 Tage.' : 'Last 30 days.' ) . '</p>';

		echo '<div class="jtc-card"><h2>' . esc_html( $de ? 'Zustimmung je Kategorie' : 'Opt-in per category' ) . '</h2>';
		foreach ( $stats['categories'] as $cat => $n ) {
			if ( 'necessary' === $cat ) {
				continue;
			}
			$pct = round( 100 * $n / $total );
			echo '<div class="jtc-bar"><span>' . esc_html( Settings::text( 'cat_' . $cat ) ) . '</span><div class="jtc-bar__track"><div class="jtc-bar__fill" style="width:' . (int) $pct . '%"></div></div><span>' . (int) $pct . '%</span></div>';
		}
		echo '</div>';

		echo '<form method="get" class="jtc-search"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="log">';
		echo '<input type="search" name="cid" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr( $de ? 'Einwilligungs-ID suchen' : 'Search consent ID' ) . '" class="regular-text"> ';
		submit_button( $de ? 'Suchen' : 'Search', 'secondary', '', false );
		echo ' ' . self::action_link( 'export', [], $de ? 'CSV exportieren' : 'Export CSV' ) . '</form>'; // phpcs:ignore

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $de ? 'Zeit (UTC)' : 'Time (UTC)' ) . '</th><th>ID</th><th>' . esc_html( $de ? 'Aktion' : 'Action' ) . '</th><th>' . esc_html( $de ? 'Kategorien' : 'Categories' ) . '</th><th>' . esc_html( $de ? 'Dienste' : 'Services' ) . '</th><th>V</th><th>URL</th></tr></thead><tbody>';
		foreach ( Consent_Log::recent( 100, $search ) as $r ) {
			echo '<tr><td>' . esc_html( $r['created_at'] ) . '</td><td><code>' . esc_html( $r['consent_id'] ) . '</code></td><td>' . esc_html( $labels[ $r['action'] ] ?? $r['action'] ) . '</td><td>' . esc_html( $r['categories'] ?: '–' ) . '</td><td><code>' . esc_html( (string) $r['services'] ) . '</code></td><td>' . (int) $r['version'] . '</td><td>' . esc_html( $r['url'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------------------------------------------------------- help */

	private static function tab_help(): void {
		$de = Settings::is_german();
		$rows = $de ? [
			[ 'Einstellungen erneut öffnen', 'Beliebiger Link oder Elementor-Button mit Ziel <code>#jtc-settings</code>, CSS-Klasse <code>jtc-open-settings</code> oder Shortcode <code>[jtc_settings label="Cookie-Einstellungen"]</code>.' ],
			[ 'Cookie-Liste (Datenschutzseite)', '<code>[jtc_cookie_list]</code> – Tabelle aller aktiven Dienste und Cookies, aktualisiert sich nach jedem Scan.' ],
			[ 'Datenschutz-Textbausteine', '<code>[jtc_privacy_texts heading="h3"]</code> – ein Abschnitt pro Dienst inkl. Rechtsgrundlage und Drittlandtransfer. Bitte juristisch prüfen.' ],
			[ 'Einwilligungsstatus', '<code>[jtc_consent_status]</code> – zeigt Einwilligungs-ID, Datum und Auswahl mit Widerrufslink.' ],
			[ 'Elementor', 'Video-Widgets (YouTube/Vimeo/Dailymotion), Google-Maps-Widgets, HTML-Widgets und eingebettete iFrames werden automatisch blockiert und erhalten einen Platzhalter. Im Editor wird nichts blockiert.' ],
			[ 'JavaScript-API', '<code>JTConsent.has("statistics")</code>, <code>JTConsent.onChange(fn)</code>, <code>JTConsent.open()</code>, Event <code>jtc:consent</code> auf <code>document</code>.' ],
			[ 'PHP-API', '<code>jtc_register_service()</code>, <code>jtc_script_tag()</code>, <code>jtc_has_consent()</code>; Filter <code>jtc_catalog</code>, <code>jtc_integrations</code>, <code>jtc_should_block</code>.' ],
		] : [
			[ 'Reopen settings', 'Any link or Elementor button pointing to <code>#jtc-settings</code>, CSS class <code>jtc-open-settings</code> or <code>[jtc_settings label="Cookie settings"]</code>.' ],
			[ 'Cookie list', '<code>[jtc_cookie_list]</code> – table of all active services and cookies, refreshed after each scan.' ],
			[ 'Privacy policy blocks', '<code>[jtc_privacy_texts heading="h3"]</code> – one section per service incl. legal basis and third-country transfer. Have it reviewed.' ],
			[ 'Consent status', '<code>[jtc_consent_status]</code> – shows consent ID, date and choice with a withdraw link.' ],
			[ 'Elementor', 'Video widgets (YouTube/Vimeo/Dailymotion), Google Maps widgets, HTML widgets and embedded iframes are blocked automatically with a placeholder. Nothing is blocked in the editor.' ],
			[ 'JavaScript API', '<code>JTConsent.has("statistics")</code>, <code>JTConsent.onChange(fn)</code>, <code>JTConsent.open()</code>, event <code>jtc:consent</code> on <code>document</code>.' ],
			[ 'PHP API', '<code>jtc_register_service()</code>, <code>jtc_script_tag()</code>, <code>jtc_has_consent()</code>; filters <code>jtc_catalog</code>, <code>jtc_integrations</code>, <code>jtc_should_block</code>.' ],
		];
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as [ $a, $b ] ) {
			echo '<tr><th style="width:240px">' . esc_html( $a ) . '</th><td>' . wp_kses( $b, [ 'code' => [] ] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
