/**
 * PressWOW Teaser System editor E2E tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const TEMPLATE_REST_BASE = 'pwts_template';
const POLYLANG_PLUGIN = 'polylang/polylang.php';

const TINY_PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
	'base64'
);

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

async function createAssignedTemplate(
	requestUtils,
	title = 'E2E Assigned Template',
	content = 'Editor block: %title%',
	meta = {}
) {
	return requestUtils.rest( {
		method: 'POST',
		path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
		data: {
			status: 'publish',
			title,
			content: `<!-- wp:paragraph --><p>${ content }</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>%excerpt%</p><!-- /wp:paragraph -->`,
			meta: {
				_pwts_assigned_post_types: [ 'post' ],
				_pwts_default_post_types: [ 'post' ],
				_pwts_whole_clickable: true,
				...meta,
			},
		},
	} );
}

async function chooseLinkedPostFromToolbar( page, editor, title ) {
	await editor.clickBlockToolbarButton( 'Select linked post' );
	await page.getByPlaceholder( 'Search for a post to tease…' ).fill( title );
	await page.getByText( title ).last().click();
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

test.describe( 'PressWOW Teaser System editor workflows', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deactivatePluginFile( requestUtils, POLYLANG_PLUGIN );
		await expectPluginStatus( requestUtils, POLYLANG_PLUGIN, 'inactive' );
		await activatePluginFile(
			requestUtils,
			'presswow-teasersystem/presswow-teasersystem.php'
		);
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllMedia();
		await deleteTemplates( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deactivatePluginFile( requestUtils, POLYLANG_PLUGIN );
		await expectPluginStatus( requestUtils, POLYLANG_PLUGIN, 'inactive' );
	} );

	test( 'persists teaser template assignments from the template document panel', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( {
			postType: TEMPLATE_REST_BASE,
			title: 'E2E Template Panel Persistence',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await expect( page.locator( '[data-type="pwts/teaser"]' ) ).toHaveCount(
			0
		);
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();

		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'button', { name: 'Teaser', exact: true } ).click();
		await expect(
			page.getByText( 'Assign this template to public post types.' )
		).toBeVisible();

		await page.getByLabel( 'Post' ).nth( 0 ).check();
		await page.getByLabel( 'Post' ).nth( 1 ).check();
		await page.getByLabel( 'Whole teaser clickable' ).check();

		const templateId = await editor.publishPost();

		expect( templateId ).toBeTruthy();

		const template = await requestUtils.rest( {
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ templateId }`,
			params: { context: 'edit' },
		} );

		expect( template.meta._pwts_assigned_post_types ).toContain( 'post' );
		expect( template.meta._pwts_default_post_types ).toContain( 'post' );
		expect( template.meta._pwts_whole_clickable ).toBe( true );
	} );

	test( 'selects, removes, and reselects a linked post through the block toolbar', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E UI Picker Target',
			excerpt: 'Chosen through the real toolbar picker.',
		} );
		await createAssignedTemplate(
			requestUtils,
			'E2E UI Default Template',
			'Default UI template: %title%'
		);
		const manualTemplate = await createAssignedTemplate(
			requestUtils,
			'E2E UI Manual Template',
			'Manual UI template: %title%',
			{ _pwts_default_post_types: [] }
		);

		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Teaser UI Picker Page',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		await editor.insertBlock( { name: 'pwts/teaser' } );
		await expect( editor.canvas.getByText( 'No post selected.' ) ).toBeVisible();

		await chooseLinkedPostFromToolbar( page, editor, 'E2E UI Picker Target' );
		await expect(
			editor.canvas.locator( '[data-pwts-teaser]' )
		).toContainText( 'Default UI template: E2E UI Picker Target' );

		await editor.clickBlockToolbarButton( 'Remove linked post' );
		await expect( editor.canvas.getByText( 'No post selected.' ) ).toBeVisible();

		await chooseLinkedPostFromToolbar( page, editor, 'E2E UI Picker Target' );
		const manualTemplateOption = page
			.locator( '.components-radio-control__option' )
			.filter( { hasText: 'E2E UI Manual Template' } );
		await manualTemplateOption.locator( 'input[type="radio"]' ).check();

		await expect(
			editor.canvas.locator( '[data-pwts-teaser]' )
		).toContainText( 'Manual UI template: E2E UI Picker Target' );

		await expect.poll( () => editor.getEditedPostContent() ).toContain(
			`"templateId":${ manualTemplate.id }`
		);

		const pageId = await editor.publishPost();
		const landingPage = await requestUtils.rest( {
			path: `/wp/v2/pages/${ pageId }`,
			params: { context: 'edit' },
		} );

		await page.goto( landingPage.link );

		const teaser = page.locator( '[data-pwts-teaser]' );
		await expect( teaser ).toHaveAttribute(
			'data-pwts-post-id',
			String( selectedPost.id )
		);
		await expect( teaser ).toHaveAttribute(
			'data-pwts-template-id',
			String( manualTemplate.id )
		);
		await expect( teaser ).toContainText( 'Manual UI template: E2E UI Picker Target' );
	} );

	test( 'persists post-level teaser overrides and renders the post default template', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await createAssignedTemplate(
			requestUtils,
			'E2E Global Default Template',
			'Global default template: %title%'
		);
		const postDefaultTemplate = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
			data: {
				status: 'publish',
				title: 'E2E Post Default Template',
				content:
					'<!-- wp:paragraph --><p>Post default template: %title% | %excerpt%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [],
					_pwts_whole_clickable: true,
				},
			},
		} );
		const selectedPost = await requestUtils.createPost( {
			status: 'draft',
			title: 'E2E Canonical Override Source',
			excerpt: 'Canonical source excerpt.',
		} );

		await admin.editPost( selectedPost.id );
		await editor.openDocumentSettingsSidebar();
		await page.getByRole( 'button', { name: 'Teaser', exact: true } ).click();
		await page
			.getByLabel( 'Default teaser template' )
			.selectOption( String( postDefaultTemplate.id ) );
		await page.getByLabel( 'Teaser title override' ).fill( 'E2E Override Title' );
		await page
			.getByLabel( 'Teaser excerpt override' )
			.fill( 'E2E override excerpt.' );

		await editor.publishPost();

		const updatedPost = await requestUtils.rest( {
			path: `/wp/v2/posts/${ selectedPost.id }`,
			params: { context: 'edit' },
		} );

		expect( updatedPost.meta._pwts_default_template_id ).toBe(
			postDefaultTemplate.id
		);
		expect( updatedPost.meta._pwts_title_override ).toBe( 'E2E Override Title' );
		expect( updatedPost.meta._pwts_excerpt_override ).toBe(
			'E2E override excerpt.'
		);

		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Post Override Landing Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":0} /-->`,
		} );

		await page.goto( landingPage.link );

		const teaser = page.locator( '[data-pwts-teaser]' );
		await expect( teaser ).toHaveAttribute(
			'data-pwts-template-id',
			String( postDefaultTemplate.id )
		);
		await expect( teaser ).toContainText(
			'Post default template: E2E Override Title | E2E override excerpt.'
		);
		await expect( teaser ).not.toContainText( 'Global default template:' );
	} );

	test( 'renders a teaser image override from post meta on the frontend', async ( {
		page,
		requestUtils,
	} ) => {
		const originalImage = await uploadPng( requestUtils, 'pwts-original.png' );
		const overrideImage = await uploadPng( requestUtils, 'pwts-override.png' );
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Image Override Target',
			featured_media: originalImage.id,
			meta: {
				_pwts_image_override_id: overrideImage.id,
			},
		} );
		const template = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
			data: {
				status: 'publish',
				title: 'E2E Image Override Template',
				content:
					'<!-- wp:post-featured-image /--><!-- wp:paragraph --><p>Image override template: %title%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [ 'post' ],
					_pwts_whole_clickable: false,
				},
			},
		} );
		const landingPage = await requestUtils.createPage( {
			status: 'publish',
			title: 'E2E Image Override Landing Page',
			content: `<!-- wp:pwts/teaser {"postId":${ selectedPost.id },"templateId":${ template.id }} /-->`,
		} );

		await page.goto( landingPage.link );

		const image = page.locator( '[data-pwts-teaser] img' );
		await expect( image ).toHaveAttribute( 'src', overrideImage.source_url );
	} );

	test( 'shows editor status messages for missing posts and invalid template states', async ( {
		admin,
		editor,
		requestUtils,
	} ) => {
		const postWithoutTemplate = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E No Template Target',
		} );
		const draftPost = await requestUtils.createPost( {
			status: 'draft',
			title: 'E2E Draft Warning Target',
		} );
		const availableTemplate = await createAssignedTemplate(
			requestUtils,
			'E2E Available Status Template',
			'Available status template: %title%'
		);
		const pageOnlyTemplate = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }`,
			data: {
				status: 'publish',
				title: 'E2E Page Only Template',
				content:
					'<!-- wp:paragraph --><p>Page only template: %title%</p><!-- /wp:paragraph -->',
				meta: {
					_pwts_assigned_post_types: [ 'page' ],
					_pwts_default_post_types: [],
					_pwts_whole_clickable: false,
				},
			},
		} );

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ availableTemplate.id }`,
			data: {
				meta: {
					_pwts_assigned_post_types: [],
					_pwts_default_post_types: [],
				},
			},
		} );

		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Teaser Status Messages Page',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: { postId: postWithoutTemplate.id, templateId: 0 },
		} );
		await expect(
			editor.canvas.getByText( 'No teaser template is assigned to this post type.' )
		).toBeVisible();

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ availableTemplate.id }`,
			data: {
				meta: {
					_pwts_assigned_post_types: [ 'post' ],
					_pwts_default_post_types: [],
				},
			},
		} );

		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: { postId: draftPost.id, templateId: 0 },
		} );
		await expect(
			editor.canvas.getByText( 'Target post is unpublished or private.' )
		).toBeVisible();

		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: {
				postId: postWithoutTemplate.id,
				templateId: pageOnlyTemplate.id,
			},
		} );
		await expect(
			editor.canvas.getByText(
				'Selected teaser template is not available for this post type.'
			)
		).toBeVisible();
	} );

	test( 'publishes an inserted teaser block and renders it on the frontend', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Editor Block Target',
			excerpt: 'Rendered through an inserted editor block.',
		} );
		const template = await createAssignedTemplate(
			requestUtils,
			'E2E Editor Block Template'
		);

		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Teaser Editor Page',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: {
				postId: selectedPost.id,
				templateId: template.id,
			},
		} );

		const pageId = await editor.publishPost();

		expect( pageId ).toBeTruthy();

		const landingPage = await requestUtils.rest( {
			path: `/wp/v2/pages/${ pageId }`,
			params: { context: 'edit' },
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
		await expect( teaser.getByRole( 'link' ) ).toHaveAttribute(
			'href',
			selectedPost.link
		);
		await expect( teaser ).toContainText( 'Editor block: E2E Editor Block Target' );
		await expect( teaser ).toContainText(
			'Rendered through an inserted editor block.'
		);
	} );
} );
