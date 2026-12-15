<?php
namespace JTC;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy-policy building blocks generated from the services actually in use.
 * [jtc_privacy_texts] renders one section per enabled service; it updates itself after every scan.
 * Text is a starting point, not legal advice.
 */
final class Privacy {

	public static function init(): void {
		add_shortcode( 'jtc_privacy_texts', [ __CLASS__, 'shortcode' ] );
		add_action( 'admin_init', [ __CLASS__, 'suggest' ] );
	}

	/** Shows up under Settings > Privacy > Policy guide. */
	public static function suggest(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'JT Consent', self::render( 'h3' ) );
		}
	}

	public static function shortcode( $atts ): string {
		Frontend::enqueue_styles();
		$a = shortcode_atts( [ 'heading' => 'h3' ], $atts );
		return '<div class="jtc-privacy">' . self::render( in_array( $a['heading'], [ 'h2', 'h3', 'h4' ], true ) ? $a['heading'] : 'h3' ) . '</div>';
	}

	private static function legal_basis( string $cat, bool $de ): string {
		if ( 'necessary' === $cat ) {
			return $de
				? 'Rechtsgrundlage ist Art. 6 Abs. 1 lit. b bzw. f DSGVO; der Zugriff auf Ihr Endgerät ist nach § 25 Abs. 2 Nr. 2 TDDDG unbedingt erforderlich.'
				: 'Legal basis: Art. 6 (1) (b) or (f) GDPR; access to your device is strictly necessary (Section 25 (2) no. 2 TDDDG).';
		}
		return $de
			? 'Rechtsgrundlage ist Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO, § 25 Abs. 1 TDDDG). Sie können die Einwilligung jederzeit über die Cookie-Einstellungen mit Wirkung für die Zukunft widerrufen.'
			: 'Legal basis: your consent (Art. 6 (1) (a) GDPR, Section 25 (1) TDDDG). You can withdraw consent at any time via the cookie settings with effect for the future.';
	}

	private static function third_country( string $country, bool $de ): string {
		if ( ! preg_match( '/\b(USA|CN|NZ|UK)\b/', $country ) ) {
			return '';
		}
		return $de
			? ' Eine Übermittlung in Drittländer (' . $country . ') ist möglich. Für die USA stützt sich diese, soweit der Anbieter zertifiziert ist, auf den Angemessenheitsbeschluss zum EU-US Data Privacy Framework, ansonsten auf Standardvertragsklauseln.'
			: ' Data may be transferred to third countries (' . $country . '). For the USA this relies on the EU-US Data Privacy Framework where the provider is certified, otherwise on standard contractual clauses.';
	}

	public static function render( string $h = 'h3' ): string {
		$de   = Settings::is_german();
		$html = '';

		$html .= "<{$h}>" . esc_html( $de ? 'Einwilligungsverwaltung (Cookie-Banner)' : 'Consent management (cookie banner)' ) . "</{$h}>";
		$has_log = (bool) Settings::get( 'log' );
		if ( $has_log ) {
			$html .= '<p>' . esc_html( $de
				? 'Wir verwenden ein selbst betriebenes Einwilligungstool. Es speichert Ihre Auswahl im Cookie „jtc_consent“ (Laufzeit ' . (int) Settings::get( 'cookie_days' ) . ' Tage) und – als Nachweis nach Art. 7 Abs. 1 DSGVO – eine zufällige Einwilligungs-ID, die getroffene Auswahl, die Version der Einstellungen und den Zeitpunkt auf unserem Server. IP-Adressen werden dabei nicht gespeichert. Die Protokolle werden nach ' . (int) Settings::get( 'log_days' ) . ' Tagen gelöscht. Daten an Dritte werden nicht übermittelt.'
				: 'We use a self-hosted consent tool. It stores your choice in the "jtc_consent" cookie (' . (int) Settings::get( 'cookie_days' ) . ' days) and, as proof under Art. 7 (1) GDPR, a random consent ID, your choice, the settings version and a timestamp on our server. No IP addresses are stored. Logs are deleted after ' . (int) Settings::get( 'log_days' ) . ' days. No data is shared with third parties.' ) . '</p>';
		} else {
			$html .= '<p>' . esc_html( $de
				? 'Wir verwenden ein selbst betriebenes Einwilligungstool. Es speichert Ihre Auswahl lokal im Cookie „jtc_consent“ (Laufzeit ' . (int) Settings::get( 'cookie_days' ) . ' Tage). Daten an Dritte werden nicht übermittelt.'
				: 'We use a self-hosted consent tool. It stores your choice locally in the "jtc_consent" cookie (' . (int) Settings::get( 'cookie_days' ) . ' days). No data is shared with third parties.' ) . '</p>';
		}
		$html .= '<p>' . esc_html( self::legal_basis( 'necessary', $de ) ) . '</p>';

		foreach ( Services::enabled() as $def ) {
			$purpose = $de || ! $def['purpose_en'] ? $def['purpose'] : $def['purpose_en'];
			$html   .= "<{$h}>" . esc_html( $def['name'] ) . "</{$h}>";
			$html   .= '<p>' . esc_html( ( $de ? 'Wir nutzen ' : 'We use ' ) . $def['name'] . ( $def['provider'] ? ( $de ? ' des Anbieters ' : ' by ' ) . $def['provider'] : '' ) . '. ' . $purpose . ' ' .
				( $de ? 'Dabei werden u. a. Ihre IP-Adresse und technische Informationen zu Ihrem Browser verarbeitet.' : 'This processes, among other things, your IP address and technical information about your browser.' ) .
				self::third_country( $def['country'], $de ) ) . '</p>';
			if ( $def['cookies'] ) {
				$html .= '<p>' . esc_html( ( $de ? 'Eingesetzte Cookies: ' : 'Cookies used: ' ) . implode( ', ', $def['cookies'] ) ) . '</p>';
			}
			$html .= '<p>' . esc_html( self::legal_basis( Services::category( $def['id'] ), $de ) );
			if ( $def['privacy'] ) {
				$html .= ' ' . esc_html( $de ? 'Weitere Informationen:' : 'More information:' ) . ' <a href="' . esc_url( $def['privacy'] ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $def['privacy'] ) . '</a>';
			}
			$html .= '</p>';
		}
		return apply_filters( 'jtc_privacy_html', $html, $h );
	}
}
