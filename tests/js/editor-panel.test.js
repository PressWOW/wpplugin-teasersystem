const path = require( 'path' );
const {
	React,
	act,
	createWpComponents,
	createWpData,
	deferred,
	flushPromises,
	mount,
	triggerChange,
} = require( './wp-mock-helpers' );

const el = React.createElement;

const metaKeys = {
	assignedPostTypes: '_pwts_assigned_post_types',
	defaultPostTypes: '_pwts_default_post_types',
	wholeClickable: '_pwts_whole_clickable',
	defaultTemplateId: '_pwts_default_template_id',
	titleOverride: '_pwts_title_override',
	excerptOverride: '_pwts_excerpt_override',
	imageOverrideId: '_pwts_image_override_id',
};

function loadEditorScript( options = {} ) {
	jest.resetModules();

	const hooks = { lastMediaUpload: null };
	const removeEditorPanel = jest.fn();
	const registerPlugin = jest.fn();
	const setMetaSpy = jest.fn();
	const initialMeta = options.meta || {};
	const mediaState = {
		media: options.media || null,
		isResolving: Boolean( options.isResolvingMedia ),
		hasFinishedResolution:
			options.hasFinishedMediaResolution !== undefined
				? options.hasFinishedMediaResolution
				: ! options.isResolvingMedia,
		hasResolutionFailed: Boolean( options.hasMediaResolutionFailed ),
	};
	const currentPostType = options.currentPostType || 'post';
	const currentPostId = options.currentPostId || 10;
	const coreStore = {
		getEntityRecord: jest.fn( ( kind, name, id ) =>
			'postType' === kind && 'attachment' === name && id
				? mediaState.media
				: null
		),
		isResolving: jest.fn( ( selectorName ) =>
			'getEntityRecord' === selectorName ? mediaState.isResolving : false
		),
		hasFinishedResolution: jest.fn( ( selectorName ) =>
			'getEntityRecord' === selectorName
				? mediaState.hasFinishedResolution
				: true
		),
		hasResolutionFailed: jest.fn( ( selectorName ) =>
			'getEntityRecord' === selectorName
				? mediaState.hasResolutionFailed
				: false
		),
	};

	const select = jest.fn( ( store ) => {
		if ( 'core/editor' === store ) {
			return {
				getCurrentPostId: () => currentPostId,
				getCurrentPostType: () => currentPostType,
			};
		}
		if ( 'core' === store ) {
			return coreStore;
		}
		return {};
	} );

	global.window.wp = {
		apiFetch: options.apiFetch || jest.fn( () => Promise.resolve( [] ) ),
		blockEditor: {
			MediaUpload: ( props ) => {
				hooks.lastMediaUpload = props;
				return props.render( { open: jest.fn() } );
			},
			MediaUploadCheck: ( { children } ) => el( 'div', null, children ),
		},
		components: createWpComponents( hooks ),
		coreData: {
			useEntityProp: () => {
				const [ meta, setMeta ] = React.useState( initialMeta );
				const wrappedSetMeta = React.useCallback( ( next ) => {
					setMetaSpy( next );
					setMeta( next );
				}, [] );
				return [ meta, wrappedSetMeta ];
			},
		},
		data: createWpData(
			select,
			jest.fn( ( store ) =>
				'core/editor' === store ? { removeEditorPanel } : {}
			)
		),
		editor: {
			PluginDocumentSettingPanel: ( { className, children } ) =>
				el( 'div', { className }, children ),
		},
		element: React,
		i18n: { __: ( text ) => text },
		plugins: { registerPlugin },
	};

	global.window.pwtsEditorConfig = {
		metaKeys,
		postTypes: [
			{ name: 'post', label: 'Post' },
			{ name: 'page', label: 'Page' },
		],
		restNamespace: '/pwts/v1',
		templatePostType: 'pwts_template',
	};

	require( path.resolve( __dirname, '../../assets/js/editor.js' ) );

	return {
		Panel: registerPlugin.mock.calls[ 0 ][ 1 ].render,
		coreStore,
		hooks,
		mediaState,
		registerPlugin,
		removeEditorPanel,
		setMetaSpy,
	};
}

