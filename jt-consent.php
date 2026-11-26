<?php
/**
 * Plugin Name:       JT Consent
 * Description:       Lightweight GDPR/TDDDG cookie consent: scans plugins and content, blocks third-party scripts, iframes and pixels until consent, logs consent. No upsell, no external calls.
 * Version:           1.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Jacob Tobies
 * Author URI:        https://jacobtobies.de
 * License:           GPL-2.0-or-later
 * Text Domain:       jt-consent
 */

defined( 'ABSPATH' ) || exit;

define( 'JTC_VERSION', '1.1.1' );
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

register_activation_hook( __FILE__, [ 'JTC\\Consent_Log', 'install' ] );
register_activation_hook( __FILE__, [ 'JTC\\Scanner', 'schedule' ] );
register_deactivation_hook( __FILE__, [ 'JTC\\Scanner', 'unschedule' ] );
register_deactivation_hook( __FILE__, [ 'JTC\\Consent_Log', 'unschedule' ] );

add_action( 'plugins_loaded', static function () {
	JTC\Consent_Log::init();
	JTC\Scanner::init();
	JTC\Frontend::init();
	JTC\Blocker::init();
	JTC\Elementor::init();
	JTC\Privacy::init();
	if ( is_admin() ) {
		JTC\Admin::init();
	}
} );
