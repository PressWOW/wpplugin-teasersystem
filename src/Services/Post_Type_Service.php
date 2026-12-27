<?php
/**
 * Public post type helpers.
 *
 * @package PressWOW\TeaserSystem\Services
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Services;

/**
 * Provides eligible public post types.
 */
class Post_Type_Service {

	/**
	 * Get eligible public post types.
	 *
	 * @return array<string, \WP_Post_Type>
	 */
	public function get_public_post_types(): array {
		$raw_post_types = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);

		$post_types = array();
		if ( is_array( $raw_post_types ) ) {
			foreach ( $raw_post_types as $name => $post_type ) {
				if ( is_string( $name ) && $post_type instanceof \WP_Post_Type ) {
					$post_types[ $name ] = $post_type;
				}
			}
		}

		unset( $post_types['attachment'], $post_types['pwts_template'] );

		/**
		 * Filter public post types eligible for teaser templates.
		 *
		 * @param array<string, \WP_Post_Type> $post_types Eligible post types.
		 */
		$filtered = apply_filters( 'pwts_public_post_types', $post_types );
		if ( ! is_array( $filtered ) ) {
			return $post_types;
		}

		$validated = array();
		foreach ( $filtered as $name => $post_type ) {
			if ( is_string( $name ) && $post_type instanceof \WP_Post_Type ) {
				$validated[ $name ] = $post_type;
			}
		}

		return $validated;
	}

	/**
	 * Get eligible public post type names.
	 *
	 * @return array<int, string>
	 */
	public function get_public_post_type_names(): array {
		return array_keys( $this->get_public_post_types() );
	}

	/**
	 * Check whether a post type is eligible.
	 *
	 * @param string $post_type Post type key.
	 * @return bool
	 */
	public function is_public_post_type( string $post_type ): bool {
		return array_key_exists( $post_type, $this->get_public_post_types() );
	}

	/**
	 * Get post type options for REST/editor UI.
	 *
	 * @return array<int, array{name: string, label: string}>
	 */
	public function get_public_post_type_options(): array {
		$options = array();

		foreach ( $this->get_public_post_types() as $name => $post_type ) {
			$singular_name = '';
			if ( is_object( $post_type->labels ) && is_string( $post_type->labels->singular_name ?? null ) ) {
				$singular_name = $post_type->labels->singular_name;
			}

			$options[] = array(
				'name'  => $name,
				'label' => '' !== $singular_name ? $singular_name : (string) $post_type->label,
			);
		}

		return $options;
	}

	/**
	 * Sanitize an array of post type slugs against eligible public post types.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, string>
	 */
	public function sanitize_post_type_names( mixed $value ): array {
		$value   = is_array( $value ) ? $value : array();
		$allowed = $this->get_public_post_type_names();
		$clean   = array();

		foreach ( $value as $post_type ) {
			if ( ! is_scalar( $post_type ) ) {
				continue;
			}

			$post_type = sanitize_key( (string) $post_type );
			if ( in_array( $post_type, $allowed, true ) ) {
				$clean[] = $post_type;
			}
		}

		return array_values( array_unique( $clean ) );
	}
}
