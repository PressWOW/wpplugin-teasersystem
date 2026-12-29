<?php
/**
 * Infrastructure, admin surface, meta authorization, and uninstall integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Admin\Editor_Assets;
use PressWOW\TeaserSystem\Admin\Template_Status_UI;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

final class InfrastructureIntegrationTest extends \WP_UnitTestCase {
	public function test_plugin_registers_core_post_type_block_category_assets_and_meta_via_hooks(): void {
		$post_type = get_post_type_object( Teaser_Template_Post_Type::POST_TYPE );
		self::assertInstanceOf( \WP_Post_Type::class, $post_type );
		self::assertFalse( $post_type->public );
		self::assertTrue( $post_type->show_ui );
		self::assertTrue( $post_type->show_in_rest );
		self::assertSame( 'pwts_template', $post_type->rest_base );
		self::assertTrue( post_type_supports( Teaser_Template_Post_Type::POST_TYPE, 'editor' ) );
		self::assertTrue( post_type_supports( Teaser_Template_Post_Type::POST_TYPE, 'custom-fields' ) );
		self::assertTrue( post_type_supports( Teaser_Template_Post_Type::POST_TYPE, 'multilanguage' ) );

		$block_type = \WP_Block_Type_Registry::get_instance()->get_registered( 'pwts/teaser' );
		self::assertInstanceOf( \WP_Block_Type::class, $block_type );
		self::assertIsCallable( $block_type->render_callback );
		self::assertContains( 'pwts-teaser-editor-style', $block_type->editor_style_handles );
		self::assertTrue( wp_style_is( 'pwts-teaser-editor-style', 'registered' ) );
		self::assertNotEmpty( $block_type->style_handles );
		foreach ( $block_type->style_handles as $style_handle ) {
			self::assertTrue( wp_style_is( $style_handle, 'registered' ) );
		}
		foreach ( $block_type->editor_script_handles as $script_handle ) {
			self::assertSame( 'defer', wp_scripts()->get_data( $script_handle, 'strategy' ) );
		}

		// Exercise real block_categories_all hook rather than instantiating Block_Registrar directly.
		$categories = apply_filters( 'block_categories_all', array(), new \WP_Block_Editor_Context() );
		self::assertContains( 'pwts', array_column( $categories, 'slug' ) );

		// Meta keys must already be registered by init hook (without manual register_meta() call).
		foreach ( array( Meta_Keys::ASSIGNED_POST_TYPES, Meta_Keys::DEFAULT_POST_TYPES, Meta_Keys::WHOLE_CLICKABLE ) as $key ) {
			self::assertTrue( registered_meta_key_exists( 'post', $key, Teaser_Template_Post_Type::POST_TYPE ) );
		}
		foreach ( array( Meta_Keys::DEFAULT_TEMPLATE_ID, Meta_Keys::TITLE_OVERRIDE, Meta_Keys::EXCERPT_OVERRIDE, Meta_Keys::IMAGE_OVERRIDE_ID ) as $key ) {
			self::assertTrue( registered_meta_key_exists( 'post', $key, 'post' ) );
		}
	}

	public function test_meta_auth_and_sanitization_enforce_edit_post_and_valid_post_types(): void {
		global $wp_rest_server;
		$previous_server = $wp_rest_server;
		$wp_rest_server  = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		$editor_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$author_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$template_id   = self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE, 'post_author' => $editor_id, 'post_status' => 'publish' ) );
		$post_id       = self::factory()->post->create( array( 'post_author' => $editor_id, 'post_status' => 'publish' ) );

		try {
			// Unauthorized users cannot write protected _pwts_* meta on posts or templates.
			foreach ( array( $subscriber_id, $author_id ) as $unauthorized_id ) {
				wp_set_current_user( $unauthorized_id );

				$denied_post = new \WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
				$denied_post->set_param( 'meta', array( Meta_Keys::TITLE_OVERRIDE => 'Unauthorized' ) );
				self::assertSame( 403, rest_do_request( $denied_post )->get_status() );

				$denied_tpl = new \WP_REST_Request( 'POST', '/wp/v2/pwts_template/' . $template_id );
				$denied_tpl->set_param( 'meta', array( Meta_Keys::ASSIGNED_POST_TYPES => array( 'post' ) ) );
				self::assertSame( 403, rest_do_request( $denied_tpl )->get_status() );
			}

			// Authorized editor writes sanitize post types, strip tags, and preserve textarea newlines.
			wp_set_current_user( $editor_id );
			$template_req = new \WP_REST_Request( 'POST', '/wp/v2/pwts_template/' . $template_id );
			$template_req->set_param(
				'meta',
				array(
					Meta_Keys::ASSIGNED_POST_TYPES => array( 'post', 'attachment', 'pwts_template', 'post', 'nonexistent' ),
					Meta_Keys::WHOLE_CLICKABLE     => true,
				)
			);
			self::assertSame( 200, rest_do_request( $template_req )->get_status() );
			self::assertSame( array( 'post' ), get_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
			self::assertTrue( (bool) get_post_meta( $template_id, Meta_Keys::WHOLE_CLICKABLE, true ) );

			$post_req = new \WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
			$post_req->set_param(
				'meta',
				array(
					Meta_Keys::TITLE_OVERRIDE   => "<b>Clean</b>\nTitle",
					Meta_Keys::EXCERPT_OVERRIDE => "Line one\n<b>Line two</b>",
				)
			);
			self::assertSame( 200, rest_do_request( $post_req )->get_status() );
			self::assertSame( 'Clean Title', get_post_meta( $post_id, Meta_Keys::TITLE_OVERRIDE, true ) );
			self::assertSame( "Line one\nLine two", get_post_meta( $post_id, Meta_Keys::EXCERPT_OVERRIDE, true ) );
		} finally {
			$wp_rest_server = $previous_server;
			wp_set_current_user( 0 );
		}
	}

	public function test_teaser_block_is_excluded_only_in_teaser_template_editor_via_hook(): void {
		$template = get_post( self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE ) ) );
		$post     = get_post( self::factory()->post->create() );
		self::assertInstanceOf( \WP_Post::class, $template );
		self::assertInstanceOf( \WP_Post::class, $post );

		$template_context = new \WP_Block_Editor_Context( array( 'post' => $template ) );
		$post_context     = new \WP_Block_Editor_Context( array( 'post' => $post ) );
		$allowed          = array( 'core/paragraph', 'pwts/teaser' );

		self::assertSame( array( 'core/paragraph' ), apply_filters( 'allowed_block_types_all', $allowed, $template_context ) );
		self::assertSame( $allowed, apply_filters( 'allowed_block_types_all', $allowed, $post_context ) );
		self::assertFalse( apply_filters( 'allowed_block_types_all', false, $template_context ) );

		$all_registered = apply_filters( 'allowed_block_types_all', true, $template_context );
		self::assertIsArray( $all_registered );
		self::assertContains( 'core/paragraph', $all_registered );
		self::assertNotContains( 'pwts/teaser', $all_registered );
	}

	public function test_editor_assets_enqueues_config_translations_and_gates_media(): void {
		$editor_assets = Plugin::instance()->get_service( 'editor_assets' );
		self::assertInstanceOf( Editor_Assets::class, $editor_assets );

		$previous_screen = $GLOBALS['current_screen'] ?? null;
		$previous_user   = get_current_user_id();
		$contributor_id  = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$editor_id       = self::factory()->user->create( array( 'role' => 'editor' ) );

		try {
			wp_set_current_user( $editor_id );
			set_current_screen( Teaser_Template_Post_Type::POST_TYPE );
			$media_before = did_action( 'wp_enqueue_media' );

			$editor_assets->enqueue();

			self::assertTrue( wp_script_is( 'pwts-editor-config', 'enqueued' ) );
			self::assertTrue( wp_script_is( 'pwts-editor', 'enqueued' ) );
			self::assertTrue( wp_style_is( 'pwts-editor', 'enqueued' ) );
			self::assertSame( 'defer', wp_scripts()->get_data( 'pwts-editor', 'strategy' ) );
			self::assertSame( 'presswow-teasersystem', wp_scripts()->registered['pwts-editor']->textdomain ?? null );
			self::assertSame( $media_before, did_action( 'wp_enqueue_media' ) );

			$before = wp_scripts()->get_data( 'pwts-editor-config', 'before' );
			$before = is_array( $before ) ? implode( "\n", $before ) : (string) $before;
			self::assertStringContainsString( 'window.pwtsEditorConfig', $before );
			self::assertStringContainsString( '"restNamespace":"\/pwts\/v1"', $before );
			self::assertStringContainsString( '"templatePostType":"pwts_template"', $before );
			self::assertStringContainsString( Meta_Keys::TITLE_OVERRIDE, $before );

			set_current_screen( 'post' );
			wp_set_current_user( $contributor_id );
			$editor_assets->enqueue();
			self::assertSame( $media_before, did_action( 'wp_enqueue_media' ) );

			wp_set_current_user( $editor_id );
			$editor_assets->enqueue();
			self::assertSame( $media_before + 1, did_action( 'wp_enqueue_media' ) );
		} finally {
			if ( null === $previous_screen ) {
				unset( $GLOBALS['current_screen'] );
			} else {
				$GLOBALS['current_screen'] = $previous_screen;
			}
			wp_set_current_user( $previous_user );
		}
	}

	public function test_template_status_ui_hides_template_statuses_without_affecting_posts(): void {
		$ui       = Plugin::instance()->get_service( 'template_status_ui' );
		$template = get_post( self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE, 'post_status' => 'draft' ) ) );
		$post     = get_post( self::factory()->post->create( array( 'post_status' => 'draft' ) ) );

		self::assertInstanceOf( Template_Status_UI::class, $ui );
		self::assertInstanceOf( \WP_Post::class, $template );
		self::assertInstanceOf( \WP_Post::class, $post );

		self::assertSame( array(), $ui->hide_template_post_states( array( 'draft' => 'Draft' ), $template ) );
		self::assertSame( array( 'draft' => 'Draft' ), $ui->hide_template_post_states( array( 'draft' => 'Draft' ), $post ) );
		self::assertSame( '', $ui->hide_template_date_status( 'Last Modified', $template, 'date', 'list' ) );
		self::assertSame( 'Last Modified', $ui->hide_template_date_status( 'Last Modified', $post, 'date', 'list' ) );
		self::assertSame(
			array( 'all' => 'All', 'mine' => 'Mine', 'trash' => 'Trash' ),
			$ui->hide_template_status_views( array( 'all' => 'All', 'mine' => 'Mine', 'publish' => 'Published', 'draft' => 'Draft', 'trash' => 'Trash' ) )
		);
	}

	public function test_public_post_type_service_filters_options_and_sanitizes_slugs(): void {
		$service = Plugin::instance()->get_service( 'post_type_service' );
		self::assertInstanceOf( Post_Type_Service::class, $service );
		self::assertFalse( $service->is_public_post_type( 'attachment' ) );
		self::assertFalse( $service->is_public_post_type( Teaser_Template_Post_Type::POST_TYPE ) );
		self::assertSame( array( 'post' ), $service->sanitize_post_type_names( array( 'post', array( 'bad' ), 'attachment', 'post' ) ) );

		$filter = static function ( array $post_types ): array {
			unset( $post_types['page'] );
			return $post_types;
		};
		add_filter( 'pwts_public_post_types', $filter );
		try {
			self::assertTrue( $service->is_public_post_type( 'post' ) );
			self::assertFalse( $service->is_public_post_type( 'page' ) );
			self::assertContains( 'post', array_column( $service->get_public_post_type_options(), 'name' ) );
		} finally {
			remove_filter( 'pwts_public_post_types', $filter );
		}
	}

	public function test_uninstall_removes_templates_and_plugin_meta_while_preserving_other_content(): void {
		$templates = array(
			self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE, 'post_status' => 'publish' ) ),
			self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE, 'post_status' => 'draft' ) ),
			self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE, 'post_status' => 'trash' ) ),
		);
		$regular_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$meta_keys    = array(
			Meta_Keys::ASSIGNED_POST_TYPES,
			Meta_Keys::DEFAULT_POST_TYPES,
			Meta_Keys::WHOLE_CLICKABLE,
			Meta_Keys::DEFAULT_TEMPLATE_ID,
			Meta_Keys::TITLE_OVERRIDE,
			Meta_Keys::EXCERPT_OVERRIDE,
			Meta_Keys::IMAGE_OVERRIDE_ID,
		);
		foreach ( $meta_keys as $key ) {
			update_post_meta( $regular_post, $key, 'value' );
		}
		update_post_meta( $regular_post, '_other_meta_keep', 'preserved' );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', PWTS_BASENAME );
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';

		foreach ( $templates as $id ) {
			self::assertNull( get_post( $id ) );
		}
		self::assertInstanceOf( \WP_Post::class, get_post( $regular_post ) );
		foreach ( $meta_keys as $key ) {
			self::assertFalse( metadata_exists( 'post', $regular_post, $key ) );
		}
		self::assertSame( 'preserved', get_post_meta( $regular_post, '_other_meta_keep', true ) );
	}
}
