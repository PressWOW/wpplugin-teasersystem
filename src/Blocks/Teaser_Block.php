<?php
/**
 * Teaser block render callback.
 *
 * @package PressWOW\TeaserSystem\Blocks
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Blocks;

use PressWOW\TeaserSystem\Services\Teaser_Renderer;

class Teaser_Block {

	public function __construct(
		private readonly Teaser_Renderer $renderer
	) {}

	public function render_callback( mixed $attributes, mixed $content = '', mixed $block = null ): string {
		unset( $content, $block );
		return $this->render( is_array( $attributes ) ? $attributes : array(), false, get_block_wrapper_attributes( array( 'class' => 'pwts-teaser' ) ) );
	}

	/** @param array<string, mixed> $attributes */
	public function render( array $attributes, bool $is_preview = false, string $wrapper_attributes = '' ): string {
		return $this->renderer->render( absint( $attributes['postId'] ?? 0 ), absint( $attributes['templateId'] ?? 0 ), $is_preview, 0, $wrapper_attributes );
	}
}
