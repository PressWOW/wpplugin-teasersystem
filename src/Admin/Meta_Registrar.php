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

class Meta_Registrar {

	public function __construct(
		private readonly Post_Type_Service $post_type_service
	) {}

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	public function register_meta(): void {
		$array_schema = array(
			'schema' => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
		);
		$sanitize_pt  = array( $this->post_type_service, 'sanitize_post_type_names' );
		$auth         = array( $this, 'can_edit_post_meta' );

		$groups = array(
			array(
				array( Teaser_Template_Post_Type::POST_TYPE ),
				array(
					Meta_Keys::ASSIGNED_POST_TYPES => array( 'array', array(), $sanitize_pt, $array_schema ),
					Meta_Keys::DEFAULT_POST_TYPES  => array( 'array', array(), $sanitize_pt, $array_schema ),
					Meta_Keys::WHOLE_CLICKABLE     => array( 'boolean', false, static fn( mixed $v ): bool => (bool) $v, true ),
				),
			),
			array(
				$this->post_type_service->get_public_post_type_names(),
				array(
					Meta_Keys::DEFAULT_TEMPLATE_ID => array( 'integer', 0, 'absint', true ),
					Meta_Keys::TITLE_OVERRIDE      => array( 'string', '', 'sanitize_text_field', true ),
					Meta_Keys::EXCERPT_OVERRIDE    => array( 'string', '', 'sanitize_textarea_field', true ),
					Meta_Keys::IMAGE_OVERRIDE_ID   => array( 'integer', 0, 'absint', true ),
				),
			),
		);

		foreach ( $groups as list( $post_types, $fields ) ) {
			foreach ( $post_types as $post_type ) {
				foreach ( $fields as $meta_key => $def ) {
					register_post_meta(
						$post_type,
						$meta_key,
						array(
							'type'              => $def[0],
							'single'            => true,
							'default'           => $def[1],
							'sanitize_callback' => $def[2],
							'auth_callback'     => $auth,
							'show_in_rest'      => $def[3],
						)
					);
				}
			}
		}
	}

	public function can_edit_post_meta( mixed $allowed, mixed $meta_key, mixed $object_id ): bool {
		unset( $allowed, $meta_key );
		$post_id = is_numeric( $object_id ) ? absint( $object_id ) : 0;
		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}
}
