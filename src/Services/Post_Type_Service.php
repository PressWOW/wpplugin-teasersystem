<?php
/**
 * Public post type helpers.
 *
 * @package PressWOW\TeaserSystem\Services
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Services;

class Post_Type_Service {

	/** @return array<string, \WP_Post_Type> */
	public function get_public_post_types(): array {
		$post_types = self::filter_objects( get_post_types( array( 'public' => true ), 'objects' ) );
		unset( $post_types['attachment'], $post_types['pwts_template'] );

		/**
		 * Filters public post types eligible for teaser templates.
		 *
		 * @param array<string, \WP_Post_Type> $post_types Eligible public post types keyed by slug.
		 */
		$filtered = apply_filters( 'pwts_public_post_types', $post_types );
		return is_array( $filtered ) ? self::filter_objects( $filtered ) : $post_types;
	}

	/** @return array<int, string> */
	public function get_public_post_type_names(): array {
		return array_keys( $this->get_public_post_types() );
	}

	public function is_public_post_type( string $post_type ): bool {
		return array_key_exists( $post_type, $this->get_public_post_types() );
	}

	/** @return array<int, array{name: string, label: string}> */
	public function get_public_post_type_options(): array {
		$options = array();
		foreach ( $this->get_public_post_types() as $name => $pt ) {
			$singular  = is_object( $pt->labels ) && is_string( $pt->labels->singular_name ?? null ) ? $pt->labels->singular_name : '';
			$options[] = array(
				'name'  => $name,
				'label' => '' !== $singular ? $singular : (string) $pt->label,
			);
		}
		return $options;
	}

	/** @return array<int, string> */
	public function sanitize_post_type_names( mixed $value ): array {
		return $this->filter_post_type_names( $value, $this->get_public_post_type_names() );
	}

	/**
	 * @param array<int, string> $allowed Allowed post type slugs.
	 * @return array<int, string>
	 */
	public function filter_post_type_names( mixed $value, array $allowed ): array {
		if ( ! is_array( $value ) || array() === $allowed ) {
			return array();
		}

		$allowed_map = array_flip( $allowed );
		$clean       = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) ) {
				$slug = sanitize_key( (string) $item );
				if ( isset( $allowed_map[ $slug ] ) ) {
					$clean[ $slug ] = $slug;
				}
			}
		}

		return array_values( $clean );
	}

	/** @return array<string, \WP_Post_Type> */
	private static function filter_objects( mixed $raw ): array {
		$validated = array();
		foreach ( is_array( $raw ) ? $raw : array() as $name => $post_type ) {
			if ( is_string( $name ) && $post_type instanceof \WP_Post_Type ) {
				$validated[ $name ] = $post_type;
			}
		}
		return $validated;
	}
}
