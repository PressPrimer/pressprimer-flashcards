import { memo, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Input, Modal } from 'antd';
import {
	BoldOutlined,
	ItalicOutlined,
	LinkOutlined,
	OrderedListOutlined,
	PictureOutlined,
	UnderlineOutlined,
	UnorderedListOutlined,
} from '@ant-design/icons';
import { boot } from './api';
import { cleanHtml, fromImport, isBlank } from './text';

const run = ( command, value ) => document.execCommand( command, false, value );

const tools = () => [
	[
		'bold',
		__( 'Bold', 'pressprimer-flashcards' ),
		<BoldOutlined key="i" aria-hidden="true" />,
	],
	[
		'italic',
		__( 'Italic', 'pressprimer-flashcards' ),
		<ItalicOutlined key="i" aria-hidden="true" />,
	],
	[
		'underline',
		__( 'Underline', 'pressprimer-flashcards' ),
		<UnderlineOutlined key="i" aria-hidden="true" />,
	],
	[
		'subscript',
		__( 'Subscript', 'pressprimer-flashcards' ),
		<span key="i">
			x<sub>2</sub>
		</span>,
	],
	[
		'superscript',
		__( 'Superscript', 'pressprimer-flashcards' ),
		<span key="i">
			x<sup>2</sup>
		</span>,
	],
	[
		'insertUnorderedList',
		__( 'Bulleted list', 'pressprimer-flashcards' ),
		<UnorderedListOutlined key="i" aria-hidden="true" />,
	],
	[
		'insertOrderedList',
		__( 'Numbered list', 'pressprimer-flashcards' ),
		<OrderedListOutlined key="i" aria-hidden="true" />,
	],
];

/**
 * One side of a card. Enter moves on; Shift+Enter starts a new line.
 *
 * The browser owns the text while someone types. React sets it once, so the
 * cursor never jumps.
 *
 * @param {Object}   props
 * @param {string}   props.id       Element id.
 * @param {string}   props.label    Visible label.
 * @param {string}   props.name     Label for screen readers.
 * @param {string}   props.value    Starting HTML.
 * @param {Function} props.onChange Called with clean HTML.
 * @param {Function} props.onEnter  Move to the next field.
 */
