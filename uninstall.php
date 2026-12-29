<?php
/**
 * Uninstall handler for PressWOW Teaser System.
 *
 * @package PressWOW\TeaserSystem
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$pwts_uninstall_site = static function (): void {
	$statuses   = array_keys( get_post_stati() );
	$batch_size = 100;

	do {
		$ids     = get_posts(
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
		$count   = count( $ids );
		$deleted = 0;
		foreach ( $ids as $item ) {
			$id = $item instanceof WP_Post ? (int) $item->ID : ( is_scalar( $item ) ? absint( $item ) : 0 );
			if ( $id > 0 && ! in_array( wp_delete_post( $id, true ), array( false, null ), true ) ) {
				++$deleted;
			}
		}
	} while ( $count === $batch_size && $deleted > 0 );

	foreach ( array( '_pwts_assigned_post_types', '_pwts_default_post_types', '_pwts_whole_clickable', '_pwts_default_template_id', '_pwts_title_override', '_pwts_excerpt_override', '_pwts_image_override_id' ) as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}
};

if ( is_multisite() ) {
	$pwts_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( is_array( $pwts_sites ) ? $pwts_sites : array() as $pwts_site_id ) {
		if ( is_numeric( $pwts_site_id ) ) {
			switch_to_blog( (int) $pwts_site_id );
			$pwts_uninstall_site();
			restore_current_blog();
		}
	}
} else {
	$pwts_uninstall_site();
}
