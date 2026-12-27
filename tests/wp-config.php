<?php
/**
 * WordPress test configuration for PressWOW Teaser System.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

$container_core_dir = '/var/www/html';
$in_wp_env          = is_dir( $container_core_dir . '/wp-includes' );

$db_name     = getenv( 'WP_TESTS_DB_NAME' ) ?: getenv( 'WORDPRESS_DB_NAME' ) ?: 'wordpress_test';
$db_user     = getenv( 'WP_TESTS_DB_USER' ) ?: getenv( 'WORDPRESS_DB_USER' ) ?: 'root';
$db_password = getenv( 'WP_TESTS_DB_PASSWORD' ) ?: getenv( 'WORDPRESS_DB_PASSWORD' ) ?: 'password';
$db_host     = getenv( 'WP_TESTS_DB_HOST' ) ?: getenv( 'WORDPRESS_DB_HOST' ) ?: ( $in_wp_env ? 'mysql' : '127.0.0.1' );

define( 'DB_NAME', $db_name );
define( 'DB_USER', $db_user );
define( 'DB_PASSWORD', $db_password );
define( 'DB_HOST', $db_host );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY', 'test-auth-key' );
define( 'SECURE_AUTH_KEY', 'test-secure-auth-key' );
define( 'LOGGED_IN_KEY', 'test-logged-in-key' );
define( 'NONCE_KEY', 'test-nonce-key' );
define( 'AUTH_SALT', 'test-auth-salt' );
define( 'SECURE_AUTH_SALT', 'test-secure-auth-salt' );
define( 'LOGGED_IN_SALT', 'test-logged-in-salt' );
define( 'NONCE_SALT', 'test-nonce-salt' );

$table_prefix = getenv( 'WP_PHPUNIT__TABLE_PREFIX' ) ?: 'wptests_';

define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'PressWOW Teaser System Tests' );
define( 'WP_PHP_BINARY', PHP_BINARY );

$wp_core_dir = getenv( 'WP_CORE_DIR' ) ?: ( $in_wp_env ? $container_core_dir : sys_get_temp_dir() . '/wordpress' );
define( 'ABSPATH', rtrim( $wp_core_dir, '/\\' ) . '/' );
