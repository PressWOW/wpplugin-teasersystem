<?php
/**
 * Native Console update client behavior tests.
 */

declare( strict_types=1 );

namespace {
	if ( ! class_exists( 'WP_Error' ) ) {
		final class WP_Error {
			public function __construct( private string $code, private string $message ) {}
			public function get_error_code(): string { return $this->code; }
			public function get_error_message(): string { return $this->message; }
		}
	}
}

namespace PressWOW\TeaserSystem\Generated {
	function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$GLOBALS['pwts_console_filters'][ $hook ] = array( $callback, $priority, $accepted_args );
	}

	function plugin_basename( string $file ): string {
		return 'presswow-teasersystem/' . basename( $file );
	}

	function is_wp_error( mixed $value ): bool {
		return $value instanceof \WP_Error;
	}

	function wp_safe_remote_get( string $url, array $args = array() ): array|\WP_Error {
		$GLOBALS['pwts_console_requests'][] = array( 'url' => $url, 'args' => $args );
		$response = array_shift( $GLOBALS['pwts_console_responses'] );
		if ( $response instanceof \WP_Error ) {
			return $response;
		}
		if ( true === ( $args['stream'] ?? false ) && isset( $response['body_bytes'] ) ) {
			file_put_contents( $args['filename'], $response['body_bytes'] );
		}

		return array(
			'response' => array( 'code' => $response['code'] ?? 200 ),
			'body'     => $response['body'] ?? '',
		);
	}

	function wp_remote_retrieve_response_code( array $response ): int {
		return (int) ( $response['response']['code'] ?? 0 );
	}

	function wp_remote_retrieve_body( array $response ): string {
		return (string) ( $response['body'] ?? '' );
	}

	function wp_parse_url( string $url ): array|false {
		return parse_url( $url );
	}

	function wp_tempnam( string $filename = '', string $dir = '' ): string|false {
		$file = tempnam( sys_get_temp_dir(), 'pwts-console-' );
		if ( false !== $file ) {
			$GLOBALS['pwts_console_temporary_files'][] = $file;
		}
		return $file;
	}

	function wp_delete_file( string $file ): void {
		if ( is_file( $file ) ) {
			unlink( $file );
		}
	}

	function get_site_transient( string $name ): mixed {
		return 'update_plugins' === $name ? $GLOBALS['pwts_console_update_plugins'] : false;
	}
}

namespace PressWOW\Tests\Unit {

	use PHPUnit\Framework\TestCase;
	use PressWOW\TeaserSystem\Generated\Console_Update_Client;
	use WP_Error;

	final class Console_Update_Client_Test extends TestCase {

