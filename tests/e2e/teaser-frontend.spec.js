/**
 * PressWOW Teaser System frontend E2E tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const POLYLANG_PLUGIN = 'polylang/polylang.php';

async function activatePluginFile( requestUtils, plugin ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwts-test/v1/plugins/activate',
		data: { plugin },
	} );
}

async function deactivatePluginFile( requestUtils, plugin ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwts-test/v1/plugins/deactivate',
		data: { plugin },
	} );
}

async function expectPluginStatus( requestUtils, plugin, status ) {
	const response = await requestUtils.rest( {
		path: '/pwts-test/v1/plugins/status',
		params: { plugin },
	} );

	expect( response.status ).toBe( status );
}

test.describe( 'PressWOW Teaser System frontend rendering', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deactivatePluginFile( requestUtils, POLYLANG_PLUGIN );
		await expectPluginStatus( requestUtils, POLYLANG_PLUGIN, 'inactive' );
		await activatePluginFile(
			requestUtils,
			'presswow-teasersystem/presswow-teasersystem.php'
		);
		await requestUtils.deleteAllPages();

		const templates = await requestUtils.rest( {
			path: '/wp/v2/pwts_template',
			params: {
				context: 'edit',
				per_page: 100,
				status: 'publish,future,draft,pending,private,trash',
			},
		} );

		await Promise.all(
			templates.map( ( template ) =>
				requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/pwts_template/${ template.id }`,
					params: { force: true },
				} )
			)
		);
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deactivatePluginFile( requestUtils, POLYLANG_PLUGIN );
		await expectPluginStatus( requestUtils, POLYLANG_PLUGIN, 'inactive' );
	} );

	test( 'renders a selected post through an assigned template on the frontend', async ( {
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Teaser Target',
			excerpt: 'Short teaser summary.',
		} );

		const template = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwts_template',
			data: {
				status: 'publish',
				title: 'E2E Frontend Template',
				content:
					'<!-- wp:paragraph --><p>Featured: %title%</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>%excerpt%</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>%link%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [ 'post' ],
					_pwts_whole_clickable: true,
				},
			},
		} );

		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Teaser Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":${ template.id }} /-->`,
		} );

		await page.goto( landingPage.link );

		const teaser = page.locator( '[data-pwts-teaser]' );
		await expect( teaser ).toBeVisible();
		await expect( teaser ).toHaveAttribute( 'data-pwts-post-id', String( selectedPost.id ) );
		await expect( teaser ).toHaveAttribute( 'data-pwts-template-id', String( template.id ) );
		await expect( teaser.getByRole( 'link' ) ).toHaveAttribute( 'href', selectedPost.link );
		await expect( teaser ).toContainText( 'Featured: E2E Teaser Target' );
		await expect( teaser ).toContainText( 'Short teaser summary.' );
		await expect( teaser ).toContainText( selectedPost.link );
	} );

	test( 'resolves the default template when a block stores template ID zero', async ( {
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Default Template Target',
			excerpt: 'Default template excerpt.',
		} );
		const template = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwts_template',
			data: {
				status: 'publish',
				title: 'E2E Frontend Default Template',
				content:
					'<!-- wp:paragraph --><p>Default frontend template: %title%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [ 'post' ],
					_pwts_whole_clickable: false,
				},
			},
		} );
		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Default Template Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":0} /-->`,
		} );

		await page.goto( landingPage.link );

		const teaser = page.locator( '[data-pwts-teaser]' );
		await expect( teaser ).toHaveAttribute(
			'data-pwts-template-id',
			String( template.id )
		);
		await expect( teaser ).toContainText(
			'Default frontend template: E2E Default Template Target'
		);
	} );

	test( 'uses draft templates and skips trashed templates on the frontend', async ( {
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Draft Template Target',
		} );
		const selectedPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Trashed Template Target',
			content: '',
		} );
		const draftTemplate = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwts_template',
			data: {
				status: 'draft',
				title: 'E2E Draft Frontend Template',
				content:
					'<!-- wp:paragraph --><p>Draft status template: %title%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [ 'post' ],
					_pwts_whole_clickable: false,
				},
			},
		} );
		const trashTemplate = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pwts_template',
			data: {
				status: 'publish',
				title: 'E2E Trashed Frontend Template',
				content:
					'<!-- wp:paragraph --><p>Trash status template: %title%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'page' ],
					_pwts_default_post_types: [ 'page' ],
					_pwts_whole_clickable: false,
				},
			},
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/pwts_template/${ trashTemplate.id }`,
		} );
		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Template Status Page',
			content: [
				`<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":${ draftTemplate.id }} /-->`,
				`<!-- wp:pwts/teaser {"postId":${ selectedPage.id },"templateId":${ trashTemplate.id }} /-->`,
			].join( '\n\n' ),
		} );

		await page.goto( landingPage.link );

		const teasers = page.locator( '[data-pwts-teaser]' );
		await expect( teasers ).toHaveCount( 1 );
		await expect( teasers.first() ).toHaveAttribute(
			'data-pwts-template-id',
			String( draftTemplate.id )
		);
		await expect( teasers.first() ).toContainText(
			'Draft status template: E2E Draft Template Target'
		);
		await expect( page.getByText( 'Trash status template:' ) ).toHaveCount( 0 );
	} );
} );
