<?php
/**
 * Bootstrap and audience isolation probes for the plugin entry point.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_plugin_bootstrap_loads_console_client_without_composer_after_requirements_fail(): void {
		$fixture   = sys_get_temp_dir() . '/pwts-bootstrap-' . bin2hex( random_bytes( 6 ) );
		$generated = $fixture . '/src/Generated';

		self::assertTrue( mkdir( $generated, 0775, true ) );
		self::assertTrue( copy( $this->plugin_dir . '/presswow-teasersystem.php', $fixture . '/presswow-teasersystem.php' ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Plugin_Kernel.php', $generated . '/Plugin_Kernel.php' ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Console_Update_Client.php', $generated . '/Console_Update_Client.php' ) );

		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$wp_version         = '6.9';
$GLOBALS['actions'] = array();
$GLOBALS['filters'] = array();

function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return ''; }
function plugin_basename( string $file ): string { return 'presswow-teasersystem/' . basename( $file ); }
function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['actions'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void { $GLOBALS['filters'][ $hook ] = array( $callback, $priority, $accepted_args ); }
function register_activation_hook( string $file, callable $callback ): void {}
function register_deactivation_hook( string $file, callable $callback ): void {}
function __( string $message ): string { return $message; }
function esc_html( string $message ): string { return $message; }
function esc_html__( string $message ): string { return $message; }
function flush_rewrite_rules(): void {}

require __DIR__ . '/presswow-teasersystem.php';
foreach ( array( 'plugins_loaded', 'init' ) as $hook ) {
	usort( $GLOBALS['actions'][ $hook ], static fn ( array $left, array $right ): int => $left[1] <=> $right[1] );
	foreach ( $GLOBALS['actions'][ $hook ] as $registration ) {
		$registration[0]();
	}
}

exit(
	! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& class_exists( PressWOW\TeaserSystem\Generated\Console_Update_Client::class, false )
	&& 3 === count( $GLOBALS['filters'] )
		? 0
		: 1
);
PHP;

		$this->run_probe_in_directory( $fixture, $probe );
	}

	public function test_plugin_bootstrap_fails_safely_when_console_client_and_autoloader_are_missing(): void {
		$fixture   = sys_get_temp_dir() . '/pwts-missing-client-' . bin2hex( random_bytes( 6 ) );
		$generated = $fixture . '/src/Generated';

		self::assertTrue( mkdir( $generated, 0775, true ) );
		self::assertTrue( copy( $this->plugin_dir . '/presswow-teasersystem.php', $fixture . '/presswow-teasersystem.php' ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Plugin_Kernel.php', $generated . '/Plugin_Kernel.php' ) );

		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$wp_version         = '7.2';
$GLOBALS['actions'] = array();
$GLOBALS['filters'] = array();

function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return ''; }
function plugin_basename( string $file ): string { return 'presswow-teasersystem/' . basename( $file ); }
function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['actions'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['filters'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function register_activation_hook( string $file, callable $callback ): void {}
function register_deactivation_hook( string $file, callable $callback ): void {}
function __( string $message ): string { return $message; }
function esc_html( string $message ): string { return $message; }
function esc_html__( string $message ): string { return $message; }
function flush_rewrite_rules(): void {}

require __DIR__ . '/presswow-teasersystem.php';
foreach ( array( 'plugins_loaded', 'init' ) as $hook ) {
	usort( $GLOBALS['actions'][ $hook ], static fn ( array $left, array $right ): int => $left[1] <=> $right[1] );
	foreach ( $GLOBALS['actions'][ $hook ] as $registration ) {
		$registration[0]();
	}
}

$notices = $GLOBALS['actions']['admin_notices'] ?? array();
ob_start();
foreach ( $notices as $registration ) {
	$registration[0]();
}
$rendered_notice = (string) ob_get_clean();

exit(
	! class_exists( PressWOW\TeaserSystem\Generated\Console_Update_Client::class, false )
	&& ! class_exists( PressWOW\TeaserSystem\Plugin::class, false )
	&& 0 === count( $GLOBALS['filters'] )
	&& 1 === count( $notices )
	&& str_contains( $rendered_notice, 'composer install' )
		? 0
		: 1
);
PHP;

		$this->run_probe_in_directory( $fixture, $probe );
	}

	public function test_non_admin_bootstrap_defers_admin_rest_and_ability_services(): void {
		$fixture         = sys_get_temp_dir() . '/pwts-audience-' . bin2hex( random_bytes( 6 ) );
		$plugin_dir_code = var_export( $this->plugin_dir, true );

		self::assertTrue( mkdir( $fixture, 0775, true ) );

		$probe = <<<PHP
<?php
declare( strict_types=1 );

define( 'ABSPATH', {$plugin_dir_code} . '/' );
\$wp_version         = '7.2';
\$GLOBALS['actions'] = array();
\$GLOBALS['filters'] = array();

\$GLOBALS['load_textdomain_calls'] = 0;

class WP_REST_Controller {}

function is_admin(): bool { return false; }
function plugin_dir_path( string \$file ): string { return dirname( \$file ) . '/'; }
function plugin_dir_url( string \$file ): string { return 'https://example.test/wp-content/plugins/presswow-teasersystem/'; }
function plugin_basename( string \$file ): string { return 'presswow-teasersystem/' . basename( \$file ); }
function add_action( string \$hook, callable \$callback, int \$priority = 10, int \$accepted_args = 1 ): void {
	\$GLOBALS['actions'][ \$hook ][] = array( \$callback, \$priority, \$accepted_args );
}
function add_filter( string \$hook, callable \$callback, int \$priority = 10, int \$accepted_args = 1 ): void {
	\$GLOBALS['filters'][ \$hook ][] = array( \$callback, \$priority, \$accepted_args );
}
function register_activation_hook( string \$file, callable \$callback ): void {}
function register_deactivation_hook( string \$file, callable \$callback ): void {}
function load_plugin_textdomain( string \$domain, string|false \$deprecated = false, string \$plugin_rel_path = '' ): bool {
	++\$GLOBALS['load_textdomain_calls'];
	return true;
}
function __( string \$message ): string { return \$message; }
function esc_html( string \$message ): string { return \$message; }
function esc_html__( string \$message ): string { return \$message; }
function flush_rewrite_rules(): void {}

require {$plugin_dir_code} . '/presswow-teasersystem.php';

foreach ( \$GLOBALS['actions']['plugins_loaded'] ?? array() as \$registration ) {
	\$registration[0]();
}
foreach ( \$GLOBALS['actions']['init'] ?? array() as \$registration ) {
	if ( 'pwts_init_update_checker' === \$registration[0] ) {
		\$registration[0]();
	}
}

\$has_renderer          = class_exists( PressWOW\TeaserSystem\Services\Teaser_Renderer::class, false );
\$textdomain_deferred   = 0 === \$GLOBALS['load_textdomain_calls'];
\$updater_not_loaded    = ! class_exists( PressWOW\TeaserSystem\Generated\Console_Update_Client::class, false );
\$deferred_before_rest  = ! class_exists( PressWOW\TeaserSystem\Admin\Editor_Assets::class, false )
	&& ! class_exists( PressWOW\TeaserSystem\Admin\Template_Status_UI::class, false )
	&& ! class_exists( PressWOW\TeaserSystem\REST\Teaser_Controller::class, false )
	&& ! class_exists( PressWOW\TeaserSystem\Abilities\Abilities_Registrar::class, false );
\$admin_hooks_absent    = ! isset( \$GLOBALS['actions']['enqueue_block_editor_assets'] )
	&& ! isset( \$GLOBALS['filters']['display_post_states'] )
	&& ! isset( \$GLOBALS['filters']['post_date_column_status'] )
	&& ! isset( \$GLOBALS['filters']['views_edit-pwts_template'] );
\$rest_init             = \$GLOBALS['actions']['rest_api_init'] ?? array();
\$abilities_categories  = \$GLOBALS['actions']['wp_abilities_api_categories_init'] ?? array();
\$abilities_init        = \$GLOBALS['actions']['wp_abilities_api_init'] ?? array();
\$rest_hook_is_priority_5 = 1 === count( \$rest_init )
	&& 5 === \$rest_init[0][1]
	&& is_array( \$rest_init[0][0] )
	&& 'register_rest_hooks' === \$rest_init[0][0][1];

if ( ! \$has_renderer || ! \$textdomain_deferred || ! \$updater_not_loaded || ! \$deferred_before_rest || ! \$admin_hooks_absent || ! \$rest_hook_is_priority_5 || empty( \$abilities_categories ) || empty( \$abilities_init ) ) {
	exit( 1 );
}

\$rest_init[0][0]();

\$rest_routes_registered = class_exists( PressWOW\TeaserSystem\REST\Teaser_Controller::class, false )
	&& 2 === count( \$GLOBALS['actions']['rest_api_init'] )
	&& 10 === \$GLOBALS['actions']['rest_api_init'][1][1]
	&& is_array( \$GLOBALS['actions']['rest_api_init'][1][0] )
	&& \$GLOBALS['actions']['rest_api_init'][1][0][0] instanceof PressWOW\TeaserSystem\REST\Teaser_Controller
	&& 'register_routes' === \$GLOBALS['actions']['rest_api_init'][1][0][1];
\$others_still_deferred  = ! class_exists( PressWOW\TeaserSystem\Admin\Editor_Assets::class, false )
	&& ! class_exists( PressWOW\TeaserSystem\Admin\Template_Status_UI::class, false )
	&& ! class_exists( PressWOW\TeaserSystem\Abilities\Abilities_Registrar::class, false );

exit( \$rest_routes_registered && \$others_still_deferred ? 0 : 1 );
PHP;

		$this->run_probe_in_directory( $fixture, $probe );
	}

	public function test_plugin_init_is_idempotent_and_get_service_never_registers_hooks(): void {
		$fixture         = sys_get_temp_dir() . '/pwts-idempotent-' . bin2hex( random_bytes( 6 ) );
		$plugin_dir_code = var_export( $this->plugin_dir, true );

		self::assertTrue( mkdir( $fixture, 0775, true ) );

		$probe = <<<PHP
<?php
declare( strict_types=1 );

define( 'ABSPATH', {$plugin_dir_code} . '/' );
\$wp_version         = '7.2';
\$GLOBALS['actions'] = array();
\$GLOBALS['filters'] = array();

class WP_REST_Controller {}

function is_admin(): bool { return false; }
function plugin_dir_path( string \$file ): string { return dirname( \$file ) . '/'; }
function plugin_dir_url( string \$file ): string { return 'https://example.test/wp-content/plugins/presswow-teasersystem/'; }
function plugin_basename( string \$file ): string { return 'presswow-teasersystem/' . basename( \$file ); }
function add_action( string \$hook, callable \$callback, int \$priority = 10, int \$accepted_args = 1 ): void {
	\$GLOBALS['actions'][ \$hook ][] = array( \$callback, \$priority, \$accepted_args );
}
function add_filter( string \$hook, callable \$callback, int \$priority = 10, int \$accepted_args = 1 ): void {
	\$GLOBALS['filters'][ \$hook ][] = array( \$callback, \$priority, \$accepted_args );
}
function register_activation_hook( string \$file, callable \$callback ): void {}
function register_deactivation_hook( string \$file, callable \$callback ): void {}
function __( string \$message ): string { return \$message; }
function esc_html( string \$message ): string { return \$message; }
function esc_html__( string \$message ): string { return \$message; }
function flush_rewrite_rules(): void {}

require {$plugin_dir_code} . '/presswow-teasersystem.php';
require_once {$plugin_dir_code} . '/vendor/autoload.php';

\$plugin = PressWOW\TeaserSystem\Plugin::instance();
if ( null !== \$plugin->get_service( 'template_service' ) ) {
	exit( 1 );
}

\$plugin->init();
\$first_service      = \$plugin->get_service( 'template_service' );
\$action_counts      = array_map( 'count', \$GLOBALS['actions'] );
\$filter_counts      = array_map( 'count', \$GLOBALS['filters'] );
\$rest_count_initial = count( \$GLOBALS['actions']['rest_api_init'] ?? array() );

\$plugin->init();
\$second_service = \$plugin->get_service( 'template_service' );
\$controller     = \$plugin->get_service( 'teaser_controller' );

\$same_service          = \$first_service === \$second_service;
\$same_hooks            = \$action_counts === array_map( 'count', \$GLOBALS['actions'] )
	&& \$filter_counts === array_map( 'count', \$GLOBALS['filters'] );
\$controller_lazy_only  = \$controller instanceof PressWOW\TeaserSystem\REST\Teaser_Controller
	&& \$rest_count_initial === count( \$GLOBALS['actions']['rest_api_init'] ?? array() );

exit( \$same_service && \$same_hooks && \$controller_lazy_only ? 0 : 1 );
PHP;

		$this->run_probe_in_directory( $fixture, $probe );
	}

	public function test_uninstall_guards_direct_access_and_supports_multisite(): void {
		$fixture         = sys_get_temp_dir() . '/pwts-uninstall-' . bin2hex( random_bytes( 6 ) );
		$plugin_dir_code = var_export( $this->plugin_dir, true );

		self::assertTrue( mkdir( $fixture, 0775, true ) );

		$direct_probe = <<<PHP
<?php
declare( strict_types=1 );

\$GLOBALS['uninstall_touched'] = false;

function is_multisite(): bool { \$GLOBALS['uninstall_touched'] = true; return false; }
function get_post_stati(): array { \$GLOBALS['uninstall_touched'] = true; return array(); }
function get_posts(): array { \$GLOBALS['uninstall_touched'] = true; return array(); }
function delete_post_meta_by_key( string \$key ): bool { \$GLOBALS['uninstall_touched'] = true; return true; }

require {$plugin_dir_code} . '/uninstall.php';
exit( false === \$GLOBALS['uninstall_touched'] ? 0 : 1 );
PHP;

		$this->run_probe_in_directory( $fixture, $direct_probe );

		self::assertTrue( mkdir( $fixture, 0775, true ) );

		$multisite_probe = <<<PHP
<?php
declare( strict_types=1 );

define( 'WP_UNINSTALL_PLUGIN', 'presswow-teasersystem/presswow-teasersystem.php' );

class WP_Post {
	public int \$ID = 0;
}

\$GLOBALS['current_blog'] = 1;
\$GLOBALS['blog_switches'] = array();
\$GLOBALS['blog_restores'] = 0;
\$GLOBALS['deleted_posts'] = array();
\$GLOBALS['deleted_meta']  = array();
\$GLOBALS['blog_batches']  = array(
	1 => array(
		range( 101, 200 ),
		array( 201 ),
	),
	2 => array(
		array( 301 ),
	),
);

function is_multisite(): bool { return true; }
function get_sites( array \$args = array() ): array { return array( 1, 2 ); }
function switch_to_blog( int \$blog_id ): void {
	\$GLOBALS['current_blog']    = \$blog_id;
	\$GLOBALS['blog_switches'][] = \$blog_id;
}
function restore_current_blog(): void {
	++\$GLOBALS['blog_restores'];
}
function get_post_stati(): array {
	return array(
		'publish'    => new stdClass(),
		'draft'      => new stdClass(),
		'trash'      => new stdClass(),
		'auto-draft' => new stdClass(),
	);
}
function get_posts( array \$args = array() ): array {
	\$blog = \$GLOBALS['current_blog'];
	return array_shift( \$GLOBALS['blog_batches'][ \$blog ] ) ?? array();
}
function absint( mixed \$maybeint ): int { return abs( (int) \$maybeint ); }
function wp_delete_post( int \$post_id, bool \$force_delete = false ): WP_Post {
	\$GLOBALS['deleted_posts'][] = array( \$GLOBALS['current_blog'], \$post_id, \$force_delete );
	\$post = new WP_Post();
	\$post->ID = \$post_id;
	return \$post;
}
function delete_post_meta_by_key( string \$meta_key ): bool {
	\$GLOBALS['deleted_meta'][] = array( \$GLOBALS['current_blog'], \$meta_key );
	return true;
}

require {$plugin_dir_code} . '/uninstall.php';

\$expected_meta = array(
	'_pwts_assigned_post_types',
	'_pwts_default_post_types',
	'_pwts_whole_clickable',
	'_pwts_default_template_id',
	'_pwts_title_override',
	'_pwts_excerpt_override',
	'_pwts_image_override_id',
);

\$switched_both = array( 1, 2 ) === \$GLOBALS['blog_switches'] && 2 === \$GLOBALS['blog_restores'];
\$deleted_all   = 102 === count( \$GLOBALS['deleted_posts'] )
	&& array( 1, 201, true ) === \$GLOBALS['deleted_posts'][100]
	&& array( 2, 301, true ) === \$GLOBALS['deleted_posts'][101];
\$blog_1_meta   = array_column( array_filter( \$GLOBALS['deleted_meta'], static fn ( array \$row ): bool => 1 === \$row[0] ), 1 );
\$blog_2_meta   = array_column( array_filter( \$GLOBALS['deleted_meta'], static fn ( array \$row ): bool => 2 === \$row[0] ), 1 );

exit( \$switched_both && \$deleted_all && \$expected_meta === \$blog_1_meta && \$expected_meta === \$blog_2_meta ? 0 : 1 );
PHP;

		$this->run_probe_in_directory( $fixture, $multisite_probe );
	}

	private function run_probe_in_directory( string $fixture, string $probe ): void {
		try {
			self::assertIsInt( file_put_contents( $fixture . '/probe.php', $probe ) );
			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $fixture . '/probe.php' ) . ' 2>&1', $output, $code );

			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			$this->remove_directory( $fixture );
		}
	}

	private function remove_directory( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $entry ) {
			$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
		}
		rmdir( $dir );
	}
}
