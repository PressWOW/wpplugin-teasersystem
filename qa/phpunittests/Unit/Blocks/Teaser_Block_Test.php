<?php
/**
 * Unit tests for the teaser block adapter.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace {
	if ( ! function_exists( 'absint' ) ) {
		function absint( mixed $maybeint ): int {
			return abs( (int) $maybeint );
		}
	}

	if ( ! function_exists( 'get_block_wrapper_attributes' ) ) {
		function get_block_wrapper_attributes( array $extra_attributes = array() ): string {
			$class = isset( $extra_attributes['class'] ) ? (string) $extra_attributes['class'] : '';

			return '' !== $class ? 'class="' . $class . '"' : '';
		}
	}
}

namespace PressWOW\Tests\Unit\Blocks {

use PHPUnit\Framework\TestCase;
use PressWOW\TeaserSystem\Blocks\Teaser_Block;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;

final class Teaser_Block_Test extends TestCase {
	public function test_render_normalizes_attributes_before_delegating(): void {
		$renderer = $this->createMock( Teaser_Renderer::class );
		$renderer
			->expects( self::once() )
			->method( 'render' )
			->with( 42, 7, true, 0, '' )
			->willReturn( '<div>preview</div>' );

		$block = new Teaser_Block( $renderer );

		self::assertSame(
			'<div>preview</div>',
			$block->render(
				array(
					'postId'     => '42',
					'templateId' => '7',
				),
				true
			)
		);
	}

	public function test_render_uses_zero_defaults_for_missing_attributes(): void {
		$renderer = $this->createMock( Teaser_Renderer::class );
		$renderer
			->expects( self::once() )
			->method( 'render' )
			->with( 0, 0, false, 0, '' )
			->willReturn( '' );

		$block = new Teaser_Block( $renderer );

		self::assertSame( '', $block->render( array() ) );
	}

	public function test_render_callback_always_forces_non_preview_mode_and_normalizes_input(): void {
		$renderer = $this->createMock( Teaser_Renderer::class );
		$renderer
			->expects( self::exactly( 2 ) )
			->method( 'render' )
			->withConsecutive(
				array( 42, 7, false, 0, 'class="pwts-teaser"' ),
				array( 0, 0, false, 0, 'class="pwts-teaser"' )
			)
			->willReturnOnConsecutiveCalls( '<div>rendered</div>', '' );

		$block = new Teaser_Block( $renderer );

		self::assertSame(
			'<div>rendered</div>',
			$block->render_callback(
				array(
					'postId'     => '42',
					'templateId' => '7',
				),
				'<p>ignored</p>',
				null
			)
		);
		self::assertSame( '', $block->render_callback( 'not-an-array' ) );
	}
}
}
