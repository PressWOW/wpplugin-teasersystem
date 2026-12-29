<?php
/**
 * Plugin-specific boot smoke, audience isolation, release-config, and uninstall tests.
 *
 * Shared Plugin_Kernel and Console_Update_Client contracts are verified centrally
 * in workspace root `scripts/tests/plugin-kernel-test.php`.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	public function test_release_config_excludes_plugin_specific_non_runtime_files(): void {
		$config     = require dirname( __DIR__, 3 ) . '/bin/build-config.php';
		$exclusions = $config['extra_release_exclusions'] ?? array();

		self::assertIsArray( $config );
		self::assertIsArray( $exclusions );

		foreach ( array( 'phpunit-multilanguage.xml.dist', '.wp-env.test.json' ) as $file ) {
			$matched = array_filter( $exclusions, static fn( mixed $pattern ): bool => is_string( $pattern ) && fnmatch( $pattern, $file ) );
			self::assertNotEmpty( $matched, sprintf( 'Release exclusions must match %s.', $file ) );
		}
	}

	public function test_entry_file_wires_constants_audience_isolation_and_idempotent_init(): void {
		$plugin_dir = var_export( dirname( __DIR__, 3 ), true );
		$probe      = <<<PHP
declare( strict_types=1 );
define( 'ABSPATH', {$plugin_dir} . '/' );
\$wp_version = '7.2';
\$GLOBALS['actions'] = array();
\$GLOBALS['filters'] = array();
\$GLOBALS['lifecycle'] = 0;
\$GLOBALS['textdomain_calls'] = 0;
\$GLOBALS['rest_routes'] = array();
class WP_REST_Controller {}
class WP_REST_Server { public const READABLE = 'GET'; public const CREATABLE = 'POST'; }
function is_admin(): bool { return false; }
function plugin_dir_path( string \$f ): string { return dirname( \$f ) . '/'; }
function plugin_dir_url( string \$f ): string { return 'https://example.test/wp-content/plugins/presswow-teasersystem/'; }
function plugin_basename( string \$f ): string { return 'presswow-teasersystem/' . basename( \$f ); }
function add_action( string \$h, callable \$cb, int \$p = 10, int \$a = 1 ): void { \$GLOBALS['actions'][ \$h ][] = array( \$cb, \$p, \$a ); }
function add_filter( string \$h, callable \$cb, int \$p = 10, int \$a = 1 ): void { \$GLOBALS['filters'][ \$h ][] = array( \$cb, \$p, \$a ); }
function register_activation_hook( string \$f, callable \$cb ): void { ++\$GLOBALS['lifecycle']; }
function register_deactivation_hook( string \$f, callable \$cb ): void { ++\$GLOBALS['lifecycle']; }
function register_rest_route( string \$ns, string \$route ): void { \$GLOBALS['rest_routes'][] = \$ns . \$route; }
function load_plugin_textdomain(): bool { ++\$GLOBALS['textdomain_calls']; return true; }
function __( string \$m ): string { return \$m; }
function esc_html( string \$m ): string { return \$m; }
function esc_html__( string \$m ): string { return \$m; }

require {$plugin_dir} . '/presswow-teasersystem.php';
\$fail = static function ( string \$msg ): never { fwrite( STDERR, \$msg . "\\n" ); exit( 1 ); };

if ( ! ( defined( 'PWTS_VERSION' ) && defined( 'PWTS_FILE' ) && defined( 'PWTS_PATH' ) && defined( 'PWTS_URL' ) && defined( 'PWTS_BASENAME' ) ) ) {
	\$fail( 'Missing PWTS_* constants.' );
}
if ( 1 !== count( \$GLOBALS['actions']['plugins_loaded'] ?? array() ) || 1 !== count( \$GLOBALS['actions']['init'] ?? array() ) || 0 !== \$GLOBALS['lifecycle'] ) {
	\$fail( 'Unexpected entry hook counts.' );
}

require_once {$plugin_dir} . '/vendor/autoload.php';
\$plugin = PressWOW\TeaserSystem\Plugin::instance();
if ( null !== \$plugin->get_service( 'template_service' ) ) {
	\$fail( 'get_service() must return null before init().' );
}

foreach ( \$GLOBALS['actions']['plugins_loaded'] as \$reg ) { \$reg[0](); }
foreach ( \$GLOBALS['actions']['init'] as \$reg ) {
	if ( is_array( \$reg[0] ) && 'init_update_checker' === ( \$reg[0][1] ?? '' ) ) { \$reg[0](); }
}

if ( ! class_exists( PressWOW\TeaserSystem\Services\Teaser_Renderer::class, false ) || 0 !== \$GLOBALS['textdomain_calls'] ) {
	\$fail( 'Shared services or textdomain deferral failed.' );
}
foreach ( array(
	PressWOW\TeaserSystem\Generated\Console_Update_Client::class,
	PressWOW\TeaserSystem\Admin\Editor_Assets::class,
	PressWOW\TeaserSystem\Admin\Template_Status_UI::class,
	PressWOW\TeaserSystem\REST\Teaser_Controller::class,
	PressWOW\TeaserSystem\Abilities\Abilities_Registrar::class,
) as \$deferred_class ) {
	if ( class_exists( \$deferred_class, false ) ) {
		\$fail( 'Deferred class loaded eagerly on non-admin request: ' . \$deferred_class );
	}
}
if ( isset( \$GLOBALS['actions']['enqueue_block_editor_assets'] ) || isset( \$GLOBALS['filters']['display_post_states'] ) ) {
	\$fail( 'Admin hooks registered on non-admin request.' );
}
if ( 1 !== count( \$GLOBALS['actions']['rest_api_init'] ?? array() ) || 5 !== \$GLOBALS['actions']['rest_api_init'][0][1] ) {
	\$fail( 'rest_api_init must be registered once at priority 5.' );
}

\$first_service = \$plugin->get_service( 'template_service' );
\$action_counts = array_map( 'count', \$GLOBALS['actions'] );
\$filter_counts = array_map( 'count', \$GLOBALS['filters'] );
\$plugin->init();
if ( \$first_service !== \$plugin->get_service( 'template_service' ) || \$action_counts !== array_map( 'count', \$GLOBALS['actions'] ) || \$filter_counts !== array_map( 'count', \$GLOBALS['filters'] ) ) {
	\$fail( 'Plugin::init() is not idempotent.' );
}

\$rest_count = count( \$GLOBALS['actions']['rest_api_init'] );
if ( ! ( \$plugin->get_service( 'teaser_controller' ) instanceof PressWOW\TeaserSystem\REST\Teaser_Controller ) || \$rest_count !== count( \$GLOBALS['actions']['rest_api_init'] ) ) {
	\$fail( 'get_service(teaser_controller) failed or mutated hooks.' );
}

\$GLOBALS['actions']['rest_api_init'][0][0]();
if ( 4 !== count( \$GLOBALS['rest_routes'] ) || class_exists( PressWOW\TeaserSystem\Admin\Editor_Assets::class, false ) || class_exists( PressWOW\TeaserSystem\Abilities\Abilities_Registrar::class, false ) ) {
	\$fail( 'rest_api_init callback failed to register 4 routes cleanly.' );
}
PHP;

		$this->assert_probe_succeeds( $probe );
	}

	public function test_admin_bootstrap_registers_editor_assets_and_template_status_ui_hooks(): void {
		$plugin_dir = var_export( dirname( __DIR__, 3 ), true );
		$probe      = <<<PHP
declare( strict_types=1 );
define( 'ABSPATH', {$plugin_dir} . '/' );
\$wp_version = '7.2';
\$GLOBALS['actions'] = array();
\$GLOBALS['filters'] = array();
function is_admin(): bool { return true; }
function plugin_dir_path( string \$f ): string { return dirname( \$f ) . '/'; }
function plugin_dir_url( string \$f ): string { return 'https://example.test/wp-content/plugins/presswow-teasersystem/'; }
function plugin_basename( string \$f ): string { return 'presswow-teasersystem/' . basename( \$f ); }
function add_action( string \$h, callable \$cb ): void { \$GLOBALS['actions'][ \$h ][] = \$cb; }
function add_filter( string \$h, callable \$cb ): void { \$GLOBALS['filters'][ \$h ][] = \$cb; }
require {$plugin_dir} . '/presswow-teasersystem.php';
foreach ( \$GLOBALS['actions']['plugins_loaded'] as \$cb ) { \$cb(); }

\$ok = ! empty( \$GLOBALS['actions']['enqueue_block_editor_assets'] )
	&& ! empty( \$GLOBALS['filters']['display_post_states'] )
	&& ! empty( \$GLOBALS['filters']['post_date_column_status'] )
	&& ! empty( \$GLOBALS['filters']['views_edit-pwts_template'] );
exit( \$ok ? 0 : 1 );
PHP;

		$this->assert_probe_succeeds( $probe );
	}

	public function test_uninstall_guards_direct_access_and_cleans_multisite_in_batches(): void {
		$uninstall = var_export( dirname( __DIR__, 3 ) . '/uninstall.php', true );

		$this->assert_probe_succeeds(
			<<<PHP
declare( strict_types=1 );
\$GLOBALS['touched'] = false;
function is_multisite(): bool { \$GLOBALS['touched'] = true; return false; }
function get_post_stati(): array { \$GLOBALS['touched'] = true; return array(); }
require {$uninstall};
exit( false === \$GLOBALS['touched'] ? 0 : 1 );
PHP
		);

		$this->assert_probe_succeeds(
			<<<PHP
declare( strict_types=1 );
define( 'WP_UNINSTALL_PLUGIN', 'presswow-teasersystem/presswow-teasersystem.php' );
class WP_Post { public int \$ID = 0; }
\$GLOBALS['blog'] = 1;
\$GLOBALS['switches'] = array();
\$GLOBALS['restores'] = 0;
\$GLOBALS['deleted_posts'] = array();
\$GLOBALS['deleted_meta'] = array();
\$GLOBALS['sites_args'] = array();
\$GLOBALS['query_args'] = array();
\$GLOBALS['batches'] = array( 1 => array( range( 101, 200 ), array( 201 ) ), 2 => array( array( 301 ) ) );
function is_multisite(): bool { return true; }
function get_sites( array \$args = array() ): array { \$GLOBALS['sites_args'][] = \$args; return array( 1, 2 ); }
function switch_to_blog( int \$id ): void { \$GLOBALS['blog'] = \$id; \$GLOBALS['switches'][] = \$id; }
function restore_current_blog(): void { ++\$GLOBALS['restores']; }
function get_post_stati(): array { return array( 'publish' => new stdClass(), 'draft' => new stdClass(), 'trash' => new stdClass() ); }
function get_posts( array \$args = array() ): array { \$GLOBALS['query_args'][] = \$args; return array_shift( \$GLOBALS['batches'][ \$GLOBALS['blog'] ] ) ?? array(); }
function absint( mixed \$v ): int { return abs( (int) \$v ); }
function wp_delete_post( int \$id, bool \$force = false ): WP_Post {
	\$GLOBALS['deleted_posts'][] = array( \$GLOBALS['blog'], \$id, \$force );
	\$p = new WP_Post(); \$p->ID = \$id; return \$p;
}
function delete_post_meta_by_key( string \$key ): bool { \$GLOBALS['deleted_meta'][] = array( \$GLOBALS['blog'], \$key ); return true; }

require {$uninstall};
\$expected_meta = array(
	'_pwts_assigned_post_types', '_pwts_default_post_types', '_pwts_whole_clickable',
	'_pwts_default_template_id', '_pwts_title_override', '_pwts_excerpt_override', '_pwts_image_override_id',
);
\$meta_for = static fn( int \$b ): array => array_values( array_column( array_filter( \$GLOBALS['deleted_meta'], static fn( array \$r ): bool => \$b === \$r[0] ), 1 ) );
\$sites_ok = array( 'fields' => 'ids', 'number' => 0 ) === ( \$GLOBALS['sites_args'][0] ?? array() );
\$args_ok  = ! empty( \$GLOBALS['query_args'] ) && array_reduce(
	\$GLOBALS['query_args'],
	static fn( bool \$carry, array \$a ): bool => \$carry
		&& 'pwts_template' === ( \$a['post_type'] ?? '' )
		&& 100 === ( \$a['posts_per_page'] ?? 0 )
		&& 'ids' === ( \$a['fields'] ?? '' )
		&& true === ( \$a['suppress_filters'] ?? false ),
	true
);
\$ok = \$sites_ok && \$args_ok
	&& array( 1, 2 ) === \$GLOBALS['switches'] && 2 === \$GLOBALS['restores']
	&& 102 === count( \$GLOBALS['deleted_posts'] )
	&& array( 1, 201, true ) === \$GLOBALS['deleted_posts'][100]
	&& array( 2, 301, true ) === \$GLOBALS['deleted_posts'][101]
	&& \$expected_meta === \$meta_for( 1 ) && \$expected_meta === \$meta_for( 2 );
exit( \$ok ? 0 : 1 );
PHP
		);
	}

	private function assert_probe_succeeds( string $probe ): void {
		$output = array();
		$code   = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $probe ) . ' 2>&1', $output, $code );
		self::assertSame( 0, $code, implode( "\n", $output ) );
	}
}
