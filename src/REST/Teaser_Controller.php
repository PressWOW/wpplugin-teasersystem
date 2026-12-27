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

/**
 * REST endpoints for editor UI.
 */
class Teaser_Controller extends \WP_REST_Controller {

	public const NAMESPACE = 'pwts/v1';

	/**
	 * Constructor.
	 *
	 * @param Post_Type_Service $post_type_service Post type service.
	 * @param Template_Service  $template_service  Template service.
	 * @param Teaser_Renderer          $renderer                 Renderer.
	 * @param Multilingual_Integration $multilingual_integration Provider-neutral multilingual integration.
	 */
	public function __construct(
		private Post_Type_Service $post_type_service,
		private Template_Service $template_service,
		private Teaser_Renderer $renderer,
		private Multilingual_Integration $multilingual_integration
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/post-types',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_post_types' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/templates',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_templates' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(
					'post_type'     => array(
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'post_id'       => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
					),
					'contextPostId' => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/search-posts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search_posts' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(
					'search'  => array(
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post_id' => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'args'                => array(
					'postId'        => array(
						'type'              => 'integer',
						'required'          => true,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
					),
					'templateId'    => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
					),
					'contextPostId' => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Get public post type options.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_post_types(): \WP_REST_Response {
		return new \WP_REST_Response( $this->post_type_service->get_public_post_type_options() );
	}

	/**
	 * Get templates.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_templates( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$raw_post_type   = $request->get_param( 'post_type' );
		$post_type       = is_scalar( $raw_post_type ) ? sanitize_key( (string) $raw_post_type ) : '';
		$raw_post_id     = $request->get_param( 'post_id' );
		$post_id         = is_numeric( $raw_post_id ) ? absint( $raw_post_id ) : 0;
		$raw_context_id  = $request->get_param( 'contextPostId' );
		$context_post_id = is_numeric( $raw_context_id ) ? absint( $raw_context_id ) : 0;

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

		$effective_context_id = $post_id;
		if ( $post_id > 0 && $context_post_id > 0 ) {
			$translated_id = $this->multilingual_integration->get_target_for_current_language( $post_id, $context_post_id );
			if ( $translated_id > 0 && $translated_id !== $post_id ) {
				$translated_post = get_post( $translated_id );
				if ( $translated_post instanceof \WP_Post && current_user_can( 'read_post', $translated_id ) ) {
					$effective_context_id = $translated_id;
				}
			}
		} elseif ( $context_post_id > 0 ) {
			$effective_context_id = $context_post_id;
		}

		return new \WP_REST_Response( $this->template_service->get_templates_for_post_type( $post_type, $effective_context_id ) );
	}

	/**
	 * Search readable posts across public post types.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function search_posts( \WP_REST_Request $request ): \WP_REST_Response {
		$raw_search = $request->get_param( 'search' );
		$search     = is_scalar( $raw_search ) ? sanitize_text_field( (string) $raw_search ) : '';
		$raw_id     = $request->get_param( 'post_id' );
		$post_id    = is_numeric( $raw_id ) ? absint( $raw_id ) : 0;
		$posts      = array();

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post && current_user_can( 'read_post', $post->ID ) && $this->post_type_service->is_public_post_type( $post->post_type ) ) {
				$posts[] = $this->format_post_result( $post );
			}

			return new \WP_REST_Response( $posts );
		}

		$shared_statuses = array( 'publish' );
		if ( current_user_can( 'edit_others_posts' ) ) {
			$shared_statuses = array_merge( $shared_statuses, array( 'draft', 'pending', 'future' ) );
		}
		if ( current_user_can( 'read_private_posts' ) ) {
			$shared_statuses[] = 'private';
		}

		$own_only_statuses = array_values( array_diff( array( 'draft', 'pending', 'future', 'private' ), $shared_statuses ) );
		$current_user_id   = get_current_user_id();

		$base_args   = $this->multilingual_integration->add_all_languages_query_arg(
			array(
				'post_type'              => $this->post_type_service->get_public_post_type_names(),
				'post_status'            => $shared_statuses,
				's'                      => $search,
				'posts_per_page'         => 20,
				'orderby'                => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$query_posts = $this->multilingual_integration->with_all_languages(
			static function () use ( $base_args, $own_only_statuses, $current_user_id ): array {
				$primary = ( new \WP_Query( $base_args ) )->posts;
				$merged  = array();

				if ( is_array( $primary ) ) {
					foreach ( $primary as $post ) {
						if ( $post instanceof \WP_Post ) {
							$merged[ (int) $post->ID ] = $post;
						}
					}
				}

				if ( ! empty( $own_only_statuses ) && $current_user_id > 0 ) {
					$own_args                = $base_args;
					$own_args['post_status'] = $own_only_statuses;
					$own_args['author']      = $current_user_id;
					$own_posts               = ( new \WP_Query( $own_args ) )->posts;

					if ( is_array( $own_posts ) ) {
						foreach ( $own_posts as $post ) {
							if ( $post instanceof \WP_Post ) {
								$merged[ (int) $post->ID ] = $post;
							}
						}
					}
				}

				$results = array_values( $merged );
				if ( ! empty( $own_only_statuses ) && $current_user_id > 0 ) {
					usort(
						$results,
						static function ( \WP_Post $left, \WP_Post $right ): int {
							$date_cmp = strcmp( (string) $right->post_date, (string) $left->post_date );

							return 0 !== $date_cmp ? $date_cmp : ( (int) $right->ID <=> (int) $left->ID );
						}
					);
				}

				return $results;
			}
		);

		foreach ( is_array( $query_posts ) ? $query_posts : array() as $post ) {
			if ( ! $post instanceof \WP_Post || ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}

			$posts[] = $this->format_post_result( $post );
			if ( count( $posts ) >= 20 ) {
				break;
			}
		}

		return new \WP_REST_Response( $posts );
	}

	/**
	 * Format post result.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{id: int, title: string, url: string, postType: string, postTypeLabel: string, status: string, statusLabel: string}
	 */
	private function format_post_result( \WP_Post $post ): array {
		$post_type    = get_post_type_object( $post->post_type );
		$status       = get_post_status_object( $post->post_status );
		$title        = get_the_title( $post );
		$title        = is_string( $title ) ? $title : '';
		$type_label   = (string) $post->post_type;
		$status_label = (string) $post->post_status;

		if ( $post_type instanceof \WP_Post_Type && is_object( $post_type->labels ) && is_string( $post_type->labels->singular_name ?? null ) ) {
			$type_label = $post_type->labels->singular_name;
		}
		if ( is_object( $status ) && is_string( $status->label ?? null ) ) {
			$status_label = $status->label;
		}

		return array(
			'id'            => (int) $post->ID,
			'title'         => '' !== $title ? $title : sprintf(
				/* translators: %d: Post ID. */
				__( 'Untitled post %d', 'presswow-teasersystem' ),
				(int) $post->ID
			),
			'url'           => (string) get_permalink( $post ),
			'postType'      => (string) $post->post_type,
			'postTypeLabel' => $type_label,
			'status'        => (string) $post->post_status,
			'statusLabel'   => $status_label,
		);
	}

	/**
	 * Render editor preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$raw_post_id     = $request->get_param( 'postId' );
		$post_id         = is_numeric( $raw_post_id ) ? absint( $raw_post_id ) : 0;
		$raw_template_id = $request->get_param( 'templateId' );
		$template_id     = is_numeric( $raw_template_id ) ? absint( $raw_template_id ) : 0;
		$raw_context_id  = $request->get_param( 'contextPostId' );
		$context_post_id = is_numeric( $raw_context_id ) ? absint( $raw_context_id ) : 0;
		$post            = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return $this->error( 'missing_post', __( 'Selected post not found.', 'presswow-teasersystem' ), 404 );
		}

		if ( ! current_user_can( 'read_post', $post_id ) ) {
			return $this->error( 'cannot_read_post', __( 'You cannot preview this post.', 'presswow-teasersystem' ), 403 );
		}

		if ( $context_post_id > 0 && ! current_user_can( 'read_post', $context_post_id ) ) {
			return $this->error( 'cannot_read_context_post', __( 'You cannot preview with this context post.', 'presswow-teasersystem' ), 403 );
		}

		return new \WP_REST_Response(
			array(
				'html' => $this->renderer->render( $post_id, $template_id, true, $context_post_id ),
			)
		);
	}

	/**
	 * Editor permission check.
	 *
	 * @return bool
	 */
	public function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Build WP_Error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status.
	 * @return \WP_Error
	 */
	private function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status' => $status,
			)
		);
	}
}
