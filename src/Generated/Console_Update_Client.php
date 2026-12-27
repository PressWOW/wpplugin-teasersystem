<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: scripts/templates/plugin-kernel/Console_Update_Client.php.tpl
 * Regenerate with: scripts/sync-plugin-kernel
 *
 * @package PressWOW\TeaserSystem\Generated
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Generated;

/**
 * Plugin-local client for native updates served by PressWOW Console.
 */
final class Console_Update_Client {

	private const EXPECTED_PLUGIN_FILE = 'presswow-teasersystem/presswow-teasersystem.php';

	private static string $plugin_file = '';
	private static string $plugin_slug = '';
	private static string $update_uri  = '';
	private static string $console_url = '';

	/**
	 * Register the native updater callbacks for this plugin.
	 */
	public static function register(
		string $plugin_file,
		string $plugin_slug,
		string $update_uri,
		string $console_url
	): void {
		$plugin_basename = plugin_basename( $plugin_file );
		if (
			'' !== self::$plugin_file
			|| self::EXPECTED_PLUGIN_FILE !== $plugin_basename
			|| self::EXPECTED_PLUGIN_FILE !== $plugin_slug . '/' . basename( $plugin_file )
			|| 'https://console.presswow.com/plugins/' . $plugin_slug !== $update_uri
			|| ! self::is_console_origin( $console_url )
		) {
			return;
		}

		self::$plugin_file = $plugin_basename;
		self::$plugin_slug = $plugin_slug;
		self::$update_uri  = $update_uri;
		self::$console_url = $console_url;

		add_filter( 'update_plugins_console.presswow.com', array( self::class, 'filter_update' ), 10, 4 );
		add_filter( 'plugins_api', array( self::class, 'filter_plugin_information' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( self::class, 'filter_pre_download' ), 10, 4 );
	}

	/**
	 * Supply update metadata for the exact generated plugin identity.
	 *
	 * @param mixed                $update      Existing update value.
	 * @param array<string, mixed> $plugin_data Plugin headers.
	 * @param string               $plugin_file Plugin basename.
	 * @param array<int, string>   $locales     Requested locales.
	 * @return mixed
	 */
	public static function filter_update( mixed $update, array $plugin_data, string $plugin_file, array $locales ): mixed {
		if ( false !== $update ) {
			return $update;
		}

		unset( $locales );
		if ( $plugin_file !== self::$plugin_file || ( $plugin_data['UpdateURI'] ?? null ) !== self::$update_uri ) {
			return $update;
		}

		$metadata = self::request_json( self::$console_url . '/wp-json/presswow-console/v1/plugins/' . rawurlencode( self::$plugin_slug ) . '/update' );
		if ( null === $metadata ) {
			return $update;
		}

		return self::normalize_update( $metadata ) ?? $update;
	}

	/**
	 * Supply the native plugin-information modal for this plugin.
	 *
	 * @param mixed  $result Existing API result.
	 * @param string $action Requested API action.
	 * @param object $args   API arguments.
	 * @return mixed
	 */
	public static function filter_plugin_information( mixed $result, string $action, object $args ): mixed {
		if ( false !== $result ) {
			return $result;
		}

		if ( 'plugin_information' !== $action || ( $args->slug ?? null ) !== self::$plugin_slug ) {
			return $result;
		}

		$metadata = self::request_json( self::$console_url . '/wp-json/presswow-console/v1/plugins/' . rawurlencode( self::$plugin_slug ) );
		if ( null === $metadata ) {
			return $result;
		}

		$information = self::normalize_information( $metadata );
		return null === $information ? $result : (object) $information;
	}

	/**
	 * Download and verify the exact cached Console package offered by WordPress.
	 *
	 * @param mixed                $reply      Existing pre-download value.
	 * @param string               $package    Package URL.
	 * @param mixed                $upgrader   Upgrader instance.
	 * @param array<string, mixed> $hook_extra Upgrader context.
	 * @return mixed
	 */
	public static function filter_pre_download( mixed $reply, string $package, mixed $upgrader, array $hook_extra ): mixed {
		unset( $upgrader );
		if ( false !== $reply || ( $hook_extra['plugin'] ?? null ) !== self::$plugin_file ) {
			return $reply;
		}

		$package_data = self::parse_package_url( $package );
		if ( null === $package_data ) {
			return self::error( 'presswow_console_invalid_package_url', 'The plugin package URL is invalid.' );
		}

		$cached = self::cached_update();
		if (
			null === $cached
			|| $package !== $cached['package']
			|| $package_data['sha256'] !== $cached['sha256']
			|| $package_data['version'] !== $cached['version']
		) {
			return self::error( 'presswow_console_uncached_package', 'The plugin package does not match the cached update.' );
		}

		$credentials = self::credentials();
		if ( null === $credentials ) {
			return self::error( 'presswow_console_credentials_missing', 'Console update credentials are unavailable.' );
		}

		$temporary = wp_tempnam( basename( $package_data['path'] ) );
		if ( '' === $temporary ) {
			return self::error( 'presswow_console_temporary_file_failed', 'A temporary plugin package could not be created.' );
		}

		$response = wp_safe_remote_get(
			$package,
			array(
				'headers'     => self::authentication_headers( $credentials ),
				'redirection' => 0,
				'stream'      => true,
				'filename'    => $temporary,
				'timeout'     => 300,
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			self::delete_partial( $temporary );
			return self::error( 'presswow_console_package_request_failed', 'The plugin package could not be downloaded.' );
		}

		$digest = is_file( $temporary ) ? hash_file( 'sha256', $temporary ) : false;
		if ( ! is_string( $digest ) || ! hash_equals( $cached['sha256'], $digest ) ) {
			self::delete_partial( $temporary );
			return self::error( 'presswow_console_package_digest_mismatch', 'The plugin package failed its integrity check.' );
		}

		return $temporary;
	}

	/**
	 * Request one authenticated Console JSON object.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function request_json( string $url ): ?array {
		$credentials = self::credentials();
		if ( null === $credentials ) {
			return null;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'headers'     => self::authentication_headers( $credentials ),
				'redirection' => 0,
				'timeout'     => 15,
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		try {
			$data = json_decode( wp_remote_retrieve_body( $response ), true, 32, JSON_THROW_ON_ERROR );
		} catch ( \JsonException ) {
			return null;
		}

		return is_array( $data ) && ! array_is_list( $data ) ? $data : null;
	}

	/**
	 * Normalize the safe native update fields.
	 *
	 * @param array<string, mixed> $metadata Console response.
	 * @return array<string, string>|null
	 */
	private static function normalize_update( array $metadata ): ?array {
		$fields = array( 'slug', 'version', 'url', 'package', 'requires', 'requires_php', 'tested', 'sha256' );
		foreach ( $fields as $field ) {
			if ( ! is_string( $metadata[ $field ] ?? null ) ) {
				return null;
			}
		}
		if (
			self::$plugin_slug !== $metadata['slug']
			|| ! self::is_version( $metadata['version'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/', $metadata['sha256'] )
			|| null === self::parse_package_url( $metadata['package'], $metadata['version'], $metadata['sha256'] )
		) {
			return null;
		}

		return array_intersect_key( $metadata, array_flip( $fields ) );
	}

	/**
	 * Normalize the safe native plugin-information fields.
	 *
	 * @param array<string, mixed> $metadata Console response.
	 * @return array<string, mixed>|null
	 */
	private static function normalize_information( array $metadata ): ?array {
		$fields = array( 'name', 'slug', 'version', 'homepage', 'requires', 'requires_php', 'tested', 'short_description', 'download_link' );
		foreach ( $fields as $field ) {
			if ( ! is_string( $metadata[ $field ] ?? null ) ) {
				return null;
			}
		}
		$sections = $metadata['sections'] ?? null;
		if (
			self::$plugin_slug !== $metadata['slug']
			|| ! self::is_version( $metadata['version'] )
			|| ! is_array( $sections )
			|| array() !== array_filter( $sections, static fn ( mixed $section ): bool => ! is_string( $section ) )
			|| null === self::parse_package_url( $metadata['download_link'], $metadata['version'] )
		) {
			return null;
		}

		$information             = array_intersect_key( $metadata, array_flip( $fields ) );
		$information['sections'] = array_intersect_key( $sections, array_flip( array( 'description', 'changelog' ) ) );
		return $information;
	}

	/**
	 * Validate and parse the exact Console package URL contract.
	 *
	 * @return array{path: string, version: string, sha256: string}|null
	 */
	private static function parse_package_url( string $package, ?string $expected_version = null, ?string $expected_sha256 = null ): ?array {
		$parts = wp_parse_url( $package );
		if (
			! is_array( $parts )
			|| 'https' !== ( $parts['scheme'] ?? null )
			|| 'console.presswow.com' !== ( $parts['host'] ?? null )
			|| isset( $parts['user'] )
			|| isset( $parts['pass'] )
			|| isset( $parts['port'] )
			|| isset( $parts['fragment'] )
			|| ! is_string( $parts['path'] ?? null )
			|| ! is_string( $parts['query'] ?? null )
			|| 1 !== preg_match( '/^sha256=([a-f0-9]{64})$/', $parts['query'], $digest_match )
		) {
			return null;
		}

		$query = array();
		parse_str( $parts['query'], $query );
		if ( array( 'sha256' ) !== array_keys( $query ) || ! is_string( $query['sha256'] ) || $digest_match[1] !== $query['sha256'] ) {
			return null;
		}

		$path_pattern = '#^/wp-json/presswow-console/v1/plugins/' . preg_quote( self::$plugin_slug, '#' ) . '/versions/([^/]+)/package$#';
		if ( 1 !== preg_match( $path_pattern, $parts['path'], $path_match ) ) {
			return null;
		}
		$version = rawurldecode( $path_match[1] );
		if ( rawurlencode( $version ) !== $path_match[1] || ! self::is_version( $version ) ) {
			return null;
		}
		if ( null !== $expected_version && $expected_version !== $version ) {
			return null;
		}
		if ( null !== $expected_sha256 && $expected_sha256 !== $query['sha256'] ) {
			return null;
		}

		return array(
			'path'    => $parts['path'],
			'version' => $version,
			'sha256'  => $query['sha256'],
		);
	}

	/**
	 * Read the exact update offer cached by WordPress for this plugin.
	 *
	 * @return array{package: string, version: string, sha256: string}|null
	 */
	private static function cached_update(): ?array {
		$transient = get_site_transient( 'update_plugins' );
		$responses = is_object( $transient ) ? ( $transient->response ?? null ) : null;
		$cached    = is_array( $responses ) ? ( $responses[ self::$plugin_file ] ?? null ) : null;
		$data      = is_object( $cached ) ? get_object_vars( $cached ) : ( is_array( $cached ) ? $cached : null );
		if ( ! is_array( $data ) ) {
			return null;
		}

		$package = $data['package'] ?? null;
		$version = $data['new_version'] ?? null;
		$sha256  = $data['sha256'] ?? null;
		if ( ! is_string( $package ) || ! is_string( $version ) || ! is_string( $sha256 ) ) {
			return null;
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $sha256 ) || null === self::parse_package_url( $package, $version, $sha256 ) ) {
			return null;
		}

		return compact( 'package', 'version', 'sha256' );
	}

	/**
	 * Read credentials at request time without persisting them.
	 *
	 * @return array{user: string, license: string}|null
	 */
	private static function credentials(): ?array {
		$user    = defined( 'PW_CONSOLE_USER' ) ? constant( 'PW_CONSOLE_USER' ) : null;
		$license = defined( 'PW_CONSOLE_LICENSE' ) ? constant( 'PW_CONSOLE_LICENSE' ) : null;
		if ( ! is_string( $user ) || '' === $user || ! is_string( $license ) || '' === $license ) {
			return null;
		}

		return array(
			'user'    => $user,
			'license' => $license,
		);
	}

	/**
	 * Build authenticated request headers.
	 *
	 * @param array{user: string, license: string} $credentials Request credentials.
	 * @return array<string, string>
	 */
	private static function authentication_headers( array $credentials ): array {
		return array(
			'Accept'        => 'application/json',
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic Authentication requires Base64.
			'Authorization' => 'Basic ' . base64_encode( $credentials['user'] . ':' . $credentials['license'] ),
		);
	}

	/**
	 * Confirm the generated client is registered only for the Console origin.
	 */
	private static function is_console_origin( string $url ): bool {
		return 'https://console.presswow.com' === $url;
	}

	/**
	 * Accept the Console semantic-version route alphabet without path syntax.
	 */
	private static function is_version( string $version ): bool {
		$identifier = '(?:0|[1-9][0-9]*|[0-9]*[A-Za-z-][0-9A-Za-z-]*)';
		$pattern    = '/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)'
		. '(?:-' . $identifier . '(?:\.' . $identifier . ')*)?'
		. '(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D';
		return 1 === preg_match( $pattern, $version );
	}

	/**
	 * Delete a streamed partial package.
	 */
	private static function delete_partial( string $path ): void {
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Return a stable, non-sensitive updater error.
	 */
	private static function error( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message );
	}
}
