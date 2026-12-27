<?php
/**
 * Uninstall handler for PressWOW Teaser System.
 *
 * Removes teaser template posts and plugin post metadata across single-site and
 * Multisite installations when deleted through WordPress.
 *
 * @package PressWOW\TeaserSystem
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$pwts_uninstall_site = static function (): void {
	$statuses   = array_keys( get_post_stati() );
	$meta_keys  = array(
		'_pwts_assigned_post_types',
		'_pwts_default_post_types',
		'_pwts_whole_clickable',
		'_pwts_default_template_id',
		'_pwts_title_override',
		'_pwts_excerpt_override',
		'_pwts_image_override_id',
	);
	$batch_size = 100;

	do {
		$template_ids = get_posts(
			array(
				'post_type'              => 'pwts_template',
				'post_status'            => $statuses,
				'posts_per_page'         => $batch_size,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$batch_count      = count( $template_ids );
		$deleted_in_batch = 0;

		foreach ( $template_ids as $item ) {
			$template_id = $item instanceof WP_Post ? (int) $item->ID : ( is_scalar( $item ) ? absint( $item ) : 0 );
			if ( $template_id <= 0 ) {
				continue;
			}

			$deleted = wp_delete_post( $template_id, true );
			if ( false !== $deleted && null !== $deleted ) {
				++$deleted_in_batch;
			}
		}
	} while ( $batch_size === $batch_count && $deleted_in_batch > 0 );

	foreach ( $meta_keys as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}
};

if ( is_multisite() ) {
	$pwts_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	if ( is_array( $pwts_site_ids ) ) {
		foreach ( $pwts_site_ids as $pwts_site_id ) {
			if ( ! is_numeric( $pwts_site_id ) ) {
				continue;
			}

			switch_to_blog( (int) $pwts_site_id );
			$pwts_uninstall_site();
			restore_current_blog();
		}
	}
} else {
	$pwts_uninstall_site();
}
