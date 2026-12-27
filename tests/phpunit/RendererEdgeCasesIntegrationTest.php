<?php
/**
 * Renderer edge-case integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;

final class RendererEdgeCasesIntegrationTest extends \WP_UnitTestCase {
	private Teaser_Renderer $renderer;

	protected function setUp(): void {
		parent::setUp();

		$renderer = Plugin::instance()->get_service( 'teaser_renderer' );

		self::assertInstanceOf( Teaser_Renderer::class, $renderer );

		$this->renderer = $renderer;
	}

	public function test_preview_notices_cover_missing_unread_unassigned_and_empty_templates(): void {
		self::assertStringContainsString(
			'Select a post to preview this teaser.',
			$this->renderer->render( 999999, 0, true )
		);

		$private_post_id = self::factory()->post->create(
			array(
				'post_status' => 'private',
				'post_title'  => 'Private teaser target',
			)
		);
		wp_set_current_user( 0 );

		self::assertStringContainsString(
			'The selected post is not readable by the current user.',
			$this->renderer->render( $private_post_id, 0, true )
		);

		$public_post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'No template target',
			)
		);

		self::assertStringContainsString(
			'No teaser template is assigned to this post type.',
			$this->renderer->render( $public_post_id, 0, true )
		);

		$empty_template_id = $this->create_template( 'Empty Template', array( 'post' ), '' );

		self::assertStringContainsString(
			'This teaser template rendered no content.',
			$this->renderer->render( $public_post_id, $empty_template_id, true )
		);
	}

	public function test_unconfigured_zero_post_id_never_renders_ambient_global_post(): void {
		$host_page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Ambient Host Page',
			)
		);
		$this->create_template(
			'Page Card Template',
			array( 'page' ),
			'<!-- wp:paragraph --><p>Host: %title%</p><!-- /wp:paragraph -->'
		);

		global $post;
		$previous_post = $post ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Verifies render(0) does not leak global $post.
		$post = get_post( $host_page_id );
		setup_postdata( $post );

		try {
			self::assertSame( '', $this->renderer->render( 0, 0, false ) );
			self::assertStringContainsString(
				'Select a post to preview this teaser.',
				$this->renderer->render( 0, 0, true )
			);
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores global $post after assertion.
			$post = $previous_post;
			if ( $previous_post instanceof \WP_Post ) {
				setup_postdata( $previous_post );
			} else {
				wp_reset_postdata();
			}
		}
	}

	public function test_rendered_content_filter_runs_before_non_clickable_wrapper(): void {
		$post_id     = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Filter target',
			)
		);
		$template_id = $this->create_template(
			'Filter Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>Original %title%</p><!-- /wp:paragraph -->'
		);
		$filter      = static function ( string $content, \WP_Post $post, \WP_Post $template ) use ( $post_id, $template_id ): string {
			self::assertStringContainsString( 'Original Filter target', $content );
			self::assertSame( $post_id, (int) $post->ID );
			self::assertSame( $template_id, (int) $template->ID );

			return '<p>Filtered teaser output</p>';
		};

		add_filter( 'pwts_teaser_rendered_content', $filter, 10, 3 );

		try {
			$html = $this->renderer->render( $post_id, $template_id, false );
		} finally {
			remove_filter( 'pwts_teaser_rendered_content', $filter, 10 );
		}

		self::assertStringContainsString( '<div class="pwts-teaser"', $html );
		self::assertStringContainsString( '<p>Filtered teaser output</p>', $html );
		self::assertStringNotContainsString( 'pwts-teaser__link', $html );
	}

	public function test_frontend_rendering_ignores_template_status_except_trash(): void {
		$post_id           = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Frontend target',
			)
		);
		$draft_template_id = $this->create_template(
			'Draft Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>Draft %title%</p><!-- /wp:paragraph -->',
			'draft'
		);
		$trashed_template_id = $this->create_template(
			'Trashed Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>Trashed %title%</p><!-- /wp:paragraph -->',
			'trash'
		);

		self::assertSame( '', $this->renderer->render( 999999, 0, false ) );
		self::assertStringContainsString( 'Draft Frontend target', $this->renderer->render( $post_id, $draft_template_id, false ) );
		update_post_meta( $draft_template_id, Meta_Keys::ASSIGNED_POST_TYPES, array( 'page' ) );
		self::assertSame( '', $this->renderer->render( $post_id, $trashed_template_id, false ) );
	}

	public function test_thumbnail_filter_uses_valid_override_only_for_active_post(): void {
		$post_id       = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Thumbnail override target',
			)
		);
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
				'post_title'     => 'Override attachment',
			)
		);

		self::assertIsInt( $attachment_id );

		update_post_meta( $post_id, Meta_Keys::IMAGE_OVERRIDE_ID, $attachment_id );

		$active_post_property = new \ReflectionProperty( $this->renderer, 'active_post_id' );
		$active_post_property->setValue( $this->renderer, $post_id );

		try {
			self::assertSame( $attachment_id, $this->renderer->filter_thumbnail_id( 123, $post_id ) );
			self::assertSame( 123, $this->renderer->filter_thumbnail_id( 123, $post_id + 1 ) );

			update_post_meta( $post_id, Meta_Keys::IMAGE_OVERRIDE_ID, 999999 );

			self::assertSame( 123, $this->renderer->filter_thumbnail_id( 123, $post_id ) );
		} finally {
			$active_post_property->setValue( $this->renderer, 0 );
		}
	}

	public function test_nested_teaser_preserves_outer_filters_and_cleans_up_on_completion(): void {
		$outer_attachment = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
				'post_title'     => 'Outer override image',
			)
		);
		$inner_attachment = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
				'post_title'     => 'Inner override image',
			)
		);

		self::assertIsInt( $outer_attachment );
		self::assertIsInt( $inner_attachment );

		$inner_post = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_title'   => 'Inner Canonical Title',
				'post_excerpt' => 'Inner canonical excerpt.',
			)
		);
		$outer_post = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_title'   => 'Outer Canonical Title',
				'post_excerpt' => 'Outer canonical excerpt.',
			)
		);

		update_post_meta( $inner_post, Meta_Keys::TITLE_OVERRIDE, 'Inner Override Title' );
		update_post_meta( $inner_post, Meta_Keys::EXCERPT_OVERRIDE, 'Inner Override Excerpt' );
		update_post_meta( $inner_post, Meta_Keys::IMAGE_OVERRIDE_ID, $inner_attachment );

		update_post_meta( $outer_post, Meta_Keys::TITLE_OVERRIDE, 'Outer Override Title' );
		update_post_meta( $outer_post, Meta_Keys::EXCERPT_OVERRIDE, 'Outer Override Excerpt' );
		update_post_meta( $outer_post, Meta_Keys::IMAGE_OVERRIDE_ID, $outer_attachment );

		$inner_template = $this->create_template(
			'Inner Nested Template',
			array( 'post' ),
			'<!-- wp:post-title /--><!-- wp:post-excerpt /--><!-- wp:paragraph --><p>Inner: %title% | %excerpt%</p><!-- /wp:paragraph -->'
		);
		$outer_template = $this->create_template(
			'Outer Nested Template',
			array( 'post' ),
			sprintf(
				'<!-- wp:pwts/teaser {"postId":%1$d,"templateId":%2$d} /--><!-- wp:post-title /--><!-- wp:post-excerpt /--><!-- wp:paragraph --><p>OuterAfter: %%title%% | %%excerpt%%</p><!-- /wp:paragraph -->',
				$inner_post,
				$inner_template
			)
		);

		$observed_outer_thumb_after_inner = 0;
		$block_observer                   = static function ( string $block_content, array $block ) use ( $outer_post, &$observed_outer_thumb_after_inner ): string {
			if ( 'core/paragraph' === ( $block['blockName'] ?? '' ) && str_contains( $block_content, 'OuterAfter:' ) ) {
				$observed_outer_thumb_after_inner = (int) get_post_thumbnail_id( $outer_post );
			}

			return $block_content;
		};

		add_filter( 'render_block', $block_observer, 10, 2 );
		try {
			$html = $this->renderer->render( $outer_post, $outer_template, false );
		} finally {
			remove_filter( 'render_block', $block_observer, 10 );
		}

		self::assertStringContainsString( 'Inner Override Title', $html );
		self::assertStringContainsString( 'Inner Override Excerpt', $html );
		self::assertStringContainsString( 'Inner: Inner Override Title | Inner Override Excerpt', $html );
		self::assertStringContainsString( 'OuterAfter: Outer Override Title | Outer Override Excerpt', $html );
		self::assertStringNotContainsString( 'Outer Canonical Title', $html );
		self::assertStringNotContainsString( 'Outer canonical excerpt.', $html );
		self::assertSame( $outer_attachment, $observed_outer_thumb_after_inner );

		$outer_after_pos = strpos( $html, 'OuterAfter: Outer Override Title' );
		self::assertIsInt( $outer_after_pos );
		$after_inner_title_pos = strpos( $html, 'Outer Override Title' );
		self::assertIsInt( $after_inner_title_pos );
		self::assertLessThan( $outer_after_pos, $after_inner_title_pos );

		self::assertFalse( has_filter( 'the_title', array( $this->renderer, 'filter_title' ) ) );
		self::assertFalse( has_filter( 'get_the_excerpt', array( $this->renderer, 'filter_excerpt' ) ) );
		self::assertFalse( has_filter( 'post_thumbnail_id', array( $this->renderer, 'filter_thumbnail_id' ) ) );
	}

	public function test_recursion_depth_cap_stops_at_max_depth_five(): void {
		$posts     = array();
		$templates = array();

		for ( $level = 1; $level <= 6; ++$level ) {
			$posts[ $level ] = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'Depth Target ' . $level,
				)
			);
		}

		$templates[6] = $this->create_template(
			'Depth Template 6',
			array( 'post' ),
			'<!-- wp:paragraph --><p>L6:%title%</p><!-- /wp:paragraph -->'
		);

		for ( $level = 5; $level >= 1; --$level ) {
			$templates[ $level ] = $this->create_template(
				'Depth Template ' . $level,
				array( 'post' ),
				sprintf(
					'<!-- wp:paragraph --><p>L%1$d:%%title%%</p><!-- /wp:paragraph --><!-- wp:pwts/teaser {"postId":%2$d,"templateId":%3$d} /-->',
					$level,
					$posts[ $level + 1 ],
					$templates[ $level + 1 ]
				)
			);
		}

		$frontend = $this->renderer->render( $posts[1], $templates[1], false );

		for ( $level = 1; $level <= 5; ++$level ) {
			self::assertStringContainsString( 'L' . $level . ':Depth Target ' . $level, $frontend );
		}
		self::assertStringNotContainsString( 'L6:Depth Target 6', $frontend );
		self::assertStringNotContainsString( 'pwts-teaser-notice', $frontend );

		$preview_chain = $this->renderer->render( $posts[1], $templates[1], true );

		for ( $level = 1; $level <= 5; ++$level ) {
			self::assertStringContainsString( 'L' . $level . ':Depth Target ' . $level, $preview_chain );
		}
		self::assertStringNotContainsString( 'L6:Depth Target 6', $preview_chain );
		self::assertStringNotContainsString( 'pwts-teaser-notice', $preview_chain );

		$depth_four_preview = null;
		$depth_five_preview = null;
		$renderer           = $this->renderer;
		$observer           = static function ( string $block_content, array $block ) use ( $renderer, $posts, $templates, &$depth_four_preview, &$depth_five_preview ): string {
			if ( 'core/paragraph' !== ( $block['blockName'] ?? '' ) ) {
				return $block_content;
			}

			if ( null === $depth_four_preview && str_contains( $block_content, 'L4:' ) ) {
				$depth_four_preview = $renderer->render( $posts[6], $templates[6], true );
			} elseif ( null === $depth_five_preview && str_contains( $block_content, 'L5:' ) ) {
				$depth_five_preview = $renderer->render( $posts[6], $templates[6], true );
			}

			return $block_content;
		};

		add_filter( 'render_block', $observer, 10, 2 );
		try {
			$this->renderer->render( $posts[1], $templates[1], false );
		} finally {
			remove_filter( 'render_block', $observer, 10 );
		}

		self::assertIsString( $depth_four_preview );
		self::assertStringContainsString( 'L6:Depth Target 6', $depth_four_preview );
		self::assertStringNotContainsString( 'pwts-teaser-notice', $depth_four_preview );

		self::assertIsString( $depth_five_preview );
		self::assertStringNotContainsString( 'L6:Depth Target 6', $depth_five_preview );
		self::assertStringContainsString( 'pwts-teaser-notice', $depth_five_preview );
		self::assertStringContainsString( 'Teaser rendering stopped because templates are nested too deeply.', $depth_five_preview );
	}

	public function test_public_block_render_never_exposes_preview_notices_on_json_or_rest_requests(): void {
		$admin_id     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$private_post = self::factory()->post->create(
			array(
				'post_author' => $admin_id,
				'post_status' => 'private',
				'post_title'  => 'Hidden Private Target',
			)
		);
		$this->create_template( 'Public Card Template', array( 'post' ), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->' );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Public Host Page',
				'post_content' => sprintf(
					'<!-- wp:pwts/teaser {"postId":%d,"templateId":0} /--><!-- wp:pwts/teaser {"postId":999999,"templateId":0} /-->',
					$private_post
				),
			)
		);

		wp_set_current_user( 0 );
		$previous_accept = $_SERVER['HTTP_ACCEPT'] ?? null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$_SERVER['HTTP_ACCEPT'] = 'application/json';

		try {
			self::assertTrue( wp_is_json_request() );
			$block_output = do_blocks( sprintf( '<!-- wp:pwts/teaser {"postId":%d,"templateId":0} /-->', $private_post ) );
			self::assertSame( '', trim( $block_output ) );
		} finally {
			if ( null === $previous_accept ) {
				unset( $_SERVER['HTTP_ACCEPT'] );
			} else {
				$_SERVER['HTTP_ACCEPT'] = $previous_accept;
			}
		}

		global $wp_rest_server;
		$previous_server = $wp_rest_server;
		$wp_rest_server  = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		try {
			$response = rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/pages/' . $page_id ) );
			self::assertSame( 200, $response->get_status() );
			$rendered = (string) ( $response->get_data()['content']['rendered'] ?? '' );
			self::assertStringNotContainsString( 'pwts-teaser-notice', $rendered );
			self::assertStringNotContainsString( 'not readable', $rendered );
			self::assertStringNotContainsString( 'Select a post', $rendered );
		} finally {
			$wp_rest_server = $previous_server;
		}
	}

	public function test_filter_callbacks_tolerate_non_strict_hook_values(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		self::assertSame( '', $this->renderer->filter_title( null, null ) );
		self::assertSame( 'Fallback Title', $this->renderer->filter_title( 'Fallback Title', false ) );
		self::assertSame( '', $this->renderer->filter_excerpt( null, null ) );
		self::assertFalse( $this->renderer->filter_thumbnail_id( false, null ) );
		self::assertSame( '15', $this->renderer->filter_thumbnail_id( '15', (string) $post_id ) );
	}

	private function create_template(
		string $title,
		array $assigned_post_types,
		string $content,
		string $status = 'publish'
	): int {
		$template_id = self::factory()->post->create(
			array(
				'post_type'    => Teaser_Template_Post_Type::POST_TYPE,
				'post_status'  => $status,
				'post_title'   => $title,
				'post_content' => $content,
			)
		);

		update_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, $assigned_post_types );

		return $template_id;
	}
}
