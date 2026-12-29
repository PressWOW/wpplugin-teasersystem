<?php
/**
 * WordPress Abilities API integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Abilities\Abilities_Registrar;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

final class AbilitiesIntegrationTest extends \WP_UnitTestCase {
	private int $editor_id;
	private int $subscriber_id;

	public function set_up(): void {
		parent::set_up();

		$this->editor_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
	}

	public function test_abilities_category_and_read_only_abilities_are_registered(): void {
		self::assertInstanceOf( Abilities_Registrar::class, Plugin::instance()->get_service( 'abilities_registrar' ) );
		self::assertNotNull( wp_get_ability_category( Abilities_Registrar::CATEGORY_SLUG ) );

		foreach ( array( 'presswow-teasersystem/list-templates', 'presswow-teasersystem/resolve-template' ) as $name ) {
			$ability = wp_get_ability( $name );
			self::assertNotNull( $ability );
			self::assertSame( Abilities_Registrar::CATEGORY_SLUG, $ability->get_category() );
			self::assertSame( array( 'edit_posts' ), $ability->get_required_capabilities() );
			self::assertTrue( (bool) $ability->get_meta_item( 'public', false ) );
			self::assertTrue( (bool) $ability->get_meta_item( 'show_in_rest', false ) );
		}
	}

	public function test_list_templates_ability_enforces_capabilities_context_access_and_filters(): void {
		$post_template_id = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Post Template',
			)
		);
		update_post_meta( $post_template_id, Meta_Keys::ASSIGNED_POST_TYPES, array( 'post' ) );
		update_post_meta( $post_template_id, Meta_Keys::DEFAULT_POST_TYPES, array( 'post' ) );
		update_post_meta( $post_template_id, Meta_Keys::WHOLE_CLICKABLE, true );

		$page_template_id = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Page Template',
			)
		);
		update_post_meta( $page_template_id, Meta_Keys::ASSIGNED_POST_TYPES, array( 'page' ) );

		$admin_id     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id    = self::factory()->user->create( array( 'role' => 'author' ) );
		$private_post = self::factory()->post->create(
			array(
				'post_author' => $admin_id,
				'post_status' => 'private',
				'post_title'  => 'Private Context Post',
			)
		);

		$ability = wp_get_ability( 'presswow-teasersystem/list-templates' );
		self::assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		self::assertWPError( $ability->execute() );

		wp_set_current_user( $author_id );
		self::assertWPError( $ability->execute( array( 'post_type' => 'post', 'context_post_id' => $private_post ) ) );

		wp_set_current_user( $this->editor_id );
		$all = $ability->execute();
		self::assertIsArray( $all );
		$ids = wp_list_pluck( $all['templates'], 'id' );
		self::assertContains( $post_template_id, $ids );
		self::assertContains( $page_template_id, $ids );

		$filtered = $ability->execute( array( 'post_type' => 'page' ) );
		self::assertIsArray( $filtered );
		self::assertCount( 1, $filtered['templates'] );
		self::assertSame( $page_template_id, $filtered['templates'][0]['id'] );
		self::assertSame( 'Page Template', $filtered['templates'][0]['title'] );
		self::assertSame( array( 'page' ), $filtered['templates'][0]['assigned_post_types'] );
		self::assertSame( array(), $filtered['templates'][0]['default_post_types'] );
		self::assertFalse( $filtered['templates'][0]['whole_clickable'] );
		self::assertSame( array( $page_template_id ), $filtered['templates'][0]['translation_ids'] );

		$readable_post = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Readable Context Post' ) );
		$with_context  = $ability->execute( array( 'post_type' => 'post', 'context_post_id' => $readable_post ) );
		self::assertIsArray( $with_context );
		self::assertSame( array( $post_template_id ), wp_list_pluck( $with_context['templates'], 'id' ) );

		$invalid = $ability->execute( array( 'post_type' => 'attachment' ) );
		self::assertWPError( $invalid );
		self::assertSame( 'presswow_teasersystem_invalid_post_type', $invalid->get_error_code() );

		$missing_context = $ability->execute( array( 'post_type' => 'post', 'context_post_id' => 999999 ) );
		self::assertWPError( $missing_context );
		self::assertSame( 'presswow_teasersystem_post_not_found', $missing_context->get_error_code() );
	}

	public function test_resolve_template_ability_respects_read_access_eligibility_and_resolution_order(): void {
		$default_template = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Default Template',
			)
		);
		update_post_meta( $default_template, Meta_Keys::ASSIGNED_POST_TYPES, array( 'post' ) );
		update_post_meta( $default_template, Meta_Keys::DEFAULT_POST_TYPES, array( 'post' ) );

		$explicit_template = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Explicit Template',
			)
		);
		update_post_meta( $explicit_template, Meta_Keys::ASSIGNED_POST_TYPES, array( 'post' ) );

		$post_id    = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Target Post' ) );
		$page_id    = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$admin_id   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$private_id = self::factory()->post->create( array( 'post_author' => $admin_id, 'post_status' => 'private' ) );
		$media_id   = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_title' => 'Attachment' ) );
		self::assertIsInt( $media_id );

		$ability = wp_get_ability( 'presswow-teasersystem/resolve-template' );
		self::assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		self::assertWPError( $ability->execute( array( 'post_id' => $post_id ) ) );

		wp_set_current_user( $author_id );
		self::assertWPError( $ability->execute( array( 'post_id' => $private_id ) ) );

		wp_set_current_user( $this->editor_id );
		self::assertSame(
			array( 'post_id' => $post_id, 'template_id' => $default_template, 'resolved' => true ),
			$ability->execute( array( 'post_id' => $post_id ) )
		);

		$resolved_explicit = $ability->execute( array( 'post_id' => $post_id, 'explicit_template_id' => $explicit_template ) );
		self::assertSame( $explicit_template, $resolved_explicit['template_id'] );

		self::assertSame(
			array( 'post_id' => $page_id, 'template_id' => 0, 'resolved' => false ),
			$ability->execute( array( 'post_id' => $page_id ) )
		);

		$ineligible = $ability->execute( array( 'post_id' => $media_id ) );
		self::assertWPError( $ineligible );
		self::assertSame( 'presswow_teasersystem_invalid_post_type', $ineligible->get_error_code() );

		$missing = $ability->execute( array( 'post_id' => 999999 ) );
		self::assertWPError( $missing );
		self::assertSame( 'presswow_teasersystem_post_not_found', $missing->get_error_code() );
	}
}
