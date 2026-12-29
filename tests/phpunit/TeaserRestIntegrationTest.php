<?php
/**
 * REST integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

final class TeaserRestIntegrationTest extends \WP_UnitTestCase {
	private int $editor_id;
	private int $subscriber_id;

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->editor_id     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	/** @dataProvider provide_protected_routes */
	public function test_routes_require_edit_posts_capability( string $method, string $route, array $params ): void {
		wp_set_current_user( 0 );
		$unauth_req = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$unauth_req->set_param( $key, $value );
		}
		self::assertSame( 401, rest_do_request( $unauth_req )->get_status() );

		wp_set_current_user( $this->subscriber_id );
		$sub_req = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$sub_req->set_param( $key, $value );
		}
		$sub_res = rest_do_request( $sub_req );
		self::assertSame( 403, $sub_res->get_status() );
		self::assertSame( 'rest_forbidden', $sub_res->as_error()->get_error_code() );
	}

	/** @return array<string, array{string, string, array<string, mixed>}> */
	public static function provide_protected_routes(): array {
		return array(
			'post-types'   => array( 'GET', '/pwts/v1/post-types', array() ),
			'templates'    => array( 'GET', '/pwts/v1/templates', array() ),
			'search-posts' => array( 'GET', '/pwts/v1/search-posts', array() ),
			'preview'      => array( 'POST', '/pwts/v1/preview', array( 'postId' => 1 ) ),
		);
	}

	public function test_post_types_endpoint_returns_eligible_public_types_only(): void {
		wp_set_current_user( $this->editor_id );

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/pwts/v1/post-types' ) );
		$names    = array_column( $response->get_data(), 'name' );

		self::assertSame( 200, $response->get_status() );
		self::assertContains( 'post', $names );
		self::assertNotContains( 'attachment', $names );
		self::assertNotContains( Teaser_Template_Post_Type::POST_TYPE, $names );
	}

	public function test_templates_endpoint_validates_post_type_includes_drafts_and_omits_status(): void {
		wp_set_current_user( $this->editor_id );

		$draft_id = $this->create_template( 'REST Draft Template', array( 'post' ), '<!-- wp:paragraph --><p>Draft %title%</p><!-- /wp:paragraph -->', 'draft' );
		$this->create_template( 'REST Trashed Template', array( 'post' ), '<!-- wp:paragraph --><p>Trash %title%</p><!-- /wp:paragraph -->', 'trash' );

		$valid_req = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$valid_req->set_param( 'post_type', 'post' );
		$valid_res = rest_do_request( $valid_req );
		$data      = $valid_res->get_data();

		self::assertSame( 200, $valid_res->get_status() );
		self::assertCount( 1, $data );
		self::assertSame( $draft_id, $data[0]['id'] );
		self::assertArrayNotHasKey( 'status', $data[0] );

		$all_res = rest_do_request( new \WP_REST_Request( 'GET', '/pwts/v1/templates' ) );
		self::assertSame( 200, $all_res->get_status() );
		self::assertSame( array( $draft_id ), array_column( $all_res->get_data(), 'id' ) );

		$invalid_req = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$invalid_req->set_param( 'post_type', 'attachment' );
		$invalid_res = rest_do_request( $invalid_req );
		self::assertSame( 400, $invalid_res->get_status() );
		self::assertSame( 'invalid_post_type', $invalid_res->as_error()->get_error_code() );
	}

	public function test_search_and_preview_endpoints_return_editor_data_and_enforce_post_id_gating(): void {
		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$post_id        = self::factory()->post->create( array( 'post_status' => 'publish', 'post_title' => 'REST Selected Post' ) );
		$draft_id       = self::factory()->post->create( array( 'post_status' => 'draft', 'post_title' => 'REST Searchable Draft' ) );
		$private_id     = self::factory()->post->create( array( 'post_author' => $this->editor_id, 'post_status' => 'private', 'post_title' => 'REST Private Post' ) );
		$template_id    = $this->create_template( 'REST Preview Template', array( 'post' ), '<!-- wp:paragraph --><p>Preview %title%</p><!-- /wp:paragraph -->' );

		wp_set_current_user( $this->editor_id );

		$by_id_req = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$by_id_req->set_param( 'post_id', $post_id );
		$by_id_res = rest_do_request( $by_id_req );
		self::assertSame( 200, $by_id_res->get_status() );
		self::assertSame( $post_id, $by_id_res->get_data()[0]['id'] );

		$text_req = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$text_req->set_param( 'search', 'Searchable Draft' );
		$text_res = rest_do_request( $text_req );
		self::assertSame( 200, $text_res->get_status() );
		self::assertCount( 1, $text_res->get_data() );
		self::assertSame( $draft_id, $text_res->get_data()[0]['id'] );
		self::assertSame( 'draft', $text_res->get_data()[0]['status'] );
		self::assertNotSame( '', $text_res->get_data()[0]['statusLabel'] );

		// Ineligible post types (e.g. pwts_template) are never returned by post_id lookup.
		$tpl_lookup = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$tpl_lookup->set_param( 'post_id', $template_id );
		self::assertSame( array(), rest_do_request( $tpl_lookup )->get_data() );

		// Contributor cannot fetch an unreadable private post via post_id lookup, while an author sees own private post.
		wp_set_current_user( $contributor_id );
		$private_lookup = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$private_lookup->set_param( 'post_id', $private_id );
		self::assertSame( array(), rest_do_request( $private_lookup )->get_data() );

		$author_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$own_private   = self::factory()->post->create( array( 'post_author' => $author_id, 'post_status' => 'private', 'post_title' => 'Author Own Private' ) );
		wp_set_current_user( $author_id );
		$author_search = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$author_search->set_param( 'search', 'Private' );
		$author_ids = wp_list_pluck( rest_do_request( $author_search )->get_data(), 'id' );
		self::assertContains( $own_private, $author_ids );
		self::assertNotContains( $private_id, $author_ids );

		wp_set_current_user( $this->editor_id );
		$preview_req = new \WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$preview_req->set_param( 'postId', $post_id );
		$preview_req->set_param( 'templateId', $template_id );
		$preview_res = rest_do_request( $preview_req );
		self::assertSame( 200, $preview_res->get_status() );
		self::assertStringContainsString( 'Preview REST Selected Post', $preview_res->get_data()['html'] );

		$missing_req = new \WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$missing_req->set_param( 'postId', 999999 );
		$missing_res = rest_do_request( $missing_req );
		self::assertSame( 404, $missing_res->get_status() );
		self::assertSame( 'missing_post', $missing_res->as_error()->get_error_code() );

		$missing_param_res = rest_do_request( new \WP_REST_Request( 'POST', '/pwts/v1/preview' ) );
		self::assertSame( 400, $missing_param_res->get_status() );
		self::assertSame( 'rest_missing_callback_param', $missing_param_res->as_error()->get_error_code() );
	}

	public function test_templates_and_preview_enforce_read_post_on_target_and_context_posts(): void {
		$contributor_id  = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$public_post_id  = self::factory()->post->create( array( 'post_author' => $this->editor_id, 'post_status' => 'publish' ) );
		$private_post_id = self::factory()->post->create( array( 'post_author' => $this->editor_id, 'post_status' => 'private' ) );
		$this->create_template( 'Protected REST Template', array( 'post' ) );

		wp_set_current_user( $contributor_id );

		$cases = array(
			array( 'GET', '/pwts/v1/templates', array( 'post_type' => 'post', 'post_id' => $private_post_id ), 'cannot_read_post' ),
			array( 'GET', '/pwts/v1/templates', array( 'post_type' => 'post', 'post_id' => $public_post_id, 'contextPostId' => $private_post_id ), 'cannot_read_context_post' ),
			array( 'POST', '/pwts/v1/preview', array( 'postId' => $private_post_id ), 'cannot_read_post' ),
			array( 'POST', '/pwts/v1/preview', array( 'postId' => $public_post_id, 'contextPostId' => $private_post_id ), 'cannot_read_context_post' ),
		);
		foreach ( $cases as list( $method, $route, $params, $expected_code ) ) {
			$req = new \WP_REST_Request( $method, $route );
			foreach ( $params as $key => $value ) {
				$req->set_param( $key, $value );
			}
			$res = rest_do_request( $req );
			self::assertSame( 403, $res->get_status() );
			self::assertSame( $expected_code, $res->as_error()->get_error_code() );
		}
	}

	public function test_contributor_search_is_not_starved_by_newer_unreadable_posts(): void {
		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$published_id   = self::factory()->post->create( array( 'post_author' => $this->editor_id, 'post_status' => 'publish', 'post_title' => 'Contributor Search Published', 'post_date' => '2025-01-01 00:00:00' ) );
		$own_draft_id   = self::factory()->post->create( array( 'post_author' => $contributor_id, 'post_status' => 'draft', 'post_title' => 'Contributor Search Own Draft', 'post_date' => '2025-01-02 00:00:00' ) );

		$unreadable_ids = array();
		for ( $index = 1; $index <= 25; ++$index ) {
			$unreadable_ids[] = self::factory()->post->create(
				array(
					'post_author' => $this->editor_id,
					'post_status' => 0 === $index % 2 ? 'private' : 'draft',
					'post_title'  => sprintf( 'Contributor Search Admin Unreadable %02d', $index ),
					'post_date'   => sprintf( '2026-01-%02d 00:00:00', $index ),
				)
			);
		}

		wp_set_current_user( $contributor_id );
		$request = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$request->set_param( 'search', 'Contributor Search' );
		$response = rest_do_request( $request );
		$ids      = wp_list_pluck( $response->get_data(), 'id' );

		self::assertSame( 200, $response->get_status() );
		self::assertContains( $published_id, $ids );
		self::assertContains( $own_draft_id, $ids );
		foreach ( $unreadable_ids as $unreadable_id ) {
			self::assertNotContains( $unreadable_id, $ids );
		}
	}

	public function test_rest_update_repairs_duplicate_empty_default_meta(): void {
		wp_set_current_user( $this->editor_id );

		$template_id = $this->create_template( 'Cloned REST Template', array() );
		delete_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES );
		add_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, array() );
		add_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, array() );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/' . Teaser_Template_Post_Type::POST_TYPE . '/' . $template_id );
		$request->set_param(
			'meta',
			array(
				Meta_Keys::ASSIGNED_POST_TYPES => array( 'post' ),
				Meta_Keys::DEFAULT_POST_TYPES  => array(),
			)
		);

		self::assertSame( 200, rest_do_request( $request )->get_status() );
		self::assertSame( array( 'post' ), get_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		self::assertSame( array(), get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
		self::assertCount( 1, get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, false ) );
	}

	private function create_template(
		string $title,
		array $assigned_post_types,
		string $content = '<!-- wp:paragraph --><p>%title%</p><!-- /wp:paragraph -->',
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
