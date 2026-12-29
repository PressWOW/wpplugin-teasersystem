<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: scripts/templates/plugin-kernel/Plugin_Kernel.php.tpl
 * Regenerate with: scripts/sync-plugin-kernel
 *
 * @package PressWOW\TeaserSystem\Generated
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Generated;

use PressWOW\TeaserSystem\Plugin;

/**
 * Plugin-local bootstrap, lifecycle, requirements, and update-checker kernel.
 */
final class Plugin_Kernel {

	private const MINIMUM_PHP = '8.5';
	private const MINIMUM_WP  = '7.2';

	/** Bind the default boot and updater once from the plugin entry file. */
	public static function register_hooks(): void {
		add_action( 'plugins_loaded', array( self::class, 'boot' ), 10, 0 );
		add_action( 'init', array( self::class, 'init_update_checker' ), 10, 0 );
	}

	/**
	 * Check shared runtime requirements and an optional product requirement.
	 *
	 * @param callable|null $extra_check Product check returning bool.
	 */
	public static function check_requirements( ?callable $extra_check = null ): bool {
		global $wp_version;

		$php_version_unsupported       = self::version_is_unsupported( PHP_VERSION, self::MINIMUM_PHP );
		$wordpress_version_unsupported = self::wordpress_version_is_unsupported( (string) $wp_version, self::MINIMUM_WP );
		$extra_met                     = null === $extra_check || true === $extra_check();

		if ( $php_version_unsupported || $wordpress_version_unsupported ) {
			add_action(
				'admin_notices',
				static function () use ( $php_version_unsupported, $wordpress_version_unsupported ): void {
					$failures = array();

					if ( $php_version_unsupported ) {
						$failures[] = sprintf(
							/* translators: %s: required PHP version. */
							__( 'PressWOW Teaser System requires PHP %s or higher.', 'presswow-teasersystem' ),
							self::MINIMUM_PHP
						);
					}

					if ( $wordpress_version_unsupported ) {
						$failures[] = sprintf(
							/* translators: %s: required WordPress version. */
							__( 'PressWOW Teaser System requires WordPress %s or higher.', 'presswow-teasersystem' ),
							self::MINIMUM_WP
						);
					}

					foreach ( $failures as $failure ) {
						wp_admin_notice( esc_html( $failure ), array( 'type' => 'error' ) );
					}
				}
			);
		}

		return ! $php_version_unsupported && ! $wordpress_version_unsupported && $extra_met;
	}

	/**
	 * Load this plugin's own dependencies.
	 */
	public static function load_autoloader(): bool {
		$autoload = PWTS_PATH . 'vendor/autoload.php';
		if ( file_exists( $autoload ) ) {
			require_once $autoload;
			return true;
		}

		self::add_missing_dependency_notice();
		return false;
	}

	/**
	 * Start the plugin after checking requirements.
	 *
	 * @param callable|null $start       Product-specific startup callback.
	 * @param callable|null $extra_check Product requirements callback.
	 */
	public static function boot( ?callable $start = null, ?callable $extra_check = null ): bool {
		if ( ! self::check_requirements( $extra_check ) || ! self::load_autoloader() ) {
			return false;
		}

		if ( null !== $start ) {
			$start();
		} else {
			Plugin::instance()->init();
		}

		return true;
	}

	/**
	 * Configure native Console updates for this plugin.
	 */
	public static function init_update_checker(): void {
		if (
			function_exists( 'is_admin' )
			&& ! is_admin()
			&& ( ! function_exists( 'wp_doing_cron' ) || ! wp_doing_cron() )
			&& ( ! defined( 'WP_CLI' ) || ! WP_CLI )
		) {
			return;
		}

		$client = __DIR__ . '/Console_Update_Client.php';
		if ( is_readable( $client ) ) {
			require_once $client;
		}

		if ( ! class_exists( Console_Update_Client::class, false ) ) {
			return;
		}

		Console_Update_Client::register(
			PWTS_FILE,
			'presswow-teasersystem',
			'https://console.presswow.com/plugins/presswow-teasersystem',
			'https://console.presswow.com'
		);
	}

	/**
	 * Register plugin activation and deactivation hooks in the shared kernel.
	 *
	 * Product callbacks remain plugin-local. The boolean flags preserve the
	 * callbacks that intentionally consume WordPress's network-wide argument.
	 *
	 * @param callable|null $activation_callback         Product activation callback.
	 * @param callable|null $deactivation_callback       Product deactivation callback.
	 * @param bool          $activation_accepts_network  Pass network-wide activation state.
	 * @param bool          $deactivation_accepts_network Pass network-wide deactivation state.
	 * @param bool          $activation_requires_autoloader Load dependencies before activation.
	 * @param bool          $deactivation_requires_autoloader Load dependencies before deactivation.
	 */
	public static function register_lifecycle_hooks(
		?callable $activation_callback,
		?callable $deactivation_callback,
		bool $activation_accepts_network = false,
		bool $deactivation_accepts_network = false,
		bool $activation_requires_autoloader = false,
		bool $deactivation_requires_autoloader = false,
	): void {
		if ( null !== $activation_callback ) {
			register_activation_hook(
				PWTS_FILE,
				static function ( mixed $network_wide = false ) use ( $activation_callback, $activation_accepts_network, $activation_requires_autoloader ): void {
					self::lifecycle(
						$activation_callback,
						$activation_accepts_network ? array( (bool) $network_wide ) : array(),
						$activation_requires_autoloader
					);
				}
			);
		}
		if ( null !== $deactivation_callback ) {
			register_deactivation_hook(
				PWTS_FILE,
				static function ( mixed $network_wide = false ) use ( $deactivation_callback, $deactivation_accepts_network, $deactivation_requires_autoloader ): void {
					self::lifecycle(
						$deactivation_callback,
						$deactivation_accepts_network ? array( (bool) $network_wide ) : array(),
						$deactivation_requires_autoloader
					);
				}
			);
		}
	}

	/**
	 * Run a plugin-local lifecycle callback after loading dependencies.
	 *
	 * @param callable|null      $callback Product callback.
	 * @param array<int, mixed> $arguments Callback arguments.
	 * @param bool              $requires_autoloader Whether dependencies are required.
	 */
	public static function lifecycle( ?callable $callback = null, array $arguments = array(), bool $requires_autoloader = false ): bool {
		if ( $requires_autoloader && ! self::load_autoloader() ) {
			return false;
		}

		if ( null !== $callback ) {
			$callback( ...$arguments );
		}

		return true;
	}


	/**
	 * Keep runtime compatibility checks opaque to static analyzers running on
	 * one fixed PHP and WordPress version.
	 */
	private static function version_is_unsupported( string $current, string $minimum ): bool {
		return version_compare( $current, $minimum, '<' );
	}

	/**
	 * Strip pre-release suffixes from WordPress versions (e.g. 7.2-RC5 -> 7.2),
	 * matching WordPress core's is_wp_version_compatible() comparison rules.
	 */
	private static function wordpress_version_is_unsupported( string $current, string $minimum ): bool {
		$normalized_current = explode( '-', $current )[0];
		$normalized_minimum = explode( '-', $minimum )[0];

		return self::version_is_unsupported( $normalized_current, $normalized_minimum );
	}

	/**
	 * Register the plugin-local missing-dependency notice lazily.
	 */
	private static function add_missing_dependency_notice(): void {
		add_action(
			'admin_notices',
			static function (): void {
				wp_admin_notice( esc_html__( 'PressWOW Teaser System: Please run "composer install" in the plugin directory.', 'presswow-teasersystem' ), array( 'type' => 'error' ) );
			}
		);
	}
}
