<?php
/**
 * Hides teaser template status UI.
 *
 * @package PressWOW\TeaserSystem\Admin
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Admin;

use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

/**
 * Keeps teaser templates from exposing WordPress post status as product state.
 */
class Template_Status_UI {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'display_post_states', array( $this, 'hide_template_post_states' ), 10, 2 );
		add_filter( 'post_date_column_status', array( $this, 'hide_template_date_status' ), 10, 4 );
		add_filter( 'views_edit-' . Teaser_Template_Post_Type::POST_TYPE, array( $this, 'hide_template_status_views' ) );
	}

	/**
	 * Hide status badges such as Draft, Pending, Private, and Scheduled.
	 *
	 * @param mixed $post_states Post states.
	 * @param mixed $post        Post object.
	 * @return array<int|string, mixed>
	 */
	public function hide_template_post_states( mixed $post_states, mixed $post = null ): array {
		$post_states = is_array( $post_states ) ? $post_states : array();

		if ( ! $post instanceof \WP_Post || Teaser_Template_Post_Type::POST_TYPE !== $post->post_type ) {
			return $post_states;
		}

		return array();
	}

	/**
	 * Hide Published/Last Modified status labels in the date column.
	 *
	 * @param mixed $status      Status label.
	 * @param mixed $post        Post object.
	 * @param mixed $column_name Column name.
	 * @param mixed $mode        List table display mode.
	 * @return string
	 */
	public function hide_template_date_status( mixed $status, mixed $post = null, mixed $column_name = '', mixed $mode = '' ): string {
		unset( $column_name, $mode );

		$status_str = is_scalar( $status ) ? (string) $status : '';

		if ( ! $post instanceof \WP_Post || Teaser_Template_Post_Type::POST_TYPE !== $post->post_type ) {
			return $status_str;
		}

		return '';
	}

	/**
	 * Hide status-specific list table views while keeping All/Mine/Trash.
	 *
	 * @param mixed $views List table views.
	 * @return array<int|string, mixed>
	 */
	public function hide_template_status_views( mixed $views ): array {
		$views   = is_array( $views ) ? $views : array();
		$allowed = array( 'all', 'mine', 'trash' );

		return array_intersect_key( $views, array_flip( $allowed ) );
	}
}
