/**
 * PressWOW Teaser System frontend E2E tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	TEMPLATE_REST_BASE,
	attachRuntimeGuards,
	createTemplate,
	resetSite,
	uploadPng,
} = require( './helpers' );

test.describe( 'PressWOW Teaser System frontend rendering', () => {
	let guards;

	test.beforeEach( async ( { page, requestUtils } ) => {
		guards = attachRuntimeGuards( page );
		await resetSite( requestUtils );
	} );

	test.afterEach( async () => {
		guards.assertClean();
	} );

	test( 'renders explicit template placeholders and whole-clickable link', async ( {
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Teaser Target',
			excerpt: 'Short teaser summary.',
		} );
		const template = await createTemplate( requestUtils, {
			title: 'E2E Frontend Template',
			content:
				'<!-- wp:paragraph --><p>Featured: %title%</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>%excerpt%</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>%link%</p><!-- /wp:paragraph -->',
		} );
		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Teaser Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":${ template.id }} /-->`,
		} );

		await page.goto( landingPage.link );

		const teaser = page.locator( '[data-pwts-teaser]' );
		await expect( teaser ).toBeVisible();
		await expect( teaser ).toHaveAttribute(
			'data-pwts-post-id',
			String( selectedPost.id )
		);
		await expect( teaser ).toHaveAttribute(
			'data-pwts-template-id',
			String( template.id )
		);
		await expect( teaser.locator( 'a.pwts-teaser__link' ) ).toHaveAttribute(
			'href',
			selectedPost.link
		);
		await expect( teaser ).toContainText( 'Featured: E2E Teaser Target' );
		await expect( teaser ).toContainText( 'Short teaser summary.' );
		await expect( teaser ).toContainText( selectedPost.link );
	} );

	test( 'resolves the default template when templateId is 0 and omits whole-clickable wrapper when disabled', async ( {
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Default Template Target',
		} );
		const template = await createTemplate( requestUtils, {
			title: 'E2E Frontend Default Template',
			content:
				'<!-- wp:paragraph --><p>Default frontend template: %title%</p><!-- /wp:paragraph -->',
			meta: { _pwts_whole_clickable: false },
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
		await expect( teaser.locator( 'a.pwts-teaser__link' ) ).toHaveCount( 0 );
	} );

	test( 'renders draft templates, skips trashed templates, and hides non-public targets from anonymous visitors', async ( {
		browser,
		requestUtils,
	} ) => {
		const publicPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Anonymous Visible Target',
		} );
		const privatePost = await requestUtils.createPost( {
			status: 'private',
			title: 'E2E Anonymous Secret Private',
		} );
		const draftPost = await requestUtils.createPost( {
			status: 'draft',
			title: 'E2E Anonymous Secret Draft',
		} );
		const selectedPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Trashed Template Target',
			content: '',
		} );
		const draftTemplate = await createTemplate( requestUtils, {
			status: 'draft',
			title: 'E2E Draft Frontend Template',
			content:
				'<!-- wp:paragraph --><p>Draft status template: %title%</p><!-- /wp:paragraph -->',
			meta: { _pwts_whole_clickable: false },
		} );
		const trashTemplate = await createTemplate( requestUtils, {
			title: 'E2E Trashed Frontend Template',
			content:
				'<!-- wp:paragraph --><p>Trash status template: %title%</p><!-- /wp:paragraph -->',
			meta: {
				_pwts_assigned_post_types: [ 'page' ],
				_pwts_default_post_types: [ 'page' ],
				_pwts_whole_clickable: false,
			},
		} );
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ trashTemplate.id }`,
		} );
		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Anonymous Frontend Page',
			content: [
				`<!-- wp:pwts/teaser {"postId":${ publicPost.id },"templateId":${ draftTemplate.id }} /-->`,
				`<!-- wp:pwts/teaser {"postId":${ privatePost.id },"templateId":${ draftTemplate.id }} /-->`,
				`<!-- wp:pwts/teaser {"postId":${ draftPost.id },"templateId":${ draftTemplate.id }} /-->`,
				`<!-- wp:pwts/teaser {"postId":999999,"templateId":${ draftTemplate.id }} /-->`,
				`<!-- wp:pwts/teaser {"postId":${ selectedPage.id },"templateId":${ trashTemplate.id }} /-->`,
			].join( '\n\n' ),
		} );

		const anonContext = await browser.newContext( {
			storageState: { cookies: [], origins: [] },
		} );
		const anonPage = await anonContext.newPage();
		const anonGuards = attachRuntimeGuards( anonPage );

		try {
			await anonPage.goto( landingPage.link );

			const teasers = anonPage.locator( '[data-pwts-teaser]' );
			await expect( teasers ).toHaveCount( 1 );
			await expect( teasers.first() ).toHaveAttribute(
				'data-pwts-template-id',
				String( draftTemplate.id )
			);
			await expect( teasers.first() ).toContainText(
				'Draft status template: E2E Anonymous Visible Target'
			);
			await expect(
				anonPage.locator( '.pwts-teaser-notice' )
			).toHaveCount( 0 );
			await expect( anonPage.locator( 'body' ) ).not.toContainText(
				'E2E Anonymous Secret'
			);
			await expect(
				anonPage.locator(
					'style#pwts-teaser-style-inline-css, link[href*="blocks/teaser/teaser.css"]'
				)
			).toHaveCount( 1 );
			const focusRadius = await teasers
				.first()
				.evaluate( ( el ) =>
					getComputedStyle( el )
						.getPropertyValue( '--pwts-focus-radius' )
						.trim()
				);
			expect( focusRadius ).toBe( '4px' );
			anonGuards.assertClean();
		} finally {
			await anonContext.close();
		}
	} );

	test( 'renders a post image override attachment instead of the featured image', async ( {
		page,
		requestUtils,
	} ) => {
		const originalImage = await uploadPng(
			requestUtils,
			'pwts-original.png'
		);
		const overrideImage = await uploadPng(
			requestUtils,
			'pwts-override.png'
		);
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Image Override Target',
			featured_media: originalImage.id,
			meta: { _pwts_image_override_id: overrideImage.id },
		} );
		const template = await createTemplate( requestUtils, {
			title: 'E2E Image Override Template',
			content:
				'<!-- wp:post-featured-image /--><!-- wp:paragraph --><p>Image override: %title%</p><!-- /wp:paragraph -->',
			meta: { _pwts_whole_clickable: false },
		} );
		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Image Override Landing Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":${ template.id }} /-->`,
		} );

		await page.goto( landingPage.link );

		await expect( page.locator( '[data-pwts-teaser] img' ) ).toHaveAttribute(
			'src',
			overrideImage.source_url
		);
	} );
} );
