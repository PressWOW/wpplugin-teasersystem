<?php
/**
 * Generated metadata registry tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads canonical plugin-local metadata fixtures.

use PHPUnit\Framework\TestCase;

final class Generated_Registry_Test extends TestCase {

	public function test_block_registry_matches_the_canonical_manifest(): void {
		$root       = dirname( __DIR__, 3 );
		$registry   = require $root . '/generated/block-registry.php';
		$collection = $registry['collections'][0] ?? array();
		$sources    = glob( $root . '/blocks/*/block.json' );
		$sources    = false === $sources ? array() : $sources;
		$metadata   = require $root . '/' . $collection['manifest'];
		$block      = $collection['blocks'][0] ?? array();
		$source     = $root . '/' . $block['source'];
		$canonical  = json_decode( (string) file_get_contents( $source ), true, 512, JSON_THROW_ON_ERROR );

		self::assertSame( 1, $registry['version'] ?? null );
		self::assertSame( 'blocks', $collection['path'] ?? null );
		self::assertSame( $sources, array( $source ) );
		self::assertSame( 'pwts/teaser', $block['name'] ?? null );
		self::assertSame( array( 'shared' ), $block['owners'] ?? null );
		self::assertSame( $canonical, $metadata['teaser'] ?? null );
	}
}
