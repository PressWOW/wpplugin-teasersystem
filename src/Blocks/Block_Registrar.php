<?php
/**
 * Block registrar.
 *
 * @package PressWOW\TeaserSystem\Blocks
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Blocks;

use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

/**
 * Registers plugin blocks.
 */
class Block_Registrar {

	public const CATEGORY_SLUG = 'pwts';

	/**
	 * Constructor.
	 *
	 * @param Teaser_Block $teaser_block Teaser block renderer.
	 */
	public function __construct(
		private Teaser_Block $teaser_block
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ), 10, 2 );
		add_filter( 'allowed_block_types_all', array( $this, 'exclude_teaser_from_template_editor' ), 100, 2 );
	}

	/**
	 * Register blocks.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		$registry_file = PWTS_PATH . 'generated/block-registry.php';
		if ( ! is_file( $registry_file ) ) {
			_doing_it_wrong( __METHOD__, 'The generated block registry is missing. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWTS_VERSION ) );
			return;
		}

		$registry   = require $registry_file;
		$collection = is_array( $registry ) ? ( $registry['collections'][0] ?? null ) : null;
		$block      = is_array( $collection ) ? ( $collection['blocks'][0] ?? null ) : null;
		if (
			! is_array( $registry )
			|| 1 !== ( $registry['version'] ?? null )
			|| ! is_array( $collection )
			|| ! is_string( $collection['path'] ?? null )
			|| ! is_string( $collection['manifest'] ?? null )
			|| ! is_file( PWTS_PATH . $collection['manifest'] )
			|| ! is_array( $block )
			|| 'pwts/teaser' !== ( $block['name'] ?? null )
			|| ! is_string( $block['directory'] ?? null )
		) {
			_doing_it_wrong( __METHOD__, 'The generated block registry is invalid. Run scripts/generate-metadata-registries from the engineering workspace.', esc_html( PWTS_VERSION ) );
			return;
		}

		$collection_path = PWTS_PATH . trailingslashit( $collection['path'] );
		wp_register_block_metadata_collection( $collection_path, PWTS_PATH . $collection['manifest'] );

		$block_type = register_block_type(
			$collection_path . $block['directory'],
			array(
				'render_callback' => array( $this->teaser_block, 'render_callback' ),
			)
		);
		if ( $block_type instanceof \WP_Block_Type ) {
			foreach ( $block_type->editor_script_handles as $handle ) {
				wp_script_add_data( $handle, 'strategy', 'defer' );
			}
		}
	}

	/**
	 * Register custom block category.
	 *
	 * @param mixed $categories Existing categories.
	 * @param mixed $context    Editor context.
	 * @return array<int|string, mixed>
	 */
	public function register_block_category( mixed $categories, mixed $context = null ): array {
		unset( $context );

		$categories = is_array( $categories ) ? $categories : array();
		array_unshift(
			$categories,
			array(
				'slug'  => self::CATEGORY_SLUG,
				'title' => __( 'Teasers', 'presswow-teasersystem' ),
				'icon'  => 'welcome-widgets-menus',
			)
		);

		return $categories;
	}

	/**
	 * Exclude recursive teaser blocks from the teaser template editor.
	 *
	 * @param mixed $allowed_block_types  Allowed block type slugs, or a boolean for all/none.
	 * @param mixed $block_editor_context Current block editor context.
	 * @return mixed
	 */
	public function exclude_teaser_from_template_editor( mixed $allowed_block_types, mixed $block_editor_context ): mixed {
		if (
			false === $allowed_block_types
			|| ( ! is_bool( $allowed_block_types ) && ! is_array( $allowed_block_types ) )
			|| ! $block_editor_context instanceof \WP_Block_Editor_Context
			|| ! $block_editor_context->post instanceof \WP_Post
			|| Teaser_Template_Post_Type::POST_TYPE !== $block_editor_context->post->post_type
		) {
			return $allowed_block_types;
		}

		if ( true === $allowed_block_types ) {
			$allowed_block_types = array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() );
		}

		return array_values( array_diff( $allowed_block_types, array( 'pwts/teaser' ) ) );
	}
}
