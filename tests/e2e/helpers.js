/**
 * Shared Playwright helpers and runtime health guards for PressWOW Teaser System E2E tests.
 */

const { expect } = require( '@wordpress/e2e-test-utils-playwright' );

const TEMPLATE_REST_BASE = 'pwts_template';

const TINY_PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
	'base64'
);

function attachRuntimeGuards( page ) {
	const pageErrors = [];
	const consoleErrors = [];
	const failedAssets = [];

	page.on( 'pageerror', ( error ) => pageErrors.push( error.message ) );
	page.on( 'console', ( msg ) => {
		if ( 'error' === msg.type() ) {
			consoleErrors.push( msg.text() );
		}
	} );
	page.on( 'response', ( response ) => {
		const url = response.url();
		const status = response.status();
		const isAsset =
			url.includes( '/presswow-teasersystem/' ) ||
			/\.(?:js|css)(?:\?|$)/.test( url );

		if (
			status >= 500 ||
			( isAsset && status >= 400 ) ||
			( url.includes( '/wp-json/pwts/' ) && status >= 400 )
		) {
			failedAssets.push( `${ status } ${ url }` );
		}
	} );

	return {
		assertClean() {
			expect( pageErrors, 'Unexpected uncaught page errors' ).toEqual(
				[]
			);
			expect( consoleErrors, 'Unexpected console.error calls' ).toEqual(
				[]
			);
			expect(
				failedAssets,
				'Unexpected failed asset or plugin REST error responses'
			).toEqual( [] );
		},
	};
}

async function resetSite( requestUtils ) {
	const response = await requestUtils.rest( {
		method: 'POST',
		path: '/pwts-test/v1/reset',
	} );
	expect( response.reset ).toBe( true );
}

async function createTemplate(
	requestUtils,
	{
		title = 'E2E Template',
		content = '<!-- wp:paragraph --><p>Teaser: %title%</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>%excerpt%</p><!-- /wp:paragraph -->',
		status = 'publish',
		meta = {},
	} = {}
) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
		data: {
			status,
			title,
			content,
			meta: {
				_pwts_assigned_post_types: [ 'post' ],
				_pwts_default_post_types: [ 'post' ],
				_pwts_whole_clickable: true,
				...meta,
			},
		},
	} );
}

async function uploadPng( requestUtils, filename ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/media',
		multipart: {
			file: {
				name: filename,
				mimeType: 'image/png',
				buffer: TINY_PNG,
			},
		},
	} );
}

module.exports = {
	TEMPLATE_REST_BASE,
	attachRuntimeGuards,
	createTemplate,
	resetSite,
	uploadPng,
};
