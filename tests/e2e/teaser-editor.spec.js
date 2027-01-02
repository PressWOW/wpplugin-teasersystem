/**
 * PressWOW Teaser System editor and admin E2E tests.
 *
 * @package PressWOW\TeaserSystem\Tests
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	TEMPLATE_REST_BASE,
	attachRuntimeGuards,
	createTemplate,
	resetSite,
} = require( './helpers' );

async function openTeaserDocumentPanel( editor, page ) {
	await editor.openDocumentSettingsSidebar();
	const toggle = page.locator(
		'.pwts-document-panel button.components-panel__body-toggle'
	);
	await expect( toggle ).toBeVisible();
	if ( ( await toggle.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
		await toggle.click();
	}
	return page.locator( '.pwts-document-panel' );
}

async function chooseLinkedPostFromToolbar( page, editor, title ) {
	await editor.clickBlockToolbarButton( 'Select linked post' );
	await page
		.locator(
			'.block-editor-link-control input[role="combobox"], .block-editor-link-control__search-input input'
		)
		.first()
		.fill( title );
	await page.getByText( title ).last().click();
}

test.describe( 'PressWOW Teaser System editor workflows', () => {
	let guards;

	test.beforeEach( async ( { page, requestUtils } ) => {
		guards = attachRuntimeGuards( page );
		await resetSite( requestUtils );
	} );

	test.afterEach( async () => {
		guards.assertClean();
	} );

	test( 'persists template panel assignments, hides status UI, and excludes teaser block from template inserter', async ( {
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

		// Confirm inserter loaded real blocks and excluded pwts/teaser.
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await expect(
			page.locator( '.editor-block-list-item-paragraph' )
		).toBeVisible();
		await expect(
			page.locator( '.editor-block-list-item-pwts-teaser' )
		).toHaveCount( 0 );
		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();

		// Default checkbox starts disabled until assigned; post-status panel is removed.
		const panel = await openTeaserDocumentPanel( editor, page );
		await expect( page.locator( '.editor-post-status' ) ).toHaveCount( 0 );
		const assignedPost = panel
			.locator( '#pwts-assigned-post-types input[type="checkbox"]' )
			.first();
		const defaultPost = panel
			.locator( '#pwts-default-post-types input[type="checkbox"]' )
			.first();

		await expect( defaultPost ).toBeDisabled();
		await assignedPost.check();
		await expect( defaultPost ).toBeEnabled();
		await defaultPost.check();
		await panel.locator( '.components-form-toggle__input' ).check();

		const templateId = await editor.publishPost();
		expect( templateId ).toBeTruthy();

		const template = await requestUtils.rest( {
			path: `/wp/v2/${ TEMPLATE_REST_BASE }/${ templateId }`,
			params: { context: 'edit' },
		} );
		expect( template.meta._pwts_assigned_post_types ).toContain( 'post' );
		expect( template.meta._pwts_default_post_types ).toContain( 'post' );
		expect( template.meta._pwts_whole_clickable ).toBe( true );

		// Verify Template_Status_UI hides status views and badges on pwts_template list table only.
		await createTemplate( requestUtils, {
			title: 'E2E Draft List Template',
			status: 'draft',
		} );
		await requestUtils.createPost( {
			title: 'E2E Draft List Post',
			status: 'draft',
		} );

		await admin.visitAdminPage( `edit.php?post_type=${ TEMPLATE_REST_BASE }` );
		await expect( page.locator( '.subsubsub .publish' ) ).toHaveCount( 0 );
		await expect( page.locator( '.subsubsub .draft' ) ).toHaveCount( 0 );
		await expect( page.locator( '.post-state' ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'edit.php' );
		await expect( page.locator( '.post-state' ).first() ).toBeVisible();
	} );

	test( 'picks, removes, and reselects a post, blocks preview link navigation, persists across reload, and renders on frontend', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const selectedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E UI Picker Target',
			excerpt: 'Chosen through the toolbar picker.',
		} );
		await createTemplate( requestUtils, {
			title: 'E2E UI Default Template',
			content:
				'<!-- wp:paragraph --><p>Default UI template: %title%</p><!-- /wp:paragraph -->',
		} );
		const manualTemplate = await createTemplate( requestUtils, {
			title: 'E2E UI Manual Template',
			content:
				'<!-- wp:paragraph --><p>Manual UI template: %title%</p><!-- /wp:paragraph -->',
			meta: { _pwts_default_post_types: [] },
		} );

		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Teaser UI Picker Page',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		await editor.insertBlock( { name: 'pwts/teaser' } );
		await expect(
			editor.canvas.locator( '.pwts-editor-empty' )
		).toBeVisible();

		// Verify the block icon renders with hollow interior cutouts under WordPress Gutenberg's `fill: currentColor` rule.
		await editor.openDocumentSettingsSidebar();
		const blockIcon = page
			.locator( '.block-editor-block-card .block-editor-block-icon svg' )
			.first();
		await expect( blockIcon ).toBeVisible();
		const iconPixels = await blockIcon.evaluate( async ( svg ) => {
			const svgStyle = window.getComputedStyle( svg );
			const path = svg.querySelector( 'path' );
			const pathStyle = path ? window.getComputedStyle( path ) : svgStyle;
			const clone = svg.cloneNode( true );
			clone.setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
			clone.setAttribute( 'width', '24' );
			clone.setAttribute( 'height', '24' );
			clone.style.fill = svgStyle.fill;
			clone.style.stroke = svgStyle.stroke;
			const clonedPath = clone.querySelector( 'path' );
			if ( clonedPath ) {
				clonedPath.style.fill = pathStyle.fill;
				clonedPath.style.stroke = pathStyle.stroke;
			}

			const img = new window.Image();
			await new Promise( ( resolve, reject ) => {
				img.onload = resolve;
				img.onerror = reject;
				img.src =
					'data:image/svg+xml;charset=utf-8,' +
					encodeURIComponent(
						new window.XMLSerializer().serializeToString( clone )
					);
			} );
			const canvas = document.createElement( 'canvas' );
			canvas.width = 24;
			canvas.height = 24;
			const ctx = canvas.getContext( '2d' );
			ctx.drawImage( img, 0, 0, 24, 24 );
			const alphaAt = ( x, y ) =>
				ctx.getImageData( x, y, 1, 1 ).data[ 3 ];
			return {
				stroke: pathStyle.stroke,
				topBorder: alphaAt( 12, 3 ),
				topWindow: alphaAt( 12, 7 ),
				divider: alphaAt( 12, 11 ),
				titleBar: alphaAt( 12, 14 ),
				lineGap: alphaAt( 12, 15 ),
				excerptBar: alphaAt( 10, 17 ),
				excerptEmptyRight: alphaAt( 16, 17 ),
				bottomBorder: alphaAt( 12, 20 ),
			};
		} );
		expect( iconPixels.stroke ).toBe( 'none' );
		expect( iconPixels.topBorder ).toBeGreaterThan( 0 );
		expect( iconPixels.topWindow ).toBe( 0 );
		expect( iconPixels.divider ).toBeGreaterThan( 0 );
		expect( iconPixels.titleBar ).toBeGreaterThan( 0 );
		expect( iconPixels.lineGap ).toBe( 0 );
		expect( iconPixels.excerptBar ).toBeGreaterThan( 0 );
		expect( iconPixels.excerptEmptyRight ).toBe( 0 );
		expect( iconPixels.bottomBorder ).toBeGreaterThan( 0 );

		await chooseLinkedPostFromToolbar(
			page,
			editor,
			'E2E UI Picker Target'
		);
		await expect(
			editor.canvas.locator( '[data-pwts-teaser]' )
		).toContainText( 'Default UI template: E2E UI Picker Target' );

		// Clicking a whole-clickable teaser link inside editor preview must not navigate away (CSS + JS guard).
		const editorUrl = page.url();
		const previewLink = editor.canvas.locator( 'a.pwts-teaser__link' );
		await expect( previewLink ).toHaveCSS( 'pointer-events', 'none' );
		await previewLink.click( { force: true } );
		expect( page.url() ).toBe( editorUrl );

		await editor.clickBlockToolbarButton( 'Remove linked post' );
		await expect(
			editor.canvas.locator( '.pwts-editor-empty' )
		).toBeVisible();

		await chooseLinkedPostFromToolbar(
			page,
			editor,
			'E2E UI Picker Target'
		);
		const manualOption = page
			.locator( '.components-radio-control__option' )
			.filter( { hasText: 'E2E UI Manual Template' } );
		await manualOption.locator( 'input[type="radio"]' ).check();

		await expect(
			editor.canvas.locator( '[data-pwts-teaser]' )
		).toContainText( 'Manual UI template: E2E UI Picker Target' );
		await expect
			.poll( () => editor.getEditedPostContent() )
			.toContain( `"templateId":${ manualTemplate.id }` );

		const pageId = await editor.publishPost();

		// Reloading the saved page re-hydrates the block preview in the editor.
		await admin.editPost( pageId );
		await expect(
			editor.canvas.locator( '[data-pwts-teaser]' )
		).toContainText( 'Manual UI template: E2E UI Picker Target' );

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
		await expect( teaser ).toContainText(
			'Manual UI template: E2E UI Picker Target'
		);
	} );

	test( 'persists post-level overrides and post default template and renders them on the frontend', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await createTemplate( requestUtils, {
			title: 'E2E Global Default Template',
			content:
				'<!-- wp:paragraph --><p>Global default: %title%</p><!-- /wp:paragraph -->',
		} );
		const postDefaultTemplate = await createTemplate( requestUtils, {
			title: 'E2E Post Default Template',
			content:
				'<!-- wp:paragraph --><p>Post default: %title% | %excerpt%</p><!-- /wp:paragraph -->',
			meta: { _pwts_default_post_types: [] },
		} );
		const selectedPost = await requestUtils.createPost( {
			status: 'draft',
			title: 'E2E Canonical Override Source',
			excerpt: 'Canonical source excerpt.',
		} );

		await admin.editPost( selectedPost.id );
		const panel = await openTeaserDocumentPanel( editor, page );
		await panel
			.locator( 'select' )
			.selectOption( String( postDefaultTemplate.id ) );
		await panel.locator( 'input[type="text"]' ).fill( 'E2E Override Title' );
		await panel.locator( 'textarea' ).fill( 'E2E override excerpt.' );

		await editor.publishPost();

		const updatedPost = await requestUtils.rest( {
			path: `/wp/v2/posts/${ selectedPost.id }`,
			params: { context: 'edit' },
		} );
		expect( updatedPost.meta._pwts_default_template_id ).toBe(
			postDefaultTemplate.id
		);
		expect( updatedPost.meta._pwts_title_override ).toBe(
			'E2E Override Title'
		);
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
			'Post default: E2E Override Title | E2E override excerpt.'
		);
		await expect( teaser ).not.toContainText( 'Global default:' );
	} );

	test( 'displays distinct editor status warnings for unassigned post types, draft targets, and mismatched templates', async ( {
		admin,
		editor,
		requestUtils,
	} ) => {
		const publishedPost = await requestUtils.createPost( {
			status: 'publish',
			title: 'E2E Status Target',
		} );
		const draftPost = await requestUtils.createPost( {
			status: 'draft',
			title: 'E2E Draft Status Target',
		} );
		const availableTemplate = await createTemplate( requestUtils, {
			title: 'E2E Available Template',
			content:
				'<!-- wp:paragraph --><p>Available: %title%</p><!-- /wp:paragraph -->',
			meta: { _pwts_assigned_post_types: [], _pwts_default_post_types: [] },
		} );
		const pageOnlyTemplate = await createTemplate( requestUtils, {
			title: 'E2E Page Only Template',
			content:
				'<!-- wp:paragraph --><p>Page only: %title%</p><!-- /wp:paragraph -->',
			meta: {
				_pwts_assigned_post_types: [ 'page' ],
				_pwts_default_post_types: [],
				_pwts_whole_clickable: false,
			},
		} );

		await admin.createNewPost( {
			postType: 'page',
			title: 'E2E Status Warnings Page',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		const blocks = editor.canvas.locator( '[data-type="pwts/teaser"]' );

		// 1. No template assigned to 'post': status bar visible, no rendered teaser preview.
		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: { postId: publishedPost.id, templateId: 0 },
		} );
		await expect(
			blocks.nth( 0 ).locator( '.pwts-editor-statusbar__value' )
		).not.toBeEmpty();
		await expect(
			blocks.nth( 0 ).locator( '[data-pwts-teaser]' )
		).toHaveCount( 0 );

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

		// 2. Unpublished draft target: status warning shown alongside authenticated editor preview.
		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: { postId: draftPost.id, templateId: 0 },
		} );
		await expect(
			blocks.nth( 1 ).locator( '.pwts-editor-statusbar__value' )
		).not.toBeEmpty();
		await expect(
			blocks.nth( 1 ).locator( '[data-pwts-teaser]' )
		).toContainText( 'Available: E2E Draft Status Target' );

		// 3. Explicit template assigned only to 'page': status warning shown.
		await editor.insertBlock( {
			name: 'pwts/teaser',
			attributes: {
				postId: publishedPost.id,
				templateId: pageOnlyTemplate.id,
			},
		} );
		await expect(
			blocks.nth( 2 ).locator( '.pwts-editor-statusbar__value' )
		).not.toBeEmpty();

		const messages = await editor.canvas
			.locator( '.pwts-editor-statusbar__value' )
			.allTextContents();
		expect( new Set( messages ).size ).toBe( 3 );
	} );
} );
