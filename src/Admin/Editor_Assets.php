<?php
/**
 * Editor assets.
 *
 * @package PressWOW\TeaserSystem\Admin
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Admin;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

class Editor_Assets {

	public function __construct(
		private readonly Post_Type_Service $post_type_service
	) {}

	public function register_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	public function enqueue(): void {
		$post_types      = $this->post_type_service->get_public_post_type_options();
		$post_type_names = array_column( $post_types, 'name' );
		$screen          = get_current_screen();

		if ( $screen instanceof \WP_Screen && 'post' === $screen->base && in_array( (string) $screen->post_type, $post_type_names, true ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		$config = array(
			'restNamespace'       => '/' . Teaser_Controller::NAMESPACE,
			'postTypes'           => $post_types,
			'publicPostTypeNames' => $post_type_names,
			'templatePostType'    => Teaser_Template_Post_Type::POST_TYPE,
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

		wp_register_script( 'pwts-editor-config', false, array(), PWTS_VERSION, true );
		wp_enqueue_script( 'pwts-editor-config' );
		wp_add_inline_script( 'pwts-editor-config', 'window.pwtsEditorConfig = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT ) . ';', 'before' );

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
		wp_enqueue_style( 'pwts-editor', PWTS_URL . 'assets/css/editor.css', array( 'wp-components', 'wp-theme' ), PWTS_VERSION );
	}
}
