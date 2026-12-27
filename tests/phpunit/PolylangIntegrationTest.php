<?php
/**
 * Polylang integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace {
	if ( ! function_exists( 'pll_get_post' ) ) {
		/**
		 * Test double for Polylang post translation lookup.
		 *
		 * @param int    $post_id  Post ID.
		 * @param string $language Language slug.
		 * @return int
		 */
		function pll_get_post( int $post_id, string $language = '' ): int {
			$translations = $GLOBALS['pwts_polylang_mock_translations'][ $post_id ] ?? array();

			return absint( $translations[ $language ] ?? 0 );
		}
	}

	if ( ! function_exists( 'pll_get_post_language' ) ) {
		/**
		 * Test double for Polylang post language lookup.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $field   Language field.
		 * @return string
		 */
		function pll_get_post_language( int $post_id, string $field = 'slug' ): string {
			unset( $field );

			return (string) ( $GLOBALS['pwts_polylang_mock_languages'][ $post_id ] ?? '' );
		}
	}

	if ( ! function_exists( 'pll_current_language' ) ) {
		/**
		 * Test double for Polylang current language lookup.
		 *
		 * @param string $field Language field.
		 * @return string
		 */
		function pll_current_language( string $field = 'slug' ): string {
			unset( $field );

			return (string) ( $GLOBALS['pwts_polylang_mock_current_language'] ?? '' );
		}
	}

	if ( ! function_exists( 'pll_get_post_translations' ) ) {
		/**
		 * Test double for Polylang translation group lookup.
		 *
		 * @param int $post_id Post ID.
		 * @return array<string, int>
		 */
		function pll_get_post_translations( int $post_id ): array {
			return $GLOBALS['pwts_polylang_mock_translations'][ $post_id ] ?? array();
		}
	}
}

namespace PressWOW\TeaserSystem\Tests\Integration {
	use PressWOW\TeaserSystem\Admin\Meta_Registrar;
	use PressWOW\TeaserSystem\Integrations\Polylang_Integration;
	use PressWOW\TeaserSystem\Meta_Keys;
	use PressWOW\TeaserSystem\Plugin;
	use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
	use PressWOW\TeaserSystem\Services\Post_Type_Service;
	use PressWOW\TeaserSystem\Services\Teaser_Renderer;
	use PressWOW\TeaserSystem\Services\Template_Service;

	final class PolylangIntegrationTest extends \WP_UnitTestCase {
		private Polylang_Integration $polylang_integration;

		private Template_Service $template_service;

		private Teaser_Renderer $renderer;

		protected function setUp(): void {
			parent::setUp();

			$GLOBALS['pwts_polylang_mock_current_language'] = '';
			$GLOBALS['pwts_polylang_mock_languages']        = array();
			$GLOBALS['pwts_polylang_mock_translations']     = array();

			$polylang_integration = Plugin::instance()->get_service( 'polylang_integration' );
			$template_service     = Plugin::instance()->get_service( 'template_service' );
			$renderer             = Plugin::instance()->get_service( 'teaser_renderer' );

			self::assertInstanceOf( Polylang_Integration::class, $polylang_integration );
			self::assertInstanceOf( Template_Service::class, $template_service );
			self::assertInstanceOf( Teaser_Renderer::class, $renderer );

			$this->polylang_integration = $polylang_integration;
			$this->template_service     = $template_service;
			$this->renderer             = $renderer;
		}

		public function test_target_resolves_to_current_language_translation(): void {
			$english_target = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			$german_target  = self::factory()->post->create( array( 'post_status' => 'publish' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_target,
					'de' => $german_target,
				)
			);
			$GLOBALS['pwts_polylang_mock_current_language'] = 'de';

			self::assertSame(
				$german_target,
				$this->polylang_integration->get_target_for_current_language( $english_target )
			);
		}

		public function test_target_resolution_prefers_context_post_language_over_current_language(): void {
			$english_target = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			$german_target  = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			$german_page    = self::factory()->post->create( array( 'post_status' => 'publish' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_target,
					'de' => $german_target,
				)
			);
			$GLOBALS['pwts_polylang_mock_current_language']        = 'en';
			$GLOBALS['pwts_polylang_mock_languages'][ $german_page ] = 'de';

			self::assertSame(
				$german_target,
				$this->polylang_integration->get_target_for_current_language( $english_target, $german_page )
			);
		}

