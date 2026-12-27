const path = require( 'path' );

const metaKeys = {
	assignedPostTypes: '_pwts_assigned_post_types',
	defaultPostTypes: '_pwts_default_post_types',
	wholeClickable: '_pwts_whole_clickable',
	defaultTemplateId: '_pwts_default_template_id',
	titleOverride: '_pwts_title_override',
	excerptOverride: '_pwts_excerpt_override',
	imageOverrideId: '_pwts_image_override_id',
};

function deferred() {
	let resolve;
	let reject;
	const promise = new Promise( ( promiseResolve, promiseReject ) => {
		resolve = promiseResolve;
		reject = promiseReject;
	} );

	return { promise, reject, resolve };
}

async function flushPromises() {
	await Promise.resolve();
	await Promise.resolve();
}

function createElement( type, props, ...children ) {
	if ( 'function' === typeof type ) {
		return type( { ...( props || {} ), children } );
	}

	return {
		type,
		props: props || {},
		children,
	};
}

function component( name ) {
	return function marker( props ) {
		return {
			type: name,
			props: props || {},
			children: props && props.children ? props.children : [],
		};
	};
}

function findNodes( node, predicate ) {
	if ( null === node || undefined === node || false === node ) {
		return [];
	}

	if ( Array.isArray( node ) ) {
		return node.flatMap( ( item ) => findNodes( item, predicate ) );
	}

	if ( 'object' !== typeof node ) {
		return [];
	}

	const nestedChildren =
		node.children && node.children.length
			? node.children
			: ( node.props && node.props.children ) || [];

	return [
		...( predicate( node ) ? [ node ] : [] ),
		...findNodes( nestedChildren, predicate ),
	];
}

function loadEditorScript( options = {} ) {
	jest.resetModules();

	const state = {
		currentPostType: options.currentPostType || 'post',
		effects: [],
		media: options.media || null,
		meta: options.meta || {},
		removeEditorPanel: jest.fn(),
		setMeta: jest.fn(),
		stateSetters: [],
	};
	const registerPlugin = jest.fn();
	let useStateCall = 0;
	const select = jest.fn( ( store ) => {
		if ( 'core/editor' === store ) {
			return {
				getCurrentPostType: () => state.currentPostType,
				getEditedPostAttribute: ( attribute ) => ( 'meta' === attribute ? state.meta : undefined ),
			};
		}

		if ( 'core' === store ) {
			return {
				getEntityRecord: jest.fn( ( kind, name, id ) =>
					'postType' === kind && 'attachment' === name && id ? state.media : null
				),
				getMedia: () => state.media,
			};
		}

		return {};
	} );

	global.window.wp = {
		apiFetch: options.apiFetch || jest.fn( () => Promise.resolve( [] ) ),
		blockEditor: {
			MediaUpload: component( 'MediaUpload' ),
			MediaUploadCheck: component( 'MediaUploadCheck' ),
		},
		components: {
			BaseControl: component( 'BaseControl' ),
			Button: component( 'Button' ),
			CheckboxControl: component( 'CheckboxControl' ),
			Flex: component( 'Flex' ),
			SelectControl: component( 'SelectControl' ),
			Spinner: component( 'Spinner' ),
			TextareaControl: component( 'TextareaControl' ),
			TextControl: component( 'TextControl' ),
			ToggleControl: component( 'ToggleControl' ),
		},
		coreData: {
			useEntityProp: jest.fn( () => [ state.meta, state.setMeta ] ),
		},
		data: {
			dispatch: jest.fn( ( store ) => {
				if ( 'core/editor' === store ) {
					return {
						removeEditorPanel: state.removeEditorPanel,
					};
				}

				return {};
			} ),
			select,
			useSelect: jest.fn( ( callback ) => callback( select ) ),
		},
		editor: {
			PluginDocumentSettingPanel: component( 'PluginDocumentSettingPanel' ),
		},
		element: {
			createElement,
			useCallback: jest.fn( ( callback ) => callback ),
			useEffect: jest.fn( ( callback ) => {
				state.effects.push( callback );
			} ),
			useMemo: jest.fn( ( callback ) => callback() ),
			useState: jest.fn( ( initialValue ) => {
				const call = useStateCall;
				useStateCall += 1;
				const setter = jest.fn();
				state.stateSetters.push( setter );

				if ( 0 === call && options.templates ) {
					return [ options.templates, setter ];
				}

				if ( 1 === call && options.templatesLoaded ) {
					return [ true, setter ];
				}

				return [ initialValue, setter ];
			} ),
		},
		i18n: {
			__: ( text ) => text,
		},
		plugins: {
			registerPlugin,
		},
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
		registerPlugin,
		state,
	};
}

