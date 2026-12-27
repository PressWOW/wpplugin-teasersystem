<?php
/**
 * Provider-neutral multilingual integration.
 *
 * @package PressWOW\TeaserSystem\Integrations
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Integrations;

use Closure;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

/**
 * Selects PressWOW Multi-Language, Polylang, or the neutral fallback.
 */
class Multilingual_Integration {
	private ?Closure $function_exists;

	private ?Closure $function_caller;

	/**
	 * Constructor.
	 *
	 * @param Polylang_Integration $polylang        Polylang fallback adapter.
	 * @param callable|null        $function_exists Optional function detector for tests.
	 * @param callable|null        $function_caller Optional function caller for tests.
	 */
	public function __construct(
		private Polylang_Integration $polylang,
		?callable $function_exists = null,
		?callable $function_caller = null
	) {
		$this->function_exists = null === $function_exists ? null : Closure::fromCallable( $function_exists );
		$this->function_caller = null === $function_caller ? null : Closure::fromCallable( $function_caller );
	}

	/** Register provider hooks. */
	public function register_hooks(): void {
		add_filter( 'pwmlang_post_fields', array( $this, 'register_post_fields' ), 10, 2 );
	}

	/**
	 * Return the selected provider identifier.
	 */
	public function provider(): string {
		if ( $this->has_function( 'pwmlang_get_post_translations' ) ) {
			return 'presswow-multilanguage';
		}

		if ( $this->has_function( 'pll_get_post_translations' ) ) {
			return 'polylang';
		}

		return 'none';
	}

	/**
	 * Return linked, integrated, or off for a post type.
	 */
	public function content_mode( string $post_type ): string {
		if ( 'presswow-multilanguage' !== $this->provider() ) {
			return 'polylang' === $this->provider() ? 'linked' : 'off';
		}

		if ( ! $this->has_function( 'pwmlang_get_post_type_mode' ) ) {
			return 'off';
		}

		$mode = $this->call_function( 'pwmlang_get_post_type_mode', $post_type );

		return in_array( $mode, array( 'linked', 'integrated' ), true ) ? $mode : 'off';
	}

	/**
	 * Register linked template metadata with PressWOW Multi-Language.
	 *
	 * @param mixed $fields    Registered fields.
	 * @param mixed $post_type Post type.
	 * @return array<string, mixed>
	 */
	public function register_post_fields( mixed $fields, mixed $post_type = '' ): array {
		$fields = is_array( $fields ) ? $fields : array();

		if ( Teaser_Template_Post_Type::POST_TYPE !== $post_type ) {
			return $fields;
		}

		$fields['pwts_assigned_post_types'] = $this->post_meta_field(
			'pwts_assigned_post_types',
			function_exists( '__' ) ? __( 'Teaser assigned post types', 'presswow-teasersystem' ) : 'Teaser assigned post types',
			Meta_Keys::ASSIGNED_POST_TYPES
		);
		$fields['pwts_default_post_types']  = $this->post_meta_field(
			'pwts_default_post_types',
			function_exists( '__' ) ? __( 'Teaser default post types', 'presswow-teasersystem' ) : 'Teaser default post types',
			Meta_Keys::DEFAULT_POST_TYPES
		);

		return $fields;
	}

	/**
	 * Add Polylang's public all-language argument when it is the provider.
	 *
	 * @param array<string, mixed> $query_args Query arguments.
	 * @return array<string, mixed>
	 */
	public function add_all_languages_query_arg( array $query_args ): array {
		return 'polylang' === $this->provider()
		? $this->polylang->add_all_languages_query_arg( $query_args )
		: $query_args;
	}

	/**
	 * Run a query in the authorized all-language scope when available.
	 *
	 * A denied PressWOW scope returns null without invoking the callback. In that
	 * case the callback runs normally and remains subject to language filtering.
	 *
	 * @param callable $callback Query callback.
	 * @return mixed
	 */
	public function with_all_languages( callable $callback ): mixed {
		if ( 'presswow-multilanguage' !== $this->provider() || ! $this->has_function( 'pwmlang_with_all_languages' ) ) {
			return $callback();
		}

		$result = $this->call_function( 'pwmlang_with_all_languages', $callback );

		return null !== $result ? $result : $callback();
	}

