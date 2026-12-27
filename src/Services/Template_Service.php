<?php
/**
 * Template lookup and default resolution.
 *
 * @package PressWOW\TeaserSystem\Services
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Services;

use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

/**
 * Reads and normalizes teaser template configuration.
 */
class Template_Service {

	private const TEMPLATE_QUERY_BATCH_SIZE = 100;
	private const TEMPLATE_QUERY_MAX_PAGES  = 100;
	private const RUNTIME_CACHE_GROUP       = 'pwts_runtime';
	private const RUNTIME_CACHE_KEY         = 'all_templates_token';

	/**
	 * Request-scoped memoized list of all usable teaser templates.
	 *
	 * @var array<int, \WP_Post>|null
	 */
	private ?array $all_templates_cache = null;

	/**
	 * Scope signature for the memoized template list.
	 *
	 * @var string
	 */
	private string $all_templates_cache_scope = '';

	/**
	 * Constructor.
	 *
	 * @param Post_Type_Service    $post_type_service    Public post type helper.
	 * @param Multilingual_Integration $multilingual_integration Provider-neutral multilingual integration.
	 */
	public function __construct(
		private Post_Type_Service $post_type_service,
		private Multilingual_Integration $multilingual_integration
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'save_post_' . Teaser_Template_Post_Type::POST_TYPE, array( $this, 'invalidate_template_cache' ), 10, 0 );
		add_action( 'save_post_' . Teaser_Template_Post_Type::POST_TYPE, array( $this, 'normalize_defaults_on_save' ), 20, 3 );
		add_action( 'deleted_post', array( $this, 'invalidate_template_cache_for_post' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'invalidate_template_cache_for_post_id' ), 10, 1 );
		add_action( 'untrashed_post', array( $this, 'invalidate_template_cache_for_post_id' ), 10, 1 );
		add_action( 'transition_post_status', array( $this, 'invalidate_template_cache_on_status_change' ), 10, 3 );
		add_action( 'clean_post_cache', array( $this, 'invalidate_template_cache_for_post' ), 10, 2 );
		add_action( 'switch_blog', array( $this, 'invalidate_template_cache' ), 10, 0 );
	}

	/**
	 * Get templates assigned to a post type.
	 *
	 * @param string $post_type       Post type key.
	 * @param int    $context_post_id Selected post ID for language-aware template preference.
	 * @return array<int, array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}>
	 */
	public function get_templates_for_post_type( string $post_type, int $context_post_id = 0 ): array {
		if ( ! $this->post_type_service->is_public_post_type( $post_type ) ) {
			return array();
		}

		$templates = array();
		$seen      = array();

		foreach ( $this->get_all_templates() as $template ) {
			$template_id = $this->multilingual_integration->get_template_for_post_language(
				(int) $template->ID,
				$context_post_id
			);

			if ( isset( $seen[ $template_id ] ) || ! $this->is_usable_template( $template_id ) ) {
				continue;
			}

			$assigned = $this->get_assigned_post_types( $template_id );
			if ( ! in_array( $post_type, $assigned, true ) ) {
				continue;
			}

			$preferred_template = get_post( $template_id );
			if ( ! $preferred_template instanceof \WP_Post ) {
				continue;
			}

			$seen[ $template_id ] = true;
			$templates[]          = $this->format_template( $preferred_template );
		}

		/**
		 * Filter templates assigned to a post type.
		 *
		 * @param array<int, array<string, mixed>> $templates Assigned templates.
		 * @param string                          $post_type Post type.
		 * @param int                             $context_post_id Selected post ID.
		 */
		$filtered = apply_filters( 'pwts_templates_for_post_type', $templates, $post_type, $context_post_id );

		return is_array( $filtered ) ? $filtered : $templates;
	}

	/**
	 * Get all template records for admin/editor UI.
	 *
	 * @return array<int, array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}>
	 */
	public function get_all_template_data(): array {
		return array_map(
			array( $this, 'format_template' ),
			$this->get_all_templates()
		);
	}

	/**
	 * Check assignment.
	 *
	 * @param int    $template_id Template post ID.
	 * @param string $post_type   Post type key.
	 * @return bool
	 */
	public function is_template_assigned_to_post_type( int $template_id, string $post_type ): bool {
		if ( $template_id <= 0 || ! $this->is_usable_template( $template_id ) ) {
			return false;
		}

		return in_array( $post_type, $this->get_assigned_post_types( $template_id ), true );
	}

	/**
	 * Resolve effective template ID.
	 *
	 * @param int $post_id              Selected post ID.
	 * @param int $explicit_template_id Explicit template ID from block.
	 * @return int Template ID or 0.
	 */
	public function resolve_template_id( int $post_id, int $explicit_template_id ): int {
		$post_type = get_post_type( $post_id );
		if ( ! is_string( $post_type ) || ! $this->post_type_service->is_public_post_type( $post_type ) ) {
			return 0;
		}

		$resolved = 0;

		if ( $explicit_template_id > 0 ) {
			$translated_template_id = $this->multilingual_integration->get_template_for_post_language( $explicit_template_id, $post_id );
			if ( $this->is_template_assigned_to_post_type( $translated_template_id, $post_type ) ) {
				$resolved = $translated_template_id;
			}
		}

		if ( 0 === $resolved ) {
			$post_default = absint( get_post_meta( $post_id, Meta_Keys::DEFAULT_TEMPLATE_ID, true ) );
			if ( $post_default > 0 ) {
				$translated_post_default = $this->multilingual_integration->get_template_for_post_language( $post_default, $post_id );
				if ( $this->is_template_assigned_to_post_type( $translated_post_default, $post_type ) ) {
					$resolved = $translated_post_default;
				}
			}
		}

		if ( 0 === $resolved ) {
			$templates = $this->get_templates_for_post_type( $post_type, $post_id );
			foreach ( $templates as $template ) {
				if ( in_array( $post_type, $template['defaultPostTypes'], true ) ) {
					$resolved = (int) $template['id'];
					break;
				}
			}

			if ( 0 === $resolved ) {
				$resolved = (int) ( $templates[0]['id'] ?? 0 );
			}
		}

		/**
		 * Filter the resolved teaser template.
		 *
		 * @param int $resolved_template_id Resolved template ID.
		 * @param int $post_id              Selected post ID.
		 * @param int $explicit_template_id Explicit block template ID.
		 */
		return absint( apply_filters( 'pwts_resolved_template_id', $resolved, $post_id, $explicit_template_id ) );
	}

	/**
	 * Clear the memoized list of teaser templates.
	 *
	 * @return void
	 */
	public function invalidate_template_cache(): void {
		$this->all_templates_cache       = null;
		$this->all_templates_cache_scope = '';

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::RUNTIME_CACHE_KEY, self::RUNTIME_CACHE_GROUP );
		}
	}

	/**
	 * Clear the memoized list when a post mutation touches a teaser template.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Optional post object.
	 * @return void
	 */
	public function invalidate_template_cache_for_post( mixed $post_id, mixed $post = null ): void {
		if ( $post instanceof \WP_Post ) {
			if ( Teaser_Template_Post_Type::POST_TYPE === $post->post_type ) {
				$this->invalidate_template_cache();
			}

			return;
		}

		$this->invalidate_template_cache_for_post_id( $post_id );
	}

	/**
	 * Clear the memoized list when a post ID refers to a teaser template or deleted post.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function invalidate_template_cache_for_post_id( mixed $post_id ): void {
		$id = is_numeric( $post_id ) ? absint( $post_id ) : 0;
		if ( $id <= 0 ) {
			return;
		}

		$type = get_post_type( $id );
		if ( Teaser_Template_Post_Type::POST_TYPE === $type || false === $type ) {
			$this->invalidate_template_cache();
		}
	}

	/**
	 * Clear the memoized list when a teaser template transitions status.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public function invalidate_template_cache_on_status_change( mixed $new_status, mixed $old_status, mixed $post = null ): void {
		unset( $new_status, $old_status );

		if ( $post instanceof \WP_Post && Teaser_Template_Post_Type::POST_TYPE === $post->post_type ) {
			$this->invalidate_template_cache();
		}
	}

	/**
	 * Normalize defaults when a template is saved.
	 *
	 * @param mixed $post_id Template ID.
	 * @param mixed $post    Template post.
	 * @param mixed $update  Whether this is an update.
	 * @return void
	 */
	public function normalize_defaults_on_save( mixed $post_id, mixed $post = null, mixed $update = false ): void {
		unset( $post, $update );

		$post_id = is_numeric( $post_id ) ? absint( $post_id ) : 0;
		if ( $post_id <= 0 || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$assigned        = $this->get_assigned_post_types( $post_id );
		$raw_defaults    = get_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, false );
		$stored_defaults = is_array( $raw_defaults ) ? $raw_defaults : array();
		$defaults        = array_values(
			array_intersect(
				$this->post_type_service->sanitize_post_type_names( $stored_defaults[0] ?? array() ),
				$assigned
			)
		);

		if ( 1 < count( $stored_defaults ) ) {
			delete_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES );
			add_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, $defaults, true );
		} elseif ( ! empty( $stored_defaults ) || ! empty( $defaults ) ) {
			update_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, $defaults );
		}

		if ( empty( $defaults ) ) {
			return;
		}

		$excluded_ids   = $this->multilingual_integration->get_template_translation_ids( $post_id );
		$excluded_ids[] = $post_id;
		$excluded_ids   = array_values( array_unique( array_filter( $excluded_ids ) ) );

		foreach ( $this->get_all_templates() as $template ) {
			if ( in_array( (int) $template->ID, $excluded_ids, true ) ) {
				continue;
			}

			$other_defaults = $this->get_default_post_types( (int) $template->ID );
			$new_defaults   = array_values( array_diff( $other_defaults, $defaults ) );

			if ( $new_defaults !== $other_defaults ) {
				update_post_meta( (int) $template->ID, Meta_Keys::DEFAULT_POST_TYPES, $new_defaults );
			}
		}
	}

	/**
	 * Get assigned post types.
	 *
	 * @param int $template_id Template ID.
	 * @return array<int, string>
	 */
	public function get_assigned_post_types( int $template_id ): array {
		return $this->post_type_service->sanitize_post_type_names( get_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
	}

	/**
	 * Get default post types.
	 *
	 * @param int $template_id Template ID.
	 * @return array<int, string>
	 */
	public function get_default_post_types( int $template_id ): array {
		return $this->post_type_service->sanitize_post_type_names( get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
	}

	/**
	 * Check whether a template can be used by teaser rendering.
	 *
	 * Template status is ignored intentionally. WordPress always stores a
	 * post_status, but teaser templates are configuration records rather than
	 * publishable frontend content. Trash and auto-drafts remain unusable.
	 *
	 * @param int $template_id Template ID.
	 * @return bool
	 */
	public function is_usable_template( int $template_id ): bool {
		return Teaser_Template_Post_Type::is_usable_template( $template_id );
	}

	/**
	 * Get all templates in stable order.
	 *
	 * @return array<int, \WP_Post>
	 */
	private function get_all_templates(): array {
		$scope = $this->runtime_cache_scope();
		if ( null !== $this->all_templates_cache && $this->is_runtime_cache_valid( $scope ) ) {
			return $this->all_templates_cache;
		}

		$base_args = $this->multilingual_integration->add_all_languages_query_arg(
			array(
				'post_type'              => Teaser_Template_Post_Type::POST_TYPE,
				'post_status'            => $this->get_template_query_statuses(),
				'posts_per_page'         => self::TEMPLATE_QUERY_BATCH_SIZE,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
					'ID'         => 'ASC',
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
		$posts     = $this->multilingual_integration->with_all_languages(
			static function () use ( $base_args ): array {
				$all_posts = array();
				$paged     = 1;

				do {
					$query_args          = $base_args;
					$query_args['paged'] = $paged;
					$batch               = ( new \WP_Query( $query_args ) )->posts;
					$batch_count         = is_array( $batch ) ? count( $batch ) : 0;

					if ( is_array( $batch ) ) {
						foreach ( $batch as $post ) {
							if ( $post instanceof \WP_Post ) {
								$all_posts[] = $post;
							}
						}
					}

					++$paged;
				} while ( self::TEMPLATE_QUERY_BATCH_SIZE === $batch_count && $paged <= self::TEMPLATE_QUERY_MAX_PAGES );

				return $all_posts;
			}
		);

		$validated_posts = array();
		if ( is_array( $posts ) ) {
			foreach ( $posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$validated_posts[] = $post;
				}
			}
		}

		$this->all_templates_cache       = $validated_posts;
		$this->all_templates_cache_scope = $scope;

		if ( function_exists( 'wp_cache_add_non_persistent_groups' ) ) {
			wp_cache_add_non_persistent_groups( self::RUNTIME_CACHE_GROUP );
		}
		if ( function_exists( 'wp_cache_set' ) ) {
			wp_cache_set( self::RUNTIME_CACHE_KEY, $scope, self::RUNTIME_CACHE_GROUP );
		}

		return $this->all_templates_cache;
	}

	/**
	 * Build the scope identifier for request-scoped template memoization.
	 *
	 * @return string
	 */
	private function runtime_cache_scope(): string {
		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		return $blog_id . ':' . $user_id . ':' . $this->multilingual_integration->provider();
	}

	/**
	 * Check whether the request-scoped template cache matches the active scope and runtime cache token.
	 *
	 * @param string $scope Expected cache scope.
	 * @return bool
	 */
	private function is_runtime_cache_valid( string $scope ): bool {
		if ( $this->all_templates_cache_scope !== $scope ) {
			return false;
		}

		if ( ! function_exists( 'wp_cache_get' ) ) {
			return true;
		}

		return wp_cache_get( self::RUNTIME_CACHE_KEY, self::RUNTIME_CACHE_GROUP ) === $scope;
	}

	/**
	 * Format a template for REST/editor use.
	 *
	 * @param \WP_Post $template Template post.
	 * @return array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}
	 */
	private function format_template( \WP_Post $template ): array {
		$title = get_the_title( $template );
		$title = is_string( $title ) ? $title : '';

		return array(
			'id'                => (int) $template->ID,
			'title'             => '' !== $title ? $title : sprintf(
				/* translators: %d: Template ID. */
				__( 'Untitled template %d', 'presswow-teasersystem' ),
				(int) $template->ID
			),
			'assignedPostTypes' => $this->get_assigned_post_types( (int) $template->ID ),
			'defaultPostTypes'  => $this->get_default_post_types( (int) $template->ID ),
			'wholeClickable'    => (bool) get_post_meta( (int) $template->ID, Meta_Keys::WHOLE_CLICKABLE, true ),
			'translationIds'    => $this->multilingual_integration->get_template_translation_ids( (int) $template->ID ),
		);
	}

	/**
	 * Get template statuses that should be queried by the plugin.
	 *
	 * @return array<int, string>
	 */
	private function get_template_query_statuses(): array {
		$statuses = array_keys( get_post_stati() );
		$statuses = array_diff( $statuses, Teaser_Template_Post_Type::EXCLUDED_TEMPLATE_STATUSES, array( 'inherit' ) );

		return array_values( $statuses );
	}
}