		public function test_target_resolution_falls_back_when_no_translation_for_current_language(): void {
			$english_target = self::factory()->post->create( array( 'post_status' => 'publish' ) );

			$GLOBALS['pwts_polylang_mock_current_language'] = 'de';

			self::assertSame(
				$english_target,
				$this->polylang_integration->get_target_for_current_language( $english_target )
			);
		}

		public function test_renderer_resolves_whole_target_to_current_language_translation(): void {
			$english_target = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'English Target',
				)
			);
			$german_target  = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'German Target',
				)
			);
			$template_id    = $this->create_template( 'Whole Clickable Template', array( 'post' ), array( 'post' ) );
			update_post_meta( $template_id, Meta_Keys::WHOLE_CLICKABLE, true );

			$this->set_polylang_group(
				array(
					'en' => $english_target,
					'de' => $german_target,
				)
			);
			$GLOBALS['pwts_polylang_mock_current_language'] = 'de';

			$html = $this->renderer->render( $english_target, 0, false );

			self::assertStringContainsString( 'data-pwts-post-id="' . $german_target . '"', $html );
			self::assertStringContainsString( 'href="' . esc_url( get_permalink( $german_target ) ) . '"', $html );
			self::assertStringContainsString( 'German Target', $html );
			self::assertStringNotContainsString( 'English Target', $html );
		}

		public function test_renderer_keeps_original_target_when_translation_is_not_readable(): void {
			$english_target = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'English Target',
				)
			);
			$german_draft   = self::factory()->post->create(
				array(
					'post_status' => 'draft',
					'post_title'  => 'German Draft Target',
				)
			);
			$this->create_template( 'Default Post Template', array( 'post' ), array( 'post' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_target,
					'de' => $german_draft,
				)
			);
			$GLOBALS['pwts_polylang_mock_current_language'] = 'de';

			$html = $this->renderer->render( $english_target, 0, false );

			self::assertStringContainsString( 'data-pwts-post-id="' . $english_target . '"', $html );
			self::assertStringContainsString( 'English Target', $html );
			self::assertStringNotContainsString( 'German Draft Target', $html );
		}

		public function test_renderer_uses_context_post_language_for_backend_preview(): void {
			$english_target = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'English Target',
				)
			);
			$german_target  = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'German Target',
				)
			);
			$german_page    = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			$this->create_template( 'Default Post Template', array( 'post' ), array( 'post' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_target,
					'de' => $german_target,
				)
			);
			$GLOBALS['pwts_polylang_mock_current_language']         = 'en';
			$GLOBALS['pwts_polylang_mock_languages'][ $german_page ] = 'de';

			$html = $this->renderer->render( $english_target, 0, true, $german_page );

			self::assertStringContainsString( 'data-pwts-post-id="' . $german_target . '"', $html );
			self::assertStringContainsString( 'German Target', $html );
			self::assertStringNotContainsString( 'English Target', $html );
		}

		public function test_polylang_filter_forces_template_post_type_translatable(): void {
			self::assertSame(
				array( Teaser_Template_Post_Type::POST_TYPE => Teaser_Template_Post_Type::POST_TYPE ),
				$this->polylang_integration->register_translatable_post_type( array(), false )
			);

			self::assertSame(
				array(),
				$this->polylang_integration->register_translatable_post_type(
					array( Teaser_Template_Post_Type::POST_TYPE => Teaser_Template_Post_Type::POST_TYPE ),
					true
				)
			);
		}

		public function test_template_resolution_uses_selected_post_language_before_assignment_gate(): void {
			$post_id     = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'German selected post',
				)
			);
			$english_id  = $this->create_template( 'English Template', array( 'post' ) );
			$german_id   = $this->create_template( 'German Template', array( 'post' ) );
			$mismatch_id = $this->create_template( 'German Page Template', array( 'page' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_id,
					'de' => $german_id,
				)
			);
			$this->set_polylang_group(
				array(
					'en' => $this->create_template( 'English Page Template', array( 'page' ) ),
					'de' => $mismatch_id,
				)
			);

			$GLOBALS['pwts_polylang_mock_languages'][ $post_id ] = 'de';

			self::assertSame( $german_id, $this->template_service->resolve_template_id( $post_id, $english_id ) );

			$resolved_mismatch = $this->template_service->resolve_template_id( $post_id, $mismatch_id );
			self::assertSame( $german_id, $resolved_mismatch );
			self::assertNotSame( $mismatch_id, $resolved_mismatch );
		}

		public function test_untranslated_templates_remain_available_in_other_languages(): void {
			$post_id     = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'German selected post',
				)
			);
			$template_id = $this->create_template( 'English Only Template', array( 'post' ) );

			$GLOBALS['pwts_polylang_mock_languages'][ $post_id ] = 'de';

			self::assertSame( $template_id, $this->template_service->resolve_template_id( $post_id, $template_id ) );
		}

		public function test_template_lists_prefer_translation_and_expose_translation_ids(): void {
			$post_id    = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'French selected post',
				)
			);
			$english_id = $this->create_template( 'English Template', array( 'post' ) );
			$french_id  = $this->create_template( 'French Template', array( 'post' ) );

			$GLOBALS['pwts_polylang_mock_languages'][ $post_id ] = 'fr';
			$this->set_polylang_group(
				array(
					'en' => $english_id,
					'fr' => $french_id,
				)
			);

			$templates = $this->template_service->get_templates_for_post_type( 'post', $post_id );

			self::assertCount( 1, $templates );
			self::assertSame( $french_id, $templates[0]['id'] );
			self::assertEqualSets( array( $english_id, $french_id ), $templates[0]['translationIds'] );
		}

		public function test_template_translation_selection_ignores_template_status(): void {
			$post_id    = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_title'  => 'Draft translation target',
				)
			);
			$english_id = $this->create_template( 'Published English Template', array( 'post' ) );
			$german_id  = $this->create_template( 'Draft German Template', array( 'post' ), array(), 'draft' );

			$GLOBALS['pwts_polylang_mock_languages'][ $post_id ] = 'de';
			$this->set_polylang_group(
				array(
					'en' => $english_id,
					'de' => $german_id,
				)
			);

			self::assertSame( $german_id, $this->template_service->resolve_template_id( $post_id, $english_id ) );
		}

		public function test_assignment_and_default_meta_sync_to_template_translations(): void {
			$english_id = $this->create_template( 'English Template', array( 'post', 'page' ), array( 'post' ) );
			$french_id  = $this->create_template( 'French Template', array( 'post' ) );
			$template   = get_post( $english_id );

			self::assertInstanceOf( \WP_Post::class, $template );

			$this->set_polylang_group(
				array(
					'en' => $english_id,
					'fr' => $french_id,
				)
			);

			$this->polylang_integration->sync_template_meta_to_translations( $english_id, $template, true );

			self::assertSame( array( 'post', 'page' ), get_post_meta( $french_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
			self::assertSame( array( 'post' ), get_post_meta( $french_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
		}

		public function test_rest_save_syncs_updated_meta_to_template_translations(): void {
			( new Meta_Registrar( new Post_Type_Service() ) )->register_meta();

			global $wp_rest_server;
			$wp_rest_server = new \WP_REST_Server();
			do_action( 'rest_api_init' );

			$english_id = $this->create_template( 'English Template', array( 'post' ), array( 'post' ) );
			$german_id  = $this->create_template( 'German Template', array( 'post' ), array( 'post' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_id,
					'de' => $german_id,
				)
			);

			$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
			wp_set_current_user( $editor_id );

			$request = new \WP_REST_Request( 'POST', '/wp/v2/pwts_template/' . $german_id );
			$request->set_param( 'id', $german_id );
			$request->set_param(
				'meta',
				array(
					Meta_Keys::ASSIGNED_POST_TYPES => array( 'page' ),
					Meta_Keys::DEFAULT_POST_TYPES  => array( 'page' ),
				)
			);

			$response = rest_do_request( $request );

			self::assertSame( 200, $response->get_status() );
			self::assertSame( array( 'page' ), get_post_meta( $german_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
			self::assertSame( array( 'page' ), get_post_meta( $english_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
			self::assertSame( array( 'page' ), get_post_meta( $german_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
			self::assertSame( array( 'page' ), get_post_meta( $english_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
		}

		public function test_normalize_defaults_on_save_preserves_sibling_translations_and_clears_unrelated(): void {
			$english_id   = $this->create_template( 'English Sibling Default', array( 'post' ), array( 'post' ) );
			$german_id    = $this->create_template( 'German Sibling Default', array( 'post' ), array( 'post' ) );
			$unrelated_id = $this->create_template( 'Unrelated Default', array( 'post' ), array( 'post' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_id,
					'de' => $german_id,
				)
			);

			$english_post = get_post( $english_id );
			self::assertInstanceOf( \WP_Post::class, $english_post );

			$this->template_service->normalize_defaults_on_save( $english_id, $english_post, true );

			self::assertSame( array( 'post' ), $this->template_service->get_default_post_types( $english_id ) );
			self::assertSame( array( 'post' ), $this->template_service->get_default_post_types( $german_id ) );
			self::assertSame( array(), $this->template_service->get_default_post_types( $unrelated_id ) );
		}

		public function test_rest_templates_endpoint_resolves_target_language_from_context_post_id(): void {
			global $wp_rest_server;
			$wp_rest_server = new \WP_REST_Server();
			do_action( 'rest_api_init' );

			$english_target   = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'EN target' ) );
			$german_target    = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'DE target' ) );
			$german_context   = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
			$english_template = $this->create_template( 'English Context Template', array( 'post' ) );
			$german_template  = $this->create_template( 'German Context Template', array( 'post' ) );

			$this->set_polylang_group(
				array(
					'en' => $english_target,
					'de' => $german_target,
				)
			);
			$this->set_polylang_group(
				array(
					'en' => $english_template,
					'de' => $german_template,
				)
			);
			$GLOBALS['pwts_polylang_mock_languages'][ $english_target ] = 'en';
			$GLOBALS['pwts_polylang_mock_languages'][ $german_target ]  = 'de';
			$GLOBALS['pwts_polylang_mock_languages'][ $german_context ] = 'de';
			$GLOBALS['pwts_polylang_mock_current_language']            = 'en';

			$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
			wp_set_current_user( $editor_id );

			$request = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
			$request->set_param( 'post_type', 'post' );
			$request->set_param( 'post_id', $english_target );
			$request->set_param( 'contextPostId', $german_context );

			$response = rest_do_request( $request );
			$data     = $response->get_data();

			self::assertSame( 200, $response->get_status() );
			self::assertCount( 1, $data );
			self::assertSame( $german_template, $data[0]['id'] );
			self::assertSame( 'German Context Template', $data[0]['title'] );
		}

		/**
		 * Create a teaser template.
		 *
		 * @param string             $title               Template title.
		 * @param array<int, string> $assigned_post_types Assigned post types.
		 * @param array<int, string> $default_post_types  Default post types.
		 * @param string             $status              Template post status.
		 * @return int
		 */
		private function create_template(
			string $title,
			array $assigned_post_types,
			array $default_post_types = array(),
			string $status = 'publish'
		): int {
			$template_id = self::factory()->post->create(
				array(
					'post_type'    => Teaser_Template_Post_Type::POST_TYPE,
					'post_status'  => $status,
					'post_title'   => $title,
					'post_content' => '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->',
				)
			);

			update_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, $assigned_post_types );
			update_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, $default_post_types );

			return $template_id;
		}

		/**
		 * Register a mocked Polylang translation group.
		 *
		 * @param array<string, int> $translations Translations keyed by language.
		 * @return void
		 */
		private function set_polylang_group( array $translations ): void {
			foreach ( $translations as $post_id ) {
				$GLOBALS['pwts_polylang_mock_translations'][ $post_id ] = $translations;
			}
		}
	}
}
