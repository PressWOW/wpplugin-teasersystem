( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! config ) {
		return;
	}

	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const apiFetch = wp.apiFetch;
	const registerPlugin = wp.plugins.registerPlugin;
	const useCallback = wp.element.useCallback;
	const useEffect = wp.element.useEffect;
	const useMemo = wp.element.useMemo;
	const useState = wp.element.useState;
	const useSelect = wp.data.useSelect;
	const useEntityProp =
		wp.coreData && wp.coreData.useEntityProp
			? wp.coreData.useEntityProp
			: wp.data.useEntityProp;
	const components = wp.components;
	const blockEditor = wp.blockEditor;
	const DocumentSettingPanel =
		wp.editor && wp.editor.PluginDocumentSettingPanel;
	const metaKeys = config.metaKeys;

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

	function TemplateSelect( props ) {
		return el( components.SelectControl, {
			label: props.label || __( 'Template', 'presswow-teasersystem' ),
			value: String( props.value || 0 ),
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

	function TeaserDocumentPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );
		const postId = useSelect( function ( select ) {
			const editor = select( 'core/editor' );
			return editor.getCurrentPostId ? editor.getCurrentPostId() : 0;
		}, [] );
		const metaProp = useEntityProp( 'postType', postType, 'meta' );
		const entityMeta = metaProp[ 0 ];
		const meta = useMemo(
			function () {
				return entityMeta || {};
			},
			[ entityMeta ]
		);
		const setMeta = metaProp[ 1 ];
		const postTypes = useMemo( function () {
			return Array.isArray( config.postTypes ) ? config.postTypes : [];
		}, [] );
		const templatesState = useState( [] );
		const templates = templatesState[ 0 ];
		const setTemplates = templatesState[ 1 ];
		const templatesLoadedState = useState( false );
		const templatesLoaded = templatesLoadedState[ 0 ];
		const setTemplatesLoaded = templatesLoadedState[ 1 ];
		const isTemplate = postType === config.templatePostType;
		const publicTypeNames = useMemo(
			function () {
				return postTypes.map( function ( item ) {
					return item.name;
				} );
			},
			[ postTypes ]
		);
		const isPublicPostType = publicTypeNames.indexOf( postType ) !== -1;

		useEffect(
			function () {
				const editorDispatch =
					wp.data && wp.data.dispatch
						? wp.data.dispatch( 'core/editor' )
						: null;

				if (
					isTemplate &&
					editorDispatch &&
					editorDispatch.removeEditorPanel
				) {
					editorDispatch.removeEditorPanel( 'post-status' );
				}
			},
			[ isTemplate ]
		);

		useEffect(
			function () {
				let cancelled = false;

				setTemplatesLoaded( false );

				if ( isTemplate || ! postType || ! isPublicPostType ) {
					setTemplates( [] );
					return;
				}

				apiFetch( {
					path: buildPath( '/templates', {
						post_type: postType,
						post_id: postId,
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
				postType,
				postId,
				isTemplate,
				isPublicPostType,
				setTemplates,
				setTemplatesLoaded,
			]
		);

		const getLatestMeta = useCallback(
			function () {
				const editorStore =
					wp.data && wp.data.select
						? wp.data.select( 'core/editor' )
						: null;
				return editorStore && editorStore.getEditedPostAttribute
					? editorStore.getEditedPostAttribute( 'meta' ) || meta
					: meta;
			},
			[ meta ]
		);

		const updateMeta = useCallback(
			function ( key, value ) {
				const next = {};
				next[ key ] = value;
				setMeta( Object.assign( {}, getLatestMeta() || {}, next ) );
			},
			[ getLatestMeta, setMeta ]
		);

		function toggleArrayValue( key, value, checked ) {
			const latestMeta = getLatestMeta() || {};
			const current = Array.isArray( latestMeta[ key ] )
				? latestMeta[ key ]
				: [];
			const next = checked
				? current
						.concat( [ value ] )
						.filter( function ( item, index, list ) {
							return list.indexOf( item ) === index;
						} )
				: current.filter( function ( item ) {
						return item !== value;
					} );
			updateMeta( key, next );
		}

		useEffect(
			function () {
				const defaultTemplateId = parseInt(
					meta[ metaKeys.defaultTemplateId ] || 0,
					10
				);
				const translatedTemplate =
					defaultTemplateId > 0 && templatesLoaded
						? findTemplateForId( templates, defaultTemplateId )
						: null;

				if (
					translatedTemplate &&
					translatedTemplate.id !== defaultTemplateId
				) {
					updateMeta(
						metaKeys.defaultTemplateId,
						translatedTemplate.id
					);
				}
			},
			[ meta, templates, templatesLoaded, updateMeta ]
		);

		if ( ! isTemplate && ! isPublicPostType ) {
			return null;
		}

		return el(
			DocumentSettingPanel,
			{
				name: 'pwts-teaser-panel',
				title: __( 'Teaser', 'presswow-teasersystem' ),
				className: 'pwts-document-panel',
			},
			isTemplate
				? el( TemplateSettings, {
						meta,
						postTypes,
						updateMeta,
						toggleArrayValue,
					} )
				: el( PostTeaserSettings, {
						meta,
						templates,
						updateMeta,
					} )
		);
	}

	function TemplateSettings( props ) {
		const meta = props.meta;
		const assigned = Array.isArray( meta[ metaKeys.assignedPostTypes ] )
			? meta[ metaKeys.assignedPostTypes ]
			: [];
		const defaults = Array.isArray( meta[ metaKeys.defaultPostTypes ] )
			? meta[ metaKeys.defaultPostTypes ]
			: [];

		return el(
			components.Flex,
			{
				direction: 'column',
				gap: 4,
				align: 'stretch',
			},
			el(
				components.BaseControl,
				{
					id: 'pwts-assigned-post-types',
					label: __( 'Assigned post types', 'presswow-teasersystem' ),
					help: __(
						'Assign this template to public post types.',
						'presswow-teasersystem'
					),
				},
				el(
					'div',
					{
						id: 'pwts-assigned-post-types',
						className: 'pwts-editor-checkbox-list',
					},
					props.postTypes.map( function ( item ) {
						return el( components.CheckboxControl, {
							key: item.name,
							label: item.label,
							checked: assigned.indexOf( item.name ) !== -1,
							onChange( checked ) {
								props.toggleArrayValue(
									metaKeys.assignedPostTypes,
									item.name,
									checked
								);
								if (
									! checked &&
									defaults.indexOf( item.name ) !== -1
								) {
									props.toggleArrayValue(
										metaKeys.defaultPostTypes,
										item.name,
										false
									);
								}
							},
						} );
					} )
				)
			),
			el(
				components.BaseControl,
				{
					id: 'pwts-default-post-types',
					label: __( 'Default post types', 'presswow-teasersystem' ),
					help: __(
						'Mark this template as the default for assigned post types.',
						'presswow-teasersystem'
					),
				},
				el(
					'div',
					{
						id: 'pwts-default-post-types',
						className: 'pwts-editor-checkbox-list',
					},
					props.postTypes.map( function ( item ) {
						const enabled = assigned.indexOf( item.name ) !== -1;
						return el( components.CheckboxControl, {
							key: item.name,
							label: item.label,
							disabled: ! enabled,
							checked:
								enabled && defaults.indexOf( item.name ) !== -1,
							onChange( checked ) {
								props.toggleArrayValue(
									metaKeys.defaultPostTypes,
									item.name,
									checked
								);
							},
						} );
					} )
				)
			),
			el( components.ToggleControl, {
				label: __( 'Whole teaser clickable', 'presswow-teasersystem' ),
				checked: !! meta[ metaKeys.wholeClickable ],
				onChange( value ) {
					props.updateMeta( metaKeys.wholeClickable, !! value );
				},
			} )
		);
	}

	function PostTeaserSettings( props ) {
		const meta = props.meta;
		const imageId = parseInt( meta[ metaKeys.imageOverrideId ] || 0, 10 );
		const image = useSelect(
			function ( select ) {
				const core = select( 'core' );
				if ( ! imageId || ! core ) {
					return null;
				}

				if ( core.getEntityRecord ) {
					return core.getEntityRecord(
						'postType',
						'attachment',
						imageId
					);
				}

				return core.getMedia ? core.getMedia( imageId ) : null;
			},
			[ imageId ]
		);
		let imageUrl = '';
		if (
			image &&
			image.media_details &&
			image.media_details.sizes &&
			image.media_details.sizes.thumbnail
		) {
			imageUrl = image.media_details.sizes.thumbnail.source_url;
		} else if ( image && image.source_url ) {
			imageUrl = image.source_url;
		}
		const imageAlt =
			image && image.alt_text
				? image.alt_text
				: __( 'Selected teaser image', 'presswow-teasersystem' );
		let imagePreview = null;
		if ( imageId && imageUrl ) {
			imagePreview = el(
				'figure',
				{ className: 'pwts-editor-image__preview' },
				el( 'img', { src: imageUrl, alt: imageAlt } )
			);
		} else if ( imageId ) {
			imagePreview = el( components.Spinner );
		}

		return el(
			components.Flex,
			{
				direction: 'column',
				gap: 4,
				align: 'stretch',
			},
			el( TemplateSelect, {
				label: __( 'Default teaser template', 'presswow-teasersystem' ),
				value: parseInt( meta[ metaKeys.defaultTemplateId ] || 0, 10 ),
				templates: props.templates,
				onChange( value ) {
					props.updateMeta( metaKeys.defaultTemplateId, value );
				},
			} ),
			el( components.TextControl, {
				label: __( 'Teaser title override', 'presswow-teasersystem' ),
				value: meta[ metaKeys.titleOverride ] || '',
				onChange( value ) {
					props.updateMeta( metaKeys.titleOverride, value );
				},
			} ),
			el( components.TextareaControl, {
				label: __( 'Teaser excerpt override', 'presswow-teasersystem' ),
				value: meta[ metaKeys.excerptOverride ] || '',
				onChange( value ) {
					props.updateMeta( metaKeys.excerptOverride, value );
				},
			} ),
			el(
				components.BaseControl,
				{
					id: 'pwts-teaser-image-override',
					label: __(
						'Teaser image override',
						'presswow-teasersystem'
					),
				},
				el(
					blockEditor.MediaUploadCheck,
					null,
					el( blockEditor.MediaUpload, {
						onSelect( media ) {
							props.updateMeta(
								metaKeys.imageOverrideId,
								media && media.id ? media.id : 0
							);
						},
						allowedTypes: [ 'image' ],
						value: imageId,
						render( renderProps ) {
							return el(
								'div',
								{ className: 'pwts-editor-image' },
								imagePreview,
								el(
									'div',
									{ className: 'pwts-editor-image__actions' },
									el(
										components.Button,
										{
											variant: 'secondary',
											onClick: renderProps.open,
										},
										imageId
											? __(
													'Replace image',
													'presswow-teasersystem'
												)
											: __(
													'Select image',
													'presswow-teasersystem'
												)
									),
									imageId
										? el(
												components.Button,
												{
													isDestructive: true,
													variant: 'link',
													onClick() {
														props.updateMeta(
															metaKeys.imageOverrideId,
															0
														);
													},
												},
												__(
													'Remove',
													'presswow-teasersystem'
												)
											)
										: null
								)
							);
						},
					} )
				)
			)
		);
	}

	if ( DocumentSettingPanel && useEntityProp ) {
		registerPlugin( 'pwts-teaser-settings', {
			render: TeaserDocumentPanel,
			icon: 'welcome-widgets-menus',
		} );
	}
} )( window.wp, window.pwtsEditorConfig );