	/**
	 * Resolve a template for the selected post language.
	 *
	 * @param int                $template_id Template ID.
	 * @param int                $post_id     Selected post ID.
	 * @param array<int, string> $statuses    Deprecated template statuses.
	 */
	public function get_template_for_post_language( int $template_id, int $post_id, array $statuses = array() ): int {
		if ( 'presswow-multilanguage' !== $this->provider() ) {
			return $this->polylang->get_template_for_post_language( $template_id, $post_id, $statuses );
		}

		if ( $template_id <= 0 || 'linked' !== $this->content_mode( Teaser_Template_Post_Type::POST_TYPE ) ) {
			return $template_id;
		}

		$language = $this->post_language( $post_id );
		if ( '' === $language ) {
			$language = $this->current_language();
		}

		$translated_id = $this->post_translation( $template_id, $language );

		return $translated_id > 0 && Teaser_Template_Post_Type::is_usable_template( $translated_id ) ? $translated_id : $template_id;
	}

	/** Resolve a target to the current/context language in linked mode. */
	public function get_target_for_current_language( int $target_id, int $context_post_id = 0 ): int {
		if ( 'presswow-multilanguage' !== $this->provider() ) {
			return $this->polylang->get_target_for_current_language( $target_id, $context_post_id );
		}

		$post_type = $target_id > 0 ? get_post_type( $target_id ) : false;
		if ( ! is_string( $post_type ) || 'linked' !== $this->content_mode( $post_type ) ) {
			return $target_id;
		}

		$language = $context_post_id > 0 ? $this->post_language( $context_post_id ) : '';
		if ( '' === $language ) {
			$language = $this->current_language();
		}

		$translated_id = $this->post_translation( $target_id, $language );

		return $translated_id > 0 ? $translated_id : $target_id;
	}

	/**
	 * Return template translation IDs visible to the current caller.
	 *
	 * @return array<int, int>
	 */
	public function get_template_translation_ids( int $template_id ): array {
		if ( 'presswow-multilanguage' !== $this->provider() ) {
			return $this->polylang->get_template_translation_ids( $template_id );
		}

		if ( $template_id <= 0 ) {
			return array();
		}

		if ( 'linked' !== $this->content_mode( Teaser_Template_Post_Type::POST_TYPE ) ) {
			return array( $template_id );
		}

		$translations = $this->call_function( 'pwmlang_get_post_translations', $template_id );
		$ids          = is_array( $translations ) ? array_map( 'absint', array_values( $translations ) ) : array();
		$ids[]        = $template_id;

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/** @return array<string, mixed> */
	private function post_meta_field( string $key, string $label, string $meta_key ): array {
		return array(
			'key'       => $key,
			'label'     => $label,
			'storage'   => 'post_meta',
			'meta_key'  => $meta_key,
			'copy'      => true,
			'link'      => true,
			'validator' => static fn( mixed $value ): bool => is_array( $value ),
			'mapper'    => null,
		);
	}

	private function post_language( int $post_id ): string {
		if ( $post_id <= 0 || ! $this->has_function( 'pwmlang_get_post_language' ) ) {
			return '';
		}

		$language = $this->call_function( 'pwmlang_get_post_language', $post_id );

		return is_string( $language ) ? $language : '';
	}

	private function current_language(): string {
		if ( ! $this->has_function( 'pwmlang_get_current_language' ) ) {
			return '';
		}

		$language = $this->call_function( 'pwmlang_get_current_language' );

		return is_string( $language ) ? $language : '';
	}

	private function post_translation( int $post_id, string $language ): int {
		if ( '' === $language ) {
			return 0;
		}

		if ( $this->has_function( 'pwmlang_get_post_translation' ) ) {
			return absint( $this->call_function( 'pwmlang_get_post_translation', $post_id, $language ) );
		}

		$translations = $this->call_function( 'pwmlang_get_post_translations', $post_id );

		return is_array( $translations ) ? absint( $translations[ $language ] ?? 0 ) : 0;
	}

	private function has_function( string $function_name ): bool {
		return null !== $this->function_exists
		? (bool) ( $this->function_exists )( $function_name )
		: function_exists( $function_name );
	}

	private function call_function( string $function_name, mixed ...$arguments ): mixed {
		if ( null !== $this->function_caller ) {
			return ( $this->function_caller )( $function_name, $arguments );
		}

		return $function_name( ...$arguments );
	}
}
