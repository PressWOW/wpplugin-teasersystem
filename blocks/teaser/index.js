( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! config ) {
		return;
	}

	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const apiFetch = wp.apiFetch;
	const registerBlockType = wp.blocks.registerBlockType;
	const useEffect = wp.element.useEffect;
	const useState = wp.element.useState;
	const components = wp.components;
	const blockEditor = wp.blockEditor;
	const LinkControl = blockEditor.LinkControl;
	const useBlockProps =
		blockEditor.useBlockProps ||
		function ( props ) {
			return props || {};
		};

	function buildPath( route, params ) {
		const query = Object.keys( params || {} )
			.filter( function ( key ) {
				return (
					params[ key ] !== undefined &&
					params[ key ] !== null &&
					params[ key ] !== ''
				);
			} )
			.map( function ( key ) {
				return (
					encodeURIComponent( key ) +
					'=' +
					encodeURIComponent( params[ key ] )
				);
			} )
			.join( '&' );

		return config.restNamespace + route + ( query ? '?' + query : '' );
	}

	function getContextPostId() {
		const editorStore =
			wp.data && wp.data.select ? wp.data.select( 'core/editor' ) : null;
		const rawId =
			editorStore && editorStore.getCurrentPostId
				? editorStore.getCurrentPostId()
				: 0;

		if (
			'number' === typeof rawId &&
			Number.isInteger( rawId ) &&
			rawId > 0
		) {
			return rawId;
		}

		if ( 'string' === typeof rawId && /^\d+$/.test( rawId ) ) {
			const parsed = parseInt( rawId, 10 );
			return parsed > 0 ? parsed : 0;
		}

		return 0;
	}

	function postStatusLabel( post ) {
		if ( ! post || post.status === 'publish' ) {
			return '';
		}

		return post.statusLabel || post.status;
	}

	function TemplateRadioControl( props ) {
		return el( components.RadioControl, {
			label: props.label || __( 'Template', 'presswow-teasersystem' ),
			selected: String( props.value || 0 ),
			options: [
				{ label: __( 'Default', 'presswow-teasersystem' ), value: '0' },
			].concat(
				( props.templates || [] ).map( function ( template ) {
					return {
						label: template.title,
						value: String( template.id ),
					};
				} )
			),
			onChange( value ) {
				props.onChange( parseInt( value, 10 ) || 0 );
			},
		} );
	}

	function templateMatchesId( template, id ) {
		const templateId = parseInt( id || 0, 10 );
		const translationIds = Array.isArray( template.translationIds )
			? template.translationIds
			: [];

		return (
			template.id === templateId ||
			translationIds.indexOf( templateId ) !== -1
		);
	}

	function findTemplateForId( templates, id ) {
		return ( templates || [] ).find( function ( template ) {
			return templateMatchesId( template, id );
		} );
	}

	function StatusBar( props ) {
		return el(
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
					props.issues.join( ' · ' )
				)
			)
		);
	}

	function TeaserToolbar( props ) {
		return el(
			blockEditor.BlockControls,
			{ group: 'block' },
			el(
				components.ToolbarGroup,
				null,
				el( components.Dropdown, {
					className: 'pwts-editor-toolbar-dropdown',
					popoverProps: {
						placement: 'bottom',
						offset: 8,
						shift: true,
						focusOnMount: 'firstElement',
					},
					renderToggle( toggleProps ) {
						return el( components.ToolbarButton, {
							icon: 'admin-links',
							isPressed: toggleProps.isOpen,
							label: props.selectedPost
								? __(
										'Change linked post',
										'presswow-teasersystem'
									)
								: __(
										'Select linked post',
										'presswow-teasersystem'
									),
							onClick: toggleProps.onToggle,
						} );
					},
					renderContent( contentProps ) {
						return LinkControl
							? el( LinkControl, {
									value: props.linkValue,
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
										subtype:
											config.publicPostTypeNames ||
											undefined,
									},
									onChange( link ) {
										props.onPostChange( link );
										contentProps.onClose();
									},
									onRemove() {
										props.onPostRemove();
										contentProps.onClose();
									},
								} )
							: el(
									components.Notice,
									{ status: 'error', isDismissible: false },
									__(
										'The WordPress post picker is not available.',
										'presswow-teasersystem'
									)
								);
					},
				} ),
				props.selectedPost
					? el( components.ToolbarButton, {
							icon: 'no-alt',
							label: __(
								'Remove linked post',
								'presswow-teasersystem'
							),
							onClick: props.onPostRemove,
						} )
					: null
			)
		);
	}

	function TeaserInspectorControls( props ) {
		if ( ! blockEditor.InspectorControls ) {
			return null;
		}

		let content = null;

		if ( ! props.selectedPost ) {
			content = el(
				'p',
				{ className: 'pwts-editor-muted' },
				__(
					'Select a linked post before choosing a teaser template.',
					'presswow-teasersystem'
				)
			);
		} else if ( ! props.templatesLoaded ) {
			content = el( components.Spinner );
		} else {
			content = el( TemplateRadioControl, {
				value: props.templateId,
				templates: props.templates,
				onChange: props.onTemplateChange,
			} );
		}

		return el(
			blockEditor.InspectorControls,
			null,
			el(
				components.PanelBody,
				{
					title: __( 'Teaser template', 'presswow-teasersystem' ),
					initialOpen: true,
				},
				content
			)
		);
	}

	function TeaserEdit( props ) {
		const attributes = props.attributes;
		const setAttributes = props.setAttributes;
		const postId = parseInt( attributes.postId || 0, 10 );
		const templateId = parseInt( attributes.templateId || 0, 10 );
		const selectedPostState = useState( null );
		const selectedPost = selectedPostState[ 0 ];
		const setSelectedPost = selectedPostState[ 1 ];
		const templatesState = useState( [] );
		const templates = templatesState[ 0 ];
		const setTemplates = templatesState[ 1 ];
		const templatesLoadedState = useState( false );
		const templatesLoaded = templatesLoadedState[ 0 ];
		const setTemplatesLoaded = templatesLoadedState[ 1 ];
		const previewState = useState( '' );
		const previewHtml = previewState[ 0 ];
		const setPreviewHtml = previewState[ 1 ];
		const previewErrorState = useState( '' );
		const previewError = previewErrorState[ 0 ];
		const setPreviewError = previewErrorState[ 1 ];
		const selectedPostLoadingState = useState( false );
		const selectedPostLoading = selectedPostLoadingState[ 0 ];
		const setSelectedPostLoading = selectedPostLoadingState[ 1 ];
		const loadingState = useState( false );
		const loading = loadingState[ 0 ];
		const setLoading = loadingState[ 1 ];
		const selectedPostId = selectedPost ? selectedPost.id : 0;
		const selectedPostType = selectedPost ? selectedPost.postType : '';
		const contextPostId = getContextPostId();

		useEffect(
			function () {
				let cancelled = false;

				if ( ! postId ) {
					setSelectedPost( null );
					setSelectedPostLoading( false );
					return;
				}

				setSelectedPostLoading( true );
				apiFetch( {
					path: buildPath( '/search-posts', { post_id: postId } ),
				} )
					.then( function ( posts ) {
						if ( ! cancelled ) {
							setSelectedPost( posts[ 0 ] || null );
						}
					} )
					.catch( function () {
						if ( ! cancelled ) {
							setSelectedPost( null );
						}
					} )
					.finally( function () {
						if ( ! cancelled ) {
							setSelectedPostLoading( false );
						}
					} );

				return function () {
					cancelled = true;
				};
			},
			[ postId, setSelectedPost, setSelectedPostLoading ]
		);

		useEffect(
			function () {
				let cancelled = false;

				setTemplatesLoaded( false );

				if ( ! selectedPostId ) {
					setTemplates( [] );
					return;
				}

				apiFetch( {
					path: buildPath( '/templates', {
						post_type: selectedPostType,
						post_id: selectedPostId,
						contextPostId:
							contextPostId > 0 ? contextPostId : undefined,
					} ),
				} )
					.then( function ( nextTemplates ) {
						if ( ! cancelled ) {
							setTemplates( nextTemplates );
						}
					} )
					.catch( function () {
						if ( ! cancelled ) {
							setTemplates( [] );
						}
					} )
					.finally( function () {
						if ( ! cancelled ) {
							setTemplatesLoaded( true );
						}
					} );

				return function () {
					cancelled = true;
				};
			},
			[
				selectedPostId,
				selectedPostType,
				contextPostId,
				setTemplates,
				setTemplatesLoaded,
			]
		);

		useEffect(
			function () {
				const translatedTemplate =
					templateId > 0 && templatesLoaded
						? findTemplateForId( templates, templateId )
						: null;

				if (
					translatedTemplate &&
					translatedTemplate.id !== templateId
				) {
					setAttributes( { templateId: translatedTemplate.id } );
				}
			},
			[ templateId, templatesLoaded, templates, setAttributes ]
		);

		useEffect(
			function () {
				let cancelled = false;

				setPreviewError( '' );

				if ( ! postId || ! selectedPostId || ! templatesLoaded ) {
					setPreviewHtml( '' );
					return;
				}

				if ( 0 === templates.length ) {
					setPreviewHtml( '' );
					return;
				}

				setLoading( true );
				apiFetch( {
					path: config.restNamespace + '/preview',
					method: 'POST',
					data: {
						postId,
						templateId,
						contextPostId,
					},
				} )
					.then( function ( response ) {
						if ( ! cancelled ) {
							setPreviewHtml( response.html || '' );
						}
					} )
					.catch( function ( error ) {
						if ( ! cancelled ) {
							setPreviewHtml( '' );
							setPreviewError(
								error.message ||
									__(
										'Preview failed.',
										'presswow-teasersystem'
									)
							);
						}
					} )
					.finally( function () {
						if ( ! cancelled ) {
							setLoading( false );
						}
					} );

				return function () {
					cancelled = true;
				};
			},
			[
				postId,
				templateId,
				selectedPostId,
				contextPostId,
				templatesLoaded,
				templates.length,
				setLoading,
				setPreviewError,
				setPreviewHtml,
			]
		);

		function selectPost( link ) {
			const id = parseInt( link && link.id ? link.id : 0, 10 );
			if ( ! id || link.kind !== 'post-type' ) {
				removePost();
				return;
			}

			setAttributes( { postId: id, templateId: 0 } );
			setSelectedPost( {
				id,
				title: link.title || '',
				postType: link.type || '',
				postTypeLabel: link.type || '',
				status: 'publish',
				statusLabel: '',
			} );
		}

		function removePost() {
			setAttributes( { postId: 0, templateId: 0 } );
			setSelectedPost( null );
			setPreviewHtml( '' );
		}

		function preventEditorLinkNavigation( event ) {
			if (
				event.target &&
				event.target.closest &&
				event.target.closest( 'a' )
			) {
				event.preventDefault();
			}
		}

		const linkValue = postId
			? {
					id: postId,
					title: selectedPost ? selectedPost.title : '',
					type: selectedPost ? selectedPost.postType : undefined,
					kind: 'post-type',
					url: selectedPost ? selectedPost.url : undefined,
				}
			: undefined;
		const selectedTemplate = findTemplateForId( templates, templateId );
		const issues = [];

		if ( ! postId ) {
			issues.push( __( 'No post selected.', 'presswow-teasersystem' ) );
		} else if ( ! selectedPost && ! selectedPostLoading ) {
			issues.push(
				__( 'Selected post is not available.', 'presswow-teasersystem' )
			);
		}

		if ( selectedPost && postStatusLabel( selectedPost ) ) {
			issues.push(
				__(
					'Target post is unpublished or private.',
					'presswow-teasersystem'
				)
			);
		}

		if ( selectedPost && templatesLoaded && 0 === templates.length ) {
			issues.push(
				__(
					'No teaser template is assigned to this post type.',
					'presswow-teasersystem'
				)
			);
		}

		if (
			selectedPost &&
			templatesLoaded &&
			templateId > 0 &&
			! selectedTemplate
		) {
			issues.push(
				__(
					'Selected teaser template is not available for this post type.',
					'presswow-teasersystem'
				)
			);
		}

		if ( previewError ) {
			issues.push( previewError );
		}

		return el(
			wp.element.Fragment,
			null,
			el( TeaserToolbar, {
				linkValue,
				selectedPost,
				onPostChange: selectPost,
				onPostRemove: removePost,
			} ),
			el( TeaserInspectorControls, {
				selectedPost,
				templateId,
				templates,
				templatesLoaded,
				onTemplateChange( value ) {
					setAttributes( { templateId: value } );
				},
			} ),
			el(
				'div',
				useBlockProps( { className: 'pwts-editor-block' } ),
				issues.length ? el( StatusBar, { issues } ) : null,
				loading ? el( components.Spinner ) : null,
				previewHtml
					? el( 'div', {
							className: 'pwts-editor-preview',
							dangerouslySetInnerHTML: { __html: previewHtml },
							onAuxClickCapture: preventEditorLinkNavigation,
							onClickCapture: preventEditorLinkNavigation,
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
						)
			)
		);
	}

	registerBlockType( 'pwts/teaser', {
		edit: TeaserEdit,
		save() {
			return null;
		},
	} );
} )( window.wp, window.pwtsEditorConfig );
