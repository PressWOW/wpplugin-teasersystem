const path = require( 'path' );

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

function collectText( node ) {
	if ( null === node || undefined === node || false === node ) {
		return [];
	}

	if ( 'string' === typeof node || 'number' === typeof node ) {
		return [ String( node ) ];
	}

	if ( Array.isArray( node ) ) {
		return node.flatMap( collectText );
	}

	return collectText( node.children || [] );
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

	return [
		...( predicate( node ) ? [ node ] : [] ),
		...findNodes( node.children || [], predicate ),
		...findNodes( node.props && node.props.children ? node.props.children : [], predicate ),
	];
}

function loadBlockScript( optionsOrExisting = false ) {
	jest.resetModules();

	const options =
		'boolean' === typeof optionsOrExisting
			? { hasExistingBlock: optionsOrExisting }
			: optionsOrExisting || {};
	const hasExistingBlock = !! options.hasExistingBlock;
	const registerBlockType = jest.fn();
	const unregisterBlockType = jest.fn();
	const useBlockProps = jest.fn( ( props ) => props || {} );
	const effects = [];
	const stateSetters = [];

	global.window.wp = {
		apiFetch: jest.fn( () => Promise.resolve( [] ) ),
		blocks: {
			getBlockType: jest.fn( () => ( hasExistingBlock ? {} : undefined ) ),
			registerBlockType,
			unregisterBlockType,
		},
		blockEditor: {
			BlockControls: 'BlockControls',
			InspectorControls: 'InspectorControls',
			LinkControl: component( 'LinkControl' ),
			ToolbarGroup: 'ToolbarGroup',
			useBlockProps,
		},
		components: {
			Dropdown: component( 'Dropdown' ),
			Notice: component( 'Notice' ),
			PanelBody: component( 'PanelBody' ),
			RadioControl: component( 'RadioControl' ),
			Spinner: component( 'Spinner' ),
			ToolbarButton: component( 'ToolbarButton' ),
		},
		data:
			undefined !== options.currentPostId
				? {
						select: jest.fn( ( store ) =>
							'core/editor' === store
								? {
										getCurrentPostId: () => options.currentPostId,
								  }
								: {}
						),
				  }
				: undefined,
		element: {
			Fragment: 'Fragment',
			createElement,
			useEffect: jest.fn( ( callback ) => {
				effects.push( callback );
			} ),
			useState: jest.fn( ( initialValue ) => {
				const setter = jest.fn();
				stateSetters.push( setter );
				return [ initialValue, setter ];
			} ),
		},
		i18n: {
			__: ( text ) => text,
		},
	};

	global.window.pwtsEditorConfig = {
		publicPostTypeNames: [ 'post', 'page' ],
		restNamespace: '/pwts/v1',
	};

	require( path.resolve( __dirname, '../../blocks/teaser/index.js' ) );

	return {
		effects,
		registerBlockType,
		stateSetters,
		unregisterBlockType,
		useBlockProps,
	};
}

