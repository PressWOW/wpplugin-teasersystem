/**
 * PressWOW Teaser System Polylang E2E tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const TEMPLATE_REST_BASE = 'pwts_template';
const POLYLANG_PLUGIN = 'polylang/polylang.php';

const LANGUAGES = [
	{
		slug: 'en',
		locale: 'en_US',
		name: 'English',
		flag_code: 'us',
	},
	{
		slug: 'de',
		locale: 'de_DE',
		name: 'Deutsch',
		flag_code: 'de',
	},
];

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

async function deleteTemplates( requestUtils ) {
	const templates = await requestUtils.rest( {
		path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
		params: {
			context: 'edit',
			lang: '',
			per_page: 100,
			status: 'publish,future,draft,pending,private,trash',
		},
	} );

	await Promise.all(
		templates.map( ( template ) =>
			requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ template.id }`,
				params: { force: true },
			} )
		)
	);
}

async function ensurePolylangLanguages( requestUtils ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwts-test/v1/polylang/languages',
		data: { languages: LANGUAGES },
	} );
}

async function setPolylangTranslations( requestUtils, translations ) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwts-test/v1/polylang/translations',
		data: { translations },
	} );
}

async function createTemplate( requestUtils, title, marker, meta = {} ) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
		data: {
			status: 'publish',
			title,
			content: `<!-- wp:paragraph --><p>${ marker }: %title%</p><!-- /wp:paragraph -->`,
			meta: {
				_pwts_assigned_post_types: [],
				_pwts_default_post_types: [],
				_pwts_whole_clickable: false,
				...meta,
			},
		},
	} );
}

test.describe( 'PressWOW Teaser System Polylang workflows', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activatePluginFile(
			requestUtils,
			POLYLANG_PLUGIN
		);
		await activatePluginFile(
			requestUtils,
			'presswow-teasersystem/presswow-teasersystem.php'
		);
		await ensurePolylangLanguages( requestUtils );
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllPosts();
		await deleteTemplates( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deactivatePluginFile( requestUtils, POLYLANG_PLUGIN );
		await expectPluginStatus( requestUtils, POLYLANG_PLUGIN, 'inactive' );
	} );

	test( 'uses translated teaser templates and rewrites wrong-language block IDs in the editor', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Polylang German Target',
			excerpt: 'German target excerpt.',
		} );
		const englishTemplate = await createTemplate(
			requestUtils,
			'E2E English Teaser Template',
			'English template',
			{
				_pwts_assigned_post_types: [ 'post' ],
				_pwts_default_post_types: [ 'post' ],
			}
		);
		const germanTemplate = await createTemplate(
			requestUtils,
			'E2E German Teaser Template',
			'German template'
		);

		await setPolylangTranslations( requestUtils, {
			de: selectedPost.id,
		} );
		await setPolylangTranslations( requestUtils, {
			en: englishTemplate.id,
			de: germanTemplate.id,
		} );

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ englishTemplate.id }`,
			data: {
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [ 'post' ],
				},
			},
		} );

		const syncedGermanTemplate = await requestUtils.rest( {
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ germanTemplate.id }`,
			params: { context: 'edit' },
		} );

		expect( syncedGermanTemplate.meta._pwts_assigned_post_types ).toContain(
			'post'
		);
		expect( syncedGermanTemplate.meta._pwts_default_post_types ).toContain(
			'post'
		);

		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Polylang Teaser Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":${ englishTemplate.id }} /-->`,
		} );

		await page.goto( landingPage.link );

		const frontendTeaser = page.locator( '[data-pwts-teaser]' );
		await expect( frontendTeaser ).toBeVisible();
		await expect( frontendTeaser ).toHaveAttribute(
			'data-pwts-template-id',
			String( germanTemplate.id )
		);
		await expect( frontendTeaser ).toContainText(
			'German template: E2E Polylang German Target'
		);

		await admin.editPost( landingPage.id );

		await expect(
			editor.canvas.locator( '[data-pwts-teaser]' )
		).toContainText( 'German template: E2E Polylang German Target' );

		await page.waitForFunction(
			( translatedTemplateId ) =>
				window.wp.data
					.select( 'core/block-editor' )
					.getBlocks()
					.some(
						( block ) =>
							block.name === 'pwts/teaser' &&
							block.attributes.templateId === translatedTemplateId
					),
			germanTemplate.id
		);

		await expect.poll( () => editor.getEditedPostContent() ).toContain(
			`"templateId":${ germanTemplate.id }`
		);
	} );

	test( 'translates type defaults and post-level default template IDs', async ( {
		page,
		requestUtils,
	} ) => {
		const typeDefaultPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Polylang Type Default Target',
		} );
		const postDefaultPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Polylang Post Default Target',
		} );
		const englishTypeDefault = await createTemplate(
			requestUtils,
			'E2E English Type Default Template',
			'English type default',
			{
				_pwts_assigned_post_types: [ 'post' ],
				_pwts_default_post_types: [ 'post' ],
			}
		);
		const germanTypeDefault = await createTemplate(
			requestUtils,
			'E2E German Type Default Template',
			'German type default'
		);
		const englishPostDefault = await createTemplate(
			requestUtils,
			'E2E English Post Default Template',
			'English post default',
			{
				_pwts_assigned_post_types: [ 'post' ],
			}
		);
		const germanPostDefault = await createTemplate(
			requestUtils,
			'E2E German Post Default Template',
			'German post default'
		);

		await setPolylangTranslations( requestUtils, {
			de: typeDefaultPost.id,
		} );
		await setPolylangTranslations( requestUtils, {
			de: postDefaultPost.id,
		} );
		await setPolylangTranslations( requestUtils, {
			en: englishTypeDefault.id,
			de: germanTypeDefault.id,
		} );
		await setPolylangTranslations( requestUtils, {
			en: englishPostDefault.id,
			de: germanPostDefault.id,
		} );

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ englishTypeDefault.id }`,
			data: {
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [ 'post' ],
				},
			},
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ englishPostDefault.id }`,
			data: {
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
				},
			},
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/posts/${ postDefaultPost.id }`,
			data: {
				meta: {
					_pwts_default_template_id: englishPostDefault.id,
				},
			},
		} );

		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Polylang Default Template Page',
			content: [
				`<!-- wp:pwts/teaser {"postId":${ typeDefaultPost.id },"templateId":0} /-->`,
				`<!-- wp:pwts/teaser {"postId":${ postDefaultPost.id },"templateId":0} /-->`,
			].join( '\n\n' ),
		} );

		await page.goto( landingPage.link );

		const teasers = page.locator( '[data-pwts-teaser]' );
		await expect( teasers ).toHaveCount( 2 );
		await expect( teasers.nth( 0 ) ).toHaveAttribute(
			'data-pwts-template-id',
			String( germanTypeDefault.id )
		);
		await expect( teasers.nth( 0 ) ).toContainText(
			'German type default: E2E Polylang Type Default Target'
		);
		await expect( teasers.nth( 1 ) ).toHaveAttribute(
			'data-pwts-template-id',
			String( germanPostDefault.id )
		);
		await expect( teasers.nth( 1 ) ).toContainText(
			'German post default: E2E Polylang Post Default Target'
		);
	} );

	test( 'links the teaser to the current-language translation of the target', async ( {
		page,
		requestUtils,
	} ) => {
		const englishTarget = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Polylang English Link Target',
		} );
		const germanTarget = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Polylang German Link Target',
		} );
		const template = await createTemplate(
			requestUtils,
			'E2E Link Template',
			'Link template',
			{
				_pwts_assigned_post_types: [ 'post' ],
				_pwts_default_post_types: [ 'post' ],
				_pwts_whole_clickable: true,
			}
		);

		await setPolylangTranslations( requestUtils, {
			en: englishTarget.id,
			de: germanTarget.id,
		} );

		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Polylang German Landing Page',
			content: `<!-- wp:pwts/teaser {"postId":${ englishTarget.id },"templateId":${ template.id }} /-->`,
		} );

		// Make the landing page German so the frontend current language is `de`.
		await setPolylangTranslations( requestUtils, {
			de: landingPage.id,
		} );

		// Re-fetch links after language assignment, which can add a language prefix.
		const germanLanding = await requestUtils.rest( {
			path: `/wp/v2/pages/${ landingPage.id }`,
		} );
		const germanTargetRecord = await requestUtils.rest( {
			path: `/wp/v2/posts/${ germanTarget.id }`,
		} );

		await page.goto( germanLanding.link );

		const teaserLink = page.locator( 'a.pwts-teaser__link' );
		await expect( teaserLink ).toHaveAttribute(
			'href',
			germanTargetRecord.link
		);
		await expect( teaserLink ).not.toHaveAttribute(
			'href',
			englishTarget.link
		);
	} );

	test( 'falls back to an untranslated assigned template in another language', async ( {
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Polylang Untranslated Target',
		} );
		const englishOnlyTemplate = await createTemplate(
			requestUtils,
			'E2E English Only Template',
			'English only fallback',
			{
				_pwts_assigned_post_types: [ 'post' ],
				_pwts_default_post_types: [ 'post' ],
			}
		);

		await setPolylangTranslations( requestUtils, {
			de: selectedPost.id,
		} );

		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Polylang Untranslated Fallback Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":0} /-->`,
		} );

		await page.goto( landingPage.link );

		const teaser = page.locator( '[data-pwts-teaser]' );
		await expect( teaser ).toHaveAttribute(
			'data-pwts-template-id',
			String( englishOnlyTemplate.id )
		);
		await expect( teaser ).toContainText(
			'English only fallback: E2E Polylang Untranslated Target'
		);
	} );
} );
