<?php
/**
 * Provider-neutral multilingual integration.
 *
 * @package PressWOW\TeaserSystem\Integrations
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Integrations;

use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

class Multilingual_Integration {

	public function register_hooks(): void {
		add_filter( 'pwmlang_post_fields', array( $this, 'register_post_fields' ), 10, 2 );
	}

	public function provider(): string {
		return function_exists( 'pwmlang_get_post_translations' ) ? 'presswow-multilanguage' : 'none';
	}

	public function content_mode( string $post_type ): string {
		$mode = function_exists( 'pwmlang_get_post_translations' ) ? self::call( 'pwmlang_get_post_type_mode', $post_type ) : null;
		return in_array( $mode, array( 'linked', 'integrated' ), true ) ? $mode : 'off';
	}

	public function current_language(): string {
		if ( ! function_exists( 'pwmlang_get_post_translations' ) ) {
			return '';
		}
		$language = self::call( 'pwmlang_get_current_language' );
		return is_string( $language ) ? $language : '';
	}

	/** @return array<string, mixed> */
	public function register_post_fields( mixed $fields, mixed $post_type = '' ): array {
		$fields = is_array( $fields ) ? $fields : array();
		if ( Teaser_Template_Post_Type::POST_TYPE !== $post_type ) {
			return $fields;
		}

		$defs = array(
			'pwts_assigned_post_types' => array( Meta_Keys::ASSIGNED_POST_TYPES, __( 'Teaser assigned post types', 'presswow-teasersystem' ) ),
			'pwts_default_post_types'  => array( Meta_Keys::DEFAULT_POST_TYPES, __( 'Teaser default post types', 'presswow-teasersystem' ) ),
		);
		foreach ( $defs as $key => list( $meta_key, $label ) ) {
			$fields[ $key ] = array(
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
		return $fields;
	}

	public function with_all_languages( callable $callback ): mixed {
		if ( ! function_exists( 'pwmlang_get_post_translations' ) ) {
			return $callback();
		}
		return self::call( 'pwmlang_with_all_languages', $callback ) ?? $callback();
	}

	public function get_template_for_post_language( int $template_id, int $post_id ): int {
		if ( $template_id <= 0 || 'linked' !== $this->content_mode( Teaser_Template_Post_Type::POST_TYPE ) ) {
			return $template_id;
		}
		$translated = $this->translate_id( $template_id, $post_id );
		return $translated > 0 && Teaser_Template_Post_Type::is_usable_template( $translated ) ? $translated : $template_id;
	}

	public function get_target_for_current_language( int $target_id, int $context_post_id = 0 ): int {
		if ( $target_id <= 0 || ! function_exists( 'pwmlang_get_post_translations' ) ) {
			return $target_id;
		}
		$post_type = get_post_type( $target_id );
		if ( ! is_string( $post_type ) || 'linked' !== $this->content_mode( $post_type ) ) {
			return $target_id;
		}
		$translated = $this->translate_id( $target_id, $context_post_id );
		return $translated > 0 ? $translated : $target_id;
	}

	/** @return array<int, int> */
	public function get_template_translation_ids( int $template_id ): array {
		if ( $template_id <= 0 ) {
			return array();
		}
		if ( 'linked' !== $this->content_mode( Teaser_Template_Post_Type::POST_TYPE ) ) {
			return array( $template_id );
		}

		$translations = self::call( 'pwmlang_get_post_translations', $template_id );
		$ids          = is_array( $translations ) ? array_map( 'absint', array_values( $translations ) ) : array();
		$ids[]        = $template_id;
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	private function translate_id( int $source_id, int $context_post_id ): int {
		$language = $context_post_id > 0 ? self::call( 'pwmlang_get_post_language', $context_post_id ) : '';
		if ( ! is_string( $language ) || '' === $language ) {
			$language = $this->current_language();
		}
		if ( '' === $language ) {
			return 0;
		}
		if ( function_exists( 'pwmlang_get_post_translation' ) ) {
			return absint( self::call( 'pwmlang_get_post_translation', $source_id, $language ) );
		}
		$translations = self::call( 'pwmlang_get_post_translations', $source_id );
		return is_array( $translations ) ? absint( $translations[ $language ] ?? 0 ) : 0;
	}

	private static function call( string $func, mixed ...$args ): mixed {
		return function_exists( $func ) ? $func( ...$args ) : null;
	}
}
