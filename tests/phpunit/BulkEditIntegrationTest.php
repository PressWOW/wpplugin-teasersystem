<?php
/**
 * Bulk Edit integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Integrations\Bulk_Edit_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

final class BulkEditIntegrationTest extends \WP_UnitTestCase {
	public function test_register_bulk_fields_appends_hidden_override_fields_for_public_post_types(): void {
		$post_type_service = new Post_Type_Service();
		$integration       = new Bulk_Edit_Integration( $post_type_service );
		$existing          = array( 'key' => 'existing', 'type' => 'text', 'field_type' => 'meta', 'default' => true );

		$fields = $integration->register_bulk_fields( array( $existing ), 'post' );

		self::assertCount( 3, $fields );
		self::assertSame( $existing, $fields[0] );

		$expected_types = $post_type_service->get_public_post_type_names();
		self::assertSame( Meta_Keys::TITLE_OVERRIDE, $fields[1]['key'] );
		self::assertSame( 'text', $fields[1]['type'] );
		self::assertSame( 'meta', $fields[1]['field_type'] );
		self::assertFalse( $fields[1]['default'] );
		self::assertSame( $expected_types, $fields[1]['post_types'] );

		self::assertSame( Meta_Keys::EXCERPT_OVERRIDE, $fields[2]['key'] );
		self::assertSame( 'textarea', $fields[2]['type'] );
		self::assertSame( 'meta', $fields[2]['field_type'] );
		self::assertFalse( $fields[2]['default'] );
		self::assertSame( $expected_types, $fields[2]['post_types'] );
	}

	public function test_register_hooks_gates_on_pwbulk_version_constant(): void {
		self::assertFalse( defined( 'PWBULK_VERSION' ) );

		$integration = new Bulk_Edit_Integration( new Post_Type_Service() );
		$callback    = array( $integration, 'register_bulk_fields' );

		try {
			$integration->register_hooks();
			self::assertFalse( has_filter( 'pwbulk_register_fields', $callback ) );

			define( 'PWBULK_VERSION', 'test' );
			$integration->register_hooks();
			self::assertSame( 10, has_filter( 'pwbulk_register_fields', $callback ) );

			$fields = apply_filters( 'pwbulk_register_fields', array( array( 'key' => 'existing' ) ), 'post' );
			self::assertSame(
				array( 'existing', Meta_Keys::TITLE_OVERRIDE, Meta_Keys::EXCERPT_OVERRIDE ),
				array_column( $fields, 'key' )
			);
		} finally {
			remove_filter( 'pwbulk_register_fields', $callback, 10 );
		}
	}
}
