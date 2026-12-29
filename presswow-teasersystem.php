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

\PressWOW\TeaserSystem\Generated\Plugin_Kernel::register_hooks();
\PressWOW\TeaserSystem\Generated\Plugin_Kernel::register_lifecycle_hooks( null, null );
