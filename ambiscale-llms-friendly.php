<?php
/**
 * Plugin Name:       Ambiscale LLMs Friendly
 * Plugin URI:        https://wordpress.org/plugins/ambiscale-llms-friendly/
 * Description:       A WordPress plugin providing valuable data for LLM usage.
 * Version:           1.0.0
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Domain Path:       /languages
 * Tested up to:      6.8
 * Author:            Ambiscale
 * Author URI:        https://ambiscale.com
 * Text Domain:       ambiscale-llms-friendly
 * License:           GPL-3.0
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package Ambiscale\LlmsFriendly
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Ambiscale\LlmsFriendly;

if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ambiscale\LlmsFriendly\Core\Plugin;
use Ambiscale\LlmsFriendly\Core\RootFileRewrite;

define( 'AMBISCALE_LLMS_FRIENDLY_VERSION', '1.0.0' );
define( 'AMBISCALE_LLMS_FRIENDLY_PLUGIN_FILE', __FILE__ );
define( 'AMBISCALE_LLMS_FRIENDLY_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMBISCALE_LLMS_FRIENDLY_URL', plugin_dir_url( __FILE__ ) );

/**
 * Initializes the plugin.
 */
add_action( 'plugins_loaded', [ Plugin::class, 'init' ] );

/**
 * Activation, deactivation and unistall hooks
 */
register_activation_hook( AMBISCALE_LLMS_FRIENDLY_PLUGIN_FILE, [ Plugin::class, 'activate_plugin' ] );
register_uninstall_hook( AMBISCALE_LLMS_FRIENDLY_PLUGIN_FILE, [ Plugin::class, 'uninstall_plugin' ] );
register_deactivation_hook( AMBISCALE_LLMS_FRIENDLY_PLUGIN_FILE, [ RootFileRewrite::class, 'flush_rewrites' ] );
