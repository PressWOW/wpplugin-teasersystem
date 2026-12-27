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
	public function test_register_bulk_fields_appends_teaser_override_fields(): void {
		$post_type_service = new Post_Type_Service();
		$integration       = new Bulk_Edit_Integration( $post_type_service );
		$existing_field    = array(
			'name'       => 'Existing',
			'key'        => 'existing',
			'type'       => 'text',
			'field_type' => 'meta',
			'default'    => true,
		);

		$fields = $integration->register_bulk_fields( array( $existing_field ), 'post' );

		self::assertCount( 3, $fields );
		self::assertSame( $existing_field, $fields[0] );
		self::assertSame(
			array(
				'name'       => 'Teaser title override',
				'key'        => Meta_Keys::TITLE_OVERRIDE,
				'type'       => 'text',
				'field_type' => 'meta',
				'default'    => false,
				'post_types' => $post_type_service->get_public_post_type_names(),
			),
			$fields[1]
		);
		self::assertSame(
			array(
				'name'       => 'Teaser excerpt override',
				'key'        => Meta_Keys::EXCERPT_OVERRIDE,
				'type'       => 'textarea',
				'field_type' => 'meta',
				'default'    => false,
				'post_types' => $post_type_service->get_public_post_type_names(),
			),
			$fields[2]
		);
	}

	public function test_register_hooks_respects_bulk_edit_availability(): void {
		self::assertFalse( defined( 'PWBULK_VERSION' ) );

		$integration = new Bulk_Edit_Integration( new Post_Type_Service() );
		$callback    = array( $integration, 'register_bulk_fields' );

		try {
			$integration->register_hooks();

			self::assertFalse( has_filter( 'pwbulk_register_fields', $callback ) );
		} finally {
			remove_filter( 'pwbulk_register_fields', $callback, 10 );
		}

		// PHP constants cannot be undefined, so exercise the present-dependency phase second.
		define( 'PWBULK_VERSION', 'test' );

		$existing = array(
			'name'       => 'Existing',
			'key'        => 'existing',
			'type'       => 'text',
			'field_type' => 'meta',
			'default'    => true,
		);

		try {
			$integration->register_hooks();

			self::assertSame( 10, has_filter( 'pwbulk_register_fields', $callback ) );

			$fields = apply_filters( 'pwbulk_register_fields', array( $existing ), 'post' );

			self::assertIsArray( $fields );
			self::assertSame(
				array( 'existing', Meta_Keys::TITLE_OVERRIDE, Meta_Keys::EXCERPT_OVERRIDE ),
				array_column( $fields, 'key' )
			);
		} finally {
			remove_filter( 'pwbulk_register_fields', $callback, 10 );
		}
	}
}
