const path = require( 'path' );
const {
	React,
	act,
	createWpComponents,
	createWpData,
	deferred,
	flushPromises,
	mount,
} = require( './wp-mock-helpers' );

const el = React.createElement;

function loadBlockScript( options = {} ) {
	jest.resetModules();

	const hooks = { lastLinkControl: null };
	const registerBlockType = jest.fn();
	const updateCategory = jest.fn();
	const currentPostId =
		undefined !== options.currentPostId ? options.currentPostId : 99;
	const select = jest.fn( ( store ) =>
		'core/editor' === store
			? { getCurrentPostId: () => currentPostId }
			: {}
	);

	global.window.wp = {
		apiFetch: options.apiFetch || jest.fn( () => Promise.resolve( [] ) ),
		blocks: { registerBlockType, updateCategory },
		blockEditor: {
			BlockControls: ( { children } ) =>
				el( 'div', { 'data-block-controls': '1' }, children ),
			InspectorControls: ( { children } ) =>
				el( 'aside', { 'data-inspector': '1' }, children ),
			LinkControl: ( props ) => {
				hooks.lastLinkControl = props;
				return el( 'div', { 'data-link-control': '1' } );
			},
			useBlockProps: ( props ) => props || {},
		},
		components: createWpComponents( hooks ),
		data: createWpData( select ),
		element: React,
		i18n: { __: ( text ) => text },
	};

	global.window.pwtsEditorConfig = {
		publicPostTypeNames: [ 'post', 'page' ],
		restNamespace: '/pwts/v1',
	};

	require( path.resolve( __dirname, '../../blocks/teaser/index.js' ) );

	return {
		Edit: registerBlockType.mock.calls[ 0 ][ 1 ].edit,
		hooks,
		registerBlockType,
		settings: registerBlockType.mock.calls[ 0 ][ 1 ],
		updateCategory,
	};
}

function routeApiFetch( handlers ) {
	return jest.fn( ( req ) => {
		for ( const [ prefix, handler ] of Object.entries( handlers ) ) {
			if ( req.path.startsWith( prefix ) ) {
				return 'function' === typeof handler
					? handler( req )
					: Promise.resolve( handler );
			}
		}
		return Promise.resolve( [] );
	} );
}

