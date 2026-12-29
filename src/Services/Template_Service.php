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

class Template_Service {

	private const BATCH_SIZE  = 100;
	private const MAX_PAGES   = 100;
	private const CACHE_GROUP = 'pwts_runtime';
	private const CACHE_KEY   = 'all_templates_token';

	/** @var array<int, \WP_Post>|null Keyed by template post ID. */
	private ?array $all_templates_cache = null;

	private string $all_templates_cache_scope = '';

	public function __construct(
		private readonly Post_Type_Service $post_type_service,
		private readonly Multilingual_Integration $multilingual_integration
	) {}

	public function register_hooks(): void {
		$cpt = Teaser_Template_Post_Type::POST_TYPE;
		add_action( 'save_post_' . $cpt, array( $this, 'invalidate_template_cache' ), 10, 0 );
		add_action( 'save_post_' . $cpt, array( $this, 'normalize_defaults_on_save' ), 20, 3 );
		add_action( 'switch_blog', array( $this, 'invalidate_template_cache' ), 10, 0 );

		foreach ( array( array( 'deleted_post', 2 ), array( 'trashed_post', 1 ), array( 'untrashed_post', 1 ), array( 'transition_post_status', 3 ), array( 'clean_post_cache', 2 ) ) as list( $hook, $args ) ) {
			add_action( $hook, array( $this, 'maybe_invalidate_template_cache' ), 10, $args );
		}
	}

	/** @return array<int, array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}> */
	public function get_templates_for_post_type( string $post_type, int $context_post_id = 0 ): array {
		$allowed = $this->post_type_service->get_public_post_type_names();
		return in_array( $post_type, $allowed, true ) ? $this->templates_for_type( $post_type, $context_post_id, $allowed ) : array();
	}

	/** @return array<int, array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}> */
	public function get_all_template_data(): array {
		$allowed   = $this->post_type_service->get_public_post_type_names();
		$is_linked = $this->is_template_linked();
		return array_values( array_map( fn( \WP_Post $t ): array => $this->format_template( $t, $allowed, $is_linked ), $this->get_all_templates() ) );
	}

	public function is_template_assigned_to_post_type( int $template_id, string $post_type ): bool {
		return $template_id > 0 && $this->is_usable_template( $template_id ) && in_array( $post_type, $this->get_assigned_post_types( $template_id ), true );
	}

	public function resolve_template_id( int $post_id, int $explicit_template_id ): int {
		$post_type = get_post_type( $post_id );
		$allowed   = $this->post_type_service->get_public_post_type_names();
		if ( ! is_string( $post_type ) || ! in_array( $post_type, $allowed, true ) ) {
			return 0;
		}

		$resolved  = 0;
		$is_linked = $this->is_template_linked();
		foreach ( array_filter( array( $explicit_template_id, absint( get_post_meta( $post_id, Meta_Keys::DEFAULT_TEMPLATE_ID, true ) ) ) ) as $candidate_id ) {
			$tid = $is_linked ? $this->multilingual_integration->get_template_for_post_language( $candidate_id, $post_id ) : $candidate_id;
			if ( $tid > 0 && $this->is_usable_template( $tid ) && in_array( $post_type, $this->post_type_service->filter_post_type_names( get_post_meta( $tid, Meta_Keys::ASSIGNED_POST_TYPES, true ), $allowed ), true ) ) {
				$resolved = $tid;
				break;
			}
		}

		if ( 0 === $resolved ) {
			if ( has_filter( 'pwts_templates_for_post_type' ) ) {
				$templates = array_values( $this->templates_for_type( $post_type, $post_id, $allowed ) );
				foreach ( $templates as $template ) {
					if ( is_array( $template ) && is_array( $template['defaultPostTypes'] ?? null ) && in_array( $post_type, $template['defaultPostTypes'], true ) ) {
						$resolved = absint( $template['id'] ?? 0 );
						break;
					}
				}
				if ( 0 === $resolved && isset( $templates[0] ) && is_array( $templates[0] ) ) {
					$resolved = absint( $templates[0]['id'] ?? 0 );
				}
			} else {
				foreach ( $this->matching_templates( $post_type, $post_id, $allowed, $is_linked ) as list( $template ) ) {
					$tid = (int) $template->ID;
					if ( in_array( $post_type, $this->post_type_service->filter_post_type_names( get_post_meta( $tid, Meta_Keys::DEFAULT_POST_TYPES, true ), $allowed ), true ) ) {
						$resolved = $tid;
						break;
					}
					if ( 0 === $resolved ) {
						$resolved = $tid;
					}
				}
			}
		}

		/**
		 * Filters the resolved teaser template ID for a target post.
		 *
		 * @param int $resolved             Resolved teaser template ID, or 0 when none matches.
		 * @param int $post_id              Target post ID.
		 * @param int $explicit_template_id Explicit block template ID, or 0 for automatic resolution.
		 */
		return absint( apply_filters( 'pwts_resolved_template_id', $resolved, $post_id, $explicit_template_id ) );
	}

