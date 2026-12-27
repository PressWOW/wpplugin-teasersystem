<?php
/**
 * Infrastructure integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Admin\Editor_Assets;
use PressWOW\TeaserSystem\Admin\Meta_Registrar;
use PressWOW\TeaserSystem\Admin\Template_Status_UI;
use PressWOW\TeaserSystem\Blocks\Block_Registrar;
use PressWOW\TeaserSystem\Integrations\Bulk_Edit_Integration;
use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Integrations\Polylang_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Post_Type_Service;
use PressWOW\TeaserSystem\Services\Template_Service;

final class InfrastructureIntegrationTest extends \WP_UnitTestCase {
	protected function setUp(): void {
		parent::setUp();

		$meta_registrar = Plugin::instance()->get_service( 'meta_registrar' );

		self::assertInstanceOf( Meta_Registrar::class, $meta_registrar );

		$meta_registrar->register_meta();
	}

	public function test_plugin_registers_core_wordpress_surfaces(): void {
		self::assertInstanceOf(
			Bulk_Edit_Integration::class,
			Plugin::instance()->get_service( 'bulk_edit_integration' )
		);

		self::assertTrue( post_type_exists( Teaser_Template_Post_Type::POST_TYPE ) );

		$post_type = get_post_type_object( Teaser_Template_Post_Type::POST_TYPE );
		self::assertInstanceOf( \WP_Post_Type::class, $post_type );
		self::assertTrue( $post_type->show_ui );
		self::assertTrue( $post_type->show_in_rest );
		self::assertFalse( $post_type->public );

		self::assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'pwts/teaser' ) );

		$categories = ( new Block_Registrar( Plugin::instance()->get_service( 'teaser_block' ) ) )
			->register_block_category( array() );

		self::assertSame( 'pwts', $categories[0]['slug'] );
		self::assertSame( 'Teasers', $categories[0]['title'] );

		$block_type = \WP_Block_Type_Registry::get_instance()->get_registered( 'pwts/teaser' );
		self::assertInstanceOf( \WP_Block_Type::class, $block_type );
		self::assertIsCallable( $block_type->render_callback );
		self::assertContains( 'pwts-teaser-editor-style', $block_type->editor_style_handles );
		self::assertTrue( wp_style_is( 'pwts-teaser-editor-style', 'registered' ) );
	}

	public function test_hookable_services_register_their_wordpress_callbacks(): void {
		$teaser_block = Plugin::instance()->get_service( 'teaser_block' );

		self::assertInstanceOf( \PressWOW\TeaserSystem\Blocks\Teaser_Block::class, $teaser_block );

		$template_post_type = new Teaser_Template_Post_Type();
		$block_registrar    = new Block_Registrar( $teaser_block );
		$meta_registrar     = Plugin::instance()->get_service( 'meta_registrar' );
		$editor_assets      = Plugin::instance()->get_service( 'editor_assets' );
		$template_status_ui = Plugin::instance()->get_service( 'template_status_ui' );

		self::assertInstanceOf( Meta_Registrar::class, $meta_registrar );
		self::assertInstanceOf( Editor_Assets::class, $editor_assets );
		self::assertInstanceOf( Template_Status_UI::class, $template_status_ui );

		$template_post_type->register_hooks();
		$block_registrar->register_hooks();
		$meta_registrar->register_hooks();
		$editor_assets->register_hooks();
		$template_status_ui->register_hooks();

		self::assertNotFalse( has_action( 'init', array( $template_post_type, 'register' ) ) );
		self::assertNotFalse( has_action( 'init', array( $block_registrar, 'register_blocks' ) ) );
		self::assertNotFalse( has_filter( 'block_categories_all', array( $block_registrar, 'register_block_category' ) ) );
		self::assertNotFalse( has_filter( 'allowed_block_types_all', array( $block_registrar, 'exclude_teaser_from_template_editor' ) ) );
		self::assertNotFalse( has_action( 'init', array( $meta_registrar, 'register_meta' ) ) );
		self::assertNotFalse( has_action( 'enqueue_block_editor_assets', array( $editor_assets, 'enqueue' ) ) );
		self::assertNotFalse( has_filter( 'display_post_states', array( $template_status_ui, 'hide_template_post_states' ) ) );
		self::assertNotFalse( has_filter( 'post_date_column_status', array( $template_status_ui, 'hide_template_date_status' ) ) );
		self::assertNotFalse( has_filter( 'views_edit-' . Teaser_Template_Post_Type::POST_TYPE, array( $template_status_ui, 'hide_template_status_views' ) ) );
	}

	public function test_template_post_type_registration_can_be_replayed_for_bootstrap_coverage(): void {
		$post_type = new Teaser_Template_Post_Type();

		$post_type->register();

		$object = get_post_type_object( Teaser_Template_Post_Type::POST_TYPE );

		self::assertInstanceOf( \WP_Post_Type::class, $object );
		self::assertSame( 'Teaser Templates', $object->labels->name );
		self::assertSame( 'Teaser Template', $object->labels->singular_name );
		self::assertSame( 'pwts_template', $object->rest_base );
		self::assertTrue( $object->show_in_rest );
		self::assertTrue( post_type_supports( Teaser_Template_Post_Type::POST_TYPE, 'editor' ) );
		self::assertTrue( post_type_supports( Teaser_Template_Post_Type::POST_TYPE, 'custom-fields' ) );
		self::assertTrue( post_type_supports( Teaser_Template_Post_Type::POST_TYPE, 'multilanguage' ) );
	}

	public function test_multilanguage_hooks_are_registered(): void {
		$integration = Plugin::instance()->get_service( 'multilingual_integration' );

		self::assertInstanceOf( \PressWOW\TeaserSystem\Integrations\Multilingual_Integration::class, $integration );
		self::assertNotFalse( has_filter( 'pwmlang_post_fields', array( $integration, 'register_post_fields' ) ) );
	}

	public function test_block_registration_can_be_replayed_for_bootstrap_coverage(): void {
		$teaser_block = Plugin::instance()->get_service( 'teaser_block' );

		self::assertInstanceOf( \PressWOW\TeaserSystem\Blocks\Teaser_Block::class, $teaser_block );

		$registry = \WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'pwts/teaser' ) ) {
			$registry->unregister( 'pwts/teaser' );
		}

		$registrar = new Block_Registrar( $teaser_block );
		$registrar->register_blocks();

		$block_type = $registry->get_registered( 'pwts/teaser' );

		self::assertInstanceOf( \WP_Block_Type::class, $block_type );
		self::assertIsCallable( $block_type->render_callback );
		self::assertContains( 'pwts-teaser-editor-style', $block_type->editor_style_handles );
		self::assertTrue( wp_style_is( 'pwts-teaser-editor-style', 'registered' ) );
	}

	public function test_teaser_block_is_unavailable_in_teaser_template_editor(): void {
		$teaser_block = Plugin::instance()->get_service( 'teaser_block' );

		self::assertInstanceOf( \PressWOW\TeaserSystem\Blocks\Teaser_Block::class, $teaser_block );

		$template_id = self::factory()->post->create(
			array(
				'post_type' => Teaser_Template_Post_Type::POST_TYPE,
			)
		);
		$post_id     = self::factory()->post->create();
		$template    = get_post( $template_id );
		$post        = get_post( $post_id );

		self::assertInstanceOf( \WP_Post::class, $template );
		self::assertInstanceOf( \WP_Post::class, $post );

		$registrar        = new Block_Registrar( $teaser_block );
		$template_context = new \WP_Block_Editor_Context( array( 'post' => $template ) );
		$post_context     = new \WP_Block_Editor_Context( array( 'post' => $post ) );
		$allowed          = array( 'core/paragraph', 'pwts/teaser' );

		self::assertSame(
			array( 'core/paragraph' ),
			$registrar->exclude_teaser_from_template_editor( $allowed, $template_context )
		);
		self::assertSame( $allowed, $registrar->exclude_teaser_from_template_editor( $allowed, $post_context ) );
		self::assertFalse( $registrar->exclude_teaser_from_template_editor( false, $template_context ) );

		$all_registered = $registrar->exclude_teaser_from_template_editor( true, $template_context );
		self::assertIsArray( $all_registered );
		self::assertContains( 'core/paragraph', $all_registered );
		self::assertNotContains( 'pwts/teaser', $all_registered );
	}

	public function test_plugin_registers_template_and_public_post_meta(): void {
		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::ASSIGNED_POST_TYPES, Teaser_Template_Post_Type::POST_TYPE ) );
		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::DEFAULT_POST_TYPES, Teaser_Template_Post_Type::POST_TYPE ) );
		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::WHOLE_CLICKABLE, Teaser_Template_Post_Type::POST_TYPE ) );

		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::DEFAULT_TEMPLATE_ID, 'post' ) );
		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::TITLE_OVERRIDE, 'post' ) );
		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::EXCERPT_OVERRIDE, 'post' ) );
		self::assertTrue( registered_meta_key_exists( 'post', Meta_Keys::IMAGE_OVERRIDE_ID, 'post' ) );
	}

	public function test_editor_assets_enqueue_rest_config_and_editor_assets(): void {
		$editor_assets = Plugin::instance()->get_service( 'editor_assets' );

		self::assertInstanceOf( Editor_Assets::class, $editor_assets );

		$editor_assets->enqueue();

		self::assertTrue( wp_script_is( 'pwts-editor-config', 'enqueued' ) );
		self::assertTrue( wp_script_is( 'pwts-editor', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'pwts-editor', 'enqueued' ) );
		self::assertSame( 'defer', wp_scripts()->get_data( 'pwts-editor', 'strategy' ) );

		$before = wp_scripts()->get_data( 'pwts-editor-config', 'before' );
		$before = is_array( $before ) ? implode( "\n", $before ) : (string) $before;

		self::assertStringContainsString( 'window.pwtsEditorConfig', $before );
		self::assertStringContainsString( '"restNamespace":"\/pwts\/v1"', $before );
		self::assertStringContainsString( '"templatePostType":"pwts_template"', $before );
		self::assertStringContainsString( Meta_Keys::TITLE_OVERRIDE, $before );
	}

	public function test_template_status_ui_hides_native_status_surfaces(): void {
		$template_status_ui = Plugin::instance()->get_service( 'template_status_ui' );

		self::assertInstanceOf( Template_Status_UI::class, $template_status_ui );

		$template_id = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Hidden status template',
			)
		);
		$template    = get_post( $template_id );

		self::assertInstanceOf( \WP_Post::class, $template );
		self::assertSame( array(), $template_status_ui->hide_template_post_states( array( 'draft' => 'Draft' ), $template ) );
		self::assertSame( '', $template_status_ui->hide_template_date_status( 'Last Modified', $template, 'date', 'list' ) );
		self::assertSame(
			array(
				'all'   => 'All',
				'trash' => 'Trash',
			),
			$template_status_ui->hide_template_status_views(
				array(
					'all'     => 'All',
					'publish' => 'Published',
					'draft'   => 'Draft',
					'trash'   => 'Trash',
				)
			)
		);
	}

	public function test_plugin_registers_deferred_rest_and_ability_audience_hooks(): void {
		$plugin = Plugin::instance();

		self::assertSame( 5, has_action( 'rest_api_init', array( $plugin, 'register_rest_hooks' ) ) );
		self::assertSame( 10, has_action( 'wp_abilities_api_categories_init', array( $plugin, 'register_ability_category' ) ) );
		self::assertSame( 10, has_action( 'wp_abilities_api_init', array( $plugin, 'register_abilities' ) ) );

		$template_service         = $plugin->get_service( 'template_service' );
		$polylang_integration     = $plugin->get_service( 'polylang_integration' );
		$multilingual_integration = $plugin->get_service( 'multilingual_integration' );
		$teaser_template_cpt      = $plugin->get_service( 'teaser_template_post_type' );
		$meta_registrar           = $plugin->get_service( 'meta_registrar' );
		$block_registrar          = $plugin->get_service( 'block_registrar' );

		self::assertInstanceOf( Template_Service::class, $template_service );
		self::assertInstanceOf( Polylang_Integration::class, $polylang_integration );
		self::assertInstanceOf( Multilingual_Integration::class, $multilingual_integration );
		self::assertInstanceOf( Teaser_Template_Post_Type::class, $teaser_template_cpt );
		self::assertInstanceOf( Meta_Registrar::class, $meta_registrar );
		self::assertInstanceOf( Block_Registrar::class, $block_registrar );

		self::assertSame( 20, has_action( 'save_post_' . Teaser_Template_Post_Type::POST_TYPE, array( $template_service, 'normalize_defaults_on_save' ) ) );
		self::assertSame( 10, has_filter( 'pll_get_post_types', array( $polylang_integration, 'register_translatable_post_type' ) ) );
		self::assertSame( 30, has_action( 'wp_after_insert_post', array( $polylang_integration, 'sync_template_meta_to_translations' ) ) );
		self::assertSame( 10, has_filter( 'pwmlang_post_fields', array( $multilingual_integration, 'register_post_fields' ) ) );
		self::assertSame( 10, has_action( 'init', array( $teaser_template_cpt, 'register' ) ) );
		self::assertSame( 20, has_action( 'init', array( $meta_registrar, 'register_meta' ) ) );
		self::assertSame( 10, has_action( 'init', array( $block_registrar, 'register_blocks' ) ) );
		self::assertSame( 10, has_filter( 'block_categories_all', array( $block_registrar, 'register_block_category' ) ) );
		self::assertSame( 100, has_filter( 'allowed_block_types_all', array( $block_registrar, 'exclude_teaser_from_template_editor' ) ) );
	}

	public function test_public_post_type_service_filters_options_and_excludes_internal_types(): void {
		$post_type_service = Plugin::instance()->get_service( 'post_type_service' );

		self::assertInstanceOf( Post_Type_Service::class, $post_type_service );
		self::assertFalse( $post_type_service->is_public_post_type( 'attachment' ) );
		self::assertFalse( $post_type_service->is_public_post_type( Teaser_Template_Post_Type::POST_TYPE ) );

		$filter = static function ( array $post_types ): array {
			unset( $post_types['page'] );
			return $post_types;
		};
		add_filter( 'pwts_public_post_types', $filter );

		try {
			self::assertTrue( $post_type_service->is_public_post_type( 'post' ) );
			self::assertFalse( $post_type_service->is_public_post_type( 'page' ) );
			self::assertContains(
				array(
					'name'  => 'post',
					'label' => 'Post',
				),
				$post_type_service->get_public_post_type_options()
			);
		} finally {
			remove_filter( 'pwts_public_post_types', $filter );
		}
	}

	public function test_plugin_init_is_idempotent(): void {
		$plugin           = Plugin::instance();
		$initial_service  = $plugin->get_service( 'template_service' );
		$initial_priority = has_action( 'rest_api_init', array( $plugin, 'register_rest_hooks' ) );

		$plugin->init();

		self::assertSame( $initial_service, $plugin->get_service( 'template_service' ) );
		self::assertSame( $initial_priority, has_action( 'rest_api_init', array( $plugin, 'register_rest_hooks' ) ) );
	}

	public function test_editor_assets_sets_script_translations_and_gates_media_enqueue(): void {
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

			self::assertSame( $media_before, did_action( 'wp_enqueue_media' ) );
			self::assertSame( 'presswow-teasersystem', wp_scripts()->registered['pwts-editor']->textdomain ?? null );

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

	public function test_uninstall_removes_templates_and_plugin_meta_while_preserving_other_content(): void {
		$published_template = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Uninstall Published Template',
			)
		);
		$draft_template     = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Uninstall Draft Template',
			)
		);
		$trashed_template   = self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'trash',
				'post_title'  => 'Uninstall Trashed Template',
			)
		);
		$regular_post       = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Preserved Regular Post',
			)
		);

		$meta_keys = array(
			Meta_Keys::ASSIGNED_POST_TYPES,
			Meta_Keys::DEFAULT_POST_TYPES,
			Meta_Keys::WHOLE_CLICKABLE,
			Meta_Keys::DEFAULT_TEMPLATE_ID,
			Meta_Keys::TITLE_OVERRIDE,
			Meta_Keys::EXCERPT_OVERRIDE,
			Meta_Keys::IMAGE_OVERRIDE_ID,
		);
		foreach ( $meta_keys as $meta_key ) {
			update_post_meta( $regular_post, $meta_key, 'value' );
		}
		update_post_meta( $regular_post, '_other_meta_keep', 'preserved' );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', PWTS_BASENAME );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		self::assertNull( get_post( $published_template ) );
		self::assertNull( get_post( $draft_template ) );
		self::assertNull( get_post( $trashed_template ) );
		self::assertInstanceOf( \WP_Post::class, get_post( $regular_post ) );
		foreach ( $meta_keys as $meta_key ) {
			self::assertFalse( metadata_exists( 'post', $regular_post, $meta_key ) );
		}
		self::assertSame( 'preserved', get_post_meta( $regular_post, '_other_meta_keep', true ) );
	}
}
