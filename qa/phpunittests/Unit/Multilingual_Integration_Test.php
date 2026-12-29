<?php
/**
 * Provider-neutral multilingual unit tests.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

/**
 * Isolated per-test processes keep global provider stubs from leaking across tests.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class Multilingual_Integration_Test extends TestCase {
	private function load_provider_stubs(): void {
		require_once dirname( __DIR__ ) . '/stubs-pwmlang.php';
	}

	public function test_neutral_fallback_when_provider_is_unavailable(): void {
		$integration = new Multilingual_Integration();

		self::assertSame( 'none', $integration->provider() );
		self::assertSame( 'off', $integration->content_mode( Teaser_Template_Post_Type::POST_TYPE ) );
		self::assertSame( 'direct', $integration->with_all_languages( static fn(): string => 'direct' ) );
		self::assertSame( array( 42 ), $integration->get_template_translation_ids( 42 ) );
		self::assertSame( array(), $integration->get_template_translation_ids( 0 ) );
		self::assertSame( 42, $integration->get_template_for_post_language( 42, 7 ) );
		self::assertSame( 7, $integration->get_target_for_current_language( 7, 9 ) );
	}

	public function test_provider_detection_and_explicit_content_modes(): void {
		$this->load_provider_stubs();
		$GLOBALS['pwts_test_pwmlang_modes'] = array(
			Teaser_Template_Post_Type::POST_TYPE => 'linked',
			'post'                               => 'integrated',
			'page'                               => 'unexpected',
		);

		$integration = new Multilingual_Integration();

		self::assertSame( 'presswow-multilanguage', $integration->provider() );
		self::assertSame( 'linked', $integration->content_mode( Teaser_Template_Post_Type::POST_TYPE ) );
		self::assertSame( 'integrated', $integration->content_mode( 'post' ) );
		self::assertSame( 'off', $integration->content_mode( 'page' ) );
		self::assertSame( 'off', $integration->content_mode( 'unconfigured' ) );
	}

	public function test_all_language_scope_runs_authorized_and_falls_back_when_denied(): void {
		$this->load_provider_stubs();
		$integration = new Multilingual_Integration();

		$GLOBALS['pwts_test_pwmlang_all_allowed'] = true;
		self::assertSame( 'authorized', $integration->with_all_languages( static fn(): string => 'authorized' ) );

		$GLOBALS['pwts_test_pwmlang_all_allowed'] = false;
		self::assertSame( 'normal-scope', $integration->with_all_languages( static fn(): string => 'normal-scope' ) );
	}

	public function test_register_post_fields_exposes_linked_template_meta_contract(): void {
		$integration = new Multilingual_Integration();
		$existing    = array( 'core' => array( 'key' => 'core' ) );
		$fields      = $integration->register_post_fields( $existing, Teaser_Template_Post_Type::POST_TYPE );

		self::assertArrayHasKey( 'core', $fields );
		self::assertSame( $existing, $integration->register_post_fields( $existing, 'post' ) );

		foreach (
			array(
				'pwts_assigned_post_types' => Meta_Keys::ASSIGNED_POST_TYPES,
				'pwts_default_post_types'  => Meta_Keys::DEFAULT_POST_TYPES,
			) as $field_key => $meta_key
		) {
			self::assertSame( $meta_key, $fields[ $field_key ]['meta_key'] );
			self::assertTrue( $fields[ $field_key ]['copy'] );
			self::assertTrue( $fields[ $field_key ]['link'] );
			self::assertTrue( $fields[ $field_key ]['validator']( array( 'post' ) ) );
			self::assertFalse( $fields[ $field_key ]['validator']( 'post' ) );
		}
	}
}
