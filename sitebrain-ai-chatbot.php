<?php
/**
 * Plugin Name:       SiteBrain AI Chatbot
 * Plugin URI:        https://wordpress.org/plugins/sitebrain-ai-chatbot/
 * Description:       AI chatbot that learns your website and answers visitors 24/7. Sign up, create the chatbot and add it to your site without leaving wp-admin.
 * Version:           0.1.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Solution Simplify
 * Author URI:        https://sitebrain.io.vn/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sitebrain-ai-chatbot
 *
 * @package SiteBrain_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SITEBRAIN_VERSION', '0.1.2' );
define( 'SITEBRAIN_FILE', __FILE__ );
define( 'SITEBRAIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITEBRAIN_URL', plugin_dir_url( __FILE__ ) );

// The SiteBrain service. Tests may point the plugin at another server with
// define( 'SITEBRAIN_SERVICE_URL', 'http://127.0.0.1:8787' ); in wp-config.php.
if ( ! defined( 'SITEBRAIN_SERVICE_URL' ) ) {
	define( 'SITEBRAIN_SERVICE_URL', 'https://sitebrain.io.vn' );
}

require_once SITEBRAIN_DIR . 'includes/class-sitebrain-options.php';
require_once SITEBRAIN_DIR . 'includes/class-sitebrain-api.php';
require_once SITEBRAIN_DIR . 'includes/class-sitebrain-widget.php';
require_once SITEBRAIN_DIR . 'includes/class-sitebrain-content.php';

// Translations come from the language packs of translate.wordpress.org, which WordPress (>= 4.6) loads by itself
// for the text domain sitebrain-ai-chatbot: the plugin ships no translation files and loads none itself.

SiteBrain_Widget::init();
SiteBrain_Content::init(); // Posts are also published through the REST API and WP-Cron, not only in wp-admin.

if ( is_admin() ) {
	require_once SITEBRAIN_DIR . 'includes/class-sitebrain-admin.php';
	require_once SITEBRAIN_DIR . 'includes/class-sitebrain-screens.php';
	require_once SITEBRAIN_DIR . 'includes/class-sitebrain-billing.php';
	SiteBrain_Admin::init();
}

// No re-learning left planned when the plugin is turned off.
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'sitebrain_recrawl' );
	}
);