	public function invalidate_template_cache(): void {
		$this->all_templates_cache       = null;
		$this->all_templates_cache_scope = '';
		wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
	}

	public function maybe_invalidate_template_cache( mixed ...$args ): void {
		foreach ( $args as $arg ) {
			if ( $arg instanceof \WP_Post ) {
				if ( Teaser_Template_Post_Type::POST_TYPE === $arg->post_type ) {
					$this->invalidate_template_cache();
				}
				return;
			}
		}

		$id = isset( $args[0] ) && is_numeric( $args[0] ) ? absint( $args[0] ) : 0;
		if ( $id > 0 && in_array( get_post_type( $id ), array( Teaser_Template_Post_Type::POST_TYPE, false ), true ) ) {
			$this->invalidate_template_cache();
		}
	}

	public function normalize_defaults_on_save( mixed $post_id, mixed $post = null, mixed $update = false ): void {
		unset( $post, $update );

		$post_id = is_numeric( $post_id ) ? absint( $post_id ) : 0;
		if ( $post_id <= 0 || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$allowed  = $this->post_type_service->get_public_post_type_names();
		$assigned = $this->post_type_service->filter_post_type_names( get_post_meta( $post_id, Meta_Keys::ASSIGNED_POST_TYPES, true ), $allowed );
		$raw      = get_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, false );
		$stored   = is_array( $raw ) ? $raw : array();
		$defaults = array_values( array_intersect( $this->post_type_service->filter_post_type_names( $stored[0] ?? array(), $allowed ), $assigned ) );

		if ( count( $stored ) > 1 ) {
			delete_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES );
			add_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, $defaults, true );
		} elseif ( 1 === count( $stored ) && $stored[0] !== $defaults ) {
			update_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, $defaults );
		}

		if ( array() === $defaults ) {
			return;
		}

		$excluded = array_flip( array_filter( array_merge( $this->multilingual_integration->get_template_translation_ids( $post_id ), array( $post_id ) ) ) );
		foreach ( $this->get_all_templates() as $other_id => $template ) {
			if ( isset( $excluded[ $other_id ] ) ) {
				continue;
			}
			$other = $this->post_type_service->filter_post_type_names( get_post_meta( $other_id, Meta_Keys::DEFAULT_POST_TYPES, true ), $allowed );
			$next  = array_values( array_diff( $other, $defaults ) );
			if ( $next !== $other ) {
				update_post_meta( $other_id, Meta_Keys::DEFAULT_POST_TYPES, $next );
			}
		}
	}

	/** @return array<int, string> */
	public function get_assigned_post_types( int $template_id ): array {
		return $this->post_type_service->sanitize_post_type_names( get_post_meta( $template_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
	}

	/** @return array<int, string> */
	public function get_default_post_types( int $template_id ): array {
		return $this->post_type_service->sanitize_post_type_names( get_post_meta( $template_id, Meta_Keys::DEFAULT_POST_TYPES, true ) );
	}

	public function is_usable_template( int $template_id ): bool {
		return Teaser_Template_Post_Type::is_usable_template( $template_id );
	}

	private function is_template_linked(): bool {
		return 'linked' === $this->multilingual_integration->content_mode( Teaser_Template_Post_Type::POST_TYPE );
	}

	/**
	 * Lazily yield matching templates and their assigned post types in stable order.
	 *
	 * @param array<int, string> $allowed Precomputed eligible post types.
	 * @return \Generator<int, array{0: \WP_Post, 1: array<int, string>}>
	 */
	private function matching_templates( string $post_type, int $context_post_id, array $allowed, bool $is_linked ): \Generator {
		$all  = $this->get_all_templates();
		$seen = array();

		foreach ( $all as $id => $template ) {
			$tid = $is_linked ? $this->multilingual_integration->get_template_for_post_language( $id, $context_post_id ) : $id;
			if ( isset( $seen[ $tid ] ) ) {
				continue;
			}
			$preferred = $all[ $tid ] ?? ( $this->is_usable_template( $tid ) ? get_post( $tid ) : null );
			if ( ! $preferred instanceof \WP_Post ) {
				continue;
			}
			$assigned = $this->post_type_service->filter_post_type_names( get_post_meta( $tid, Meta_Keys::ASSIGNED_POST_TYPES, true ), $allowed );
			if ( in_array( $post_type, $assigned, true ) ) {
				$seen[ $tid ] = true;
				yield array( $preferred, $assigned );
			}
		}
	}

	/**
	 * @param array<int, string> $allowed Precomputed eligible post types.
	 * @return array<int, array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}>
	 */
	private function templates_for_type( string $post_type, int $context_post_id, array $allowed ): array {
		$is_linked = $this->is_template_linked();
		$templates = array();
		foreach ( $this->matching_templates( $post_type, $context_post_id, $allowed, $is_linked ) as list( $template, $assigned ) ) {
			$templates[] = $this->format_template( $template, $allowed, $is_linked, $assigned );
		}

		/**
		 * Filters the usable teaser templates assigned to a post type.
		 *
		 * @param array<int, array<string, mixed>> $templates       Assigned teaser template records.
		 * @param string                           $post_type       Target post type slug.
		 * @param int                              $context_post_id Context post ID for language preference.
		 */
		$filtered = apply_filters( 'pwts_templates_for_post_type', $templates, $post_type, $context_post_id );
		return is_array( $filtered ) ? array_values( $filtered ) : $templates;
	}

	/** @return array<int, \WP_Post> */
	private function get_all_templates(): array {
		$scope = get_current_blog_id() . ':' . get_current_user_id() . ':' . $this->multilingual_integration->provider() . ':' . $this->multilingual_integration->current_language();
		if ( null !== $this->all_templates_cache && $this->all_templates_cache_scope === $scope && wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP ) === $scope ) {
			return $this->all_templates_cache;
		}

		$base_args = array(
			'post_type'              => Teaser_Template_Post_Type::POST_TYPE,
			'post_status'            => array_values( array_diff( array_keys( get_post_stati() ), Teaser_Template_Post_Type::EXCLUDED_TEMPLATE_STATUSES ) ),
			'posts_per_page'         => self::BATCH_SIZE,
			'orderby'                => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
				'ID'         => 'ASC',
			),
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		$posts = $this->multilingual_integration->with_all_languages(
			static function () use ( $base_args ): array {
				$by_id = array();
				$paged = 1;
				do {
					$batch       = ( new \WP_Query( $base_args + array( 'paged' => $paged ) ) )->posts;
					$batch_count = count( $batch );
					foreach ( $batch as $post ) {
						if ( $post instanceof \WP_Post ) {
							$by_id[ (int) $post->ID ] = $post;
						}
					}
					++$paged;
				} while ( self::BATCH_SIZE === $batch_count && $paged <= self::MAX_PAGES );
				return $by_id;
			}
		);

		$this->all_templates_cache       = is_array( $posts ) ? $posts : array();
		$this->all_templates_cache_scope = $scope;
		wp_cache_add_non_persistent_groups( self::CACHE_GROUP );
		wp_cache_set( self::CACHE_KEY, $scope, self::CACHE_GROUP );
		return $this->all_templates_cache;
	}

	/**
	 * @param array<int, string>      $allowed  Precomputed eligible post type names.
	 * @param array<int, string>|null $assigned Precomputed assigned post types.
	 * @return array{id: int, title: string, assignedPostTypes: array<int, string>, defaultPostTypes: array<int, string>, wholeClickable: bool, translationIds: array<int, int>}
	 */
	private function format_template( \WP_Post $template, array $allowed, bool $is_linked, ?array $assigned = null ): array {
		$id    = (int) $template->ID;
		$title = get_the_title( $template );
		/* translators: %d: Template ID. */
		$title = is_string( $title ) && '' !== $title ? $title : sprintf( __( 'Untitled template %d', 'presswow-teasersystem' ), $id );

		return array(
			'id'                => $id,
			'title'             => $title,
			'assignedPostTypes' => $assigned ?? $this->post_type_service->filter_post_type_names( get_post_meta( $id, Meta_Keys::ASSIGNED_POST_TYPES, true ), $allowed ),
			'defaultPostTypes'  => $this->post_type_service->filter_post_type_names( get_post_meta( $id, Meta_Keys::DEFAULT_POST_TYPES, true ), $allowed ),
			'wholeClickable'    => (bool) get_post_meta( $id, Meta_Keys::WHOLE_CLICKABLE, true ),
			'translationIds'    => $is_linked ? $this->multilingual_integration->get_template_translation_ids( $id ) : array( $id ),
		);
	}
}