		/**
		 * @runInSeparateProcess
		 * @preserveGlobalState disabled
		 */
		public function test_generated_client_uses_native_console_contract(): void {
			$plugin_dir = dirname( __DIR__, 3 );
			$client     = $plugin_dir . '/src/Generated/Console_Update_Client.php';
			self::assertFileExists( $client );

			$GLOBALS['pwts_console_filters']         = array();
			$GLOBALS['pwts_console_requests']        = array();
			$GLOBALS['pwts_console_responses']       = array();
			$GLOBALS['pwts_console_temporary_files'] = array();
			$GLOBALS['pwts_console_update_plugins']  = false;

			require_once $client;
			$client_state = new \ReflectionClass( Console_Update_Client::class );
			foreach ( array( 'plugin_file', 'plugin_slug', 'update_uri', 'console_url' ) as $property_name ) {
				$client_state->getProperty( $property_name )->setValue( null, '' );
			}

			$plugin_file = $plugin_dir . '/presswow-teasersystem.php';
			$plugin_key  = 'presswow-teasersystem/presswow-teasersystem.php';
			$slug        = 'presswow-teasersystem';
			$update_uri  = 'https://console.presswow.com/plugins/presswow-teasersystem';
			$digest      = hash( 'sha256', 'valid teaser system package' );
			$package     = 'https://console.presswow.com/wp-json/presswow-console/v1/plugins/presswow-teasersystem/versions/3.8.0%2Bbuild.1/package?sha256=' . $digest;
			$update      = array(
				'slug'         => $slug,
				'version'      => '3.8.0+build.1',
				'url'          => 'https://presswow.com/teasersystem',
				'package'      => $package,
				'requires'     => '7.0',
				'requires_php' => '8.2',
				'tested'       => '7.0',
				'sha256'       => $digest,
			);
			$details = array(
				'name'              => 'PressWOW Teaser System',
				'slug'              => $slug,
				'version'           => '3.8.0+build.1',
				'homepage'          => 'https://presswow.com/teasersystem',
				'requires'          => '7.0',
				'requires_php'      => '8.2',
				'tested'            => '7.0',
				'short_description' => 'Reusable teaser templates, overrides, and dynamic rendering.',
				'sections'          => array( 'description' => 'Reusable teaser rendering workflows.', 'changelog' => 'Console update support.' ),
				'download_link'     => $package,
			);

			Console_Update_Client::register( $plugin_file, $slug, $update_uri, 'https://console.presswow.com' );
			self::assertSame( $plugin_key, $client_state->getProperty( 'plugin_file' )->getValue() );
			$update_callback   = $GLOBALS['pwts_console_filters']['update_plugins_console.presswow.com'][0] ?? null;
			$details_callback  = $GLOBALS['pwts_console_filters']['plugins_api'][0] ?? null;
			$download_callback = $GLOBALS['pwts_console_filters']['upgrader_pre_download'][0] ?? null;
			if ( function_exists( 'wp' ) && ! is_callable( $update_callback ) ) {
				$client_state->getProperty( 'plugin_file' )->setValue( null, $plugin_key );
				$client_state->getProperty( 'plugin_slug' )->setValue( null, $slug );
				$client_state->getProperty( 'update_uri' )->setValue( null, $update_uri );
				$client_state->getProperty( 'console_url' )->setValue( null, 'https://console.presswow.com' );
				$update_callback   = array( Console_Update_Client::class, 'filter_update' );
				$details_callback  = array( Console_Update_Client::class, 'filter_plugin_information' );
				$download_callback = array( Console_Update_Client::class, 'filter_pre_download' );
			}
			self::assertIsCallable( $update_callback );
			self::assertIsCallable( $details_callback );
			self::assertIsCallable( $download_callback );

			$request_count = count( $GLOBALS['pwts_console_requests'] );
			self::assertFalse( $update_callback( false, array( 'UpdateURI' => $update_uri ), $plugin_key, array() ) );
			self::assertCount( $request_count, $GLOBALS['pwts_console_requests'], 'Missing request-time constants must prevent HTTP.' );

			define( 'PW_CONSOLE_USER', 'teasersystem-user' );
			define( 'PW_CONSOLE_LICENSE', 'teasersystem-license' );
			$sentinel_update  = (object) array( 'sentinel' => 'update' );
			$sentinel_details = (object) array( 'sentinel' => 'details' );
			$sentinel_error   = new WP_Error( 'sentinel', 'Sentinel.' );
			$request_count    = count( $GLOBALS['pwts_console_requests'] );
			self::assertSame( $sentinel_update, $update_callback( $sentinel_update, array( 'UpdateURI' => $update_uri ), $plugin_key, array() ) );
			self::assertSame( $sentinel_details, $details_callback( $sentinel_details, 'plugin_information', (object) array( 'slug' => $slug ) ) );
			self::assertSame( $sentinel_error, $details_callback( $sentinel_error, 'plugin_information', (object) array( 'slug' => $slug ) ) );
			self::assertCount( $request_count, $GLOBALS['pwts_console_requests'], 'Existing native results must prevent HTTP.' );

			$GLOBALS['pwts_console_responses'][] = array( 'body' => '[]' );
			self::assertFalse( $update_callback( false, array( 'UpdateURI' => $update_uri ), $plugin_key, array() ) );
			$foreign = $update;
			$foreign['package'] = 'https://example.com/package.zip?sha256=' . $digest;
			$GLOBALS['pwts_console_responses'][] = array( 'body' => json_encode( $foreign, JSON_THROW_ON_ERROR ) );
			self::assertFalse( $update_callback( false, array( 'UpdateURI' => $update_uri ), $plugin_key, array() ) );

			$GLOBALS['pwts_console_responses'][] = array( 'body' => json_encode( $update, JSON_THROW_ON_ERROR ) );
			$offer = $update_callback( false, array( 'UpdateURI' => $update_uri ), $plugin_key, array() );
			self::assertIsArray( $offer );
			self::assertSame( $package, $offer['package'] ?? null );
			self::assertSame( $digest, $offer['sha256'] ?? null );
			$metadata_request = end( $GLOBALS['pwts_console_requests'] );
			self::assertSame( 'https://console.presswow.com/wp-json/presswow-console/v1/plugins/presswow-teasersystem/update', $metadata_request['url'] ?? null );
			self::assertSame( 'Basic ' . base64_encode( 'teasersystem-user:teasersystem-license' ), $metadata_request['args']['headers']['Authorization'] ?? null );

			$GLOBALS['pwts_console_responses'][] = array( 'body' => json_encode( $details, JSON_THROW_ON_ERROR ) );
			$information = $details_callback( false, 'plugin_information', (object) array( 'slug' => $slug ) );
			self::assertIsObject( $information );
			self::assertSame( 'PressWOW Teaser System', $information->name ?? null );
			self::assertSame( $package, $information->download_link ?? null );

			$request_count = count( $GLOBALS['pwts_console_requests'] );
			self::assertInstanceOf( WP_Error::class, $download_callback( false, 'https://example.com/package.zip?sha256=' . $digest, null, array( 'plugin' => $plugin_key ) ) );
			self::assertInstanceOf( WP_Error::class, $download_callback( false, $package . '&sha256=' . $digest, null, array( 'plugin' => $plugin_key ) ) );
			self::assertCount( $request_count, $GLOBALS['pwts_console_requests'], 'Foreign and duplicate-query packages must fail before HTTP.' );

			$GLOBALS['pwts_console_update_plugins'] = (object) array(
				'response' => array(
					$plugin_key => (object) array(
						'package'     => $package,
						'new_version' => '3.8.0+build.1',
						'sha256'      => $digest,
					),
				),
			);
			$GLOBALS['pwts_console_responses'][] = array( 'body_bytes' => 'valid teaser system package' );
			$downloaded = $download_callback( false, $package, null, array( 'plugin' => $plugin_key ) );
			self::assertIsString( $downloaded );
			self::assertFileExists( $downloaded );
			self::assertSame( 'valid teaser system package', file_get_contents( $downloaded ) );
			$package_request = end( $GLOBALS['pwts_console_requests'] );
			self::assertTrue( $package_request['args']['stream'] ?? false );
			self::assertSame( 0, $package_request['args']['redirection'] ?? null );
			self::assertSame( $downloaded, $package_request['args']['filename'] ?? null );
			unlink( $downloaded );

			$GLOBALS['pwts_console_responses'][] = array( 'body_bytes' => 'tampered package' );
			$digest_error = $download_callback( false, $package, null, array( 'plugin' => $plugin_key ) );
			$partial      = end( $GLOBALS['pwts_console_temporary_files'] );
			self::assertInstanceOf( WP_Error::class, $digest_error );
			self::assertSame( 'presswow_console_package_digest_mismatch', $digest_error->get_error_code() );
			self::assertIsString( $partial );
			self::assertFileDoesNotExist( $partial );

			$GLOBALS['pwts_console_responses'][] = new WP_Error( 'unsafe_upstream', 'Unsafe upstream detail.' );
			$request_error = $download_callback( false, $package, null, array( 'plugin' => $plugin_key ) );
			$partial       = end( $GLOBALS['pwts_console_temporary_files'] );
			self::assertInstanceOf( WP_Error::class, $request_error );
			self::assertSame( 'presswow_console_package_request_failed', $request_error->get_error_code() );
			self::assertSame( 'The plugin package could not be downloaded.', $request_error->get_error_message() );
			self::assertIsString( $partial );
			self::assertFileDoesNotExist( $partial );
		}
	}
}