describe( 'teaser block editor script', () => {
	afterEach( () => {
		delete global.window.wp;
		delete global.window.pwtsEditorConfig;
	} );

	it( 'registers the dynamic teaser block with the expected editor contract', () => {
		const { registerBlockType } = loadBlockScript( true );

		expect( registerBlockType ).toHaveBeenCalledWith(
			'pwts/teaser',
			expect.objectContaining( {
				edit: expect.any( Function ),
				save: expect.any( Function ),
			} )
		);

		const settings = registerBlockType.mock.calls[ 0 ][ 1 ];

		expect( settings.save() ).toBeNull();
	} );

	it( 'renders the empty editor state without fetching when no post is selected', () => {
		const { registerBlockType, useBlockProps } = loadBlockScript();
		const settings = registerBlockType.mock.calls[ 0 ][ 1 ];

		const tree = settings.edit( {
			attributes: {},
			setAttributes: jest.fn(),
		} );

		expect( useBlockProps ).toHaveBeenCalledWith( {
			className: 'pwts-editor-block',
		} );
		expect( global.window.wp.apiFetch ).not.toHaveBeenCalled();
		expect( collectText( tree ) ).toEqual(
			expect.arrayContaining( [
				'No post selected.',
				'Use the block toolbar to select a post.',
				'Select a linked post before choosing a teaser template.',
			] )
		);
	} );

	it( 'keeps post selection in the toolbar and renders template choices in the sidebar', () => {
		const { registerBlockType } = loadBlockScript();
		const settings = registerBlockType.mock.calls[ 0 ][ 1 ];
		const setAttributes = jest.fn();

		global.window.wp.element.useState
			.mockImplementationOnce( () => [
				{
					id: 123,
					title: 'Selected target',
					postType: 'post',
					status: 'publish',
					url: 'https://example.test/selected-target/',
				},
				jest.fn(),
			] )
			.mockImplementationOnce( () => [
				[
					{ id: 42, title: 'Compact template' },
					{ id: 84, title: 'Wide template' },
				],
				jest.fn(),
			] )
			.mockImplementationOnce( () => [ true, jest.fn() ] )
			.mockImplementation( ( initialValue ) => [ initialValue, jest.fn() ] );

		const tree = settings.edit( {
			attributes: {
				postId: 123,
				templateId: 42,
			},
			setAttributes,
		} );
		const dropdowns = findNodes( tree, ( node ) => 'Dropdown' === node.type );
		const postPickerButton = dropdowns[ 0 ].props.renderToggle( {
			isOpen: false,
			onToggle: jest.fn(),
		} );
		const toolbarButtons = findNodes( tree, ( node ) => 'ToolbarButton' === node.type );
		const inspectorControls = findNodes( tree, ( node ) => 'InspectorControls' === node.type );
		const panelBodies = findNodes( tree, ( node ) => 'PanelBody' === node.type );
		const radioControl = findNodes( tree, ( node ) => 'RadioControl' === node.type )[ 0 ];

		expect( dropdowns ).toHaveLength( 1 );
		expect( postPickerButton.props.label ).toBe( 'Change linked post' );
		expect( toolbarButtons.map( ( button ) => button.props.label ) ).toEqual(
			expect.arrayContaining( [
				'Remove linked post',
			] )
		);
		expect( toolbarButtons.map( ( button ) => button.props.label ) ).not.toContain(
			'Select teaser template'
		);
		expect( inspectorControls ).toHaveLength( 1 );
		expect( panelBodies[ 0 ].props.title ).toBe( 'Teaser template' );
		expect( radioControl.props.selected ).toBe( '42' );
		expect( radioControl.props.options ).toEqual( [
			{ label: 'Default', value: '0' },
			{ label: 'Compact template', value: '42' },
			{ label: 'Wide template', value: '84' },
		] );

		radioControl.props.onChange( '84' );

		expect( setAttributes ).toHaveBeenCalledWith( { templateId: 84 } );
	} );

	it( 'ignores obsolete post, template, and preview responses after cleanup', async () => {
		const postRequest = deferred();
		const templateRequest = deferred();
		const previewRequest = deferred();
		const { effects, registerBlockType, stateSetters } = loadBlockScript();
		const settings = registerBlockType.mock.calls[ 0 ][ 1 ];
		const stateValues = [
			{
				id: 123,
				postType: 'post',
				title: 'Selected post',
			},
			[ { id: 42, title: 'Template' } ],
			true,
			'',
			'',
			false,
			false,
		];
		let stateIndex = 0;

		global.window.wp.apiFetch
			.mockReturnValueOnce( postRequest.promise )
			.mockReturnValueOnce( templateRequest.promise )
			.mockReturnValueOnce( previewRequest.promise );
		global.window.wp.element.useState.mockImplementation(
			( initialValue ) => {
				const index = stateIndex;
				stateIndex += 1;
				const setter = jest.fn();
				stateSetters.push( setter );

				return [ stateValues[ index ] ?? initialValue, setter ];
			}
		);

		settings.edit( {
			attributes: { postId: 123, templateId: 42 },
			setAttributes: jest.fn(),
		} );

		const cleanups = [ effects[ 0 ](), effects[ 1 ](), effects[ 3 ]() ];
		stateSetters.forEach( ( setter ) => setter.mockClear() );
		cleanups.forEach( ( cleanup ) => cleanup() );

		postRequest.resolve( [ { id: 123, title: 'Obsolete post' } ] );
		templateRequest.reject( new Error( 'Obsolete template failure' ) );
		previewRequest.resolve( { html: '<p>Obsolete preview</p>' } );
		await flushPromises();

		stateSetters.forEach( ( setter ) => {
			expect( setter ).not.toHaveBeenCalled();
		} );
	} );

	it( 'selects a post optimistically without a duplicate request', () => {
		const { registerBlockType, stateSetters } = loadBlockScript();
		const settings = registerBlockType.mock.calls[ 0 ][ 1 ];
		const setAttributes = jest.fn();
		const tree = settings.edit( {
			attributes: {},
			setAttributes,
		} );
		const dropdown = findNodes(
			tree,
			( node ) => 'Dropdown' === node.type
		)[ 0 ];
		const picker = dropdown.props.renderContent( { onClose: jest.fn() } );
		const linkControl = findNodes(
			picker,
			( node ) => 'LinkControl' === node.type
		)[ 0 ];

		linkControl.props.onChange( {
			id: 123,
			kind: 'post-type',
			title: 'Selected target',
			type: 'post',
			url: 'https://example.test/selected-target/',
		} );

		expect( setAttributes ).toHaveBeenCalledWith( {
			postId: 123,
			templateId: 0,
		} );
		expect( stateSetters[ 0 ] ).toHaveBeenCalledWith( {
			id: 123,
			postType: 'post',
			postTypeLabel: 'post',
			status: 'publish',
			statusLabel: '',
			title: 'Selected target',
		} );
		expect( global.window.wp.apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'passes numeric contextPostId to /templates and /preview and omits non-numeric site-editor IDs', () => {
		const { effects: numericEffects, registerBlockType: numericRegister } = loadBlockScript( {
			currentPostId: 99,
		} );
		const numericSettings = numericRegister.mock.calls[ 0 ][ 1 ];
		const numericStates = [
			{ id: 123, postType: 'post', title: 'Selected post' },
			[ { id: 42, title: 'Template' } ],
			true,
			'',
			'',
			false,
			false,
		];
		let stateIndex = 0;
		global.window.wp.element.useState.mockImplementation(
			( initialValue ) => [ numericStates[ stateIndex++ ] ?? initialValue, jest.fn() ]
		);

		numericSettings.edit( {
			attributes: { postId: 123, templateId: 42 },
			setAttributes: jest.fn(),
		} );
		numericEffects[ 1 ]();
		numericEffects[ 3 ]();

		expect( global.window.wp.apiFetch ).toHaveBeenNthCalledWith( 1, {
			path: '/pwts/v1/templates?post_type=post&post_id=123&contextPostId=99',
		} );
		expect( global.window.wp.apiFetch ).toHaveBeenNthCalledWith( 2, {
			path: '/pwts/v1/preview',
			method: 'POST',
			data: {
				postId: 123,
				templateId: 42,
				contextPostId: 99,
			},
		} );

		const { effects: slugEffects, registerBlockType: slugRegister } = loadBlockScript( {
			currentPostId: 'twentytwentyfive//home',
		} );
		const slugSettings = slugRegister.mock.calls[ 0 ][ 1 ];
		stateIndex = 0;
		global.window.wp.element.useState.mockImplementation(
			( initialValue ) => [ numericStates[ stateIndex++ ] ?? initialValue, jest.fn() ]
		);

		slugSettings.edit( {
			attributes: { postId: 123, templateId: 42 },
			setAttributes: jest.fn(),
		} );
		slugEffects[ 1 ]();

		expect( global.window.wp.apiFetch ).toHaveBeenCalledWith( {
			path: '/pwts/v1/templates?post_type=post&post_id=123',
		} );
	} );
} );
