<?php
/**
 * E2E-only fast reset endpoint for PressWOW Teaser System.
 *
 * @package PressWOW\TeaserSystem\Tests\E2E
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'pwts-test/v1',
			'/reset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function (): \WP_REST_Response {
					global $wpdb;

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- E2E test-only full reset.
					$post_ids = $wpdb->get_col(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'post', 'page', 'attachment', 'pwts_template' )"
					);
					foreach ( (array) $post_ids as $post_id ) {
						wp_delete_post( (int) $post_id, true );
					}

					wp_cache_flush();

					return new \WP_REST_Response( array( 'reset' => true ) );
				},
			)
		);
	}
);
