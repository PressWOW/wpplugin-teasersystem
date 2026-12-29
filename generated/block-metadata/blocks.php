<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: block.json manifests under blocks
 * Regenerate with: scripts/generate-metadata-registries
 */

declare( strict_types=1 );

return array(
	'teaser' => array(
		'$schema'      => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion'   => 3,
		'name'         => 'pwts/teaser',
		'title'        => 'Teaser',
		'description'  => 'Render a selected post through an assigned teaser template.',
		'category'     => 'pwts',
		'keywords'     => array(
			'teaser',
			'post',
			'template',
		),
		'textdomain'   => 'presswow-teasersystem',
		'editorScript' => 'file:./index.js',
		'editorStyle'  => 'file:./editor.css',
		'attributes'   => array(
			'postId'     => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'templateId' => array(
				'type'    => 'integer',
				'default' => 0,
			),
		),
		'supports'     => array(
			'anchor' => true,
			'align'  => true,
			'html'   => false,
		),
		'example'      => array(
			'viewportWidth' => 360,
			'attributes'    => array(
				'postId'     => 0,
				'templateId' => 0,
			),
		),
		'style'        => 'file:./teaser.css',
	),
);
