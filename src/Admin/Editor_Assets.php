<?php
/**
 * Editor assets.
 *
 * @package PressWOW\TeaserSystem\Admin
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Admin;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

/**
 * Enqueues block editor assets.
 */
class Editor_Assets {

	/**
	 * Constructor.
	 *
	 * @param Post_Type_Service $post_type_service Public post type service.
	 */
	public function __construct(
		private Post_Type_Service $post_type_service
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue assets.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if (
			$screen instanceof \WP_Screen
			&& 'post' === $screen->base
			&& $this->post_type_service->is_public_post_type( (string) $screen->post_type )
			&& current_user_can( 'upload_files' )
		) {
			wp_enqueue_media();
		}

		$config = array(
			'restNamespace'       => '/' . Teaser_Controller::NAMESPACE,
			'postTypes'           => $this->post_type_service->get_public_post_type_options(),
			'publicPostTypeNames' => $this->post_type_service->get_public_post_type_names(),
			'templatePostType'    => 'pwts_template',
			'metaKeys'            => array(
				'assignedPostTypes' => Meta_Keys::ASSIGNED_POST_TYPES,
				'defaultPostTypes'  => Meta_Keys::DEFAULT_POST_TYPES,
				'wholeClickable'    => Meta_Keys::WHOLE_CLICKABLE,
				'defaultTemplateId' => Meta_Keys::DEFAULT_TEMPLATE_ID,
				'titleOverride'     => Meta_Keys::TITLE_OVERRIDE,
				'excerptOverride'   => Meta_Keys::EXCERPT_OVERRIDE,
				'imageOverrideId'   => Meta_Keys::IMAGE_OVERRIDE_ID,
			),
		);

		wp_register_script(
			'pwts-editor-config',
			false,
			array(),
			PWTS_VERSION,
			true
		);
		wp_enqueue_script( 'pwts-editor-config' );
		wp_add_inline_script(
			'pwts-editor-config',
			'window.pwtsEditorConfig = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT ) . ';',
			'before'
		);

		wp_enqueue_script(
			'pwts-editor',
			PWTS_URL . 'assets/js/editor.js',
			array( 'pwts-editor-config', 'wp-api-fetch', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ),
			PWTS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_set_script_translations( 'pwts-editor', 'presswow-teasersystem', PWTS_PATH . 'languages' );

		wp_enqueue_style(
			'pwts-editor',
			PWTS_URL . 'assets/css/editor.css',
			array( 'wp-components', 'wp-theme' ),
			PWTS_VERSION
		);
	}
}
