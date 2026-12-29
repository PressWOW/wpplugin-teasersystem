<?php
/**
 * Block registrar.
 *
 * @package PressWOW\TeaserSystem\Blocks
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Blocks;

use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

class Block_Registrar {

	public const CATEGORY_SLUG = 'pwts';

	public function __construct(
		private readonly Teaser_Block $teaser_block
	) {}

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ), 10, 2 );
		add_filter( 'allowed_block_types_all', array( $this, 'exclude_teaser_from_template_editor' ), 100, 2 );
	}

	public function register_blocks(): void {
		$registry_file = PWTS_PATH . 'generated/block-registry.php';
		$registry      = is_file( $registry_file ) ? require $registry_file : null;
		$collection    = is_array( $registry ) && 1 === ( $registry['version'] ?? null ) ? ( $registry['collections'][0] ?? null ) : null;
		$block         = is_array( $collection ) ? ( $collection['blocks'][0] ?? null ) : null;

		if (
			! is_array( $collection )
			|| ! is_string( $collection['path'] ?? null )
			|| ! is_string( $collection['manifest'] ?? null )
			|| ! is_file( PWTS_PATH . $collection['manifest'] )
			|| ! is_array( $block )
			|| 'pwts/teaser' !== ( $block['name'] ?? null )
			|| ! is_string( $block['directory'] ?? null )
		) {
			_doing_it_wrong( __METHOD__, 'The generated block registry is missing or invalid. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWTS_VERSION ) );
			return;
		}

		$collection_path = PWTS_PATH . trailingslashit( $collection['path'] );
		wp_register_block_metadata_collection( $collection_path, PWTS_PATH . $collection['manifest'] );

		$block_type = register_block_type(
			$collection_path . $block['directory'],
			array( 'render_callback' => array( $this->teaser_block, 'render_callback' ) )
		);
		if ( $block_type instanceof \WP_Block_Type ) {
			foreach ( $block_type->editor_script_handles as $handle ) {
				wp_script_add_data( $handle, 'strategy', 'defer' );
			}
		}
	}

	/** @return array<int|string, mixed> */
	public function register_block_category( mixed $categories, mixed $context = null ): array {
		unset( $context );
		return array_merge(
			array(
				array(
					'slug'  => self::CATEGORY_SLUG,
					'title' => __( 'Teasers', 'presswow-teasersystem' ),
					'icon'  => null,
				),
			),
			is_array( $categories ) ? $categories : array()
		);
	}

	public function exclude_teaser_from_template_editor( mixed $allowed, mixed $context ): mixed {
		if (
			( true !== $allowed && ! is_array( $allowed ) )
			|| ! $context instanceof \WP_Block_Editor_Context
			|| ! $context->post instanceof \WP_Post
			|| Teaser_Template_Post_Type::POST_TYPE !== $context->post->post_type
		) {
			return $allowed;
		}

		$list = true === $allowed ? array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ) : $allowed;
		return array_values( array_diff( $list, array( 'pwts/teaser' ) ) );
	}
}
