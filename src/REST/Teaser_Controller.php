<?php
/**
 * Teaser REST controller.
 *
 * @package PressWOW\TeaserSystem\REST
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\REST;

use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Services\Post_Type_Service;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;
use PressWOW\TeaserSystem\Services\Template_Service;

class Teaser_Controller extends \WP_REST_Controller {

	public const NAMESPACE = 'pwts/v1';

	public function __construct(
		private readonly Post_Type_Service $post_type_service,
		private readonly Template_Service $template_service,
		private readonly Teaser_Renderer $renderer,
		private readonly Multilingual_Integration $multilingual_integration
	) {}

	public function register_routes(): void {
		$int = static fn( bool $req = false ): array => array(
			'type'              => 'integer',
			'required'          => $req,
			'minimum'           => 0,
			'sanitize_callback' => 'absint',
		) + ( $req ? array() : array( 'default' => 0 ) );
		$str = static fn( string $cb ): array => array(
			'type'              => 'string',
			'required'          => false,
			'default'           => '',
			'sanitize_callback' => $cb,
		);

		$routes = array(
			array( '/post-types', \WP_REST_Server::READABLE, 'get_post_types', array() ),
			array(
				'/templates',
				\WP_REST_Server::READABLE,
				'get_templates',
				array(
					'post_type'     => $str( 'sanitize_key' ),
					'post_id'       => $int(),
					'contextPostId' => $int(),
				),
			),
			array(
				'/search-posts',
				\WP_REST_Server::READABLE,
				'search_posts',
				array(
					'search'  => $str( 'sanitize_text_field' ),
					'post_id' => $int(),
				),
			),
			array(
				'/preview',
				\WP_REST_Server::CREATABLE,
				'preview',
				array(
					'postId'        => $int( true ),
					'templateId'    => $int(),
					'contextPostId' => $int(),
				),
			),
		);

		foreach ( $routes as list( $route, $method, $cb, $args ) ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => $method,
					'callback'            => array( $this, $cb ),
					'permission_callback' => array( $this, 'can_edit_posts' ),
					'args'                => $args,
				)
			);
		}
	}

	public function get_post_types(): \WP_REST_Response {
		return new \WP_REST_Response( $this->post_type_service->get_public_post_type_options() );
	}

	public function get_templates( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_type       = $this->str_param( $request, 'post_type', 'sanitize_key' );
		$post_id         = $this->int_param( $request, 'post_id' );
		$context_post_id = $this->int_param( $request, 'contextPostId' );

		if ( $post_id > 0 && ! current_user_can( 'read_post', $post_id ) ) {
			return $this->error( 'cannot_read_post', __( 'You cannot access templates for this post.', 'presswow-teasersystem' ), 403 );
		}
		if ( $context_post_id > 0 && ! current_user_can( 'read_post', $context_post_id ) ) {
			return $this->error( 'cannot_read_context_post', __( 'You cannot access templates for this context post.', 'presswow-teasersystem' ), 403 );
		}
		if ( '' === $post_type ) {
			return new \WP_REST_Response( $this->template_service->get_all_template_data() );
		}
		if ( ! $this->post_type_service->is_public_post_type( $post_type ) ) {
			return $this->error( 'invalid_post_type', __( 'Invalid post type.', 'presswow-teasersystem' ), 400 );
		}

		$effective_id = $post_id > 0 ? $post_id : $context_post_id;
		if ( $post_id > 0 && $context_post_id > 0 ) {
			$tid = $this->multilingual_integration->get_target_for_current_language( $post_id, $context_post_id );
			if ( $tid > 0 && $tid !== $post_id && get_post( $tid ) instanceof \WP_Post && current_user_can( 'read_post', $tid ) ) {
				$effective_id = $tid;
			}
		}

		return new \WP_REST_Response( $this->template_service->get_templates_for_post_type( $post_type, $effective_id ) );
	}

	public function search_posts( \WP_REST_Request $request ): \WP_REST_Response {
		$search  = $this->str_param( $request, 'search', 'sanitize_text_field' );
		$post_id = $this->int_param( $request, 'post_id' );

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			return new \WP_REST_Response(
				$post instanceof \WP_Post && current_user_can( 'read_post', $post->ID ) && $this->post_type_service->is_public_post_type( $post->post_type )
					? array( $this->format_post_result( $post ) )
					: array()
			);
		}

		$shared = array_merge(
			array( 'publish' ),
			current_user_can( 'edit_others_posts' ) ? array( 'draft', 'pending', 'future' ) : array(),
			current_user_can( 'read_private_posts' ) ? array( 'private' ) : array()
		);
		$own    = array_values( array_diff( array( 'draft', 'pending', 'future', 'private' ), $shared ) );
		$uid    = get_current_user_id();
		$base   = array(
			'post_type'              => $this->post_type_service->get_public_post_type_names(),
			'post_status'            => $shared,
			's'                      => $search,
			'posts_per_page'         => 20,
			'orderby'                => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$found = $this->multilingual_integration->with_all_languages(
			static function () use ( $base, $own, $uid ): array {
				$queries = array( $base );
				if ( array() !== $own && $uid > 0 ) {
					$queries[] = array_merge(
						$base,
						array(
							'post_status' => $own,
							'author'      => $uid,
						)
					);
				}

				$merged = array();
				foreach ( $queries as $args ) {
					foreach ( ( new \WP_Query( $args ) )->posts as $post ) {
						if ( $post instanceof \WP_Post ) {
							$merged[ (int) $post->ID ] = $post;
						}
					}
				}

				$results = array_values( $merged );
				if ( count( $queries ) > 1 ) {
					usort(
						$results,
						static function ( \WP_Post $a, \WP_Post $b ): int {
							$cmp = strcmp( (string) $b->post_date, (string) $a->post_date );
							return 0 !== $cmp ? $cmp : ( (int) $b->ID <=> (int) $a->ID );
						}
					);
				}
				return $results;
			}
		);

		$posts = array();
		foreach ( is_array( $found ) ? $found : array() as $post ) {
			if ( $post instanceof \WP_Post && current_user_can( 'read_post', $post->ID ) ) {
				$posts[] = $this->format_post_result( $post );
				if ( 20 === count( $posts ) ) {
					break;
				}
			}
		}

		return new \WP_REST_Response( $posts );
	}

	public function preview( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post_id         = $this->int_param( $request, 'postId' );
		$template_id     = $this->int_param( $request, 'templateId' );
		$context_post_id = $this->int_param( $request, 'contextPostId' );

		if ( ! get_post( $post_id ) instanceof \WP_Post ) {
			return $this->error( 'missing_post', __( 'Selected post not found.', 'presswow-teasersystem' ), 404 );
		}
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			return $this->error( 'cannot_read_post', __( 'You cannot preview this post.', 'presswow-teasersystem' ), 403 );
		}
		if ( $context_post_id > 0 && ! current_user_can( 'read_post', $context_post_id ) ) {
			return $this->error( 'cannot_read_context_post', __( 'You cannot preview with this context post.', 'presswow-teasersystem' ), 403 );
		}

		return new \WP_REST_Response( array( 'html' => $this->renderer->render( $post_id, $template_id, true, $context_post_id ) ) );
	}

	public function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}

	/** @return array{id: int, title: string, url: string, postType: string, postTypeLabel: string, status: string, statusLabel: string} */
	private function format_post_result( \WP_Post $post ): array {
		$pt     = get_post_type_object( $post->post_type );
		$status = get_post_status_object( $post->post_status );
		$title  = get_the_title( $post );
		/* translators: %d: Post ID. */
		$title = is_string( $title ) && '' !== $title ? $title : sprintf( __( 'Untitled post %d', 'presswow-teasersystem' ), (int) $post->ID );

		return array(
			'id'            => (int) $post->ID,
			'title'         => $title,
			'url'           => (string) get_permalink( $post ),
			'postType'      => (string) $post->post_type,
			'postTypeLabel' => $pt instanceof \WP_Post_Type && is_object( $pt->labels ) && is_string( $pt->labels->singular_name ?? null ) ? $pt->labels->singular_name : (string) $post->post_type,
			'status'        => (string) $post->post_status,
			'statusLabel'   => is_object( $status ) && is_string( $status->label ?? null ) ? $status->label : (string) $post->post_status,
		);
	}

	private function int_param( \WP_REST_Request $request, string $key ): int {
		$raw = $request->get_param( $key );
		return is_numeric( $raw ) ? absint( $raw ) : 0;
	}

	private function str_param( \WP_REST_Request $request, string $key, callable $sanitizer ): string {
		$raw = $request->get_param( $key );
		return is_scalar( $raw ) ? (string) $sanitizer( (string) $raw ) : '';
	}

	private function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
