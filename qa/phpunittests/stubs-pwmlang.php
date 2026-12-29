<?php
/**
 * PressWOW Multi-Language function stubs loaded on demand in isolated unit tests.
 */

declare( strict_types=1 );

if ( ! function_exists( 'pwmlang_get_post_translations' ) ) {
	/** @return array<string, int> */
	function pwmlang_get_post_translations( int $post_id ): array {
		return $GLOBALS['pwts_test_pwmlang_translations'][ $post_id ] ?? array();
	}

	function pwmlang_get_post_translation( int $post_id, string $language ): int {
		return (int) ( $GLOBALS['pwts_test_pwmlang_translations'][ $post_id ][ $language ] ?? 0 );
	}

	function pwmlang_get_post_language( int $post_id ): string {
		return (string) ( $GLOBALS['pwts_test_pwmlang_languages'][ $post_id ] ?? '' );
	}

	function pwmlang_get_current_language(): string {
		return (string) ( $GLOBALS['pwts_test_pwmlang_current'] ?? '' );
	}

	function pwmlang_get_post_type_mode( string $post_type ): string {
		return (string) ( $GLOBALS['pwts_test_pwmlang_modes'][ $post_type ] ?? 'off' );
	}

	function pwmlang_with_all_languages( callable $callback ): mixed {
		return false === ( $GLOBALS['pwts_test_pwmlang_all_allowed'] ?? true ) ? null : $callback();
	}
}
