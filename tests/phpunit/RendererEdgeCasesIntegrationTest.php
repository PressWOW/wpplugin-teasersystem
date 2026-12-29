<?php
/**
 * Renderer edge-case and security boundary integration tests.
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

	public function set_up(): void {
		parent::set_up();

		$renderer = Plugin::instance()->get_service( 'teaser_renderer' );
		self::assertInstanceOf( Teaser_Renderer::class, $renderer );
		$this->renderer = $renderer;
	}

	public function test_unrenderable_and_non_public_targets_emit_error_notice_in_preview_and_empty_string_on_frontend(): void {
		$this->create_template( 'Public Card', array( 'post' ), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->' );
		$unreadable = array(
			self::factory()->post->create( array( 'post_status' => 'private', 'post_title' => 'Secret Private' ) ),
			self::factory()->post->create( array( 'post_status' => 'draft', 'post_title' => 'Secret Draft' ) ),
			self::factory()->post->create( array( 'post_status' => 'pending', 'post_title' => 'Secret Pending' ) ),
			self::factory()->post->create( array( 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ), 'post_title' => 'Secret Future' ) ),
			self::factory()->post->create( array( 'post_status' => 'trash', 'post_title' => 'Secret Trash' ) ),
			999999,
		);

		wp_set_current_user( 0 );
		foreach ( $unreadable as $target_id ) {
			self::assertSame( '', $this->renderer->render( $target_id, 0, false ) );
			$preview = $this->renderer->render( $target_id, 0, true );
			self::assertStringContainsString( 'pwts-teaser-notice--error', $preview );
			self::assertStringNotContainsString( 'Secret ', $preview );
		}

		// Empty template and unassigned post type.
		$page_id  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$empty_id = $this->create_template( 'Empty Template', array( 'post' ), '' );
		$post_id  = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		self::assertSame( '', $this->renderer->render( $page_id, 0, false ) );
		self::assertStringContainsString( 'pwts-teaser-notice--error', $this->renderer->render( $page_id, 0, true ) );
		self::assertSame( '', $this->renderer->render( $post_id, $empty_id, false ) );
		self::assertStringContainsString( 'pwts-teaser-notice--error', $this->renderer->render( $post_id, $empty_id, true ) );
	}

	public function test_global_post_is_isolated_for_zero_id_and_restored_after_normal_and_throwing_renders(): void {
		$host_page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ambient Host Page' ) );
		$target_id    = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Rendered Target' ) );
		$template_id  = $this->create_template( 'Post Card', array( 'post' ), '<!-- wp:paragraph --><p>Card: %title%</p><!-- /wp:paragraph -->' );
		$this->create_template( 'Page Card', array( 'page' ), '<!-- wp:paragraph --><p>Host: %title%</p><!-- /wp:paragraph -->' );

		global $post;
		$previous_post = $post ?? null;
		$host_post     = get_post( $host_page_id );
		self::assertInstanceOf( \WP_Post::class, $host_post );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Sets host global $post to verify isolation and restoration.
		$post = $host_post;
		setup_postdata( $post );

		try {
			// postId=0 never leaks ambient global $post.
			self::assertSame( '', $this->renderer->render( 0, 0, false ) );
			self::assertStringNotContainsString( 'Ambient Host Page', $this->renderer->render( 0, 0, true ) );

			// Normal render restores host global $post afterward.
			self::assertStringContainsString( 'Card: Rendered Target', $this->renderer->render( $target_id, $template_id, false ) );
			self::assertSame( $host_page_id, (int) $post->ID );

			// Throwing inner block still restores global $post and detaches override filters via finally.
			$thrower = static function (): never {
				throw new \RuntimeException( 'boom' );
			};
			add_filter( 'render_block', $thrower );
			try {
				$this->renderer->render( $target_id, $template_id, false );
				self::fail( 'Expected inner block exception to propagate.' );
			} catch ( \RuntimeException $e ) {
				self::assertSame( 'boom', $e->getMessage() );
			} finally {
				remove_filter( 'render_block', $thrower );
			}

			self::assertSame( $host_page_id, (int) $post->ID );
			self::assertFalse( has_filter( 'the_title', array( $this->renderer, 'filter_title' ) ) );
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

	public function test_placeholders_escape_html_prevent_double_substitution_and_preserve_nested_links(): void {
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Safe' ) );
		$template_id = $this->create_template(
			'Placeholder Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>%title% | %excerpt% | <a class="inner-link" href="https://example.test/inner">Inner</a></p><!-- /wp:paragraph -->'
		);

		update_post_meta( $template_id, Meta_Keys::WHOLE_CLICKABLE, true );
		update_post_meta( $post_id, Meta_Keys::TITLE_OVERRIDE, '<script>alert(1)</script> A < 10 %excerpt%' );
		update_post_meta( $post_id, Meta_Keys::EXCERPT_OVERRIDE, '<img src=x onerror=alert(2)> B < 20 ExcerptText' );

		$html = $this->renderer->render( $post_id, $template_id, false );

		self::assertStringNotContainsString( '<script>', $html );
		self::assertStringNotContainsString( '<img src=x', $html );
		// Surviving '<' is HTML-escaped and literal %excerpt% inside title override is not substituted twice (proves strtr).
		self::assertStringContainsString( 'A &lt; 10 %excerpt% |', $html );
		self::assertStringContainsString( 'B &lt; 20 ExcerptText', $html );
		self::assertStringContainsString( 'class="pwts-teaser__link"', $html );
		self::assertStringContainsString( 'class="inner-link"', $html );
	}

	public function test_rendered_content_filter_runs_before_non_clickable_wrapper(): void {
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Filter target' ) );
		$template_id = $this->create_template( 'Filter Template', array( 'post' ), '<!-- wp:paragraph --><p>Original %title%</p><!-- /wp:paragraph -->' );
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

	public function test_usable_template_statuses_accept_non_publish_and_skip_trash_auto_draft_and_inherit(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Status target' ) );

		foreach ( array( 'draft', 'pending', 'future', 'private' ) as $usable_status ) {
			$args = array(
				'post_type'    => Teaser_Template_Post_Type::POST_TYPE,
				'post_status'  => $usable_status,
				'post_title'   => 'Usable ' . $usable_status,
				'post_content' => '<!-- wp:paragraph --><p>' . $usable_status . ' %title%</p><!-- /wp:paragraph -->',
			);
			if ( 'future' === $usable_status ) {
				$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			}
			$template_id = self::factory()->post->create( $args );
			update_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, array( 'post' ) );

			self::assertStringContainsString( $usable_status . ' Status target', $this->renderer->render( $post_id, $template_id, false ) );
			update_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, array( 'page' ) );
		}

		foreach ( array( 'trash', 'auto-draft', 'inherit' ) as $excluded_status ) {
			$template_id = $this->create_template( 'Excluded ' . $excluded_status, array( 'post' ), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->', $excluded_status );
			self::assertSame( '', $this->renderer->render( $post_id, $template_id, false ) );
		}
	}

	public function test_override_filters_scope_to_active_post_and_validate_attachment_override(): void {
		$featured_id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_title' => 'Featured' ) );
		$override_id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_title' => 'Override' ) );
		self::assertIsInt( $featured_id );
		self::assertIsInt( $override_id );

		$target_id   = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Target Canonical', 'post_excerpt' => 'Target excerpt' ) );
		$sibling_id  = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Sibling Canonical', 'post_excerpt' => 'Sibling excerpt' ) );
		$template_id = $this->create_template( 'Scope Template', array( 'post' ), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->' );

		update_post_meta( $target_id, '_thumbnail_id', $featured_id );
		update_post_meta( $sibling_id, '_thumbnail_id', $featured_id );
		self::assertSame( $featured_id, (int) get_post_thumbnail_id( $sibling_id ) );
		update_post_meta( $target_id, Meta_Keys::TITLE_OVERRIDE, 'Target Override' );
		update_post_meta( $target_id, Meta_Keys::EXCERPT_OVERRIDE, 'Target Excerpt Override' );
		update_post_meta( $target_id, Meta_Keys::IMAGE_OVERRIDE_ID, $override_id );
		update_post_meta( $sibling_id, Meta_Keys::TITLE_OVERRIDE, 'Sibling Override' );
		update_post_meta( $sibling_id, Meta_Keys::EXCERPT_OVERRIDE, 'Sibling Excerpt Override' );
		update_post_meta( $sibling_id, Meta_Keys::IMAGE_OVERRIDE_ID, $override_id );

		$observed = array();
		$observer = static function ( string $content, array $block ) use ( $target_id, $sibling_id, &$observed ): string {
			if ( 'core/paragraph' === ( $block['blockName'] ?? '' ) ) {
				$observed[] = array(
					'target_title'    => get_the_title( $target_id ),
					'sibling_title'   => get_the_title( $sibling_id ),
					'target_excerpt'  => get_the_excerpt( $target_id ),
					'sibling_excerpt' => get_the_excerpt( $sibling_id ),
					'target_thumb'    => (int) get_post_thumbnail_id( $target_id ),
					'sibling_thumb'   => (int) get_post_thumbnail_id( $sibling_id ),
				);
			}
			return $content;
		};

		add_filter( 'render_block', $observer, 10, 2 );
		try {
			$this->renderer->render( $target_id, $template_id, false );

			// Non-attachment post ID stored in _pwts_image_override_id falls back to featured image.
			update_post_meta( $target_id, Meta_Keys::IMAGE_OVERRIDE_ID, $sibling_id );
			$this->renderer->render( $target_id, $template_id, false );
		} finally {
			remove_filter( 'render_block', $observer, 10 );
		}

		self::assertSame(
			array(
				'target_title'    => 'Target Override',
				'sibling_title'   => 'Sibling Canonical',
				'target_excerpt'  => 'Target Excerpt Override',
				'sibling_excerpt' => 'Sibling excerpt',
				'target_thumb'    => $override_id,
				'sibling_thumb'   => $featured_id,
			),
			$observed[0]
		);
		self::assertSame( $featured_id, $observed[1]['target_thumb'] );
	}

	public function test_nested_teaser_preserves_outer_filters_and_cleans_up_on_completion(): void {
		$outer_attachment = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_title' => 'Outer img' ) );
		$inner_attachment = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_title' => 'Inner img' ) );
		self::assertIsInt( $outer_attachment );
		self::assertIsInt( $inner_attachment );

		$inner_post = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Inner Canonical', 'post_excerpt' => 'Inner canonical excerpt.' ) );
		$outer_post = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Outer Canonical', 'post_excerpt' => 'Outer canonical excerpt.' ) );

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

		$observed_outer_thumb = 0;
		$block_observer       = static function ( string $content, array $block ) use ( $outer_post, &$observed_outer_thumb ): string {
			if ( 'core/paragraph' === ( $block['blockName'] ?? '' ) && str_contains( $content, 'OuterAfter:' ) ) {
				$observed_outer_thumb = (int) get_post_thumbnail_id( $outer_post );
			}
			return $content;
		};

		add_filter( 'render_block', $block_observer, 10, 2 );
		try {
			$html = $this->renderer->render( $outer_post, $outer_template, false );
		} finally {
			remove_filter( 'render_block', $block_observer, 10 );
		}

		self::assertStringContainsString( 'Inner: Inner Override Title | Inner Override Excerpt', $html );
		self::assertStringContainsString( 'OuterAfter: Outer Override Title | Outer Override Excerpt', $html );
		self::assertStringNotContainsString( 'Outer Canonical', $html );
		self::assertSame( $outer_attachment, $observed_outer_thumb );
		self::assertFalse( has_filter( 'the_title', array( $this->renderer, 'filter_title' ) ) );
		self::assertFalse( has_filter( 'get_the_excerpt', array( $this->renderer, 'filter_excerpt' ) ) );
		self::assertFalse( has_filter( 'post_thumbnail_id', array( $this->renderer, 'filter_thumbnail_id' ) ) );
	}

	public function test_recursion_depth_cap_stops_at_max_depth_five(): void {
		$posts     = array();
		$templates = array();
		for ( $level = 1; $level <= 6; ++$level ) {
			$posts[ $level ] = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Depth Target ' . $level ) );
		}

		$templates[6] = $this->create_template( 'Depth Template 6', array( 'post' ), '<!-- wp:paragraph --><p>L6:%title%</p><!-- /wp:paragraph -->' );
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

		$depth_four_preview = null;
		$depth_five_preview = null;
		$renderer           = $this->renderer;
		$observer           = static function ( string $content, array $block ) use ( $renderer, $posts, $templates, &$depth_four_preview, &$depth_five_preview ): string {
			if ( 'core/paragraph' === ( $block['blockName'] ?? '' ) ) {
				if ( null === $depth_four_preview && str_contains( $content, 'L4:' ) ) {
					$depth_four_preview = $renderer->render( $posts[6], $templates[6], true );
				} elseif ( null === $depth_five_preview && str_contains( $content, 'L5:' ) ) {
					$depth_five_preview = $renderer->render( $posts[6], $templates[6], true );
				}
			}
			return $content;
		};

		add_filter( 'render_block', $observer, 10, 2 );
		try {
			$this->renderer->render( $posts[1], $templates[1], false );
		} finally {
			remove_filter( 'render_block', $observer, 10 );
		}

		self::assertStringContainsString( 'L6:Depth Target 6', (string) $depth_four_preview );
		self::assertStringNotContainsString( 'pwts-teaser-notice', (string) $depth_four_preview );
		self::assertStringNotContainsString( 'L6:Depth Target 6', (string) $depth_five_preview );
		self::assertStringContainsString( 'pwts-teaser-notice--error', (string) $depth_five_preview );
	}

	public function test_public_block_render_never_exposes_preview_notices_on_json_or_rest_requests(): void {
		$admin_id     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$private_post = self::factory()->post->create( array( 'post_author' => $admin_id, 'post_status' => 'private', 'post_title' => 'Hidden Private Target' ) );
		$this->create_template( 'Public Card Template', array( 'post' ), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->' );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => sprintf(
					'<!-- wp:pwts/teaser {"postId":%d,"templateId":0} /--><!-- wp:pwts/teaser {"postId":999999,"templateId":0} /-->',
					$private_post
				),
			)
		);

		wp_set_current_user( 0 );
		$previous_accept        = $_SERVER['HTTP_ACCEPT'] ?? null;
		$_SERVER['HTTP_ACCEPT'] = 'application/json';
		try {
			self::assertTrue( wp_is_json_request() );
			self::assertSame( '', trim( do_blocks( sprintf( '<!-- wp:pwts/teaser {"postId":%d,"templateId":0} /-->', $private_post ) ) ) );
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
			self::assertStringNotContainsString( 'Hidden Private Target', $rendered );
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

	private function create_template( string $title, array $assigned_post_types, string $content, string $status = 'publish' ): int {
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
