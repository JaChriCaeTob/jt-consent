<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Banner, runtime bootstrap, placeholders, script center and shortcodes.
 * All visual tokens (colours, fonts, weights, button border/radius) pull directly from the Elementor Standard Kit.
 */
final class Frontend {

	private static bool $head_printed   = false;
	private static bool $styles_printed = false;

	public static function init(): void {
		add_action( 'wp', [ __CLASS__, 'boot' ] );
		add_shortcode( 'jtc_settings', [ __CLASS__, 'sc_settings' ] );
		add_shortcode( 'jtc_cookie_list', [ __CLASS__, 'sc_cookie_list' ] );
		add_shortcode( 'jtc_consent_status', [ __CLASS__, 'sc_status' ] );

		if ( Settings::get( 'disable_emojis' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}
	}

	public static function boot(): void {
		if ( ! Blocker::should_run() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'wp_head', [ __CLASS__, 'head_fallback' ], PHP_INT_MIN );
		add_action( 'wp_head', [ __CLASS__, 'print_scripts_head' ], 99 );
		add_action( 'wp_footer', [ __CLASS__, 'print_banner' ], 5 );
		add_action( 'wp_footer', [ __CLASS__, 'print_scripts_footer' ], 99 );
	}

	public static function enqueue_styles(): void {
		if ( self::$styles_printed ) {
			return;
		}
		self::$styles_printed = true;
		wp_enqueue_style( 'jtc', JTC_URL . 'assets/css/consent.css', [], JTC_VERSION );
		wp_add_inline_style( 'jtc', self::css_vars() );
	}

	public static function enqueue(): void {
		self::enqueue_styles();
		wp_enqueue_script( 'jtc-banner', JTC_URL . 'assets/js/banner.js', [], JTC_VERSION, [ 'in_footer' => true, 'strategy' => 'defer' ] );
	}

	private static function css_vars(): string {
		$s   = Settings::all();
		$d   = Settings::defaults();
		$col = static fn( $k ) => Settings::sanitize_color( $s[ $k ] ?? '', $d[ $k ] );
		$r   = max( 0, min( 32, (int) $s['radius'] ) ) . 'px';
		$br  = max( 0, min( 32, (int) $s['btn_radius'] ) ) . 'px';

		// Default & recommended: pull all colours, typography, button styles & radii from the Elementor Standard Kit.
		if ( ! empty( $s['use_elementor_kit'] ) ) {
			$kit  = Elementor::kit_tokens();
			$b_r  = $kit['btn_radius'] ?? $br;
			$card = ( null !== $kit['btn_radius'] && preg_match( '/^(\d+(?:\.\d+)?)px$/', $kit['btn_radius'], $m ) )
				? max( 4, min( 24, (int) round( max( (float) $m[1], 6 ) ) ) ) . 'px'
				: $r;

			// Scope to body & our elements so Elementor's kit CSS custom properties (defined on body.elementor-kit-*) resolve cleanly.
			return '.jtc,.jtc-ph,.jtc-float,.jtc-cookie-list,.jtc-privacy,.jtc-status{' .
				'--jtc-bg:' . $kit['bg'] . ';' .
				'--jtc-text:' . $kit['text'] . ';' .
				'--jtc-heading:' . $kit['heading'] . ';' .
				'--jtc-primary:' . $kit['primary'] . ';' .
				'--jtc-primary-text:' . $kit['primary_text'] . ';' .
				'--jtc-radius:' . $card . ';' .
				'--jtc-btn-radius:' . $b_r . ';' .
				'--jtc-btn-border:' . (int) $kit['btn_border_px'] . 'px;' .
				'--jtc-font:' . $kit['font'] . ';' .
				'--jtc-font-weight:' . $kit['font_weight'] . ';' .
				'--jtc-heading-font:' . $kit['heading_font'] . ';' .
				'--jtc-heading-weight:' . $kit['heading_weight'] . ';' .
				'--jtc-btn-font:' . $kit['btn_font'] . ';' .
				'--jtc-btn-weight:' . $kit['btn_weight'] . ';' .
				'}';
		}

		return ':root{' .
			'--jtc-bg:' . $col( 'color_bg' ) . ';' .
			'--jtc-text:' . $col( 'color_text' ) . ';' .
			'--jtc-heading:' . $col( 'color_heading' ) . ';' .
			'--jtc-primary:' . $col( 'color_primary' ) . ';' .
			'--jtc-primary-text:' . $col( 'color_primary_text' ) . ';' .
			'--jtc-radius:' . $r . ';' .
			'--jtc-btn-radius:' . $br . ';' .
			'--jtc-btn-border:2px;' .
			'}';
	}

	/** Config + runtime. Injected right after <head> by the Blocker, or via wp_head as a fallback. */
	public static function head_markup(): string {
		if ( self::$head_printed ) {
			return '';
		}
		self::$head_printed = true;
		$s      = Settings::all();
		$config = [
			'v'      => (int) $s['consent_version'],
			'cookie' => 'jtc_consent',
			'days'   => max( 1, (int) $s['cookie_days'] ),
			'gcm'    => (bool) $s['gcm'],
			'strict' => (bool) $s['strict'],
			'reload' => (bool) $s['reload_on_revoke'],
			'allow'  => Services::allowed_hosts(),
			'cats'   => array_values( array_diff( Settings::categories(), [ 'necessary' ] ) ),
			'log'    => $s['log'] ? esc_url_raw( rest_url( 'jtc/v1/consent' ) ) : '',
			's'      => Services::client_map(),
			't'      => [
				'ph_text'      => Settings::text( 'ph_text' ),
				'ph_load'      => Settings::text( 'ph_load' ),
				'ph_always'    => Settings::text( 'ph_always' ),
				'privacy_link' => Settings::text( 'privacy_link' ),
			],
		];
		$config  = apply_filters( 'jtc_client_config', $config );
		$runtime = file_get_contents( JTC_DIR . 'assets/js/head.js' ); // phpcs:ignore
		return "\n<script data-jtc-skip id=\"jtc-config\">window.JTC_CONFIG=" . wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ";</script>\n" .
			'<script data-jtc-skip id="jtc-runtime">' . $runtime . "</script>\n";
	}

	public static function head_fallback(): void {
		if ( ! Blocker::is_buffering() ) {
			echo self::head_markup(); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/* ---------------------------------------------------------------- placeholders */

	public static function placeholder_html( string $id, string $for = '', int $w = 0, int $h = 0, string $extra_class = '' ): string {
		$def   = Services::get( $id );
		$name  = $def['name'] ?? preg_replace( '/^host:/', '', $id );
		$prov  = ( $def['provider'] ?? '' ) ?: $name;
		$text  = strtr( Settings::text( 'ph_text' ), [ '{service}' => $name, '{provider}' => $prov ] );
		$style = ( $w > 0 && $h > 0 ) ? ' style="aspect-ratio:' . $w . ' / ' . $h . ';"' : '';
		$html  = '<div class="jtc-ph ' . esc_attr( $extra_class ) . '"' . ( $for ? ' data-jtc-for="' . esc_attr( $for ) . '"' : '' ) .
			' data-jtc-service="' . esc_attr( $id ) . '" data-jtc-category="' . esc_attr( Services::category( $id ) ) . '"' . $style . '>' .
			'<div class="jtc-ph__inner"><p class="jtc-ph__text">' . esc_html( $text ) . '</p><div class="jtc-ph__actions">' .
			'<button type="button" class="jtc-btn jtc-btn--primary" data-jtc-load="' . esc_attr( $id ) . '">' . esc_html( Settings::text( 'ph_load' ) ) . '</button>';
		if ( ! str_starts_with( $id, 'host:' ) ) {
			$html .= '<button type="button" class="jtc-btn" data-jtc-always="' . esc_attr( $id ) . '">' . esc_html( strtr( Settings::text( 'ph_always' ), [ '{service}' => $name ] ) ) . '</button>';
		}
		$html .= '</div>';
		if ( ! empty( $def['privacy'] ) ) {
			$html .= '<a class="jtc-ph__link" href="' . esc_url( $def['privacy'], [ 'http', 'https' ] ) . '" target="_blank" rel="noopener nofollow">' . esc_html( Settings::text( 'privacy_link' ) ) . '</a>';
		}
		return $html . '</div></div>';
	}

	/* ---------------------------------------------------------------- script center */

	public static function print_scripts_head(): void {
		self::print_scripts( 'head' );
	}

	public static function print_scripts_footer(): void {
		self::print_scripts( 'footer' );
	}

	/**
	 * Admin-entered snippets are only ever output as inert text/plain; the runtime activates them.
	 * Supports raw JS or full <script> tags (each tag becomes its own blocked block).
	 */
	private static function print_scripts( string $where ): void {
		$scripts = (array) Settings::get( 'scripts', [] );
		foreach ( $scripts as $cat => $parts ) {
			$code = trim( (string) ( $parts[ $where ] ?? '' ) );
			if ( '' === $code || ! in_array( $cat, Settings::categories(), true ) ) {
				continue;
			}
			if ( ! preg_match( '#<script\b#i', $code ) ) {
				$code = '<script>' . $code . '</script>';
			}
			$code = preg_replace_callback(
				'#<script\b([^>]*)>(.*?)</script>#is',
				static function ( $m ) use ( $cat ) {
					$attrs = Blocker::parse_attrs( $m[1] );
					unset( $attrs['type'] );
					if ( isset( $attrs['src'] ) ) {
						$attrs['data-jtc-src'] = $attrs['src'];
						unset( $attrs['src'] );
					}
					$attrs = [ 'type' => [ 'v' => 'text/plain', 'q' => '"' ] ] + $attrs + [
						'data-jtc-category' => [ 'v' => $cat, 'q' => '"' ],
					];
					return '<script' . Blocker::build_attrs( $attrs ) . '>' . $m[2] . '</script>';
				},
				$code
			);
			echo "\n<!-- JT Consent: {$cat} -->\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- admin-provided code, inert until consent.
		}
	}

	/* ---------------------------------------------------------------- banner */

	public static function legal_page_ids(): array {
		return array_filter( [ (int) Settings::get( 'privacy_page' ), (int) Settings::get( 'imprint_page' ) ] );
	}

	/** Categories to show: those with at least one enabled service or a script-center snippet. */
	public static function visible_categories(): array {
		$cats    = [ 'necessary' => [] ];
		$scripts = (array) Settings::get( 'scripts', [] );
		foreach ( Services::enabled() as $id => $def ) {
			$cats[ $def['category'] ][ $id ] = $def;
		}
		foreach ( $scripts as $cat => $parts ) {
			if ( trim( implode( '', (array) $parts ) ) && ! isset( $cats[ $cat ] ) ) {
				$cats[ $cat ] = [];
			}
		}
		// Unclassified third-party hosts are blocked as marketing in strict mode: keep that category reachable.
		if ( Settings::get( 'strict' ) && get_option( 'jtc_unknown_hosts' ) && ! isset( $cats['marketing'] ) ) {
			$cats['marketing'] = [];
		}
		$cats = apply_filters( 'jtc_visible_categories', $cats );
		$out  = [];
		foreach ( Settings::categories() as $c ) {
			if ( isset( $cats[ $c ] ) ) {
				$out[ $c ] = $cats[ $c ];
			}
		}
		return $out;
	}

	public static function print_banner(): void {
		$s       = Settings::all();
		$link    = static fn( $id ) => ( (int) $id && 'publish' === get_post_status( (int) $id ) ) ? (string) get_permalink( (int) $id ) : '';
		$privacy = $link( $s['privacy_page'] );
		$imprint = $link( $s['imprint_page'] );
		$legal   = is_singular() && in_array( get_queried_object_id(), self::legal_page_ids(), true );
		$layout  = in_array( $s['layout'], [ 'bar', 'box', 'modal' ], true ) ? $s['layout'] : 'box';
		$pos     = 'bottom-left' === $s['position'] ? 'bottom-left' : 'bottom-right';
		$cats    = self::visible_categories();
		$de      = Settings::is_german();

		$priv_link = $privacy ? '<a href="' . esc_url( $privacy ) . '">' . esc_html( Settings::text( 'privacy' ) ) . '</a>' : esc_html( Settings::text( 'privacy' ) );
		$message   = str_replace( '{privacy}', $priv_link, esc_html( Settings::text( 'message' ) ) );
		$logo      = ! empty( $s['show_logo'] ) ? Elementor::site_logo() : null;
		$brand_html = '';
		if ( $logo ) {
			$dims = ( $logo['width'] > 0 && $logo['height'] > 0 )
				? ' width="' . (int) $logo['width'] . '" height="' . (int) $logo['height'] . '"'
				: '';
			$brand_html = '<div class="jtc__brand"><img class="jtc__logo" src="' . esc_url( $logo['url'] ) . '" alt="' . esc_attr( $logo['alt'] ) . '"' . $dims . ' decoding="async" data-jtc-skip></div>';
		}

		$classes = 'jtc jtc--' . $layout . ' jtc--' . $pos . ( $legal ? ' jtc--legal' : '' ) . ( $s['use_elementor_kit'] ? ' jtc--kit' : '' ) . ( $brand_html ? ' jtc--has-logo' : '' );
		?>
<div id="jtc" class="<?php echo esc_attr( $classes ); ?>" hidden data-jtc-skip>
	<div class="jtc__backdrop" data-jtc-backdrop></div>
	<div class="jtc__dialog" role="dialog" aria-modal="<?php echo 'modal' === $layout && ! $legal ? 'true' : 'false'; ?>" aria-labelledby="jtc-title" aria-describedby="jtc-msg" tabindex="-1">
		<section class="jtc__view jtc__view--main" data-jtc-view="main">
			<?php echo $brand_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?>
			<p class="jtc__title" id="jtc-title"><?php echo esc_html( Settings::text( 'title' ) ); ?></p>
			<p class="jtc__msg" id="jtc-msg"><?php echo wp_kses( $message, [ 'a' => [ 'href' => [] ] ] ); ?></p>
			<div class="jtc__actions">
				<button type="button" class="jtc-btn jtc-btn--primary" data-jtc-action="accept"><?php echo esc_html( Settings::text( 'accept' ) ); ?></button>
				<button type="button" class="jtc-btn jtc-btn--primary" data-jtc-action="reject"><?php echo esc_html( Settings::text( 'reject' ) ); ?></button>
				<button type="button" class="jtc-btn jtc-btn--ghost" data-jtc-action="settings"><?php echo esc_html( Settings::text( 'settings' ) ); ?></button>
			</div>
			<?php self::legal_links( $privacy, $imprint ); ?>
		</section>

		<section class="jtc__view jtc__view--settings" data-jtc-view="settings" hidden>
			<?php echo $brand_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?>
			<p class="jtc__title"><?php echo esc_html( Settings::text( 'settings_title' ) ); ?></p>
			<div class="jtc__cats">
				<?php foreach ( $cats as $cat => $services ) : ?>
					<?php $locked = 'necessary' === $cat; ?>
					<div class="jtc-cat" data-jtc-cat="<?php echo esc_attr( $cat ); ?>">
					<label class="jtc-switch jtc-cat__switch">
						<input type="checkbox" data-jtc-toggle-cat="<?php echo esc_attr( $cat ); ?>" <?php checked( $locked ); ?> <?php disabled( $locked ); ?>>
						<span class="jtc-switch__ui" aria-hidden="true"></span>
						<span class="jtc-sr"><?php echo esc_html( Settings::text( 'cat_' . $cat ) ); ?></span>
					</label>
					<details>
						<summary class="jtc-cat__head"><span class="jtc-cat__label"><?php echo esc_html( Settings::text( 'cat_' . $cat ) ); ?></span><?php if ( $services ) : ?> <span class="jtc-cat__count"><?php echo count( $services ); ?></span><?php endif; ?></summary>
						<p class="jtc-cat__desc"><?php echo esc_html( Settings::text( 'cat_' . $cat . '_d' ) ); ?></p>
						<?php if ( $locked ) : ?>
							<div class="jtc-svc">
								<div class="jtc-svc__head"><strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong></div>
								<p class="jtc-svc__meta"><?php echo esc_html( $de ? 'Speichert Ihre Einwilligung.' : 'Stores your consent.' ); ?> <?php echo esc_html( Settings::text( 'cookies' ) ); ?>: <code>jtc_consent</code> (<?php echo (int) $s['cookie_days']; ?> <?php echo esc_html( $de ? 'Tage' : 'days' ); ?>)</p>
							</div>
						<?php endif; ?>
						<?php foreach ( $services as $id => $def ) : ?>
							<div class="jtc-svc">
								<div class="jtc-svc__head">
									<strong><?php echo esc_html( $def['name'] ); ?></strong>
									<?php if ( ! $locked ) : ?>
										<label class="jtc-switch jtc-switch--sm">
											<input type="checkbox" data-jtc-toggle-svc="<?php echo esc_attr( $id ); ?>" data-jtc-svc-cat="<?php echo esc_attr( $cat ); ?>">
											<span class="jtc-switch__ui" aria-hidden="true"></span>
											<span class="jtc-sr"><?php echo esc_html( $def['name'] ); ?></span>
										</label>
									<?php endif; ?>
								</div>
								<p class="jtc-svc__meta">
									<?php echo esc_html( $de || ! $def['purpose_en'] ? $def['purpose'] : $def['purpose_en'] ); ?><br>
									<?php echo esc_html( Settings::text( 'provider' ) ); ?>: <?php echo esc_html( trim( $def['provider'] . ( $def['country'] ? ' (' . $def['country'] . ')' : '' ) ) ); ?><br>
									<?php echo esc_html( Settings::text( 'cookies' ) ); ?>: <?php echo $def['cookies'] ? '<code>' . esc_html( implode( ', ', $def['cookies'] ) ) . '</code>' : esc_html( Settings::text( 'none' ) ); ?>
									<?php if ( $def['privacy'] ) : ?>
										<br><a href="<?php echo esc_url( $def['privacy'], [ 'http', 'https' ] ); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html( Settings::text( 'privacy_link' ) ); ?></a>
									<?php endif; ?>
								</p>
							</div>
						<?php endforeach; ?>
					</details>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="jtc__actions">
				<button type="button" class="jtc-btn jtc-btn--primary" data-jtc-action="save"><?php echo esc_html( Settings::text( 'save' ) ); ?></button>
				<button type="button" class="jtc-btn jtc-btn--primary" data-jtc-action="accept"><?php echo esc_html( Settings::text( 'accept' ) ); ?></button>
				<button type="button" class="jtc-btn jtc-btn--ghost" data-jtc-action="back"><?php echo esc_html( Settings::text( 'back' ) ); ?></button>
			</div>
			<?php self::legal_links( $privacy, $imprint ); ?>
		</section>
	</div>
</div>
<?php if ( $s['floating_button'] ) : ?>
<button type="button" id="jtc-float" class="jtc-float jtc-float--<?php echo esc_attr( $pos ); ?>" hidden aria-label="<?php echo esc_attr( Settings::text( 'float_label' ) ); ?>" title="<?php echo esc_attr( Settings::text( 'float_label' ) ); ?>" data-jtc-skip>
	<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5Zm-4.5 9a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3Zm3 5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3Zm6-1a1 1 0 1 1 0 2 1 1 0 0 1 0-2ZM9 6.5a1 1 0 1 1 0 2 1 1 0 0 1 0-2Z"/></svg>
</button>
<?php endif; ?>
		<?php
	}

	private static function legal_links( string $privacy, string $imprint ): void {
		if ( ! $privacy && ! $imprint ) {
			return;
		}
		echo '<p class="jtc__legal">';
		if ( $privacy ) {
			echo '<a href="' . esc_url( $privacy ) . '">' . esc_html( ucfirst( Settings::text( 'privacy' ) ) ) . '</a>';
		}
		if ( $imprint ) {
			echo ( $privacy ? ' · ' : '' ) . '<a href="' . esc_url( $imprint ) . '">' . esc_html( Settings::text( 'imprint' ) ) . '</a>';
		}
		echo '</p>';
	}

	/* ---------------------------------------------------------------- shortcodes */

	public static function sc_settings( $atts ): string {
		$a = shortcode_atts( [ 'label' => Settings::text( 'float_label' ), 'class' => '' ], $atts );
		return '<a href="#jtc-settings" class="jtc-open-settings ' . esc_attr( $a['class'] ) . '">' . esc_html( $a['label'] ) . '</a>';
	}

	public static function sc_status(): string {
		self::enqueue_styles();
		$de = Settings::is_german();
		return '<div class="jtc-status" data-jtc-status>' .
			'<p>' . esc_html( $de ? 'Ihre Einwilligungs-ID:' : 'Your consent ID:' ) . ' <code data-jtc-status-id>–</code><br>' .
			esc_html( $de ? 'Erteilt am:' : 'Given on:' ) . ' <span data-jtc-status-date>–</span><br>' .
			esc_html( $de ? 'Erlaubt:' : 'Allowed:' ) . ' <span data-jtc-status-cats>–</span></p>' .
			'<p><a href="#jtc-settings" class="jtc-open-settings">' . esc_html( $de ? 'Einwilligung ändern oder widerrufen' : 'Change or withdraw consent' ) . '</a></p></div>';
	}

	public static function sc_cookie_list(): string {
		self::enqueue_styles();
		$de   = Settings::is_german();
		$html = '<div class="jtc-cookie-list">';
		foreach ( self::visible_categories() as $cat => $services ) {
			$html .= '<h3>' . esc_html( Settings::text( 'cat_' . $cat ) ) . '</h3><p>' . esc_html( Settings::text( 'cat_' . $cat . '_d' ) ) . '</p>';
			$html .= '<table><thead><tr><th>' . esc_html( $de ? 'Dienst' : 'Service' ) . '</th><th>' . esc_html( Settings::text( 'provider' ) ) . '</th><th>' . esc_html( $de ? 'Zweck' : 'Purpose' ) . '</th><th>' . esc_html( Settings::text( 'cookies' ) ) . '</th></tr></thead><tbody>';
			if ( 'necessary' === $cat ) {
				$html .= '<tr><td>' . esc_html( get_bloginfo( 'name' ) ) . '</td><td>' . esc_html( $de ? 'Betreiber dieser Website' : 'Site operator' ) . '</td><td>' . esc_html( $de ? 'Speicherung der Einwilligung' : 'Stores consent' ) . '</td><td><code>jtc_consent</code> (' . (int) Settings::get( 'cookie_days' ) . ' ' . esc_html( $de ? 'Tage' : 'days' ) . ')</td></tr>';
			}
			foreach ( $services as $def ) {
				$prov  = esc_html( trim( $def['provider'] . ( $def['country'] ? ' (' . $def['country'] . ')' : '' ) ) );
				$prov .= $def['privacy'] ? '<br><a href="' . esc_url( $def['privacy'], [ 'http', 'https' ] ) . '" target="_blank" rel="noopener nofollow">' . esc_html( Settings::text( 'privacy_link' ) ) . '</a>' : '';
				$html .= '<tr><td>' . esc_html( $def['name'] ) . '</td><td>' . $prov . '</td><td>' . esc_html( $de || ! $def['purpose_en'] ? $def['purpose'] : $def['purpose_en'] ) . '</td><td>' . ( $def['cookies'] ? '<code>' . esc_html( implode( ', ', $def['cookies'] ) ) . '</code>' : esc_html( Settings::text( 'none' ) ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html . '</div>';
	}
}
