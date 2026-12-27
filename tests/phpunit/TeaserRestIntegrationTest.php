<?php
/**
 * REST integration tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Admin\Meta_Registrar;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

final class TeaserRestIntegrationTest extends \WP_UnitTestCase {
	private int $editor_id;

	protected function setUp(): void {
		parent::setUp();

		( new Meta_Registrar( new Post_Type_Service() ) )->register_meta();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
	}

	protected function tearDown(): void {
		parent::tearDown();

		global $wp_rest_server;
		$wp_rest_server = null;
	}

	public function test_routes_require_editor_capability(): void {
		wp_set_current_user( 0 );

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/pwts/v1/post-types' ) );

		self::assertSame( 401, $response->get_status() );
	}

	public function test_post_types_endpoint_returns_editor_options(): void {
		wp_set_current_user( $this->editor_id );

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/pwts/v1/post-types' ) );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertContains(
			array(
				'name'  => 'post',
				'label' => 'Post',
			),
			$data
		);
		self::assertNotContains(
			array(
				'name'  => 'attachment',
				'label' => 'Media',
			),
			$data
		);
	}

	public function test_templates_endpoint_filters_invalid_post_types(): void {
		wp_set_current_user( $this->editor_id );

		$template_id = $this->create_template( 'REST Template', array( 'post' ) );

		$valid_request = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$valid_request->set_param( 'post_type', 'post' );
		$valid_response = rest_do_request( $valid_request );

		self::assertSame( 200, $valid_response->get_status() );
		self::assertSame( $template_id, $valid_response->get_data()[0]['id'] );

		$invalid_request = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$invalid_request->set_param( 'post_type', 'attachment' );
		$invalid_response = rest_do_request( $invalid_request );

		self::assertSame( 400, $invalid_response->get_status() );
		self::assertSame( 'invalid_post_type', $invalid_response->as_error()->get_error_code() );
	}

	public function test_templates_endpoint_ignores_template_status_and_omits_status_data(): void {
		wp_set_current_user( $this->editor_id );

		$draft_template_id = $this->create_template(
			'REST Draft Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>Draft %title%</p><!-- /wp:paragraph -->',
			'draft'
		);
		$this->create_template(
			'REST Trashed Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>Trashed %title%</p><!-- /wp:paragraph -->',
			'trash'
		);

		$request = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$request->set_param( 'post_type', 'post' );
		$response = rest_do_request( $request );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertCount( 1, $data );
		self::assertSame( $draft_template_id, $data[0]['id'] );
		self::assertArrayNotHasKey( 'status', $data[0] );
	}

	public function test_search_and_preview_endpoints_return_editor_data(): void {
		wp_set_current_user( $this->editor_id );

		$post_id     = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'REST Selected Post',
			)
		);
		$template_id = $this->create_template(
			'REST Preview Template',
			array( 'post' ),
			'<!-- wp:paragraph --><p>Preview %title%</p><!-- /wp:paragraph -->'
		);

		$search_request = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$search_request->set_param( 'post_id', $post_id );
		$search_response = rest_do_request( $search_request );

		self::assertSame( 200, $search_response->get_status() );
		self::assertSame( $post_id, $search_response->get_data()[0]['id'] );
		self::assertSame( 'REST Selected Post', $search_response->get_data()[0]['title'] );

		$preview_request = new \WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$preview_request->set_param( 'postId', $post_id );
		$preview_request->set_param( 'templateId', $template_id );
		$preview_response = rest_do_request( $preview_request );

		self::assertSame( 200, $preview_response->get_status() );
		self::assertStringContainsString( 'Preview REST Selected Post', $preview_response->get_data()['html'] );
	}

	public function test_rest_update_repairs_duplicate_empty_default_meta(): void {
		wp_set_current_user( $this->editor_id );

		$template_id = $this->create_template( 'Cloned REST Template', array() );
		delete_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES );
		add_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, array() );
		add_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, array() );

		$request = new \WP_REST_Request(
			'POST',
			'/wp/v2/' . Teaser_Template_Post_Type::POST_TYPE . '/' . $template_id
		);
		$request->set_param(
			'meta',
			array(
				Meta_Keys::ASSIGNED_POST_TYPES => array( 'post' ),
				Meta_Keys::DEFAULT_POST_TYPES  => array(),
			)
		);
		$response = rest_do_request( $request );

		self::assertSame( 200, $response->get_status() );
		self::assertSame( array( 'post' ), get_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		self::assertSame( array(), get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
		self::assertCount( 1, get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, false ) );
	}

	public function test_search_endpoint_returns_status_labels_for_text_search(): void {
		wp_set_current_user( $this->editor_id );

		$draft_id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_title'  => 'REST Searchable Draft',
			)
		);
		self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Different Published Post',
			)
		);

		$request = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
		$request->set_param( 'search', 'Searchable Draft' );
		$response = rest_do_request( $request );
		$data     = $response->get_data();

		self::assertSame( 200, $response->get_status() );
		self::assertCount( 1, $data );
		self::assertSame( $draft_id, $data[0]['id'] );
		self::assertSame( 'draft', $data[0]['status'] );
		self::assertSame( 'Draft', $data[0]['statusLabel'] );
	}

	public function test_preview_endpoint_reports_missing_or_unread_posts(): void {
		wp_set_current_user( $this->editor_id );

		$missing_request = new \WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$missing_request->set_param( 'postId', 999999 );
		$missing_response = rest_do_request( $missing_request );

		self::assertSame( 404, $missing_response->get_status() );
		self::assertSame( 'missing_post', $missing_response->as_error()->get_error_code() );

		$subscriber_id   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$private_post_id = self::factory()->post->create(
			array(
				'post_author' => $this->editor_id,
				'post_status' => 'private',
				'post_title'  => 'Private Preview Target',
			)
		);
		wp_set_current_user( $subscriber_id );

		$unread_request = new \WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$unread_request->set_param( 'postId', $private_post_id );
		$unread_response = rest_do_request( $unread_request );

		self::assertSame( 403, $unread_response->get_status() );
		self::assertSame( 'rest_forbidden', $unread_response->as_error()->get_error_code() );
	}

	public function test_templates_and_preview_enforce_read_post_on_post_id_and_context_post_id(): void {
		$contributor_id  = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$public_post_id  = self::factory()->post->create(
			array(
				'post_author' => $this->editor_id,
				'post_status' => 'publish',
				'post_title'  => 'Public Target Post',
			)
		);
		$private_post_id = self::factory()->post->create(
			array(
				'post_author' => $this->editor_id,
				'post_status' => 'private',
				'post_title'  => 'Editor Private Context',
			)
		);
		$this->create_template( 'Protected REST Template', array( 'post' ) );

		wp_set_current_user( $contributor_id );

		$templates_post_req = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$templates_post_req->set_param( 'post_type', 'post' );
		$templates_post_req->set_param( 'post_id', $private_post_id );
		$templates_post_res = rest_do_request( $templates_post_req );

		self::assertSame( 403, $templates_post_res->get_status() );
		self::assertSame( 'cannot_read_post', $templates_post_res->as_error()->get_error_code() );

		$templates_ctx_req = new \WP_REST_Request( 'GET', '/pwts/v1/templates' );
		$templates_ctx_req->set_param( 'post_type', 'post' );
		$templates_ctx_req->set_param( 'post_id', $public_post_id );
		$templates_ctx_req->set_param( 'contextPostId', $private_post_id );
		$templates_ctx_res = rest_do_request( $templates_ctx_req );

		self::assertSame( 403, $templates_ctx_res->get_status() );
		self::assertSame( 'cannot_read_context_post', $templates_ctx_res->as_error()->get_error_code() );

		$preview_ctx_req = new \WP_REST_Request( 'POST', '/pwts/v1/preview' );
		$preview_ctx_req->set_param( 'postId', $public_post_id );
		$preview_ctx_req->set_param( 'contextPostId', $private_post_id );
		$preview_ctx_res = rest_do_request( $preview_ctx_req );

		self::assertSame( 403, $preview_ctx_res->get_status() );
		self::assertSame( 'cannot_read_context_post', $preview_ctx_res->as_error()->get_error_code() );
	}

	public function test_contributor_search_is_not_starved_by_newer_unreadable_posts(): void {
		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$published_id   = self::factory()->post->create(
			array(
				'post_author' => $this->editor_id,
				'post_status' => 'publish',
				'post_title'  => 'Contributor Search Published',
				'post_date'   => '2025-01-01 00:00:00',
			)
		);
		$own_draft_id   = self::factory()->post->create(
			array(
				'post_author' => $contributor_id,
				'post_status' => 'draft',
				'post_title'  => 'Contributor Search Own Draft',
				'post_date'   => '2025-01-02 00:00:00',
			)
		);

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
