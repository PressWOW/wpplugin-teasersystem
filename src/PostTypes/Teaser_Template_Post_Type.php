<?php
/**
 * Teaser template post type.
 *
 * @package PressWOW\TeaserSystem\PostTypes
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\PostTypes;

class Teaser_Template_Post_Type {

	public const POST_TYPE = 'pwts_template';

	/** @var array<int, string> */
	public const EXCLUDED_TEMPLATE_STATUSES = array( 'trash', 'auto-draft', 'inherit' );

	public static function is_usable_post( \WP_Post $post ): bool {
		return self::POST_TYPE === $post->post_type && ! in_array( $post->post_status, self::EXCLUDED_TEMPLATE_STATUSES, true );
	}

	public static function is_usable_template( int $template_id ): bool {
		$post = $template_id > 0 ? get_post( $template_id ) : null;
		return $post instanceof \WP_Post && self::is_usable_post( $post );
	}

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'                     => __( 'Teaser Templates', 'presswow-teasersystem' ),
					'singular_name'            => __( 'Teaser Template', 'presswow-teasersystem' ),
					'add_new_item'             => __( 'Add New Teaser Template', 'presswow-teasersystem' ),
					'edit_item'                => __( 'Edit Teaser Template', 'presswow-teasersystem' ),
					'new_item'                 => __( 'New Teaser Template', 'presswow-teasersystem' ),
					'view_item'                => __( 'View Teaser Template', 'presswow-teasersystem' ),
					'search_items'             => __( 'Search Teaser Templates', 'presswow-teasersystem' ),
					'not_found'                => __( 'No teaser templates found.', 'presswow-teasersystem' ),
					'not_found_in_trash'       => __( 'No teaser templates found in Trash.', 'presswow-teasersystem' ),
					'all_items'                => __( 'Teaser Templates', 'presswow-teasersystem' ),
					'menu_name'                => __( 'Teasers', 'presswow-teasersystem' ),
					'name_admin_bar'           => __( 'Teaser Template', 'presswow-teasersystem' ),
					'item_published'           => __( 'Teaser template published.', 'presswow-teasersystem' ),
					'item_published_privately' => __( 'Teaser template published privately.', 'presswow-teasersystem' ),
					'item_reverted_to_draft'   => __( 'Teaser template reverted to draft.', 'presswow-teasersystem' ),
					'item_scheduled'           => __( 'Teaser template scheduled.', 'presswow-teasersystem' ),
					'item_updated'             => __( 'Teaser template updated.', 'presswow-teasersystem' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_admin_bar'   => true,
				'show_in_rest'        => true,
				'rest_base'           => self::POST_TYPE,
				'rest_namespace'      => 'wp/v2',
				'menu_icon'           => 'core-admin/grid',
				'menu_position'       => 26,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor', 'revisions', 'custom-fields', 'page-attributes', 'multilanguage' ),
			)
		);
	}
}
