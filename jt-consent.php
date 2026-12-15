<?php
/**
 * Plugin Name:       JT Consent
 * Description:       Lightweight GDPR/TDDDG cookie consent built for Elementor & WordPress: scans plugins and content, blocks third-party scripts, iframes and pixels until consent, logs consent, includes Site Logo branding & DSGVO compliance lock, and pulls all styling from the Elementor Standard Kit.
 * Version:           1.3.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Jacob Tobies
 * Author URI:        https://jacobtobies.de
 * License:           GPL-2.0-or-later
 * Text Domain:       jt-consent
 */

defined( 'ABSPATH' ) || exit;

// Coexistence guard: never load twice if both JT Suite (AIO) and standalone JT Consent are active.
if ( defined( 'JTC_VERSION' ) ) {
	return;
}

define( 'JTC_VERSION', '1.3.0' );
define( 'JTC_FILE', __FILE__ );
define( 'JTC_DIR', plugin_dir_path( __FILE__ ) );
define( 'JTC_URL', plugin_dir_url( __FILE__ ) );

require_once JTC_DIR . 'includes/class-settings.php';
require_once JTC_DIR . 'includes/class-services.php';
require_once JTC_DIR . 'includes/class-integrations.php';
require_once JTC_DIR . 'includes/class-scanner.php';
require_once JTC_DIR . 'includes/class-blocker.php';
require_once JTC_DIR . 'includes/class-frontend.php';
require_once JTC_DIR . 'includes/class-consent-log.php';
require_once JTC_DIR . 'includes/class-elementor.php';
require_once JTC_DIR . 'includes/class-privacy.php';
require_once JTC_DIR . 'includes/functions.php';

if ( is_admin() ) {
	require_once JTC_DIR . 'includes/class-admin.php';
	require_once JTC_DIR . 'includes/jt-menu-order.php';
}

if ( ! defined( 'JTS_AIO' ) ) {
	register_activation_hook( __FILE__, [ 'JTC\\Consent_Log', 'install' ] );
	register_activation_hook( __FILE__, [ 'JTC\\Scanner', 'schedule' ] );
	register_deactivation_hook( __FILE__, [ 'JTC\\Scanner', 'unschedule' ] );
	register_deactivation_hook( __FILE__, [ 'JTC\\Consent_Log', 'unschedule' ] );
}

$jtc_boot = static function (): void {
	JTC\Integrations::init_compat();
	JTC\Consent_Log::init();
	JTC\Scanner::init();
	JTC\Frontend::init();
	JTC\Blocker::init();
	JTC\Elementor::init();
	JTC\Privacy::init();
	if ( is_admin() ) {
		JTC\Admin::init();
	}
};

if ( did_action( 'plugins_loaded' ) ) {
	$jtc_boot();
} else {
	add_action( 'plugins_loaded', $jtc_boot );
}
