<?php
/**
 * Template lookup, default normalization, caching, and rendering integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;
use PressWOW\TeaserSystem\Services\Template_Service;

final class TemplateAndRenderingIntegrationTest extends \WP_UnitTestCase {
	private Template_Service $template_service;
	private Teaser_Renderer $renderer;

	public function set_up(): void {
		parent::set_up();

		$template_service = Plugin::instance()->get_service( 'template_service' );
		$renderer         = Plugin::instance()->get_service( 'teaser_renderer' );
		self::assertInstanceOf( Template_Service::class, $template_service );
		self::assertInstanceOf( Teaser_Renderer::class, $renderer );

		$this->template_service = $template_service;
		$this->renderer         = $renderer;
	}

	public function test_template_resolution_follows_priority_ordering_assignment_gate_and_filter(): void {
		$first_by_order = $this->create_template( 'Z Low Menu Order', array( 'post' ), array(), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->', 1 );
		$second_by_ord  = $this->create_template( 'A Higher Menu Order', array( 'post' ), array(), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->', 2 );
		$type_default   = $this->create_template( 'B Type Default', array( 'post' ), array( 'post' ), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->', 3 );
		$post_default   = $this->create_template( 'C Post Default', array( 'post' ), array(), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->', 4 );
		$explicit       = $this->create_template( 'D Explicit', array( 'post' ), array(), '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->', 5 );
		$page_only      = $this->create_template( 'Page Only', array( 'page' ) );
		$post_id        = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Selected post' ) );

		update_post_meta( $post_id, Meta_Keys::DEFAULT_TEMPLATE_ID, $post_default );

		self::assertSame( $explicit, $this->template_service->resolve_template_id( $post_id, $explicit ) );
		// Explicit template assigned only to 'page' fails assignment gate and falls back to post default.
		self::assertSame( $post_default, $this->template_service->resolve_template_id( $post_id, $page_only ) );

		// Unassigned post default also falls back to type default.
		update_post_meta( $post_id, Meta_Keys::DEFAULT_TEMPLATE_ID, $page_only );
		self::assertSame( $type_default, $this->template_service->resolve_template_id( $post_id, 0 ) );

		// Without type default, lowest menu_order wins over alphabetical title.
		delete_post_meta( $type_default, Meta_Keys::DEFAULT_POST_TYPES );
		self::assertSame( $first_by_order, $this->template_service->resolve_template_id( $post_id, 0 ) );
		self::assertNotSame( $second_by_ord, $this->template_service->resolve_template_id( $post_id, 0 ) );

		$override_filter = static fn(): int => $explicit;
		add_filter( 'pwts_resolved_template_id', $override_filter );
		try {
			self::assertSame( $explicit, $this->template_service->resolve_template_id( $post_id, 0 ) );
		} finally {
			remove_filter( 'pwts_resolved_template_id', $override_filter );
		}
	}

	public function test_save_post_hook_normalizes_defaults_repairs_duplicate_rows_and_preserves_empty_absent_meta(): void {
		$other_template = $this->create_template( 'Other Default', array( 'post', 'page' ), array( 'post', 'page' ) );
		$template_id    = $this->create_template( 'Canonical Default', array( 'post' ) );
		$no_default_id  = self::factory()->post->create( array( 'post_type' => Teaser_Template_Post_Type::POST_TYPE, 'post_status' => 'publish' ) );
		update_post_meta( $no_default_id, Meta_Keys::ASSIGNED_POST_TYPES, array( 'post' ) );

		// Simulate post-cloning plugin duplicating _pwts_default_post_types rows (index 0 canonical).
		delete_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES );
		add_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, array( 'post', 'page' ) );
		add_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, array( 'page' ) );

		// Trigger real save_post_pwts_template hook via wp_update_post().
		wp_update_post( array( 'ID' => $template_id, 'post_title' => 'Canonical Default Saved' ) );
		wp_update_post( array( 'ID' => $no_default_id, 'post_title' => 'No Default Saved' ) );

		self::assertSame( array( 'post' ), $this->template_service->get_default_post_types( $template_id ) );
		self::assertCount( 1, get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, false ) );
		self::assertSame( array( 'page' ), $this->template_service->get_default_post_types( $other_template ) );
		self::assertFalse( metadata_exists( 'post', $no_default_id, Meta_Keys::DEFAULT_POST_TYPES ) );
	}

	public function test_renderer_applies_overrides_placeholders_wrapper_and_whole_clickable_link(): void {
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Canonical Title', 'post_excerpt' => 'Canonical excerpt.' ) );
		$template_id = $this->create_template(
			'Rendering Template',
			array( 'post' ),
			array( 'post' ),
			'<!-- wp:paragraph --><p>Title: %title% / Excerpt: %excerpt% / Link: %link%</p><!-- /wp:paragraph -->'
		);

		update_post_meta( $template_id, Meta_Keys::WHOLE_CLICKABLE, true );
		update_post_meta( $post_id, Meta_Keys::TITLE_OVERRIDE, 'Override & Title' );
		update_post_meta( $post_id, Meta_Keys::EXCERPT_OVERRIDE, 'Override & excerpt' );

		$html = $this->renderer->render( $post_id, 0, false );

		self::assertStringContainsString( 'class="pwts-teaser"', $html );
		self::assertStringContainsString( 'data-pwts-post-id="' . $post_id . '"', $html );
		self::assertStringContainsString( 'data-pwts-template-id="' . $template_id . '"', $html );
		self::assertStringContainsString( 'class="pwts-teaser__link"', $html );
		self::assertStringContainsString( 'Override &#038; Title', $html );
		self::assertStringContainsString( 'Override &amp; excerpt', $html );
		self::assertStringContainsString( 'Link: ' . esc_url( (string) get_permalink( $post_id ) ), $html );
		self::assertStringNotContainsString( 'Canonical Title', $html );

		// Updating template post_content in the same request invalidates memoized parse_blocks() output.
		wp_update_post(
			array(
				'ID'           => $template_id,
				'post_content' => '<!-- wp:paragraph --><p>Updated Markup: %title%</p><!-- /wp:paragraph -->',
			)
		);
		$updated_html = $this->renderer->render( $post_id, $template_id, false );
		self::assertStringContainsString( 'Updated Markup: Override &#038; Title', $updated_html );
		self::assertStringNotContainsString( 'Excerpt:', $updated_html );
	}

	public function test_dynamic_block_applies_supported_wrapper_attributes_on_frontend(): void {
		$post_id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Aligned teaser target' ) );
		$template_id = $this->create_template( 'Aligned Teaser Template', array( 'post' ) );
		$html        = do_blocks( sprintf( '<!-- wp:pwts/teaser {"postId":%1$d,"templateId":%2$d,"align":"wide","anchor":"featured-teaser"} /-->', $post_id, $template_id ) );
		$tags        = new \WP_HTML_Tag_Processor( $html );

		self::assertTrue( $tags->next_tag( 'DIV' ) );
		self::assertTrue( $tags->has_class( 'pwts-teaser' ) );
		self::assertTrue( $tags->has_class( 'alignwide' ) );
		self::assertTrue( $tags->has_class( 'wp-block-pwts-teaser' ) );
		self::assertSame( 'featured-teaser', $tags->get_attribute( 'id' ) );
	}

	public function test_get_all_template_data_paginates_bounded_batches_in_stable_order(): void {
		$expected_titles = array();
		for ( $index = 1; $index <= 101; ++$index ) {
			$title             = sprintf( 'Batch Template %03d', $index );
			$expected_titles[] = $title;
			$this->create_template( $title, array( 'post' ) );
		}

		$captured_queries = array();
		$capture          = static function ( \WP_Query $query ) use ( &$captured_queries ): void {
			if ( Teaser_Template_Post_Type::POST_TYPE === $query->get( 'post_type' ) ) {
				$captured_queries[] = array(
					'posts_per_page' => $query->get( 'posts_per_page' ),
					'no_found_rows'  => $query->get( 'no_found_rows' ),
					'paged'          => $query->get( 'paged' ),
				);
			}
		};

		add_action( 'pre_get_posts', $capture );
		try {
			$templates = $this->template_service->get_all_template_data();
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}

		self::assertSame(
			array(
				array( 'posts_per_page' => 100, 'no_found_rows' => true, 'paged' => 1 ),
				array( 'posts_per_page' => 100, 'no_found_rows' => true, 'paged' => 2 ),
			),
			$captured_queries
		);
		self::assertCount( 101, $templates );
		self::assertSame( $expected_titles, wp_list_pluck( $templates, 'title' ) );
	}

	public function test_template_service_memoizes_and_invalidates_on_template_mutations(): void {
		$first_template   = $this->create_template( 'Memoized Template A', array( 'post' ) );
		$template_queries = 0;
		$capture          = static function ( \WP_Query $query ) use ( &$template_queries ): void {
			if ( Teaser_Template_Post_Type::POST_TYPE === $query->get( 'post_type' ) ) {
				++$template_queries;
			}
		};

		add_action( 'pre_get_posts', $capture );
		try {
			$first_read = $this->template_service->get_all_template_data();
			self::assertSame( $first_read, $this->template_service->get_all_template_data() );
			self::assertSame( 1, $template_queries );

			self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'Unrelated post' ) );
			$this->template_service->get_all_template_data();
			self::assertSame( 1, $template_queries );

			$second_template = $this->create_template( 'Memoized Template B', array( 'post' ) );
			self::assertEqualSets( array( $first_template, $second_template ), wp_list_pluck( $this->template_service->get_all_template_data(), 'id' ) );
			self::assertSame( 2, $template_queries );

			wp_update_post( array( 'ID' => $second_template, 'post_title' => 'Memoized Template B Updated' ) );
			$titles = array_column( $this->template_service->get_all_template_data(), 'title', 'id' );
			self::assertSame( 3, $template_queries );
			self::assertSame( 'Memoized Template B Updated', $titles[ $second_template ] );

			wp_trash_post( $second_template );
			self::assertSame( array( $first_template ), wp_list_pluck( $this->template_service->get_all_template_data(), 'id' ) );
			self::assertSame( 4, $template_queries );

			wp_untrash_post( $second_template );
			self::assertEqualSets( array( $first_template, $second_template ), wp_list_pluck( $this->template_service->get_all_template_data(), 'id' ) );
			self::assertSame( 5, $template_queries );

			wp_delete_post( $second_template, true );
			self::assertSame( array( $first_template ), wp_list_pluck( $this->template_service->get_all_template_data(), 'id' ) );
			self::assertSame( 6, $template_queries );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}
	}

	public function test_resolve_template_id_queries_templates_for_post_type_once_on_fallback(): void {
		$assigned_template = $this->create_template( 'Fallback Only Template', array( 'post' ) );
		$post_id           = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$filter_calls      = 0;
		$counter           = static function ( array $templates ) use ( &$filter_calls ): array {
			++$filter_calls;
			return $templates;
		};

		add_filter( 'pwts_templates_for_post_type', $counter );
		try {
			$resolved = $this->template_service->resolve_template_id( $post_id, 0 );
		} finally {
			remove_filter( 'pwts_templates_for_post_type', $counter );
		}

		self::assertSame( $assigned_template, $resolved );
		self::assertSame( 1, $filter_calls );
	}

	private function create_template(
		string $title,
		array $assigned_post_types,
		array $default_post_types = array(),
		string $content = '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->',
		int $menu_order = 0
	): int {
		$template_id = self::factory()->post->create(
			array(
				'post_type'    => Teaser_Template_Post_Type::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
				'menu_order'   => $menu_order,
			)
		);
		update_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, $assigned_post_types );
		update_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, $default_post_types );
		return $template_id;
	}
}