describe( 'teaser document panel script', () => {
	afterEach( () => {
		delete global.window.wp;
		delete global.window.pwtsEditorConfig;
	} );

	it( 'persists template assignments, clears defaults on uncheck, hides status panel, and skips /post-types fetch', () => {
		const { Panel, registerPlugin, removeEditorPanel, setMetaSpy } =
			loadEditorScript( {
				currentPostType: 'pwts_template',
				meta: {
					[ metaKeys.assignedPostTypes ]: [ 'post' ],
					[ metaKeys.defaultPostTypes ]: [ 'post' ],
					[ metaKeys.wholeClickable ]: false,
				},
			} );

		expect( registerPlugin ).toHaveBeenCalledWith(
			'pwts-teaser-settings',
			expect.objectContaining( {
				icon: expect.anything(),
				render: expect.any( Function ),
			} )
		);

		// Plugin icon must be a fill-based 24x24 SVG so Gutenberg's `fill: currentColor` cannot collapse it into a solid square.
		const iconMount = mount( registerPlugin.mock.calls[ 0 ][ 1 ].icon );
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

		const mounted = mount( el( Panel ) );
		const assignedBoxes = mounted.container.querySelectorAll(
			'#pwts-assigned-post-types input[type="checkbox"]'
		);
		const defaultBoxes = mounted.container.querySelectorAll(
			'#pwts-default-post-types input[type="checkbox"]'
		);
		const clickableToggle = mounted.container.querySelector(
			'input[role="switch"]'
		);

		expect( removeEditorPanel ).toHaveBeenCalledWith( 'post-status' );
		expect( global.window.wp.apiFetch ).not.toHaveBeenCalled();
		expect( defaultBoxes[ 0 ].disabled ).toBe( false );
		expect( defaultBoxes[ 1 ].disabled ).toBe( true );

		// Unchecking an assigned post type also removes it from defaults.
		triggerChange( assignedBoxes[ 0 ], false );
		expect( setMetaSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				[ metaKeys.assignedPostTypes ]: [],
				[ metaKeys.defaultPostTypes ]: [],
			} )
		);

		triggerChange( clickableToggle, true );
		expect( setMetaSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( { [ metaKeys.wholeClickable ]: true } )
		);

		mounted.unmount();
	} );

	it( 'persists post overrides, renders and removes image override, and hides panel on ineligible post types', async () => {
		const media = {
			id: 77,
			source_url: 'https://example.com/override.png',
			alt_text: 'Override image',
		};
		const { Panel, hooks, setMetaSpy } = loadEditorScript( {
			apiFetch: jest.fn( () =>
				Promise.resolve( [ { id: 42, title: 'Card' } ] )
			),
			currentPostType: 'post',
			media,
			meta: {
				[ metaKeys.defaultTemplateId ]: 0,
				[ metaKeys.titleOverride ]: '',
				[ metaKeys.excerptOverride ]: '',
				[ metaKeys.imageOverrideId ]: 77,
			},
		} );

		const mounted = mount( el( Panel ) );
		await flushPromises();

		triggerChange( mounted.container.querySelector( 'select' ), '42' );
		triggerChange(
			mounted.container.querySelector( 'input[type="text"]' ),
			'Custom title'
		);
		triggerChange(
			mounted.container.querySelector( 'textarea' ),
			'Custom excerpt'
		);

		expect( setMetaSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				[ metaKeys.defaultTemplateId ]: 42,
				[ metaKeys.titleOverride ]: 'Custom title',
				[ metaKeys.excerptOverride ]: 'Custom excerpt',
			} )
		);

		const img = mounted.container.querySelector( 'img' );
		expect( img.getAttribute( 'src' ) ).toBe( media.source_url );
		expect( img.getAttribute( 'alt' ) ).toBe( media.alt_text );

		act( () => {
			hooks.lastMediaUpload.onSelect( { id: 88 } );
		} );
		expect( setMetaSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( { [ metaKeys.imageOverrideId ]: 88 } )
		);

		act( () => {
			mounted.container
				.querySelector( 'button[data-destructive="1"]' )
				.click();
		} );
		expect( setMetaSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( { [ metaKeys.imageOverrideId ]: 0 } )
		);
		mounted.unmount();

		// Ineligible post type renders nothing and makes no fetch.
		const ineligible = loadEditorScript( {
			currentPostType: 'attachment',
		} );
		const emptyMount = mount( el( ineligible.Panel ) );
		expect( emptyMount.container.innerHTML ).toBe( '' );
		expect( global.window.wp.apiFetch ).not.toHaveBeenCalled();
		emptyMount.unmount();
	} );

	it( 'reconciles translated default template IDs and ignores obsolete responses after unmount', async () => {
		const { Panel, setMetaSpy } = loadEditorScript( {
			apiFetch: jest.fn( () =>
				Promise.resolve( [
					{ id: 84, title: 'DE Template', translationIds: [ 42, 84 ] },
				] )
			),
			currentPostType: 'post',
			currentPostId: 15,
			meta: { [ metaKeys.defaultTemplateId ]: 42 },
		} );

		const mounted = mount( el( Panel ) );
		await flushPromises();

		expect( global.window.wp.apiFetch ).toHaveBeenCalledWith( {
			path: '/pwts/v1/templates?post_type=post&post_id=15',
		} );
		expect( setMetaSpy ).toHaveBeenCalledWith(
			expect.objectContaining( { [ metaKeys.defaultTemplateId ]: 84 } )
		);
		mounted.unmount();

		// Late response after unmount does not mutate meta or throw.
		const pending = deferred();
		const late = loadEditorScript( {
			apiFetch: jest.fn( () => pending.promise ),
			currentPostType: 'post',
			meta: { [ metaKeys.defaultTemplateId ]: 42 },
		} );
		const lateMount = mount( el( late.Panel ) );
		lateMount.unmount();

		pending.resolve( [ { id: 84, title: 'Late', translationIds: [ 42 ] } ] );
		await flushPromises();
		expect( late.setMetaSpy ).not.toHaveBeenCalled();
	} );

	it( 'shows spinner only while image override attachment resolves and clears spinner for deleted attachments', async () => {
		const { Panel, coreStore, mediaState, setMetaSpy } = loadEditorScript( {
			currentPostType: 'post',
			media: null,
			isResolvingMedia: false,
			hasFinishedMediaResolution: false,
			meta: { [ metaKeys.imageOverrideId ]: 999 },
		} );

		const mounted = mount( el( Panel ) );
		await flushPromises();

		const expectedArgs = [ 'postType', 'attachment', 999 ];
		expect( coreStore.getEntityRecord ).toHaveBeenCalledWith(
			...expectedArgs
		);
		expect( coreStore.isResolving ).toHaveBeenCalledWith(
			'getEntityRecord',
			expectedArgs
		);
		expect( coreStore.hasFinishedResolution ).toHaveBeenCalledWith(
			'getEntityRecord',
			expectedArgs
		);
		expect(
			mounted.container.querySelector( '[data-spinner="1"]' )
		).not.toBeNull();
		expect( mounted.container.querySelector( 'img' ) ).toBeNull();

		const getButtonLabels = () =>
			Array.from( mounted.container.querySelectorAll( 'button' ) ).map(
				( btn ) => btn.textContent
			);
		expect( getButtonLabels() ).toEqual( [ 'Replace image', 'Remove' ] );

		// Spinner remains visible while the attachment request is in flight.
		mediaState.isResolving = true;
		mounted.rerender( el( Panel ) );
		expect(
			mounted.container.querySelector( '[data-spinner="1"]' )
		).not.toBeNull();

		// Resolution finishes without an attachment (deleted or unreadable).
		mediaState.isResolving = false;
		mediaState.hasFinishedResolution = true;
		mounted.rerender( el( Panel ) );

		expect(
			mounted.container.querySelector( '[data-spinner="1"]' )
		).toBeNull();
		expect( mounted.container.querySelector( 'img' ) ).toBeNull();
		expect( getButtonLabels() ).toEqual( [ 'Replace image', 'Remove' ] );

		// Resolution failure also clears the spinner even if hasFinishedResolution is false.
		mediaState.hasFinishedResolution = false;
		mediaState.hasResolutionFailed = true;
		mounted.rerender( el( Panel ) );

		expect(
			mounted.container.querySelector( '[data-spinner="1"]' )
		).toBeNull();
		expect( getButtonLabels() ).toEqual( [ 'Replace image', 'Remove' ] );

		// Remove button continues to clear the stale attachment ID.
		act( () => {
			mounted.container
				.querySelector( 'button[data-destructive="1"]' )
				.click();
		} );
		expect( setMetaSpy ).toHaveBeenLastCalledWith(
			expect.objectContaining( { [ metaKeys.imageOverrideId ]: 0 } )
		);
		expect( getButtonLabels() ).toEqual( [ 'Select image' ] );
		mounted.unmount();
	} );
} );
