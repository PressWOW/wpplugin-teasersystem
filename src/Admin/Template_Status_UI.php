<?php
/**
 * Hides teaser template status UI.
 *
 * @package PressWOW\TeaserSystem\Admin
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Admin;

use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

class Template_Status_UI {

	public function register_hooks(): void {
		add_filter( 'display_post_states', array( $this, 'hide_template_post_states' ), 10, 2 );
		add_filter( 'post_date_column_status', array( $this, 'hide_template_date_status' ), 10, 4 );
		add_filter( 'views_edit-' . Teaser_Template_Post_Type::POST_TYPE, array( $this, 'hide_template_status_views' ) );
	}

	/** @return array<int|string, mixed> */
	public function hide_template_post_states( mixed $post_states, mixed $post = null ): array {
		return $post instanceof \WP_Post && Teaser_Template_Post_Type::POST_TYPE === $post->post_type ? array() : ( is_array( $post_states ) ? $post_states : array() );
	}

	public function hide_template_date_status( mixed $status, mixed $post = null, mixed $column_name = '', mixed $mode = '' ): string {
		unset( $column_name, $mode );
		return $post instanceof \WP_Post && Teaser_Template_Post_Type::POST_TYPE === $post->post_type ? '' : ( is_scalar( $status ) ? (string) $status : '' );
	}

	/** @return array<int|string, mixed> */
	public function hide_template_status_views( mixed $views ): array {
		return is_array( $views ) ? array_intersect_key( $views, array_flip( array( 'all', 'mine', 'trash' ) ) ) : array();
	}
}
