<?php
/**
 * Optional PressWOW Bulk Edit integration.
 *
 * @package PressWOW\TeaserSystem\Integrations
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Integrations;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

/**
 * Exposes teaser overrides through PressWOW Bulk Edit when available.
 */
final class Bulk_Edit_Integration {

	/**
	 * Constructor.
	 *
	 * @param Post_Type_Service $post_type_service Public post type helper.
	 */
	public function __construct(
		private Post_Type_Service $post_type_service
	) {}

	/**
	 * Register hooks when PressWOW Bulk Edit is active.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! defined( 'PWBULK_VERSION' ) ) {
			return;
		}

		add_filter( 'pwbulk_register_fields', array( $this, 'register_bulk_fields' ), 10, 2 );
	}

	/**
	 * Append teaser override field definitions.
	 *
	 * @param mixed $fields    Registered Bulk Edit fields.
	 * @param mixed $post_type Current Bulk Edit post type.
	 * @return array<int|string, mixed>
	 */
	public function register_bulk_fields( mixed $fields, mixed $post_type = '' ): array {
		unset( $post_type );

		$fields     = is_array( $fields ) ? $fields : array();
		$post_types = $this->post_type_service->get_public_post_type_names();
		$fields[]   = array(
			'name'       => __( 'Teaser title override', 'presswow-teasersystem' ),
			'key'        => Meta_Keys::TITLE_OVERRIDE,
			'type'       => 'text',
			'field_type' => 'meta',
			'default'    => false,
			'post_types' => $post_types,
		);
		$fields[]   = array(
			'name'       => __( 'Teaser excerpt override', 'presswow-teasersystem' ),
			'key'        => Meta_Keys::EXCERPT_OVERRIDE,
			'type'       => 'textarea',
			'field_type' => 'meta',
			'default'    => false,
			'post_types' => $post_types,
		);

		return $fields;
	}
}
