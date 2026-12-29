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

final class Bulk_Edit_Integration {

	public function __construct(
		private readonly Post_Type_Service $post_type_service
	) {}

	public function register_hooks(): void {
		if ( defined( 'PWBULK_VERSION' ) ) {
			add_filter( 'pwbulk_register_fields', array( $this, 'register_bulk_fields' ), 10, 2 );
		}
	}

	/** @return array<int|string, mixed> */
	public function register_bulk_fields( mixed $fields, mixed $post_type = '' ): array {
		unset( $post_type );
		$fields     = is_array( $fields ) ? $fields : array();
		$post_types = $this->post_type_service->get_public_post_type_names();

		foreach ( array( array( __( 'Teaser title override', 'presswow-teasersystem' ), Meta_Keys::TITLE_OVERRIDE, 'text' ), array( __( 'Teaser excerpt override', 'presswow-teasersystem' ), Meta_Keys::EXCERPT_OVERRIDE, 'textarea' ) ) as list( $name, $key, $type ) ) {
			$fields[] = array(
				'name'       => $name,
				'key'        => $key,
				'type'       => $type,
				'field_type' => 'meta',
				'default'    => false,
				'post_types' => $post_types,
			);
		}
		return $fields;
	}
}
