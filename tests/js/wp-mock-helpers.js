const React = require( 'react' );
const { createRoot } = require( 'react-dom/client' );

const { act } = React;

global.IS_REACT_ACT_ENVIRONMENT = true;

const el = React.createElement;

function deferred() {
	let resolve;
	let reject;
	const promise = new Promise( ( res, rej ) => {
		resolve = res;
		reject = rej;
	} );
	return { promise, resolve, reject };
}

async function flushPromises() {
	await act( async () => {
		await Promise.resolve();
		await Promise.resolve();
		await Promise.resolve();
	} );
}

function createWpComponents( hooks ) {
	return {
		BaseControl: ( { id, label, children } ) =>
			el( 'div', { 'data-base-control': id, 'aria-label': label }, children ),
		Button: ( { isDestructive, onClick, children } ) =>
			el(
				'button',
				{
					type: 'button',
					'data-destructive': isDestructive ? '1' : undefined,
					onClick,
				},
				children
			),
		CheckboxControl: ( { label, checked, disabled, onChange } ) =>
			el(
				'label',
				null,
				el( 'input', {
					type: 'checkbox',
					checked: !! checked,
					disabled: !! disabled,
					onChange: ( e ) => onChange( e.target.checked ),
				} ),
				label
			),
		Dropdown: ( { className, renderToggle, renderContent } ) =>
			el(
				'div',
				{ className },
				renderToggle( { isOpen: true, onToggle: jest.fn() } ),
				renderContent( { onClose: jest.fn() } )
			),
		Flex: ( { children } ) => el( 'div', null, children ),
		Notice: ( { status, children } ) =>
			el( 'div', { role: 'alert', 'data-status': status }, children ),
		PanelBody: ( { title, children } ) =>
			el( 'section', { 'aria-label': title }, children ),
		RadioControl: ( { selected, options, onChange } ) =>
			el(
				'fieldset',
				null,
				( options || [] ).map( ( option ) =>
					el(
						'label',
						{ key: option.value },
						el( 'input', {
							type: 'radio',
							value: option.value,
							checked: String( selected ) === String( option.value ),
							onChange: () => onChange( option.value ),
						} ),
						option.label
					)
				)
			),
		SelectControl: ( { label, value, options, onChange } ) =>
			el(
				'label',
				null,
				label,
				el(
					'select',
					{
						value: String( value ),
						onChange: ( e ) => onChange( e.target.value ),
					},
					( options || [] ).map( ( option ) =>
						el(
							'option',
							{ key: option.value, value: option.value },
							option.label
						)
					)
				)
			),
		Spinner: () => el( 'span', { 'data-spinner': '1' } ),
		TextControl: ( { label, value, onChange } ) =>
			el(
				'label',
				null,
				label,
				el( 'input', {
					type: 'text',
					value: value || '',
					onChange: ( e ) => onChange( e.target.value ),
				} )
			),
		TextareaControl: ( { label, value, onChange } ) =>
			el(
				'label',
				null,
				label,
				el( 'textarea', {
					value: value || '',
					onChange: ( e ) => onChange( e.target.value ),
				} )
			),
		ToggleControl: ( { label, checked, onChange } ) =>
			el(
				'label',
				null,
				el( 'input', {
					type: 'checkbox',
					role: 'switch',
					checked: !! checked,
					onChange: ( e ) => onChange( e.target.checked ),
				} ),
				label
			),
		ToolbarButton: ( { icon, label, onClick } ) =>
			el(
				'button',
				{
					type: 'button',
					'data-icon': icon || '',
					'aria-label': label,
					onClick,
				},
				label
			),
		ToolbarGroup: ( { children } ) => el( 'div', null, children ),
		_hooks: hooks,
	};
}

function mount( element ) {
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );

	act( () => {
		root.render( element );
	} );

	return {
		container,
		rerender( nextElement ) {
			act( () => {
				root.render( nextElement );
			} );
		},
		unmount() {
			act( () => {
				root.unmount();
			} );
			container.remove();
		},
	};
}

function triggerChange( element, value ) {
	const proto = Object.getPrototypeOf( element );
	const prop = 'checkbox' === element.type ? 'checked' : 'value';
	const setter = Object.getOwnPropertyDescriptor( proto, prop )?.set;

	act( () => {
		if ( setter ) {
			setter.call( element, value );
		} else {
			element[ prop ] = value;
		}
		element.dispatchEvent(
			new Event( 'checkbox' === element.type ? 'click' : 'change', {
				bubbles: true,
			} )
		);
	} );
}

function createWpData( select, dispatch ) {
	return {
		...( dispatch ? { dispatch } : {} ),
		select,
		useSelect: jest.fn( ( cb ) => cb( select ) ),
	};
}

module.exports = {
	React,
	act,
	createWpComponents,
	createWpData,
	deferred,
	flushPromises,
	mount,
	triggerChange,
};
