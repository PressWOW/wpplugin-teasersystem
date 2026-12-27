<?php
/**
 * Provider-neutral behavior matrix executed with one real provider at a time.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;

final class MultilingualProviderBehaviorTest extends WP_UnitTestCase {
	private string $provider;

	private int $administrator;

	public function set_up(): void {
		parent::set_up();
		$this->provider      = (string) getenv( 'PRESSWOW_MULTILINGUAL_PROVIDER' );
		$this->administrator = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->administrator );

		if ( 'polylang' === $this->provider ) {
			$this->configure_polylang();
		} else {
			$this->configure_presswow( 'linked' );
		}

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function test_only_the_selected_provider_is_active(): void {
		$integration = $this->integration();

		self::assertSame( $this->provider, $integration->provider() );
		self::assertSame( 'polylang' === $this->provider, function_exists( 'pll_get_post_translations' ) );
		self::assertSame( 'presswow-multilanguage' === $this->provider, function_exists( 'pwmlang_get_post_translations' ) );
		if ( 'polylang' === $this->provider ) {
			self::assertTrue( pll_is_translated_post_type( Teaser_Template_Post_Type::POST_TYPE ) );
		} else {
			self::assertSame( 'linked', $integration->content_mode( Teaser_Template_Post_Type::POST_TYPE ) );
		}
	}

	public function test_linked_templates_and_targets_resolve_and_expose_translation_ids(): void {
		$english_target   = $this->create_post( 'Matrix English Target' );
		$german_target    = $this->create_post( 'Matrix German Target' );
		$english_template = $this->create_template( 'Matrix English Template', array( 'post' ) );
		$german_template  = $this->create_template( 'Matrix German Template', array( 'post' ) );
		$this->link_translations( $english_target, $german_target );
		$this->link_translations( $english_template, $german_template );

		$integration = $this->integration();

		self::assertSame( $german_template, $integration->get_template_for_post_language( $english_template, $german_target ) );
		self::assertSame( $german_target, $integration->get_target_for_current_language( $english_target, $german_template ) );
		self::assertEqualSets( array( $english_template, $german_template ), $integration->get_template_translation_ids( $english_template ) );
	}

	public function test_linked_source_ids_render_translated_template_and_target_in_context(): void {
		$english_target   = $this->create_post( 'Matrix Render English Target', 'Matrix English target content' );
		$german_target    = $this->create_post( 'Matrix Render German Target', 'Matrix German target content' );
		$english_template = $this->create_template(
			'Matrix Render English Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix English template content' )
		);
		$german_template  = $this->create_template(
			'Matrix Render German Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix German template content' )
		);
		$german_context = $this->create_post( 'Matrix German Render Context' );
		$this->link_translations( $english_target, $german_target );
		$this->link_translations( $english_template, $german_template );
		$this->assign_language( $german_context, 'de' );

		$html = $this->renderer()->render( $english_target, $english_template, false, $german_context );

		$this->assert_translated_render(
			$html,
			$german_target,
			$german_template,
			'Matrix German template content',
			'Matrix Render German Target',
			'Matrix German target content'
		);
		self::assertStringNotContainsString( 'Matrix English template content', $html );
		self::assertStringNotContainsString( 'Matrix Render English Target', $html );
	}

	public function test_templates_and_preview_routes_use_translated_context(): void {
		$english_target   = $this->create_post( 'Matrix REST English Target', 'Matrix REST English target content' );
		$german_target    = $this->create_post( 'Matrix REST German Target', 'Matrix REST German target content' );
		$english_template = $this->create_template(
			'Matrix REST English Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix REST English template content' )
		);
		$german_template  = $this->create_template(
			'Matrix REST German Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix REST German template content' )
		);
		$german_context = $this->create_post( 'Matrix German REST Context' );
		$this->link_translations( $english_target, $german_target );
		$this->link_translations( $english_template, $german_template );
		$this->assign_language( $german_context, 'de' );

		$templates_request = new WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$templates_request->set_param( 'post_type', 'post' );
		$templates_request->set_param( 'post_id', $german_context );
		$templates_response = rest_do_request( $templates_request );
		self::assertSame( 200, $templates_response->get_status(), wp_json_encode( $templates_response->get_data() ) );
		$templates = array_column( $templates_response->get_data(), null, 'id' );
		self::assertArrayHasKey( $german_template, $templates );
		self::assertSame( 'Matrix REST German Template', $templates[ $german_template ]['title'] );
		self::assertArrayNotHasKey( $english_template, $templates );

		$preview_request = new WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$preview_request->set_param( 'postId', $english_target );
		$preview_request->set_param( 'templateId', $english_template );
		$preview_request->set_param( 'contextPostId', $german_context );
		$preview_response = rest_do_request( $preview_request );
		self::assertSame( 200, $preview_response->get_status(), wp_json_encode( $preview_response->get_data() ) );
		$this->assert_translated_render(
			(string) $preview_response->get_data()['html'],
			$german_target,
			$german_template,
			'Matrix REST German template content',
			'Matrix REST German Target',
			'Matrix REST German target content'
		);
	}

	public function test_missing_and_unavailable_translations_fall_back_to_source_records(): void {
		$german_context = $this->create_post( 'Matrix German Fallback Context' );
		$this->assign_language( $german_context, 'de' );

		$english_target  = $this->create_post( 'Matrix Missing Template English Target', 'Matrix Missing Template English content' );
		$german_target   = $this->create_post( 'Matrix Missing Template German Target', 'Matrix Missing Template German content' );
		$source_template = $this->create_template(
			'Matrix Missing German Template Source',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix source template fallback' )
		);
		$this->link_translations( $english_target, $german_target );
		$this->assign_language( $source_template, 'en' );
		$html = $this->renderer()->render( $english_target, $source_template, false, $german_context );
		$this->assert_translated_render(
			$html,
			$german_target,
			$source_template,
			'Matrix source template fallback',
			'Matrix Missing Template German Target',
			'Matrix Missing Template German content'
		);

		$target_fallback_source_template = $this->create_template(
			'Matrix Target Fallback English Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix target fallback English template' )
		);
		$target_fallback_german_template = $this->create_template(
			'Matrix Target Fallback German Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix target fallback German template' )
		);
		$this->link_translations( $target_fallback_source_template, $target_fallback_german_template );

		$missing_target = $this->create_post( 'Matrix Missing Target Source', 'Matrix Missing Target source content' );
		$this->assign_language( $missing_target, 'en' );
		$html = $this->renderer()->render( $missing_target, $target_fallback_source_template, false, $german_context );
		$this->assert_translated_render(
			$html,
			$missing_target,
			$target_fallback_source_template,
			'Matrix target fallback English template',
			'Matrix Missing Target Source',
			'Matrix Missing Target source content'
		);
		self::assertStringNotContainsString( 'Matrix target fallback German template', $html );

		$readable_source   = $this->create_post( 'Matrix Unreadable Target Source', 'Matrix Unreadable Target source content' );
		$unreadable_target = $this->create_post(
			'Matrix Unreadable German Target',
			'Matrix Unreadable German target content',
			array(
				'post_author' => $this->administrator,
				'post_status' => 'draft',
			)
		);
		$this->link_translations( $readable_source, $unreadable_target );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		try {
			$html = $this->renderer()->render( $readable_source, $target_fallback_source_template, false, $german_context );
			$this->assert_translated_render(
				$html,
				$readable_source,
				$target_fallback_source_template,
				'Matrix target fallback English template',
				'Matrix Unreadable Target Source',
				'Matrix Unreadable Target source content'
			);
			self::assertStringNotContainsString( 'Matrix Unreadable German Target', $html );
			self::assertStringNotContainsString( 'Matrix target fallback German template', $html );
		} finally {
			wp_set_current_user( $this->administrator );
		}

		$available_source = $this->create_template(
			'Matrix Unavailable Template Source',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix available source template' )
		);
		$unavailable_translation = $this->create_template(
			'Matrix Unavailable German Template',
			array( 'post' ),
			array(),
			$this->template_content( 'Matrix unavailable German template' )
		);
		$this->link_translations( $available_source, $unavailable_translation );
		wp_trash_post( $unavailable_translation );
		$html = $this->renderer()->render( $english_target, $available_source, false, $german_context );
		$this->assert_translated_render(
			$html,
			$german_target,
			$available_source,
			'Matrix available source template',
			'Matrix Missing Template German Target',
			'Matrix Missing Template German content'
		);
		self::assertStringNotContainsString( 'Matrix unavailable German template', $html );
	}

	public function test_broad_search_returns_records_from_both_languages(): void {
		$english = $this->create_post( 'Matrix Broad Search English' );
		$german  = $this->create_post( 'Matrix Broad Search German' );
		$this->link_translations( $english, $german );

		$response = $this->search( 'Matrix Broad Search' );
		$ids      = wp_list_pluck( $response->get_data(), 'id' );

		self::assertContains( $english, $ids );
		self::assertContains( $german, $ids );
	}

	public function test_linked_assignment_and_default_metadata_propagate_initial_and_updated_values(): void {
		$source = $this->create_template( 'Matrix Metadata English', array( 'post', 'page' ), array( 'post' ) );
		$target = $this->create_linked_template( $source, 'Matrix Metadata German' );

		self::assertSame( array( 'post', 'page' ), get_post_meta( $target, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		self::assertSame( array( 'post' ), get_post_meta( $target, Meta_Keys::DEFAULT_POST_TYPES, true ) );

		update_post_meta( $source, Meta_Keys::ASSIGNED_POST_TYPES, array( 'page' ) );
		update_post_meta( $source, Meta_Keys::DEFAULT_POST_TYPES, array( 'page' ) );
		wp_update_post(
			array(
				'ID'         => $source,
				'post_title' => 'Matrix Metadata English Updated',
			)
		);

		self::assertSame( array( 'page' ), get_post_meta( $target, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		self::assertSame( array( 'page' ), get_post_meta( $target, Meta_Keys::DEFAULT_POST_TYPES, true ) );
	}

	public function test_missing_translation_keeps_the_original_template(): void {
		$german_target = $this->create_post( 'Matrix German Without Template' );
		$template      = $this->create_template( 'Matrix Untranslated Template', array( 'post' ) );
		$this->assign_language( $german_target, 'de' );
		$this->assign_language( $template, 'en' );

		self::assertSame( $template, $this->integration()->get_template_for_post_language( $template, $german_target ) );
	}

	public function test_presswow_denied_broad_search_remains_request_language_only(): void {
		if ( 'presswow-multilanguage' !== $this->provider ) {
			self::markTestSkipped( 'Authorized all-language scope is a PressWOW Multi-Language contract.' );
		}

		$english = $this->create_post( 'Matrix Denied Search English' );
		$german  = $this->create_post( 'Matrix Denied Search German' );
		$this->link_translations( $english, $german );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$response = pwmlang_with_language( 'en', fn(): WP_REST_Response => $this->search( 'Matrix Denied Search' ) );
		self::assertInstanceOf( WP_REST_Response::class, $response );
		$ids = wp_list_pluck( $response->get_data(), 'id' );

		self::assertContains( $english, $ids );
		self::assertNotContains( $german, $ids );
	}

	public function test_presswow_integrated_and_off_modes_keep_one_unchanged_record(): void {
		if ( 'presswow-multilanguage' !== $this->provider ) {
			self::markTestSkipped( 'Polylang has no integrated or off content modes.' );
		}

		foreach ( array( 'integrated', 'off' ) as $mode ) {
			$this->configure_presswow( $mode );
			$template = $this->create_template( 'Matrix Single ' . $mode, array( 'post' ), array( 'post' ) );
			$target   = $this->create_post( 'Matrix Target ' . $mode );
			wp_update_post(
				array(
					'ID'         => $template,
					'post_title' => 'Matrix Single ' . $mode . ' Updated',
				)
			);

			self::assertSame( array(), pwmlang_get_post_translations( $template ) );
			self::assertSame( array(), pwmlang_get_post_translations( $target ) );
			self::assertSame( array( $template ), $this->integration()->get_template_translation_ids( $template ) );
			self::assertSame( $template, $this->integration()->get_template_for_post_language( $template, $target ) );
			self::assertSame( $target, $this->integration()->get_target_for_current_language( $target, $template ) );
			self::assertSame( array( 'post' ), get_post_meta( $template, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
			self::assertSame( array( 'post' ), get_post_meta( $template, Meta_Keys::DEFAULT_POST_TYPES, true ) );
		}
	}

	private function configure_polylang(): void {
		self::assertTrue( function_exists( 'PLL' ) );
		PLL()->model->clean_languages_cache();
		foreach ( array(
			'en' => array( 'en_US', 'us' ),
			'de' => array( 'de_DE', 'de' ),
		) as $slug => $language ) {
			list( $locale, $flag_code ) = $language;
			if ( ! PLL()->model->get_language( $slug ) ) {
				$result = PLL()->model->add_language(
					array(
						'locale'         => $locale,
						'name'           => strtoupper( $slug ),
						'slug'           => $slug,
						'flag_code'      => $flag_code,
						'no_default_cat' => true,
					)
				);
				self::assertNotWPError( $result );
			}
		}
		PLL()->model->update_default_lang( 'en' );
	}

	private function configure_presswow( string $template_mode ): void {
		pwmlang_activate();
		$settings                     = get_option( 'pwmlang_settings', array() );
		$settings['languages']        = array(
			'en' => $this->presswow_language( 'en', 'en_US', true, 0 ),
			'de' => $this->presswow_language( 'de', 'de_DE', true, 1 ),
		);
		$settings['default_language'] = 'en';
		$settings['post_type_modes']  = array();
		if ( 'off' !== $template_mode ) {
			$settings['post_type_modes']['post'] = $template_mode;
			$settings['post_type_modes'][ Teaser_Template_Post_Type::POST_TYPE ] = $template_mode;
		}
		$settings['taxonomy_modes'] = array();
		$settings['field_selections']['post'][ Teaser_Template_Post_Type::POST_TYPE ] = array(
			'copy' => array( 'pwts_assigned_post_types', 'pwts_default_post_types' ),
			'link' => array( 'pwts_assigned_post_types', 'pwts_default_post_types' ),
		);
		update_option( 'pwmlang_settings', $settings, false );
		wp_cache_flush_group( 'pwmlang_languages' );
	}

	/** @return array<string, mixed> */
	private function presswow_language( string $code, string $locale, bool $active, int $position ): array {
		return array(
			'code'        => $code,
			'locale'      => $locale,
			'name'        => strtoupper( $code ),
			'native_name' => strtoupper( $code ),
			'direction'   => 'ltr',
			'position'    => $position,
			'active'      => $active,
			'flag'        => '',
		);
	}

	private function integration(): Multilingual_Integration {
		$integration = Plugin::instance()->get_service( 'multilingual_integration' );
		self::assertInstanceOf( Multilingual_Integration::class, $integration );
		return $integration;
	}

	/** @param array<string, mixed> $args */
	private function create_post( string $title, string $excerpt = '', array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_excerpt' => $excerpt,
				),
				$args
			)
		);
	}

	/** @param array<int, string> $assigned @param array<int, string> $defaults */
	private function create_template( string $title, array $assigned, array $defaults = array(), string $content = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'    => Teaser_Template_Post_Type::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
			)
		);
		update_post_meta( $id, Meta_Keys::ASSIGNED_POST_TYPES, $assigned );
		update_post_meta( $id, Meta_Keys::DEFAULT_POST_TYPES, $defaults );
		return $id;
	}

	private function template_content( string $marker ): string {
		return '<!-- wp:html --><section>' . esc_html( $marker ) . ' <strong>%title%</strong> <span>%excerpt%</span> <a href="%link%">Target link</a></section><!-- /wp:html -->';
	}

	private function renderer(): Teaser_Renderer {
		$renderer = Plugin::instance()->get_service( 'teaser_renderer' );
		self::assertInstanceOf( Teaser_Renderer::class, $renderer );
		return $renderer;
	}

	private function assert_translated_render(
		string $html,
		int $target_id,
		int $template_id,
		string $template_marker,
		string $target_title,
		string $target_excerpt
	): void {
		self::assertStringContainsString( 'data-pwts-post-id="' . $target_id . '"', $html );
		self::assertStringContainsString( 'data-pwts-template-id="' . $template_id . '"', $html );
		self::assertStringContainsString( $template_marker, $html );
		self::assertStringContainsString( $target_title, $html );
		self::assertStringContainsString( $target_excerpt, $html );
		self::assertStringContainsString( 'href="' . esc_url( get_permalink( $target_id ) ) . '"', $html );
	}

	private function assign_language( int $post_id, string $language ): void {
		if ( 'polylang' === $this->provider ) {
			pll_set_post_language( $post_id, $language );
			self::assertSame( $language, pll_get_post_language( $post_id, 'slug' ) );
		} else {
			self::assertTrue( pwmlang_set_post_language( $post_id, $language ) );
		}
	}

	private function link_translations( int $english, int $german ): void {
		$this->assign_language( $english, 'en' );
		$this->assign_language( $german, 'de' );
		if ( 'polylang' === $this->provider ) {
			$translations = pll_save_post_translations(
				array(
					'en' => $english,
					'de' => $german,
				)
			);
			self::assertSame( array( 'en' => $english, 'de' => $german ), $translations );
			self::assertSame( $german, pll_get_post( $english, 'de' ) );
			self::assertSame( $english, pll_get_post( $german, 'en' ) );
			return;
		}

		$request = new WP_REST_Request( 'POST', '/pwmlang/v1/translations/post/' . $english . '/link' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body_params(
			array(
				'target_id' => $german,
				'language'  => 'de',
			)
		);
		$response = rest_do_request( $request );
		self::assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	private function create_linked_template( int $source, string $title ): int {
		$this->assign_language( $source, 'en' );
		if ( 'presswow-multilanguage' === $this->provider ) {
			$request = new WP_REST_Request( 'POST', '/pwmlang/v1/translations/posts/' . $source . '/create' );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$request->set_body_params( array( 'language' => 'de' ) );
			$response = rest_do_request( $request );
			self::assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
			return (int) $response->get_data()['id'];
		}

		$target = $this->create_template( $title, array() );
		$this->link_translations( $source, $target );
		wp_update_post(
			array(
				'ID'         => $source,
				'post_title' => get_the_title( $source ),
			)
		);
		return $target;
	}

	private function search( string $term ): WP_REST_Response {
		$controller = Plugin::instance()->get_service( 'teaser_controller' );
		self::assertInstanceOf( Teaser_Controller::class, $controller );
		$request = new WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$request->set_param( 'search', $term );
		return $controller->search_posts( $request );
	}
}
