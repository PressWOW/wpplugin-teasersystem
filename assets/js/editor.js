( ( wp, config ) => {
	'use strict';

	if ( ! wp || ! config ) {
		return;
	}

	const { createElement: el, useCallback, useEffect, useState } = wp.element;
	const { __ } = wp.i18n;
	const { apiFetch, blockEditor } = wp;
	const {
		BaseControl,
		Button,
		CheckboxControl,
		Flex,
		SelectControl,
		Spinner,
		TextareaControl,
		TextControl,
		ToggleControl,
	} = wp.components;
	const { metaKeys: K } = config;
	const postTypes = Array.isArray( config.postTypes ) ? config.postTypes : [];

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

	const toggle = ( list, val, on ) =>
		on
			? [ ...new Set( [ ...list, val ] ) ]
			: list.filter( ( item ) => item !== val );

	const checkboxGroup = ( id, label, help, values, enabled, onToggle ) =>
		el(
			BaseControl,
			{ key: id, id, label, help },
			el(
				'div',
				{ id, className: 'pwts-editor-checkbox-list' },
				postTypes.map( ( pt ) => {
					const active = ! enabled || enabled.includes( pt.name );
					return el( CheckboxControl, {
						key: pt.name,
						label: pt.label,
						disabled: ! active,
						checked: active && values.includes( pt.name ),
						onChange: ( c ) => onToggle( pt.name, c ),
					} );
				} )
			)
		);

	function ImageOverrideField( { imageId, onChange } ) {
		const { image, isResolving } = wp.data.useSelect(
			( s ) => {
				if ( ! ( imageId > 0 ) ) {
					return { image: null, isResolving: false };
				}
				const core = s( 'core' );
				const args = [ 'postType', 'attachment', imageId ];
				const record = core?.getEntityRecord?.( ...args ) || null;
				const active = Boolean(
					core?.isResolving?.( 'getEntityRecord', args )
				);
				const pending =
					! record &&
					core?.hasFinishedResolution?.( 'getEntityRecord', args ) ===
						false &&
					! core?.hasResolutionFailed?.( 'getEntityRecord', args );
				return { image: record, isResolving: active || pending };
			},
			[ imageId ]
		);
		const url =
			image?.media_details?.sizes?.thumbnail?.source_url ||
			image?.source_url ||
			'';
		let preview = null;
		if ( imageId && url ) {
			const alt =
				image?.alt_text ||
				__( 'Selected teaser image', 'presswow-teasersystem' );
			preview = el(
				'figure',
				{ className: 'pwts-editor-image__preview' },
				el( 'img', { src: url, alt } )
			);
		} else if ( imageId && isResolving ) {
			preview = el( Spinner );
		}

		const renderUpload = ( { open } ) => {
			const pickLabel = imageId
				? __( 'Replace image', 'presswow-teasersystem' )
				: __( 'Select image', 'presswow-teasersystem' );
			return el(
				'div',
				{ className: 'pwts-editor-image' },
				preview,
				el(
					'div',
					{ className: 'pwts-editor-image__actions' },
					el(
						Button,
						{ variant: 'secondary', onClick: open },
						pickLabel
					),
					imageId &&
						el(
							Button,
							{
								isDestructive: true,
								variant: 'link',
								onClick: () => onChange( 0 ),
							},
							__( 'Remove', 'presswow-teasersystem' )
						)
				)
			);
		};

		return el(
			BaseControl,
			{
				id: 'pwts-teaser-image-override',
				label: __( 'Teaser image override', 'presswow-teasersystem' ),
			},
			el(
				blockEditor.MediaUploadCheck,
				null,
				el( blockEditor.MediaUpload, {
					onSelect: ( media ) => onChange( media?.id || 0 ),
					allowedTypes: [ 'image' ],
					value: imageId,
					render: renderUpload,
				} )
			)
		);
	}

	function templateControls( meta, patchMeta ) {
		const assigned = Array.isArray( meta[ K.assignedPostTypes ] )
			? meta[ K.assignedPostTypes ]
			: [];
		const defaults = Array.isArray( meta[ K.defaultPostTypes ] )
			? meta[ K.defaultPostTypes ]
			: [];
		const onAssigned = ( name, on ) => {
			const patch = {
				[ K.assignedPostTypes ]: toggle( assigned, name, on ),
			};
			if ( ! on && defaults.includes( name ) ) {
				patch[ K.defaultPostTypes ] = toggle( defaults, name, false );
			}
			patchMeta( patch );
		};

		return [
			checkboxGroup(
				'pwts-assigned-post-types',
				__( 'Assigned post types', 'presswow-teasersystem' ),
				__(
					'Assign this template to public post types.',
					'presswow-teasersystem'
				),
				assigned,
				null,
				onAssigned
			),
			checkboxGroup(
				'pwts-default-post-types',
				__( 'Default post types', 'presswow-teasersystem' ),
				__(
					'Mark this template as the default for assigned post types.',
					'presswow-teasersystem'
				),
				defaults,
				assigned,
				( name, on ) =>
					patchMeta( {
						[ K.defaultPostTypes ]: toggle( defaults, name, on ),
					} )
			),
			el( ToggleControl, {
				key: 'clickable',
				label: __( 'Whole teaser clickable', 'presswow-teasersystem' ),
				checked: Boolean( meta[ K.wholeClickable ] ),
				onChange: ( v ) =>
					patchMeta( { [ K.wholeClickable ]: Boolean( v ) } ),
			} ),
		];
	}

	function postControls( meta, templates, patchMeta ) {
		const bind =
			( key, parse = ( v ) => v ) =>
			( v ) =>
				patchMeta( { [ key ]: parse( v ) } );
		const options = [
			{ label: __( 'Default', 'presswow-teasersystem' ), value: '0' },
			...templates.map( ( t ) => ( {
				label: t.title,
				value: String( t.id ),
			} ) ),
		];
		return [
			el( SelectControl, {
				key: 'template',
				label: __( 'Default teaser template', 'presswow-teasersystem' ),
				value: String(
					parseInt( meta[ K.defaultTemplateId ] || 0, 10 )
				),
				options,
				onChange: bind(
					K.defaultTemplateId,
					( v ) => parseInt( v, 10 ) || 0
				),
			} ),
			el( TextControl, {
				key: 'title',
				label: __( 'Teaser title override', 'presswow-teasersystem' ),
				value: meta[ K.titleOverride ] || '',
				onChange: bind( K.titleOverride ),
			} ),
			el( TextareaControl, {
				key: 'excerpt',
				label: __( 'Teaser excerpt override', 'presswow-teasersystem' ),
				value: meta[ K.excerptOverride ] || '',
				onChange: bind( K.excerptOverride ),
			} ),
			el( ImageOverrideField, {
				key: 'image',
				imageId: parseInt( meta[ K.imageOverrideId ] || 0, 10 ),
				onChange: bind( K.imageOverrideId ),
			} ),
		];
	}

	function TeaserDocumentPanel() {
		const { postType, postId } = wp.data.useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				postType: editor?.getCurrentPostType?.(),
				postId: editor?.getCurrentPostId?.() || 0,
			};
		}, [] );
		const [ entityMeta, setMeta ] = wp.coreData.useEntityProp(
			'postType',
			postType,
			'meta'
		);
		const [ templates, setTemplates ] = useState( [] );
		const [ templatesLoaded, setTemplatesLoaded ] = useState( false );
		const isTemplate = postType === config.templatePostType;
		const isPublic = postTypes.some( ( pt ) => pt.name === postType );

		useEffect( () => {
			if ( isTemplate ) {
				wp.data
					?.dispatch?.( 'core/editor' )
					?.removeEditorPanel?.( 'post-status' );
			}
		}, [ isTemplate ] );

		useEffect( () => {
			let active = true;
			setTemplatesLoaded( false );
			if ( isTemplate || ! isPublic ) {
				setTemplates( [] );
				return;
			}
			apiFetch( {
				path: buildPath( '/templates', {
					post_type: postType,
					post_id: postId,
				} ),
			} )
				.then( ( next ) => active && setTemplates( next ) )
				.catch( () => active && setTemplates( [] ) )
				.finally( () => active && setTemplatesLoaded( true ) );
			return () => {
				active = false;
			};
		}, [ postType, postId, isTemplate, isPublic ] );

		const patchMeta = useCallback(
			( patch ) => setMeta( { ...( entityMeta || {} ), ...patch } ),
			[ entityMeta, setMeta ]
		);

		useEffect( () => {
			const id = parseInt( entityMeta?.[ K.defaultTemplateId ] || 0, 10 );
			const match =
				id > 0 && templatesLoaded
					? templates.find(
							( t ) =>
								t.id === id || t.translationIds?.includes( id )
						)
					: null;
			if ( match && match.id !== id ) {
				patchMeta( { [ K.defaultTemplateId ]: match.id } );
			}
		}, [ entityMeta, templates, templatesLoaded, patchMeta ] );

		if ( ! isTemplate && ! isPublic ) {
			return null;
		}

		const meta = entityMeta || {};
		return el(
			wp.editor.PluginDocumentSettingPanel,
			{
				name: 'pwts-teaser-panel',
				title: __( 'Teaser', 'presswow-teasersystem' ),
				className: 'pwts-document-panel',
			},
			el(
				Flex,
				{ direction: 'column', gap: 4, align: 'stretch' },
				isTemplate
					? templateControls( meta, patchMeta )
					: postControls( meta, templates, patchMeta )
			)
		);
	}

	wp.plugins.registerPlugin( 'pwts-teaser-settings', {
		render: TeaserDocumentPanel,
		icon,
	} );
} )( window.wp, window.pwtsEditorConfig );
