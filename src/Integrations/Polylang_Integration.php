<?php
/**
 * Optional Polylang integration.
 *
 * @package PressWOW\TeaserSystem\Integrations
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Integrations;

use Closure;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

/**
 * Keeps teaser templates language-aware when Polylang is present.
 */
class Polylang_Integration {

	private ?Closure $function_exists;

	private ?Closure $function_caller;

	/**
	 * Constructor.
	 *
	 * @param Post_Type_Service $post_type_service Public post type helper.
	 * @param callable|null     $function_exists   Optional function detector for tests.
	 * @param callable|null     $function_caller   Optional function caller for tests.
	 */
	public function __construct(
		private Post_Type_Service $post_type_service,
		?callable $function_exists = null,
		?callable $function_caller = null
	) {
		$this->function_exists = null === $function_exists ? null : Closure::fromCallable( $function_exists );
		$this->function_caller = null === $function_caller ? null : Closure::fromCallable( $function_caller );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'pll_get_post_types', array( $this, 'register_translatable_post_type' ), 10, 2 );
		add_action( 'wp_after_insert_post', array( $this, 'sync_template_meta_to_translations' ), 30, 4 );
	}

	/**
	 * Check whether Polylang's public function API is available.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		if ( $this->has_function( 'pwmlang_get_post_translations' ) ) {
			return false;
		}

		foreach ( array( 'pll_get_post', 'pll_get_post_language', 'pll_get_post_translations' ) as $function ) {
			if ( $this->has_function( $function ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Force teaser templates to be translatable in Polylang.
	 *
	 * @param mixed $post_types  Post type names.
	 * @param mixed $is_settings Whether Polylang is building the settings list.
	 * @return array<string, mixed>
	 */
	public function register_translatable_post_type( mixed $post_types, mixed $is_settings = false ): array {
		$post_types  = is_array( $post_types ) ? $post_types : array();
		$is_settings = (bool) $is_settings;

		if ( $this->has_function( 'pwmlang_get_post_translations' ) ) {
			unset( $post_types[ Teaser_Template_Post_Type::POST_TYPE ] );

			return $post_types;
		}

		if ( ! $this->is_active() ) {
			return $post_types;
		}

		if ( $is_settings ) {
			unset( $post_types[ Teaser_Template_Post_Type::POST_TYPE ] );
			return $post_types;
		}

		$post_types[ Teaser_Template_Post_Type::POST_TYPE ] = Teaser_Template_Post_Type::POST_TYPE;

		return $post_types;
	}

	/**
	 * Add Polylang's all-language query argument when available.
	 *
	 * @param array<string, mixed> $query_args WP_Query args.
	 * @return array<string, mixed>
	 */
	public function add_all_languages_query_arg( array $query_args ): array {
		if ( $this->is_active() ) {
			$query_args['lang'] = '';
		}

		return $query_args;
	}

	/**
	 * Get the best template ID for a selected post language.
	 *
	 * Falls back to the source template when there is no translation.
	 *
	 * @param int                $template_id Template ID.
	 * @param int                $post_id     Selected post ID.
	 * @param array<int, string> $statuses    Deprecated. Template status is ignored except trash and auto-draft.
	 * @return int
	 */
	public function get_template_for_post_language( int $template_id, int $post_id, array $statuses = array() ): int {
		unset( $statuses );

		if ( $template_id <= 0 || ! $this->is_active() ) {
			return $template_id;
		}

		$language = $this->get_post_language( $post_id );
		if ( '' === $language ) {
			$language = $this->get_current_language();
		}

		if ( '' === $language ) {
			return $template_id;
		}

		$translated_id = $this->get_post_translation( $template_id, $language );
		if ( $translated_id <= 0 ) {
			return $template_id;
		}

		if ( ! Teaser_Template_Post_Type::is_usable_template( $translated_id ) ) {
			return $template_id;
		}

		return $translated_id;
	}

	/**
	 * Resolve a teaser target post to the translation for the current language.
	 *
	 * Falls back to the original target when Polylang is inactive, no language
	 * can be determined, or the target has no translation in that language.
	 * Status and readability are intentionally not checked here; the renderer
	 * applies its own readability gate to the resolved target.
	 *
	 * @param int $target_id       Selected target post ID.
	 * @param int $context_post_id Post supplying the current language (e.g. the page being edited). 0 uses the active frontend language.
	 * @return int
	 */
	public function get_target_for_current_language( int $target_id, int $context_post_id = 0 ): int {
		if ( $target_id <= 0 || ! $this->is_active() ) {
			return $target_id;
		}

		$language = $context_post_id > 0 ? $this->get_post_language( $context_post_id ) : '';
		if ( '' === $language ) {
			$language = $this->get_current_language();
		}

		if ( '' === $language ) {
			return $target_id;
		}

		$translated_id = $this->get_post_translation( $target_id, $language );

		return $translated_id > 0 ? $translated_id : $target_id;
	}

	/**
	 * Get all translation IDs for a template, including the source ID.
	 *
	 * @param int $template_id Template ID.
	 * @return array<int, int>
	 */
	public function get_template_translation_ids( int $template_id ): array {
		if ( $template_id <= 0 || ! $this->is_active() || ! $this->has_function( 'pll_get_post_translations' ) ) {
			return $template_id > 0 ? array( $template_id ) : array();
		}

		$translations = $this->call_function( 'pll_get_post_translations', $template_id );
		$ids          = is_array( $translations ) ? array_map( 'absint', array_values( $translations ) ) : array();
		$ids[]        = $template_id;

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Sync assignment/default meta across all Polylang translations.
	 *
	 * @param mixed $post_id     Template ID.
	 * @param mixed $post        Template post.
	 * @param mixed $update      Whether this is an update.
	 * @param mixed $post_before Post before the update, or null for a new template.
	 * @return void
	 */
	public function sync_template_meta_to_translations(
		mixed $post_id,
		mixed $post = null,
		mixed $update = false,
		mixed $post_before = null
	): void {
		unset( $update, $post_before );

		$post_id = is_numeric( $post_id ) ? absint( $post_id ) : 0;
		if (
			$post_id <= 0
			|| ! $post instanceof \WP_Post
			|| Teaser_Template_Post_Type::POST_TYPE !== $post->post_type
			|| ! $this->is_active()
			|| wp_is_post_autosave( $post_id )
			|| wp_is_post_revision( $post_id )
		) {
			return;
		}

		$translation_ids = array_diff( $this->get_template_translation_ids( $post_id ), array( $post_id ) );
		if ( empty( $translation_ids ) ) {
			return;
		}

		$assigned = $this->post_type_service->sanitize_post_type_names( get_post_meta( $post_id, Meta_Keys::ASSIGNED_POST_TYPES, true ) );
		$defaults = array_values(
			array_intersect(
				$this->post_type_service->sanitize_post_type_names( get_post_meta( $post_id, Meta_Keys::DEFAULT_POST_TYPES, true ) ),
				$assigned
			)
		);

		foreach ( $translation_ids as $translation_id ) {
			if ( Teaser_Template_Post_Type::POST_TYPE !== get_post_type( $translation_id ) ) {
				continue;
			}

			update_post_meta( $translation_id, Meta_Keys::ASSIGNED_POST_TYPES, $assigned );
			update_post_meta( $translation_id, Meta_Keys::DEFAULT_POST_TYPES, $defaults );
		}
	}

	/**
	 * Get a post's Polylang language slug.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function get_post_language( int $post_id ): string {
		if ( $post_id <= 0 || ! $this->has_function( 'pll_get_post_language' ) ) {
			return '';
		}

		$language = $this->call_function( 'pll_get_post_language', $post_id, 'slug' );

		return is_string( $language ) ? sanitize_key( $language ) : '';
	}

	/**
	 * Get the current Polylang language slug.
	 *
	 * @return string
	 */
	private function get_current_language(): string {
		if ( ! $this->has_function( 'pll_current_language' ) ) {
			return '';
		}

		$language = $this->call_function( 'pll_current_language', 'slug' );

		return is_string( $language ) ? sanitize_key( $language ) : '';
	}

	/**
	 * Get a translated post ID from Polylang.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $language Language slug.
	 * @return int
	 */
	private function get_post_translation( int $post_id, string $language ): int {
		if ( '' === $language || ! $this->has_function( 'pll_get_post' ) ) {
			return 0;
		}

		return absint( $this->call_function( 'pll_get_post', $post_id, $language ) );
	}

	/**
	 * Call an optional global function after has_function() has verified it.
	 *
	 * @param string $function_name Function name.
	 * @param mixed  ...$args       Function arguments.
	 * @return mixed
	 */
	private function call_function( string $function_name, mixed ...$args ): mixed {
		if ( null !== $this->function_caller ) {
			return ( $this->function_caller )( $function_name, $args );
		}

		return $function_name( ...$args );
	}

	/** Check an optional global function. */
	private function has_function( string $function_name ): bool {
		return null !== $this->function_exists
		? (bool) ( $this->function_exists )( $function_name )
		: function_exists( $function_name );
	}
}
