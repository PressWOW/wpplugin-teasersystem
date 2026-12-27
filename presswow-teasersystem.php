<?php
/**
 * Plugin Name: PressWOW Teaser System
 * Plugin URI: https://presswow.com/teasersystem
 * Description: Create reusable Gutenberg teaser templates for centrally managed teaser output.
 * Version: 4.1.0
 * Requires at least: 7.2
 * Requires PHP: 8.5
 * Author: PressWOW
 * Author URI: https://presswow.com
 * Update URI: https://console.presswow.com/plugins/presswow-teasersystem
 * License: MIT
 * Copyright: Copyright (c) 2026 Stefanie Hetjens
 * Text Domain: presswow-teasersystem
 * Domain Path: /languages
 *
 * @package PressWOW\TeaserSystem
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PWTS_VERSION', '4.1.0' );
define( 'PWTS_FILE', __FILE__ );
define( 'PWTS_PATH', plugin_dir_path( __FILE__ ) );
define( 'PWTS_URL', plugin_dir_url( __FILE__ ) );
define( 'PWTS_BASENAME', plugin_basename( __FILE__ ) );

require_once PWTS_PATH . 'src/Generated/Plugin_Kernel.php';

/**
 * Check plugin requirements.
 *
 * @return bool True when requirements are met.
 */
function pwts_check_requirements(): bool {
	return \PressWOW\TeaserSystem\Generated\Plugin_Kernel::check_requirements();
}

/**
 * Load Composer autoloader.
 *
 * @return bool True when autoloader exists and was loaded.
 */
function pwts_load_autoloader(): bool {
	return \PressWOW\TeaserSystem\Generated\Plugin_Kernel::load_autoloader();
}

/**
 * Initialize plugin.
 *
 * @return void
 */
function pwts_init(): void {
	\PressWOW\TeaserSystem\Generated\Plugin_Kernel::boot();
}
add_action( 'plugins_loaded', 'pwts_init', 0 );

/**
 * Initialize the generated PressWOW Console update client.
 *
 * @return void
 */
function pwts_init_update_checker(): void {
	\PressWOW\TeaserSystem\Generated\Plugin_Kernel::init_update_checker();
}
add_action( 'init', 'pwts_init_update_checker' );

/**
 * Plugin activation.
 *
 * @return void
 */
function pwts_activate(): void {
	flush_rewrite_rules();
}

/**
 * Plugin deactivation.
 *
 * @return void
 */
function pwts_deactivate(): void {
	flush_rewrite_rules();
}

\PressWOW\TeaserSystem\Generated\Plugin_Kernel::register_lifecycle_hooks( 'pwts_activate', 'pwts_deactivate' );
