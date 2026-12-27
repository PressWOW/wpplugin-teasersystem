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
		$registrar = Plugin::instance()->get_service( 'abilities_registrar' );
		self::assertInstanceOf( Abilities_Registrar::class, $registrar );

		$category = wp_get_ability_category( Abilities_Registrar::CATEGORY_SLUG );
		self::assertNotNull( $category );

		$list_ability    = wp_get_ability( 'presswow-teasersystem/list-templates' );
		$resolve_ability = wp_get_ability( 'presswow-teasersystem/resolve-template' );

		self::assertNotNull( $list_ability );
		self::assertNotNull( $resolve_ability );
		self::assertSame( Abilities_Registrar::CATEGORY_SLUG, $list_ability->get_category() );
		self::assertSame( Abilities_Registrar::CATEGORY_SLUG, $resolve_ability->get_category() );
		self::assertSame( array( 'edit_posts' ), $list_ability->get_required_capabilities() );
		self::assertSame( array( 'edit_posts' ), $resolve_ability->get_required_capabilities() );
		self::assertTrue( (bool) $list_ability->get_meta_item( 'public', false ) );
		self::assertTrue( (bool) $list_ability->get_meta_item( 'show_in_rest', false ) );
		self::assertTrue( (bool) $resolve_ability->get_meta_item( 'public', false ) );
		self::assertTrue( (bool) $resolve_ability->get_meta_item( 'show_in_rest', false ) );
	}

	public function test_list_templates_ability_requires_capability_and_filters_by_post_type(): void {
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

		$ability = wp_get_ability( 'presswow-teasersystem/list-templates' );
		self::assertNotNull( $ability );

		wp_set_current_user( $this->subscriber_id );
		$denied = $ability->execute();
		self::assertWPError( $denied );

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
		self::assertSame( array( 'page' ), $filtered['templates'][0]['assigned_post_types'] );

		$invalid = $ability->execute( array( 'post_type' => 'attachment' ) );
		self::assertWPError( $invalid );
		self::assertSame( 'presswow_teasersystem_invalid_post_type', $invalid->get_error_code() );
	}

	public function test_resolve_template_ability_respects_post_read_access_and_resolution_order(): void {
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

		$post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Target Post',
			)
		);

		$ability = wp_get_ability( 'presswow-teasersystem/resolve-template' );
		self::assertNotNull( $ability );

		$admin_id   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author_id  = self::factory()->user->create( array( 'role' => 'author' ) );
		$private_id = self::factory()->post->create(
			array(
				'post_author' => $admin_id,
				'post_status' => 'private',
				'post_title'  => 'Admin Private Post',
			)
		);

		wp_set_current_user( $author_id );
		$private_denied = $ability->execute( array( 'post_id' => $private_id ) );
		self::assertWPError( $private_denied );

		wp_set_current_user( $this->editor_id );
		$resolved_default = $ability->execute( array( 'post_id' => $post_id ) );
		self::assertSame(
			array(
				'post_id'     => $post_id,
				'template_id' => $default_template,
				'resolved'    => true,
			),
			$resolved_default
		);

		$resolved_explicit = $ability->execute(
			array(
				'post_id'              => $post_id,
				'explicit_template_id' => $explicit_template,
			)
		);
		self::assertSame( $explicit_template, $resolved_explicit['template_id'] );

		$missing = $ability->execute( array( 'post_id' => 999999 ) );
		self::assertWPError( $missing );
		self::assertSame( 'presswow_teasersystem_post_not_found', $missing->get_error_code() );
	}
}
