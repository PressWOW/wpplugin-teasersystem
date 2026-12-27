<?php
/**
 * Isolated provider-matrix PHPUnit bootstrap.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

$wp_phpunit_dir = getenv( 'WP_TESTS_DIR' ) ?: getenv( 'WP_PHPUNIT_DIR' );
if ( ! $wp_phpunit_dir ) {
	$wp_phpunit_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
}
if ( ! is_readable( $wp_phpunit_dir . '/includes/functions.php' ) ) {
	$wp_env_config  = $wp_phpunit_dir . '/wp-tests-config.php';
	$wp_phpunit_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
	if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
		define( 'WP_TESTS_CONFIG_FILE_PATH', is_readable( $wp_env_config ) ? $wp_env_config : __DIR__ . '/wp-config.php' );
	}
}

require_once $wp_phpunit_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		$provider = (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' );
		if ( 'polylang' === $provider ) {
			add_filter( 'pll_context', static fn(): string => 'PLL_Admin' );
			require WP_PLUGIN_DIR . '/polylang/polylang.php';
		} elseif ( 'presswow-multilanguage' === $provider ) {
			require WP_PLUGIN_DIR . '/presswow-multilanguage/presswow-multilanguage.php';
		} else {
			throw new RuntimeException( 'PRESSWOW_MULTILINGUAL_PROVIDER must select one provider.' );
		}

		require dirname( __DIR__ ) . '/presswow-teasersystem.php';
	}
);

require $wp_phpunit_dir . '/includes/bootstrap.php';
