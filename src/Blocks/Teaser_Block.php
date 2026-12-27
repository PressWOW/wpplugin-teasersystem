<?php
/**
 * Teaser block render callback.
 *
 * @package PressWOW\TeaserSystem\Blocks
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Blocks;

use PressWOW\TeaserSystem\Services\Teaser_Renderer;

/**
 * Dynamic block renderer.
 */
class Teaser_Block {

	/**
	 * Constructor.
	 *
	 * @param Teaser_Renderer $renderer Renderer service.
	 */
	public function __construct(
		private Teaser_Renderer $renderer
	) {}

	/**
	 * Render callback for register_block_type.
	 *
	 * @param mixed $attributes Block attributes.
	 * @param mixed $content    Block content.
	 * @param mixed $block      Block instance.
	 * @return string
	 */
	public function render_callback( mixed $attributes, mixed $content = '', mixed $block = null ): string {
		unset( $content, $block );

		return $this->render(
			is_array( $attributes ) ? $attributes : array(),
			false,
			get_block_wrapper_attributes( array( 'class' => 'pwts-teaser' ) )
		);
	}

	/**
	 * Render a teaser.
	 *
	 * @param array<string, mixed> $attributes         Block attributes.
	 * @param bool                 $is_preview         Preview mode.
	 * @param string               $wrapper_attributes WordPress block wrapper attributes.
	 * @return string
	 */
	public function render( array $attributes, bool $is_preview = false, string $wrapper_attributes = '' ): string {
		$post_id     = absint( $attributes['postId'] ?? 0 );
		$template_id = absint( $attributes['templateId'] ?? 0 );

		return $this->renderer->render( $post_id, $template_id, $is_preview, 0, $wrapper_attributes );
	}
}
