<?php
/**
 * PressWOW Multi-Language compatibility tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Tests\Integration;

use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Integrations\Polylang_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\Plugin;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Post_Type_Service;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;
use PressWOW\TeaserSystem\Services\Template_Service;

final class MultilingualIntegrationTest extends \WP_UnitTestCase {
	public function test_linked_mode_resolves_template_and_target_and_returns_translation_ids(): void {
		$english_target   = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$german_target    = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$english_template = $this->create_template( 'English template' );
		$german_template  = $this->create_template( 'German template' );

		$integration = $this->integration(
			array(
				'modes'        => array(
					'post'                               => 'linked',
					Teaser_Template_Post_Type::POST_TYPE => 'linked',
				),
				'languages'    => array( $english_target => 'en' ),
				'current'      => 'de',
				'translations' => array(
					$english_target   => array(
						'en' => $english_target,
						'de' => $german_target,
					),
					$english_template => array(
						'en' => $english_template,
						'de' => $german_template,
					),
				),
			)
		);

		self::assertSame( $german_target, $integration->get_target_for_current_language( $english_target ) );
		self::assertSame( $english_template, $integration->get_template_for_post_language( $english_template, $english_target ) );

		// The selected target language takes precedence over current request language.
		$german_context = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$integration    = $this->integration(
			array(
				'modes'        => array(
					'post'                               => 'linked',
					Teaser_Template_Post_Type::POST_TYPE => 'linked',
				),
				'languages'    => array(
					$german_context => 'de',
					$english_target => 'de',
				),
				'current'      => 'en',
				'translations' => array(
					$english_target   => array(
						'en' => $english_target,
						'de' => $german_target,
					),
					$english_template => array(
						'en' => $english_template,
						'de' => $german_template,
					),
				),
			)
		);

		self::assertSame( $german_target, $integration->get_target_for_current_language( $english_target, $german_context ) );
		self::assertSame( $german_template, $integration->get_template_for_post_language( $english_template, $english_target ) );
		self::assertEqualSets(
			array( $english_template, $german_template ),
			$integration->get_template_translation_ids( $english_template )
		);
	}

	public function test_integrated_and_off_modes_keep_same_template_and_target_without_groups(): void {
		$target      = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$template_id = $this->create_template( 'Single record template' );

		foreach ( array( 'integrated', 'off' ) as $mode ) {
			$integration = $this->integration(
				array(
					'modes'   => array(
						'post' => $mode,
						Teaser_Template_Post_Type::POST_TYPE => $mode,
					),
					'current' => 'de',
				)
			);

			self::assertSame( $target, $integration->get_target_for_current_language( $target ) );
			self::assertSame( $template_id, $integration->get_template_for_post_language( $template_id, $target ) );
			self::assertSame( array( $template_id ), $integration->get_template_translation_ids( $template_id ) );
		}
	}

	public function test_registered_fields_validate_arrays_and_leave_other_post_types_unchanged(): void {
		$integration = $this->integration( array() );
		$existing    = array( 'core' => array( 'key' => 'core' ) );
		$fields      = $integration->register_post_fields( $existing, Teaser_Template_Post_Type::POST_TYPE );

		self::assertArrayHasKey( 'core', $fields );
		self::assertTrue( $fields['pwts_assigned_post_types']['validator']( array( 'post' ) ) );
		self::assertFalse( $fields['pwts_assigned_post_types']['validator']( 'post' ) );
		self::assertSame( $existing, $integration->register_post_fields( $existing, 'post' ) );
		self::assertSame( Meta_Keys::DEFAULT_POST_TYPES, $fields['pwts_default_post_types']['meta_key'] );
	}

	public function test_polylang_search_uses_the_all_language_query_argument(): void {
		$exists      = static fn( string $function_name ): bool => str_starts_with( $function_name, 'pll_' );
		$polylang    = new Polylang_Integration( new Post_Type_Service(), $exists );
		$integration = new Multilingual_Integration( $polylang, $exists );
		$query_args  = $this->capture_search_query_args( $integration );

		self::assertArrayHasKey( 'lang', $query_args );
		self::assertSame( '', $query_args['lang'] );
	}

	public function test_presswow_search_uses_authorized_all_language_scope(): void {
		$scope_calls = 0;
		$integration = $this->presswow_query_integration(
			static function ( callable $callback ) use ( &$scope_calls ): mixed {
				++$scope_calls;

				return $callback();
			}
		);
		$query_args  = $this->capture_search_query_args( $integration );

		self::assertSame( 1, $scope_calls );
		self::assertArrayNotHasKey( 'lang', $query_args );
		self::assertArrayNotHasKey( 'language', $query_args );
	}

	public function test_presswow_search_falls_back_to_normal_scope_when_all_language_scope_is_denied(): void {
		$scope_calls = 0;
		$integration = $this->presswow_query_integration(
			static function ( callable $callback ) use ( &$scope_calls ): mixed {
				unset( $callback );
				++$scope_calls;

				return null;
			}
		);
		$query_args  = $this->capture_search_query_args( $integration );

		self::assertSame( 1, $scope_calls );
		self::assertArrayNotHasKey( 'lang', $query_args );
		self::assertArrayNotHasKey( 'language', $query_args );
	}

	/** @param array<string, mixed> $state Provider state. */
	private function integration( array $state ): Multilingual_Integration {
		$functions = array(
			'pwmlang_get_post_translations',
			'pwmlang_get_post_translation',
			'pwmlang_get_post_language',
			'pwmlang_get_current_language',
			'pwmlang_get_post_type_mode',
		);
		$exists    = static fn( string $function_name ): bool => in_array( $function_name, $functions, true );
		$caller    = static function ( string $function_name, array $arguments ) use ( $state ): mixed {
			return match ( $function_name ) {
				'pwmlang_get_post_type_mode'    => $state['modes'][ $arguments[0] ] ?? 'off',
				'pwmlang_get_post_language'     => $state['languages'][ $arguments[0] ] ?? '',
				'pwmlang_get_current_language'  => $state['current'] ?? '',
				'pwmlang_get_post_translation'  => $state['translations'][ $arguments[0] ][ $arguments[1] ] ?? 0,
				'pwmlang_get_post_translations' => $state['translations'][ $arguments[0] ] ?? array(),
				default                         => null,
			};
		};

		return new Multilingual_Integration(
			new Polylang_Integration( new Post_Type_Service() ),
			$exists,
			$caller
		);
	}

	private function presswow_query_integration( callable $all_languages ): Multilingual_Integration {
		$functions = array( 'pwmlang_get_post_translations', 'pwmlang_with_all_languages' );
		$exists    = static fn( string $function_name ): bool => in_array( $function_name, $functions, true );
		$caller    = static function ( string $function_name, array $arguments ) use ( $all_languages ): mixed {
			if ( 'pwmlang_with_all_languages' === $function_name ) {
				return $all_languages( $arguments[0] );
			}

			return array();
		};

		return new Multilingual_Integration(
			new Polylang_Integration( new Post_Type_Service() ),
			$exists,
			$caller
		);
	}

	/** @return array<string, mixed> */
	private function capture_search_query_args( Multilingual_Integration $integration ): array {
		$post_type_service = new Post_Type_Service();
		$template_service  = Plugin::instance()->get_service( 'template_service' );
		$renderer          = Plugin::instance()->get_service( 'teaser_renderer' );

		self::assertInstanceOf( Template_Service::class, $template_service );
		self::assertInstanceOf( Teaser_Renderer::class, $renderer );

		$controller = new Teaser_Controller( $post_type_service, $template_service, $renderer, $integration );
		$query_args = array();
		$capture    = static function ( \WP_Query $query ) use ( &$query_args ): void {
			if ( 20 === $query->get( 'posts_per_page' ) ) {
				$query_args = $query->query;
			}
		};

		add_action( 'pre_get_posts', $capture );
		try {
			$request = new \WP_REST_Request( 'GET', '/pwts/v1/search-posts' );
			$request->set_param( 'search', 'multilingual search' );
			$controller->search_posts( $request );
		} finally {
			remove_action( 'pre_get_posts', $capture );
		}

		self::assertNotEmpty( $query_args );

		return $query_args;
	}

	private function create_template( string $title ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => Teaser_Template_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}
}