function RichField( { id, label, name, value, onChange, onEnter } ) {
	const field = useRef();
	const range = useRef( null );
	const [ url, setUrl ] = useState( null );
	// A deck can have a thousand fields, so buttons wait until one is used.
	const [ used, setUsed ] = useState( false );

	useEffect( () => {
		// Clean on arrival and on every change; the server also cleans it.
		field.current.innerHTML = cleanHtml( value );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const getSelection = () =>
		field.current.ownerDocument.defaultView.getSelection();

	const changed = () => {
		const html = field.current.innerHTML;

		// Leftover tags would hide the placeholder.
		if ( html && isBlank( html ) && ! /<(ul|ol)/i.test( html ) ) {
			field.current.innerHTML = '';
		}

		onChange( cleanHtml( field.current.innerHTML ) );
	};

	const remember = () => {
		const selection = getSelection();

		range.current =
			selection.rangeCount &&
			field.current.contains( selection.anchorNode )
				? selection.getRangeAt( 0 ).cloneRange()
				: null;
	};

	const restore = () => {
		const selection = getSelection();

		field.current.focus();

		if ( range.current ) {
			selection.removeAllRanges();
			selection.addRange( range.current );
		}
	};

	const insert = ( html ) => {
		run( 'insertHTML', html );
		changed();
	};

	const onKeyDown = ( event ) => {
		if ( event.key !== 'Enter' || event.nativeEvent.isComposing ) {
			return;
		}

		if ( event.shiftKey ) {
			event.preventDefault();
			run( 'insertLineBreak' );
			return;
		}

		const { anchorNode } = getSelection();
		const element =
			anchorNode && anchorNode.nodeType === 1
				? anchorNode
				: anchorNode?.parentElement;

		// In a list, Enter adds an item. The card's own row is a list item too.
		if (
			field.current.contains( element?.closest( 'li' ) || null ) &&
			! event.ctrlKey &&
			! event.metaKey
		) {
			return;
		}

		event.preventDefault();
		onEnter();
	};

	const onPaste = ( event ) => {
		const { clipboardData: data } = event;
		const html = data.getData( 'text/html' );

		event.preventDefault();
		insert(
			html
				? cleanHtml( html )
				: fromImport( data.getData( 'text/plain' ) )
		);
	};

	const addImage = () => {
		remember();

		const frame = window.wp.media( {
			title: __( 'Choose an image', 'pressprimer-flashcards' ),
			button: { text: __( 'Add to card', 'pressprimer-flashcards' ) },
			library: { type: 'image' },
			multiple: false,
		} );

		frame.on( 'select', () => {
			const image = frame.state().get( 'selection' ).first().toJSON();
			const size = image.sizes?.large || image.sizes?.full || image;
			const element = document.createElement( 'img' );

			element.src = size.url;
			element.alt = image.alt || '';

			if ( size.width ) {
				element.width = size.width;
				element.height = size.height;
			}

			// The library gives focus back to the page as it closes.
			setTimeout( () => {
				restore();
				insert( element.outerHTML );
			}, 50 );
		} );
		frame.open();
	};

	const addLink = () => {
		const link = /^[a-z]+:/i.test( url.trim() )
			? url.trim()
			: `https://${ url.trim() }`;

		setUrl( null );
		setTimeout( () => {
			restore();

			if ( getSelection().isCollapsed ) {
				const element = document.createElement( 'a' );

				element.href = link;
				element.textContent = link;
				insert( element.outerHTML );
			} else {
				run( 'createLink', link );
				changed();
			}
		}, 50 );
	};

	const button = ( key, title, icon, onClick ) => (
		<button
			key={ key }
			type="button"
			title={ title }
			aria-label={ title }
			// Keep the selection in the text.
			onMouseDown={ ( event ) => event.preventDefault() }
			onClick={ onClick }
			tabIndex={ -1 }
		>
			{ icon }
		</button>
	);

	return (
		<div
			className="pressprimer-flashcards-field"
			onFocus={ () => setUsed( true ) }
		>
			<div className="pressprimer-flashcards-field-head">
				<span>{ label }</span>
				{ used && (
					<div className="pressprimer-flashcards-tools">
						{ tools().map( ( [ command, title, icon ] ) =>
							button( command, title, icon, () => {
								field.current.focus();
								run( command );
								changed();
							} )
						) }
						{ button(
							'link',
							__( 'Link', 'pressprimer-flashcards' ),
							<LinkOutlined aria-hidden="true" />,
							() => {
								remember();
								setUrl( '' );
							}
						) }
						{ boot.canUpload &&
							button(
								'image',
								__( 'Image', 'pressprimer-flashcards' ),
								<PictureOutlined aria-hidden="true" />,
								addImage
							) }
					</div>
				) }
			</div>
			<div
				ref={ field }
				id={ id }
				className="pressprimer-flashcards-text"
				contentEditable
				suppressContentEditableWarning
				role="textbox"
				aria-multiline="true"
				aria-label={ name }
				tabIndex={ 0 }
				onInput={ changed }
				onKeyDown={ onKeyDown }
				onPaste={ onPaste }
			/>
			{ url !== null && (
				<Modal
					open
					title={ __( 'Add a link', 'pressprimer-flashcards' ) }
					okText={ __( 'Add link', 'pressprimer-flashcards' ) }
					cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
					okButtonProps={ { disabled: ! url.trim() } }
					onOk={ addLink }
					onCancel={ () => setUrl( null ) }
					afterOpenChange={ () =>
						document.getElementById( `${ id }-link` )?.focus()
					}
				>
					<Input
						id={ `${ id }-link` }
						value={ url }
						placeholder="https://"
						aria-label={ __(
							'Web address',
							'pressprimer-flashcards'
						) }
						onChange={ ( event ) => setUrl( event.target.value ) }
						onPressEnter={ () => url.trim() && addLink() }
					/>
				</Modal>
			) }
		</div>
	);
}

// The browser owns the text, so a new value never needs a render.
export default memo(
	RichField,
	( before, after ) => before.name === after.name && before.id === after.id
);