describe( 'teaser block editor script', () => {
	afterEach( () => {
		delete global.window.wp;
		delete global.window.pwtsEditorConfig;
	} );

	it( 'registers dynamic pwts/teaser block with null save, updates category icon, and stays idle when postId is 0', () => {
		const { Edit, registerBlockType, settings, updateCategory } =
			loadBlockScript();

		expect( updateCategory ).toHaveBeenCalledWith(
			'pwts',
			expect.objectContaining( { icon: expect.anything() } )
		);
		expect( registerBlockType ).toHaveBeenCalledWith(
			'pwts/teaser',
			expect.objectContaining( {
				icon: expect.anything(),
				edit: expect.any( Function ),
				save: expect.any( Function ),
			} )
		);
		expect( settings.save() ).toBeNull();

		// Category and block icons must be identical fill-based 24x24 SVGs so Gutenberg's `fill: currentColor` cannot collapse them into a solid square.
		const categoryIcon = updateCategory.mock.calls[ 0 ][ 1 ].icon;
		expect( categoryIcon ).toBe( settings.icon );
		const iconMount = mount( settings.icon );
		const svg = iconMount.container.querySelector( 'svg' );
		const pathEl = svg.querySelector( 'path' );
		expect( svg.getAttribute( 'viewBox' ) ).toBe( '0 0 24 24' );
		expect( svg.getAttribute( 'fill' ) ).not.toBe( 'none' );
		expect( svg.getAttribute( 'stroke' ) ).toBeNull();
		expect( pathEl.getAttribute( 'fill' ) ).not.toBe( 'none' );
		expect( pathEl.getAttribute( 'stroke' ) ).toBeNull();
		expect(
			pathEl.getAttribute( 'd' ).match( /[Zz]/g )?.length
		).toBeGreaterThanOrEqual( 4 );
		iconMount.unmount();

		const mounted = mount(
			el( Edit, { attributes: {}, setAttributes: jest.fn() } )
		);

		expect( global.window.wp.apiFetch ).not.toHaveBeenCalled();
		expect(
			mounted.container.querySelector( '[role="status"]' )
		).not.toBeNull();
		expect(
			mounted.container.querySelector( '.pwts-editor-preview' )
		).toBeNull();
		mounted.unmount();
	} );

	it( 'fetches post and preview in parallel on mount, uses reactive useSelect contextPostId, switches template, and blocks preview link navigation', async () => {
		const searchReq = deferred();
		const previewReq = deferred();
		const apiFetch = routeApiFetch( {
			'/pwts/v1/search-posts': () => searchReq.promise,
			'/pwts/v1/preview': () => previewReq.promise,
			'/pwts/v1/templates': [
				{ id: 42, title: 'Compact' },
				{ id: 84, title: 'Wide' },
			],
		} );
		const setAttributes = jest.fn();
		const { Edit } = loadBlockScript( { apiFetch, currentPostId: 99 } );

		const mounted = mount(
			el( Edit, {
				attributes: { postId: 123, templateId: 42 },
				setAttributes,
			} )
		);

		// Both /search-posts and /preview fire in parallel before /search-posts resolves.
		expect( global.window.wp.data.useSelect ).toHaveBeenCalled();
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/pwts/v1/search-posts?post_id=123',
		} );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/pwts/v1/preview',
			method: 'POST',
			data: { postId: 123, templateId: 42, contextPostId: 99 },
		} );

		searchReq.resolve( [
			{
				id: 123,
				title: 'Selected target',
				postType: 'post',
				status: 'publish',
				url: 'https://example.test/selected/',
			},
		] );
		previewReq.resolve( {
			html: '<div data-pwts-teaser><a href="/selected">Target</a><span class="plain">Body</span></div>',
		} );
		await flushPromises();

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/pwts/v1/templates?post_type=post&post_id=123&contextPostId=99',
		} );

		// Switching radio option in inspector updates templateId.
		const radios = mounted.container.querySelectorAll(
			'aside input[type="radio"]'
		);
		expect( Array.from( radios ).map( ( r ) => r.value ) ).toEqual( [
			'0',
			'42',
			'84',
		] );
		act( () => {
			radios[ 2 ].click();
		} );
		expect( setAttributes ).toHaveBeenCalledWith( { templateId: 84 } );

		// Clicking an anchor inside preview calls preventDefault; non-link clicks do not.
		const anchor = mounted.container.querySelector(
			'.pwts-editor-preview a'
		);
		const plain = mounted.container.querySelector(
			'.pwts-editor-preview .plain'
		);
		const linkClick = new MouseEvent( 'click', {
			bubbles: true,
			cancelable: true,
		} );
		const plainClick = new MouseEvent( 'click', {
			bubbles: true,
			cancelable: true,
		} );
		anchor.dispatchEvent( linkClick );
		plain.dispatchEvent( plainClick );
		expect( linkClick.defaultPrevented ).toBe( true );
		expect( plainClick.defaultPrevented ).toBe( false );

		// Toolbar remove button clears postId and templateId.
		act( () => {
			mounted.container
				.querySelector( 'button[data-icon="no-alt"]' )
				.click();
		} );
		expect( setAttributes ).toHaveBeenCalledWith( {
			postId: 0,
			templateId: 0,
		} );
		mounted.unmount();

		// Non-numeric site-editor ID is omitted from /templates and passed as 0 to /preview.
		const siteApi = routeApiFetch( {
			'/pwts/v1/search-posts': [
				{ id: 123, title: 'T', postType: 'post', status: 'publish' },
			],
			'/pwts/v1/templates': [],
			'/pwts/v1/preview': { html: '' },
		} );
		const site = loadBlockScript( {
			apiFetch: siteApi,
			currentPostId: 'twentytwentyfive//home',
		} );
		const siteMount = mount(
			el( site.Edit, {
				attributes: { postId: 123, templateId: 0 },
				setAttributes: jest.fn(),
			} )
		);
		await flushPromises();
		expect( siteApi ).toHaveBeenCalledWith( {
			path: '/pwts/v1/templates?post_type=post&post_id=123',
		} );
		expect( siteApi ).toHaveBeenCalledWith( {
			path: '/pwts/v1/preview',
			method: 'POST',
			data: { postId: 123, templateId: 0, contextPostId: 0 },
		} );
		siteMount.unmount();
	} );

	it( 'handles optimistic post selection, rejects non-post links, and reconciles translated template IDs', async () => {
		const setAttributesSpy = jest.fn();
		const { Edit, hooks } = loadBlockScript( {
			apiFetch: jest.fn( () => new Promise( () => {} ) ),
		} );
		function Host() {
			const [ attributes, setAttrs ] = React.useState( {} );
			const setAttributes = React.useCallback( ( next ) => {
				setAttributesSpy( next );
				setAttrs( ( prev ) => ( { ...prev, ...next } ) );
			}, [] );
			return el( Edit, { attributes, setAttributes } );
		}
		const mounted = mount( el( Host ) );

		act( () => {
			hooks.lastLinkControl.onChange( {
				id: 123,
				kind: 'post-type',
				title: 'Selected target',
				type: 'post',
				url: 'https://example.test/selected/',
			} );
		} );
		expect( setAttributesSpy ).toHaveBeenCalledWith( {
			postId: 123,
			templateId: 0,
		} );
		expect( hooks.lastLinkControl.value ).toEqual(
			expect.objectContaining( {
				id: 123,
				url: 'https://example.test/selected/',
			} )
		);

		// Non-post-type selection clears attributes.
		act( () => {
			hooks.lastLinkControl.onChange( {
				id: 5,
				kind: 'taxonomy',
				title: 'News',
			} );
		} );
		expect( setAttributesSpy ).toHaveBeenLastCalledWith( {
			postId: 0,
			templateId: 0,
		} );
		mounted.unmount();

		// Wrong-language block templateId rewrites to matching sibling translation ID.
		const reconcileAttrs = jest.fn();
		const reconcileApi = routeApiFetch( {
			'/pwts/v1/search-posts': [
				{ id: 123, title: 'DE post', postType: 'post', status: 'publish' },
			],
			'/pwts/v1/templates': [
				{ id: 84, title: 'DE Template', translationIds: [ 42, 84 ] },
			],
			'/pwts/v1/preview': { html: '<div data-pwts-teaser>DE</div>' },
		} );
		const reconciled = loadBlockScript( { apiFetch: reconcileApi } );
		const recMount = mount(
			el( reconciled.Edit, {
				attributes: { postId: 123, templateId: 42 },
				setAttributes: reconcileAttrs,
			} )
		);
		await flushPromises();
		expect( reconcileAttrs ).toHaveBeenCalledWith( { templateId: 84 } );
		recMount.unmount();
	} );

	it( 'surfaces preview errors in status bar and ignores late responses after unmount', async () => {
		const errorApi = routeApiFetch( {
			'/pwts/v1/search-posts': [
				{ id: 123, title: 'Post', postType: 'post', status: 'publish' },
			],
			'/pwts/v1/templates': [ { id: 42, title: 'Card' } ],
			'/pwts/v1/preview': () => Promise.reject( new Error( 'HTTP 500' ) ),
		} );
		const errBlock = loadBlockScript( { apiFetch: errorApi } );
		const errMount = mount(
			el( errBlock.Edit, {
				attributes: { postId: 123, templateId: 42 },
				setAttributes: jest.fn(),
			} )
		);
		await flushPromises();
		expect(
			errMount.container.querySelector( '[role="status"]' ).textContent
		).toContain( 'HTTP 500' );
		errMount.unmount();

		const pendingSearch = deferred();
		const pendingPreview = deferred();
		const lateAttrs = jest.fn();
		const lateBlock = loadBlockScript( {
			apiFetch: routeApiFetch( {
				'/pwts/v1/search-posts': () => pendingSearch.promise,
				'/pwts/v1/preview': () => pendingPreview.promise,
			} ),
		} );
		const lateMount = mount(
			el( lateBlock.Edit, {
				attributes: { postId: 123, templateId: 42 },
				setAttributes: lateAttrs,
			} )
		);
		lateMount.unmount();

		pendingSearch.resolve( [
			{ id: 123, title: 'Late', postType: 'post', status: 'publish' },
		] );
		pendingPreview.resolve( { html: '<p>Late</p>' } );
		await flushPromises();
		expect( lateAttrs ).not.toHaveBeenCalled();
	} );
} );
