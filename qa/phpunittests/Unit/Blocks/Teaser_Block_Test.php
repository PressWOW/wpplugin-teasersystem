<?php
/**
 * Unit tests for the teaser block adapter.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace {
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
		/** @dataProvider provide_render_cases */
		public function test_render_normalizes_attributes_before_delegating(
			array $attributes,
			bool $is_preview,
			int $expected_post_id,
			int $expected_template_id,
			string $expected_output
		): void {
			$renderer = $this->createMock( Teaser_Renderer::class );
			$renderer->expects( self::once() )
				->method( 'render' )
				->with( $expected_post_id, $expected_template_id, $is_preview, 0, '' )
				->willReturn( $expected_output );

			self::assertSame( $expected_output, ( new Teaser_Block( $renderer ) )->render( $attributes, $is_preview ) );
		}

		/** @return array<string, array{array<string, mixed>, bool, int, int, string}> */
		public static function provide_render_cases(): array {
			return array(
				'numeric string attributes' => array( array( 'postId' => '42', 'templateId' => '7' ), true, 42, 7, '<div>preview</div>' ),
				'missing attributes'        => array( array(), false, 0, 0, '' ),
			);
		}

		public function test_render_callback_always_forces_non_preview_mode_and_normalizes_input(): void {
			$renderer = $this->createMock( Teaser_Renderer::class );
			$renderer->expects( self::exactly( 2 ) )
				->method( 'render' )
				->withConsecutive(
					array( 42, 7, false, 0, 'class="pwts-teaser"' ),
					array( 0, 0, false, 0, 'class="pwts-teaser"' )
				)
				->willReturnOnConsecutiveCalls( '<div>rendered</div>', '' );

			$block = new Teaser_Block( $renderer );

			self::assertSame( '<div>rendered</div>', $block->render_callback( array( 'postId' => '42', 'templateId' => '7' ), '<p>ignored</p>', null ) );
			self::assertSame( '', $block->render_callback( 'not-an-array' ) );
		}
	}
}