describe( 'teaser document panel script', () => {
	afterEach( () => {
		delete global.window.wp;
		delete global.window.pwtsEditorConfig;
	} );

	it( 'registers the editor plugin and persists template assignment meta', () => {
		const { registerPlugin, state } = loadEditorScript( {
			currentPostType: 'pwts_template',
			meta: {
				[ metaKeys.assignedPostTypes ]: [],
				[ metaKeys.defaultPostTypes ]: [],
				[ metaKeys.wholeClickable ]: false,
			},
		} );
		const plugin = registerPlugin.mock.calls[ 0 ][ 1 ];

		const tree = plugin.render();
		const checkboxes = findNodes( tree, ( node ) => 'CheckboxControl' === node.type );
		const wholeClickable = findNodes( tree, ( node ) => 'ToggleControl' === node.type )[ 0 ];

		expect( registerPlugin ).toHaveBeenCalledWith(
			'pwts-teaser-settings',
			expect.objectContaining( {
				icon: 'welcome-widgets-menus',
			} )
		);
		expect( checkboxes[ 0 ].props.label ).toBe( 'Post' );
		expect( checkboxes[ 2 ].props.disabled ).toBe( true );

		checkboxes[ 0 ].props.onChange( true );
		wholeClickable.props.onChange( true );

		expect( state.setMeta ).toHaveBeenCalledWith(
			expect.objectContaining( {
				[ metaKeys.assignedPostTypes ]: [ 'post' ],
			} )
		);
		expect( state.setMeta ).toHaveBeenCalledWith(
			expect.objectContaining( {
				[ metaKeys.wholeClickable ]: true,
			} )
		);

		state.effects.forEach( ( effect ) => effect() );

		expect( state.removeEditorPanel ).toHaveBeenCalledWith( 'post-status' );
	} );

	it( 'persists post-level default template and text overrides', () => {
		const { registerPlugin, state } = loadEditorScript( {
			currentPostType: 'post',
			meta: {
				[ metaKeys.defaultTemplateId ]: 0,
				[ metaKeys.titleOverride ]: '',
				[ metaKeys.excerptOverride ]: '',
				[ metaKeys.imageOverrideId ]: 0,
			},
		} );
		const plugin = registerPlugin.mock.calls[ 0 ][ 1 ];

		const tree = plugin.render();
		const templateSelect = findNodes( tree, ( node ) => 'SelectControl' === node.type )[ 0 ];
		const titleOverride = findNodes( tree, ( node ) => 'TextControl' === node.type )[ 0 ];
		const excerptOverride = findNodes( tree, ( node ) => 'TextareaControl' === node.type )[ 0 ];

		templateSelect.props.onChange( '42' );
		titleOverride.props.onChange( 'Custom title' );
		excerptOverride.props.onChange( 'Custom excerpt' );

		expect( state.setMeta ).toHaveBeenCalledWith(
			expect.objectContaining( {
				[ metaKeys.defaultTemplateId ]: 42,
			} )
		);
		expect( state.setMeta ).toHaveBeenCalledWith(
			expect.objectContaining( {
				[ metaKeys.titleOverride ]: 'Custom title',
			} )
		);
		expect( state.setMeta ).toHaveBeenCalledWith(
			expect.objectContaining( {
				[ metaKeys.excerptOverride ]: 'Custom excerpt',
			} )
		);
	} );

	it( 'reconciles a translated default template after templates load', () => {
		const { registerPlugin, state } = loadEditorScript( {
			currentPostType: 'post',
			meta: {
				[ metaKeys.defaultTemplateId ]: 42,
			},
			templates: [
				{
					id: 84,
					title: 'Translated template',
					translationIds: [ 42 ],
				},
			],
			templatesLoaded: true,
		} );
		const plugin = registerPlugin.mock.calls[ 0 ][ 1 ];

		plugin.render();
		state.effects[ 2 ]();

		expect( state.setMeta ).toHaveBeenCalledWith( {
			[ metaKeys.defaultTemplateId ]: 84,
		} );
	} );

	it( 'ignores an obsolete template response after effect cleanup', async () => {
		const request = deferred();
		const apiFetch = jest.fn( () => request.promise );
		const { registerPlugin, state } = loadEditorScript( { apiFetch } );
		const plugin = registerPlugin.mock.calls[ 0 ][ 1 ];

		plugin.render();

		const cleanup = state.effects[ 1 ]();
		const setTemplates = state.stateSetters[ 0 ];
		const setTemplatesLoaded = state.stateSetters[ 1 ];

		setTemplates.mockClear();
		setTemplatesLoaded.mockClear();
		cleanup();
		request.resolve( [ { id: 42, title: 'Obsolete template' } ] );
		await flushPromises();

		expect( setTemplates ).not.toHaveBeenCalled();
		expect( setTemplatesLoaded ).not.toHaveBeenCalled();
	} );

	it( 'uses inline config postTypes without fetching /post-types on mount', () => {
		const apiFetch = jest.fn( () => Promise.resolve( [] ) );
		const { registerPlugin, state } = loadEditorScript( {
			apiFetch,
			currentPostType: 'pwts_template',
		} );
		const plugin = registerPlugin.mock.calls[ 0 ][ 1 ];

		plugin.render();
		state.effects.forEach( ( effect ) => effect() );

		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'reads image overrides via getEntityRecord without deprecated getMedia', () => {
		const media = {
			id: 77,
			source_url: 'https://example.com/override.png',
			alt_text: 'Override image',
		};
		const { registerPlugin } = loadEditorScript( {
			currentPostType: 'post',
			media,
			meta: {
				[ metaKeys.imageOverrideId ]: 77,
			},
		} );
		const plugin = registerPlugin.mock.calls[ 0 ][ 1 ];

		const tree = plugin.render();
		const mediaUpload = findNodes( tree, ( node ) => 'MediaUpload' === node.type )[ 0 ];
		const rendered = mediaUpload.props.render( { open: jest.fn() } );
		const img = findNodes( rendered, ( node ) => 'img' === node.type )[ 0 ];

		expect( img.props.src ).toBe( media.source_url );
		expect( img.props.alt ).toBe( media.alt_text );
	} );
} );
