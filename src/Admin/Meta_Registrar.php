<?php
/**
 * Meta registration.
 *
 * @package PressWOW\TeaserSystem\Admin
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Admin;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

/**
 * Registers REST-visible hidden meta.
 */
class Meta_Registrar {

	/**
	 * Constructor.
	 *
	 * @param Post_Type_Service $post_type_service Public post type helper.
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
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	/**
	 * Register meta fields.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$this->register_template_meta();
		$this->register_public_post_meta();
	}

	/**
	 * Register template meta fields.
	 *
	 * @return void
	 */
	private function register_template_meta(): void {
		$array_schema = array(
			'schema' => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
				),
			),
		);

		register_post_meta(
			Teaser_Template_Post_Type::POST_TYPE,
			Meta_Keys::ASSIGNED_POST_TYPES,
			array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( $this->post_type_service, 'sanitize_post_type_names' ),
				'auth_callback'     => array( $this, 'can_edit_post_meta' ),
				'show_in_rest'      => $array_schema,
			)
		);

		register_post_meta(
			Teaser_Template_Post_Type::POST_TYPE,
			Meta_Keys::DEFAULT_POST_TYPES,
			array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => array( $this->post_type_service, 'sanitize_post_type_names' ),
				'auth_callback'     => array( $this, 'can_edit_post_meta' ),
				'show_in_rest'      => $array_schema,
			)
		);

		register_post_meta(
			Teaser_Template_Post_Type::POST_TYPE,
			Meta_Keys::WHOLE_CLICKABLE,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'sanitize_callback' => static fn( mixed $value ): bool => (bool) $value,
				'auth_callback'     => array( $this, 'can_edit_post_meta' ),
				'show_in_rest'      => true,
			)
		);
	}

	/**
	 * Register post meta fields for public post types.
	 *
	 * @return void
	 */
	private function register_public_post_meta(): void {
		foreach ( $this->post_type_service->get_public_post_type_names() as $post_type ) {
			register_post_meta(
				$post_type,
				Meta_Keys::DEFAULT_TEMPLATE_ID,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => 0,
					'sanitize_callback' => 'absint',
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => true,
				)
			);

			register_post_meta(
				$post_type,
				Meta_Keys::TITLE_OVERRIDE,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => true,
				)
			);

			register_post_meta(
				$post_type,
				Meta_Keys::EXCERPT_OVERRIDE,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => true,
				)
			);

			register_post_meta(
				$post_type,
				Meta_Keys::IMAGE_OVERRIDE_ID,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => 0,
					'sanitize_callback' => 'absint',
					'auth_callback'     => array( $this, 'can_edit_post_meta' ),
					'show_in_rest'      => true,
				)
			);
		}
	}

	/**
	 * Authorize meta writes.
	 *
	 * @param mixed $allowed   Whether meta access is allowed.
	 * @param mixed $meta_key  Meta key.
	 * @param mixed $object_id Post ID.
	 * @return bool
	 */
	public function can_edit_post_meta( mixed $allowed, mixed $meta_key, mixed $object_id ): bool {
		unset( $allowed, $meta_key );

		$post_id = is_numeric( $object_id ) ? absint( $object_id ) : 0;

		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}
}
