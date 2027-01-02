( ( wp, config ) => {
	'use strict';

	if ( ! wp || ! config ) {
		return;
	}

	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { __ } = wp.i18n;
	const { apiFetch } = wp;
	const { BlockControls, InspectorControls, LinkControl, useBlockProps } =
		wp.blockEditor;
	const {
		Dropdown,
		PanelBody,
		RadioControl,
		Spinner,
		ToolbarButton,
		ToolbarGroup,
	} = wp.components;

	const icon = el(
		'svg',
		{
			xmlns: 'http://www.w3.org/2000/svg',
			viewBox: '0 0 24 24',
			width: 24,
			height: 24,
			fill: 'currentColor',
			'aria-hidden': true,
			focusable: 'false',
		},
		el( 'path', {
			d: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm0 1.5a.5.5 0 0 0-.5.5v5.5h15V5a.5.5 0 0 0-.5-.5H5zM4.5 12v7a.5.5 0 0 0 .5.5h14a.5.5 0 0 0 .5-.5v-7h-15zM7 13.5h10V15H7v-1.5zm0 3h6V18H7v-1.5z',
		} )
	);

	const buildPath = ( route, params ) => {
		const qs = new URLSearchParams(
			Object.entries( params ).filter(
				( [ , v ] ) => v !== undefined && v !== null && v !== ''
			)
		).toString();
		return config.restNamespace + route + ( qs ? '?' + qs : '' );
	};

	const parsePosInt = ( raw ) =>
		/^\d+$/.test( String( raw ?? '' ) ) ? Number( raw ) : 0;

	const findTemplate = ( templates, id ) => {
		const tid = parseInt( id || 0, 10 );
		return ( templates || [] ).find(
			( t ) => t.id === tid || t.translationIds?.includes( tid )
		);
	};

	const preventLinkNav = ( e ) => {
		if ( e.target?.closest?.( 'a' ) ) {
			e.preventDefault();
		}
	};

	const readContextPostId = () =>
		wp.data.useSelect(
			( s ) => parsePosInt( s( 'core/editor' )?.getCurrentPostId?.() ),
			[]
		);

	const runFetch = ( req, onData, onError, onDone ) => {
		let active = true;
		apiFetch( req )
			.then( ( data ) => active && onData( data ) )
			.catch( ( err ) => active && onError( err ) )
			.finally( () => active && onDone() );
		return () => {
			active = false;
		};
	};

	function renderToolbar( linkValue, selectedPost, onSelect, onRemove ) {
		const pickLabel = selectedPost
			? __( 'Change linked post', 'presswow-teasersystem' )
			: __( 'Select linked post', 'presswow-teasersystem' );
		const picker = ( { onClose } ) =>
			el( LinkControl, {
				value: linkValue,
				searchInputPlaceholder: __(
					'Search for a post to tease…',
					'presswow-teasersystem'
				),
				forceIsEditingLink: true,
				showInitialSuggestions: true,
				withCreateSuggestion: false,
				noDirectEntry: true,
				noURLSuggestion: true,
				settings: [],
				suggestionsQuery: {
					type: 'post',
					subtype: config.publicPostTypeNames || undefined,
				},
				onChange( link ) {
					onSelect( link );
					onClose();
				},
				onRemove() {
					onRemove();
					onClose();
				},
			} );

		return el(
			BlockControls,
			{ group: 'block' },
			el(
				ToolbarGroup,
				null,
				el( Dropdown, {
					className: 'pwts-editor-toolbar-dropdown',
					popoverProps: {
						placement: 'bottom',
						offset: 8,
						shift: true,
						focusOnMount: 'firstElement',
					},
					renderToggle: ( { isOpen, onToggle } ) =>
						el( ToolbarButton, {
							icon: 'admin-links',
							isPressed: isOpen,
							label: pickLabel,
							onClick: onToggle,
						} ),
					renderContent: picker,
				} ),
				selectedPost &&
					el( ToolbarButton, {
						icon: 'no-alt',
						label: __(
							'Remove linked post',
							'presswow-teasersystem'
						),
						onClick: onRemove,
					} )
			)
		);
	}

	function renderInspector(
		selectedPost,
		templateId,
		templates,
		loaded,
		on
	) {
		let body = el( Spinner );
		if ( ! selectedPost ) {
			body = el(
				'p',
				{ className: 'pwts-editor-muted' },
				__(
					'Select a linked post before choosing a teaser template.',
					'presswow-teasersystem'
				)
			);
		} else if ( loaded ) {
			body = el( RadioControl, {
				label: __( 'Template', 'presswow-teasersystem' ),
				selected: String( templateId || 0 ),
				options: [
					{
						label: __( 'Default', 'presswow-teasersystem' ),
						value: '0',
					},
					...templates.map( ( t ) => ( {
						label: t.title,
						value: String( t.id ),
					} ) ),
				],
				onChange: ( v ) => on( parseInt( v, 10 ) || 0 ),
			} );
		}

		return el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{
					title: __( 'Teaser template', 'presswow-teasersystem' ),
					initialOpen: true,
				},
				body
			)
		);
	}

	function TeaserEdit( { attributes, setAttributes } ) {
		const postId = parseInt( attributes.postId || 0, 10 );
		const templateId = parseInt( attributes.templateId || 0, 10 );
		const [ selectedPost, setSelectedPost ] = useState( null );
		const [ templates, setTemplates ] = useState( [] );
		const [ templatesLoaded, setTemplatesLoaded ] = useState( false );
		const [ previewHtml, setPreviewHtml ] = useState( '' );
		const [ previewError, setPreviewError ] = useState( '' );
		const [ selectedPostLoading, setSelectedPostLoading ] =
			useState( false );
		const [ loading, setLoading ] = useState( false );

		const selectedPostId = selectedPost?.id || 0;
		const selectedPostType = selectedPost?.postType || '';
		const contextPostId = readContextPostId();

		useEffect( () => {
			if ( ! postId ) {
				setSelectedPost( null );
				setSelectedPostLoading( false );
				return;
			}
			setSelectedPostLoading( true );
			return runFetch(
				{ path: buildPath( '/search-posts', { post_id: postId } ) },
				( posts ) => setSelectedPost( posts[ 0 ] || null ),
				() => setSelectedPost( null ),
				() => setSelectedPostLoading( false )
			);
		}, [ postId ] );

		useEffect( () => {
			setTemplatesLoaded( false );
			if ( ! selectedPostId ) {
				setTemplates( [] );
				return;
			}
			return runFetch(
				{
					path: buildPath( '/templates', {
						post_type: selectedPostType,
						post_id: selectedPostId,
						contextPostId:
							contextPostId > 0 ? contextPostId : undefined,
					} ),
				},
				setTemplates,
				() => setTemplates( [] ),
				() => setTemplatesLoaded( true )
			);
		}, [ selectedPostId, selectedPostType, contextPostId ] );

		useEffect( () => {
			const match =
				templateId > 0 && templatesLoaded
					? findTemplate( templates, templateId )
					: null;
			if ( match && match.id !== templateId ) {
				setAttributes( { templateId: match.id } );
			}
		}, [ templateId, templatesLoaded, templates, setAttributes ] );

		useEffect( () => {
			setPreviewError( '' );
			if ( ! postId ) {
				setPreviewHtml( '' );
				setLoading( false );
				return;
			}
			setLoading( true );
			return runFetch(
				{
					path: config.restNamespace + '/preview',
					method: 'POST',
					data: { postId, templateId, contextPostId },
				},
				( res ) => setPreviewHtml( res.html || '' ),
				( err ) => {
					setPreviewHtml( '' );
					setPreviewError(
						err.message ||
							__( 'Preview failed.', 'presswow-teasersystem' )
					);
				},
				() => setLoading( false )
			);
		}, [ postId, templateId, contextPostId ] );

		const removePost = () => {
			setAttributes( { postId: 0, templateId: 0 } );
			setSelectedPost( null );
			setPreviewHtml( '' );
		};

		const selectPost = ( link ) => {
			const id = parseInt( link?.id || 0, 10 );
			if ( ! id || link.kind !== 'post-type' ) {
				removePost();
				return;
			}
			setAttributes( { postId: id, templateId: 0 } );
			setSelectedPost( {
				id,
				title: link.title || '',
				url: link.url || '',
				postType: link.type || '',
				status: 'publish',
			} );
		};

		const hasTemplates =
			! selectedPost || ! templatesLoaded || templates.length > 0;
		const issues = [];
		const warn = ( cond, msg ) => cond && issues.push( msg );
		warn( ! postId, __( 'No post selected.', 'presswow-teasersystem' ) );
		warn(
			postId && ! selectedPost && ! selectedPostLoading,
			__( 'Selected post is not available.', 'presswow-teasersystem' )
		);
		warn(
			selectedPost?.status && selectedPost.status !== 'publish',
			__(
				'Target post is unpublished or private.',
				'presswow-teasersystem'
			)
		);
		warn(
			selectedPost && templatesLoaded && templates.length === 0,
			__(
				'No teaser template is assigned to this post type.',
				'presswow-teasersystem'
			)
		);
		warn(
			selectedPost &&
				templatesLoaded &&
				templateId > 0 &&
				! findTemplate( templates, templateId ),
			__(
				'Selected teaser template is not available for this post type.',
				'presswow-teasersystem'
			)
		);
		warn( previewError && selectedPost && hasTemplates, previewError );

		const linkValue = postId
			? {
					id: postId,
					title: selectedPost?.title || '',
					type: selectedPost?.postType,
					kind: 'post-type',
					url: selectedPost?.url,
				}
			: undefined;

		const statusBar =
			issues.length > 0 &&
			el(
				'div',
				{ className: 'pwts-editor-statusbar', role: 'status' },
				el(
					'div',
					{ className: 'pwts-editor-statusbar__item' },
					el(
						'span',
						{ className: 'pwts-editor-statusbar__label' },
						__( 'Teaser', 'presswow-teasersystem' )
					),
					el(
						'span',
						{ className: 'pwts-editor-statusbar__value' },
						issues.join( ' · ' )
					)
				)
			);

		const showPreview = Boolean(
			previewHtml &&
			( selectedPost || selectedPostLoading ) &&
			hasTemplates
		);
		const canvas = showPreview
			? el( 'div', {
					className: 'pwts-editor-preview',
					dangerouslySetInnerHTML: { __html: previewHtml },
					onAuxClickCapture: preventLinkNav,
					onClickCapture: preventLinkNav,
				} )
			: el(
					'div',
					{ className: 'pwts-editor-empty' },
					el(
						'p',
						{ className: 'pwts-editor-muted' },
						__(
							'Use the block toolbar to select a post.',
							'presswow-teasersystem'
						)
					)
				);

		return el(
			Fragment,
			null,
			renderToolbar( linkValue, selectedPost, selectPost, removePost ),
			renderInspector(
				selectedPost,
				templateId,
				templates,
				templatesLoaded,
				( id ) => setAttributes( { templateId: id } )
			),
			el(
				'div',
				useBlockProps( { className: 'pwts-editor-block' } ),
				statusBar,
				loading && el( Spinner ),
				canvas
			)
		);
	}

	wp.blocks.updateCategory?.( 'pwts', { icon } );
	wp.blocks.registerBlockType( 'pwts/teaser', {
		icon,
		edit: TeaserEdit,
		save: () => null,
	} );
} )( window.wp, window.pwtsEditorConfig );
