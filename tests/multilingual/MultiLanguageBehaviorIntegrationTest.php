<?php
/**
 * Integration tests for PressWOW Multi-Language provider behavior.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;
use PressWOW\TeaserSystem\Services\Template_Service;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_UnitTestCase;

final class MultiLanguageBehaviorIntegrationTest extends WP_UnitTestCase {
	private ?WP_REST_Server $previous_rest_server = null;

	private int $administrator;

	public function set_up(): void {
		parent::set_up();

		$this->administrator = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->administrator );

		global $wp_rest_server;
		$this->previous_rest_server = $wp_rest_server instanceof WP_REST_Server ? $wp_rest_server : null;
		$wp_rest_server             = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$this->configure_presswow( 'linked' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = $this->previous_rest_server;

		wp_cache_flush();
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_only_presswow_multilanguage_provider_is_active(): void {
		$integration = $this->integration();

		self::assertSame( 'presswow-multilanguage', $integration->provider() );
		self::assertTrue( function_exists( 'pwmlang_get_post_translations' ) );
		self::assertSame( 'linked', $integration->content_mode( Teaser_Template_Post_Type::POST_TYPE ) );
	}

	public function test_linked_templates_and_targets_resolve_across_statuses_and_assignment_gates(): void {
		$english_target   = $this->create_post( 'Matrix English Target' );
		$german_target    = $this->create_post( 'Matrix German Target' );
		$english_template = $this->create_template( 'Matrix English Template', array( 'post' ) );
		$german_template  = $this->create_template( 'Matrix German Draft Template', array( 'post' ), array(), '', 'draft' );
		$page_en_template = $this->create_template( 'Matrix English Page Template', array( 'page' ) );
		$page_de_template = $this->create_template( 'Matrix German Page Template', array( 'page' ) );

		$this->link_translations( $english_target, $german_target );
		$this->link_translations( $english_template, $german_template );
		$this->link_translations( $page_en_template, $page_de_template );

		$integration = $this->integration();
		$templates   = $this->template_service();

		// Draft translated template remains selectable; translation IDs include both siblings.
		self::assertSame( $german_template, $integration->get_template_for_post_language( $english_template, $german_target ) );
		self::assertSame( $german_target, $integration->get_target_for_current_language( $english_target, $german_template ) );
		self::assertEqualSets( array( $english_template, $german_template ), $integration->get_template_translation_ids( $english_template ) );

		// Explicit template assigned to a different post type falls back to an assigned template in the target language.
		self::assertSame( $german_template, $templates->resolve_template_id( $german_target, $english_template ) );
		self::assertSame( $german_template, $templates->resolve_template_id( $german_target, $page_de_template ) );
	}

	public function test_linked_source_ids_render_translated_template_target_whole_clickable_link_and_defaults(): void {
		$english_target   = $this->create_post( 'Matrix Render English Target', 'Matrix English target content' );
		$german_target    = $this->create_post( 'Matrix Render German Target', 'Matrix German target content' );
		$english_template = $this->create_template( 'Matrix Render English Template', array( 'post' ), array( 'post' ), $this->template_content( 'Matrix English template content' ) );
		$german_template  = $this->create_template( 'Matrix Render German Template', array( 'post' ), array( 'post' ), $this->template_content( 'Matrix German template content' ) );
		update_post_meta( $german_template, Meta_Keys::WHOLE_CLICKABLE, true );

		$english_post_default = $this->create_template( 'Matrix English Post Default', array( 'post' ), array(), $this->template_content( 'English post default' ) );
		$german_post_default  = $this->create_template( 'Matrix German Post Default', array( 'post' ), array(), $this->template_content( 'German post default' ) );
		$german_context       = $this->create_post( 'Matrix German Render Context' );

		$this->link_translations( $english_target, $german_target );
		$this->link_translations( $english_template, $german_template );
		$this->link_translations( $english_post_default, $german_post_default );
		$this->assign_language( $german_context, 'de' );

		// Explicit English source IDs resolve to German template, target, and whole-clickable link (explicit context).
		$html = $this->renderer()->render( $english_target, $english_template, false, $german_context );
		$this->assert_translated_render( $html, $german_target, $german_template, 'Matrix German template content', 'Matrix Render German Target', 'Matrix German target content' );
		self::assertStringContainsString( '<a class="pwts-teaser__link" href="' . esc_url( (string) get_permalink( $german_target ) ) . '"', $html );
		self::assertStringNotContainsString( 'Matrix English template content', $html );
		self::assertStringNotContainsString( 'Matrix Render English Target', $html );

		// Real frontend path (context_post_id = 0) resolves from active request language via pwmlang_get_current_language().
		$frontend_html = pwmlang_with_language( 'de', fn(): string => $this->renderer()->render( $english_target, $english_template, false, 0 ) );
		$this->assert_translated_render( $frontend_html, $german_target, $german_template, 'Matrix German template content', 'Matrix Render German Target', 'Matrix German target content' );

		// Type-default resolution (`templateId = 0`) selects German type default.
		$type_default_html = $this->renderer()->render( $english_target, 0, false, $german_context );
		self::assertStringContainsString( 'data-pwts-template-id="' . $german_template . '"', $type_default_html );

		// Post-level default template ID storing English ID resolves to German sibling.
		update_post_meta( $german_target, Meta_Keys::DEFAULT_TEMPLATE_ID, $english_post_default );
		$post_default_html = $this->renderer()->render( $english_target, 0, false, $german_context );
		$this->assert_translated_render( $post_default_html, $german_target, $german_post_default, 'German post default', 'Matrix Render German Target', 'Matrix German target content' );
	}

	public function test_templates_and_preview_routes_use_translated_context(): void {
		$english_target   = $this->create_post( 'Matrix REST English Target', 'Matrix REST English target content' );
		$german_target    = $this->create_post( 'Matrix REST German Target', 'Matrix REST German target content' );
		$english_template = $this->create_template( 'Matrix REST English Template', array( 'post' ), array(), $this->template_content( 'Matrix REST English template content' ) );
		$german_template  = $this->create_template( 'Matrix REST German Template', array( 'post' ), array(), $this->template_content( 'Matrix REST German template content' ) );
		$german_context   = $this->create_post( 'Matrix German REST Context' );

		$this->link_translations( $english_target, $german_target );
		$this->link_translations( $english_template, $german_template );
		$this->assign_language( $german_context, 'de' );

		// Passing English post_id + German contextPostId resolves target language and exposes translationIds.
		$templates_request = new WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$templates_request->set_param( 'post_type', 'post' );
		$templates_request->set_param( 'post_id', $english_target );
		$templates_request->set_param( 'contextPostId', $german_context );
		$templates_response = rest_do_request( $templates_request );

		self::assertSame( 200, $templates_response->get_status(), wp_json_encode( $templates_response->get_data() ) );
		$templates = array_column( $templates_response->get_data(), null, 'id' );
		self::assertArrayHasKey( $german_template, $templates );
		self::assertArrayNotHasKey( $english_template, $templates );
		self::assertEqualSets( array( $english_template, $german_template ), $templates[ $german_template ]['translationIds'] );

		// contextPostId alone (without post_id) also resolves templates in the context language.
		$ctx_only_req = new WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$ctx_only_req->set_param( 'post_type', 'post' );
		$ctx_only_req->set_param( 'contextPostId', $german_context );
		$ctx_only_res = rest_do_request( $ctx_only_req );
		self::assertSame( 200, $ctx_only_res->get_status() );
		self::assertArrayHasKey( $german_template, array_column( $ctx_only_res->get_data(), null, 'id' ) );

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

	public function test_missing_unreadable_and_trashed_translations_fall_back_to_source_records(): void {
		$german_context = $this->create_post( 'Matrix German Fallback Context' );
		$this->assign_language( $german_context, 'de' );

		$english_target  = $this->create_post( 'Matrix Missing Template English Target', 'Matrix English content' );
		$german_target   = $this->create_post( 'Matrix Missing Template German Target', 'Matrix German content' );
		$source_template = $this->create_template( 'Matrix Untranslated Source Template', array( 'post' ), array(), $this->template_content( 'Source template fallback' ) );
		$this->link_translations( $english_target, $german_target );
		$this->assign_language( $source_template, 'en' );

		// Missing template translation keeps source template while rendering translated target.
		self::assertSame( $source_template, $this->integration()->get_template_for_post_language( $source_template, $german_target ) );
		$html = $this->renderer()->render( $english_target, $source_template, false, $german_context );
		$this->assert_translated_render( $html, $german_target, $source_template, 'Source template fallback', 'Matrix Missing Template German Target', 'Matrix German content' );

		// Missing target translation keeps English target and English template.
		$en_pair_template = $this->create_template( 'Matrix Pair English Template', array( 'post' ), array(), $this->template_content( 'Pair English template' ) );
		$de_pair_template = $this->create_template( 'Matrix Pair German Template', array( 'post' ), array(), $this->template_content( 'Pair German template' ) );
		$this->link_translations( $en_pair_template, $de_pair_template );

		$untranslated_target = $this->create_post( 'Matrix Missing Target Source', 'Missing target source content' );
		$this->assign_language( $untranslated_target, 'en' );
		$html = $this->renderer()->render( $untranslated_target, $en_pair_template, false, $german_context );
		$this->assert_translated_render( $html, $untranslated_target, $en_pair_template, 'Pair English template', 'Matrix Missing Target Source', 'Missing target source content' );
		self::assertStringNotContainsString( 'Pair German template', $html );

		// Unreadable draft German target falls back to readable English source for subscriber.
		$readable_source   = $this->create_post( 'Matrix Readable Source', 'Readable source content' );
		$unreadable_target = $this->create_post( 'Matrix Draft German Target', 'Draft German content', array( 'post_author' => $this->administrator, 'post_status' => 'draft' ) );
		$this->link_translations( $readable_source, $unreadable_target );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		try {
			$html = $this->renderer()->render( $readable_source, $en_pair_template, false, $german_context );
			$this->assert_translated_render( $html, $readable_source, $en_pair_template, 'Pair English template', 'Matrix Readable Source', 'Readable source content' );
			self::assertStringNotContainsString( 'Matrix Draft German Target', $html );
		} finally {
			wp_set_current_user( $this->administrator );
		}

		// Trashed German template translation falls back to usable source template.
		$available_source = $this->create_template( 'Matrix Available Source', array( 'post' ), array(), $this->template_content( 'Available source template' ) );
		$trashed_german   = $this->create_template( 'Matrix Trashed German', array( 'post' ), array(), $this->template_content( 'Trashed German template' ) );
		$this->link_translations( $available_source, $trashed_german );
		wp_trash_post( $trashed_german );

		$html = $this->renderer()->render( $english_target, $available_source, false, $german_context );
		$this->assert_translated_render( $html, $german_target, $available_source, 'Available source template', 'Matrix Missing Template German Target', 'Matrix German content' );
		self::assertStringNotContainsString( 'Trashed German template', $html );
	}

	public function test_broad_search_returns_all_languages_when_authorized_and_request_language_when_denied(): void {
		$english = $this->create_post( 'Matrix Search Scope English' );
		$german  = $this->create_post( 'Matrix Search Scope German' );
		$this->link_translations( $english, $german );

		$authorized_ids = wp_list_pluck( $this->search( 'Matrix Search Scope' )->get_data(), 'id' );
		self::assertContains( $english, $authorized_ids );
		self::assertContains( $german, $authorized_ids );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$denied_response = pwmlang_with_language( 'en', fn(): WP_REST_Response => $this->search( 'Matrix Search Scope' ) );
		self::assertInstanceOf( WP_REST_Response::class, $denied_response );

		$denied_ids = wp_list_pluck( $denied_response->get_data(), 'id' );
		self::assertContains( $english, $denied_ids );
		self::assertNotContains( $german, $denied_ids );
	}

	public function test_linked_metadata_propagates_and_default_normalization_preserves_siblings(): void {
		$source = $this->create_template( 'Matrix Metadata English', array( 'post', 'page' ), array( 'post' ) );
		$target = $this->create_linked_template( $source );

		self::assertSame( array( 'post', 'page' ), get_post_meta( $target, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		self::assertSame( array( 'post' ), get_post_meta( $target, Meta_Keys::DEFAULT_POST_TYPES, true ) );

		// Real save_post_pwts_template hook preserves linked sibling while clearing unrelated templates.
		$unrelated = $this->create_template( 'Matrix Unrelated Default', array( 'post' ), array( 'post' ) );
		wp_update_post( array( 'ID' => $source, 'post_title' => 'Matrix Metadata English Normalized' ) );

		self::assertSame( array( 'post' ), $this->template_service()->get_default_post_types( $source ) );
		self::assertSame( array( 'post' ), $this->template_service()->get_default_post_types( $target ) );
		self::assertSame( array(), $this->template_service()->get_default_post_types( $unrelated ) );

		update_post_meta( $source, Meta_Keys::ASSIGNED_POST_TYPES, array( 'page' ) );
		update_post_meta( $source, Meta_Keys::DEFAULT_POST_TYPES, array( 'page' ) );
		wp_update_post( array( 'ID' => $source, 'post_title' => 'Matrix Metadata English Updated' ) );

		self::assertSame( array( 'page' ), get_post_meta( $target, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		self::assertSame( array( 'page' ), get_post_meta( $target, Meta_Keys::DEFAULT_POST_TYPES, true ) );
	}

	public function test_integrated_and_off_modes_keep_one_unchanged_record(): void {
		foreach ( array( 'integrated', 'off' ) as $mode ) {
			$this->configure_presswow( $mode );
			$template = $this->create_template( 'Matrix Single ' . $mode, array( 'post' ), array( 'post' ) );
			$target   = $this->create_post( 'Matrix Target ' . $mode );
			wp_update_post( array( 'ID' => $template, 'post_title' => 'Matrix Single ' . $mode . ' Updated' ) );

			self::assertSame( array(), pwmlang_get_post_translations( $template ) );
			self::assertSame( array(), pwmlang_get_post_translations( $target ) );
			self::assertSame( array( $template ), $this->integration()->get_template_translation_ids( $template ) );
			self::assertSame( $template, $this->integration()->get_template_for_post_language( $template, $target ) );
			self::assertSame( $target, $this->integration()->get_target_for_current_language( $target, $template ) );
			self::assertSame( array( 'post' ), get_post_meta( $template, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
			self::assertSame( array( 'post' ), get_post_meta( $template, Meta_Keys::DEFAULT_POST_TYPES, true ) );
		}
	}

	private function configure_presswow( string $template_mode ): void {
		pwmlang_activate();
		$settings                     = get_option( 'pwmlang_settings', array() );
		$settings['languages']        = array(
			'en' => $this->language_record( 'en', 'en_US', 0 ),
			'de' => $this->language_record( 'de', 'de_DE', 1 ),
		);
		$settings['default_language'] = 'en';
		$settings['post_type_modes']  = 'off' === $template_mode
			? array()
			: array(
				'post'                               => $template_mode,
				Teaser_Template_Post_Type::POST_TYPE => $template_mode,
			);
		$settings['taxonomy_modes']   = array();
		$settings['field_selections']['post'][ Teaser_Template_Post_Type::POST_TYPE ] = array(
			'copy' => array( 'pwts_assigned_post_types', 'pwts_default_post_types' ),
			'link' => array( 'pwts_assigned_post_types', 'pwts_default_post_types' ),
		);
		update_option( 'pwmlang_settings', $settings, false );
		wp_cache_flush_group( 'pwmlang_languages' );
	}

	/** @return array<string, mixed> */
	private function language_record( string $code, string $locale, int $position ): array {
		return array(
			'code'        => $code,
			'locale'      => $locale,
			'name'        => strtoupper( $code ),
			'native_name' => strtoupper( $code ),
			'direction'   => 'ltr',
			'position'    => $position,
			'active'      => true,
			'flag'        => '',
		);
	}

	private function integration(): Multilingual_Integration {
		$service = Plugin::instance()->get_service( 'multilingual_integration' );
		self::assertInstanceOf( Multilingual_Integration::class, $service );
		return $service;
	}

	private function template_service(): Template_Service {
		$service = Plugin::instance()->get_service( 'template_service' );
		self::assertInstanceOf( Template_Service::class, $service );
		return $service;
	}

	private function renderer(): Teaser_Renderer {
		$service = Plugin::instance()->get_service( 'teaser_renderer' );
		self::assertInstanceOf( Teaser_Renderer::class, $service );
		return $service;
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
	private function create_template(
		string $title,
		array $assigned,
		array $defaults = array(),
		string $content = '',
		string $status = 'publish'
	): int {
		$id = self::factory()->post->create(
			array(
				'post_type'    => Teaser_Template_Post_Type::POST_TYPE,
				'post_status'  => $status,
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
		self::assertStringContainsString( 'href="' . esc_url( (string) get_permalink( $target_id ) ) . '"', $html );
	}

	private function assign_language( int $post_id, string $language ): void {
		self::assertTrue( pwmlang_set_post_language( $post_id, $language ) );
	}

	private function link_translations( int $english, int $german ): void {
		$this->assign_language( $english, 'en' );
		$this->assign_language( $german, 'de' );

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

	private function create_linked_template( int $source ): int {
		$this->assign_language( $source, 'en' );

		$request = new WP_REST_Request( 'POST', '/pwmlang/v1/translations/posts/' . $source . '/create' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body_params( array( 'language' => 'de' ) );
		$response = rest_do_request( $request );
		self::assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return (int) $response->get_data()['id'];
	}

	private function search( string $term ): WP_REST_Response {
		$controller = Plugin::instance()->get_service( 'teaser_controller' );
		self::assertInstanceOf( Teaser_Controller::class, $controller );
		$request = new WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$request->set_param( 'search', $term );
		return $controller->search_posts( $request );
	}
}
