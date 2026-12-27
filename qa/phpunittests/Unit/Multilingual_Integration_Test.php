<?php
/**
 * Provider-neutral multilingual boundary tests.
 */

declare( strict_types=1 );

namespace {
	if ( ! function_exists( 'absint' ) ) {
		function absint( mixed $maybeint ): int {
			return abs( (int) $maybeint );
		}
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( string $key ): string {
			return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
		}
	}
}

namespace PressWOW\Tests\Unit {

use PHPUnit\Framework\TestCase;
use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Integrations\Polylang_Integration;
use PressWOW\TeaserSystem\Services\Post_Type_Service;

final class Multilingual_Integration_Test extends TestCase {
	public function test_provider_selection_prefers_presswow_over_polylang(): void {
		$integration = $this->integration(
			array(
				'pwmlang_get_post_translations',
				'pll_get_post_translations',
			)
		);

		self::assertSame( 'presswow-multilanguage', $integration->provider() );

		$exists   = static fn( string $function_name ): bool => in_array(
			$function_name,
			array( 'pwmlang_get_post_translations', 'pll_get_post_translations' ),
			true
		);
		$polylang = new Polylang_Integration( new Post_Type_Service(), $exists );

		self::assertFalse( $polylang->is_active() );
		self::assertSame(
			array( 'post' => 'post' ),
			$polylang->register_translatable_post_type(
				array(
					'post'          => 'post',
					'pwts_template' => 'pwts_template',
				),
				false
			)
		);
	}

	public function test_provider_selection_uses_polylang_then_neutral_fallback(): void {
		self::assertSame( 'polylang', $this->integration( array( 'pll_get_post_translations' ) )->provider() );
		self::assertSame( 'none', $this->integration( array() )->provider() );
	}

	public function test_linked_integrated_and_off_modes_are_explicit(): void {
		$calls       = array();
		$integration = $this->integration(
			array( 'pwmlang_get_post_translations', 'pwmlang_get_post_type_mode' ),
			static function ( string $function_name, array $arguments ) use ( &$calls ): mixed {
				$calls[] = array( $function_name, $arguments );

				return array(
					'pwts_template' => 'linked',
					'post'          => 'integrated',
				)[ $arguments[0] ] ?? 'off';
			}
		);

		self::assertSame( 'linked', $integration->content_mode( 'pwts_template' ) );
		self::assertSame( 'integrated', $integration->content_mode( 'post' ) );
		self::assertSame( 'off', $integration->content_mode( 'page' ) );
		self::assertSame( 'pwmlang_get_post_type_mode', $calls[0][0] );
	}

	public function test_authorized_all_language_scope_and_denied_fallback_are_distinct(): void {
		$authorized = $this->integration(
			array( 'pwmlang_get_post_translations', 'pwmlang_with_all_languages' ),
			static function ( string $function_name, array $arguments ): mixed {
				if ( 'pwmlang_with_all_languages' === $function_name ) {
					return $arguments[0]();
				}

				return 'linked';
			}
		);

		self::assertSame( 'authorized', $authorized->with_all_languages( static fn(): string => 'authorized' ) );

		$denied = $this->integration(
			array( 'pwmlang_get_post_translations', 'pwmlang_with_all_languages' ),
			static function ( string $function_name, array $arguments ): mixed {
				unset( $arguments );

				return 'pwmlang_with_all_languages' === $function_name ? null : 'linked';
			}
		);

		self::assertSame( 'normal-scope', $denied->with_all_languages( static fn(): string => 'normal-scope' ) );
	}

	public function test_assignment_and_default_fields_use_documented_linked_storage_contract(): void {
		$integration = $this->integration( array( 'pwmlang_get_post_translations' ) );
		$fields      = $integration->register_post_fields( array(), 'pwts_template' );

		self::assertSame( '_pwts_assigned_post_types', $fields['pwts_assigned_post_types']['meta_key'] );
		self::assertSame( '_pwts_default_post_types', $fields['pwts_default_post_types']['meta_key'] );
		self::assertTrue( $fields['pwts_assigned_post_types']['copy'] );
		self::assertTrue( $fields['pwts_assigned_post_types']['link'] );
		self::assertTrue( $fields['pwts_default_post_types']['copy'] );
		self::assertTrue( $fields['pwts_default_post_types']['link'] );
		self::assertSame( array(), $integration->register_post_fields( array(), 'post' ) );
	}

	public function test_polylang_integration_uses_injected_function_wrappers_consistently(): void {
		$calls     = array();
		$available = array(
			'pll_get_post_translations',
			'pll_get_post_language',
			'pll_current_language',
			'pll_get_post',
		);
		$exists    = static fn( string $function_name ): bool => in_array( $function_name, $available, true );
		$caller    = static function ( string $function_name, array $arguments ) use ( &$calls ): mixed {
			$calls[] = array( $function_name, $arguments );

			return match ( $function_name ) {
				'pll_get_post_translations' => array(
					'en' => 10,
					'de' => 20,
				),
				'pll_get_post_language'     => 99 === ( $arguments[0] ?? 0 ) ? 'fr' : '',
				'pll_current_language'      => 'de',
				'pll_get_post'              => match ( $arguments[1] ?? '' ) {
					'de'    => 31,
					'fr'    => 32,
					default => 0,
				},
				default                     => null,
			};
		};

		$polylang = new Polylang_Integration( new Post_Type_Service(), $exists, $caller );

		self::assertTrue( $polylang->is_active() );
		self::assertSame( array( 10, 20 ), $polylang->get_template_translation_ids( 10 ) );
		self::assertSame( 31, $polylang->get_target_for_current_language( 30 ) );
		self::assertSame( 32, $polylang->get_target_for_current_language( 30, 99 ) );
		self::assertSame(
			array(
				array( 'pll_get_post_translations', array( 10 ) ),
				array( 'pll_current_language', array( 'slug' ) ),
				array( 'pll_get_post', array( 30, 'de' ) ),
				array( 'pll_get_post_language', array( 99, 'slug' ) ),
				array( 'pll_get_post', array( 30, 'fr' ) ),
			),
			$calls
		);
	}

	/**
	 * @param array<int, string> $available_functions Available optional functions.
	 * @param callable|null      $caller              Optional function caller.
	 */
	private function integration( array $available_functions, ?callable $caller = null ): Multilingual_Integration {
		$exists = static fn( string $function_name ): bool => in_array( $function_name, $available_functions, true );

		return new Multilingual_Integration(
			new Polylang_Integration( new Post_Type_Service() ),
			$exists,
			$caller
		);
	}
}
}
