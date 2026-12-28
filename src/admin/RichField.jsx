import { memo, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { boot } from './api';
import Help from './Help';
import MathModal from './MathModal';
import { cleanHtml } from './text';

/**
 * Run once WordPress's own TinyMCE is there. It loads after this script, and
 * not at all for people who turned the visual editor off; they get a plain
 * field.
 *
 * @param {Function} start What to run.
 * @return {Function} Stop waiting.
 */
function whenReady( start ) {
	if ( window.tinymce ) {
		start();
		return () => {};
	}

	const check = () => window.tinymce && start();

	window.addEventListener( 'load', check );

	return () => window.removeEventListener( 'load', check );
}

/**
 * How many letters are before the cursor.
 *
 * @param {Element} element Field.
 * @return {number} Letters, or -1 when the cursor is elsewhere.
 */
function caretOffset( element ) {
	const { defaultView: view, activeElement } = element.ownerDocument;
	const selection = view.getSelection();

	if ( activeElement !== element || ! selection.rangeCount ) {
		return -1;
	}

	const range = selection.getRangeAt( 0 ).cloneRange();

	range.setStart( element, 0 );

	return range.toString().length;
}

function placeCaret( element, offset ) {
	const range = element.ownerDocument.createRange();
	const walker = document.createTreeWalker(
		element,
		window.NodeFilter.SHOW_TEXT
	);
	let left = offset;

	range.selectNodeContents( element );
	range.collapse( false );

	while ( walker.nextNode() ) {
		const { length } = walker.currentNode;

		if ( left <= length ) {
			range.setStart( walker.currentNode, left );
			range.collapse( true );
			break;
		}

		left -= length;
	}

	const selection = element.ownerDocument.defaultView.getSelection();

	selection.removeAllRanges();
	selection.addRange( range );
}

function chooseImage( editor ) {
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
			editor.focus();
			editor.insertContent( element.outerHTML );
		}, 50 );
	} );
	frame.open();
}

/**
 * Formatted text on a card, edited in place with TinyMCE.
 *
 * The browser owns the text while someone types. React sets it once, so the
 * cursor never jumps.
 *
 * @param {Object}   props
 * @param {string}   props.id       Element id.
 * @param {string}   props.label    Visible label.
 * @param {string}   props.help     Explanation behind the label; optional.
 * @param {string}   props.name     Label for screen readers.
 * @param {string}   props.value    Starting HTML.
 * @param {boolean}  props.live     Whether to start TinyMCE. A deck can have a
 *                                  thousand cards, so only the one in use has it.
 * @param {Function} props.onChange Called with clean HTML.
 * @param {Function} props.onEnter  Move to the next field. Without it, Enter
 *                                  starts a new line, as Shift+Enter always does.
 */
function RichField( {
	id,
	label,
	help,
	name,
	value,
	live,
	onChange,
	onEnter,
} ) {
	const field = useRef();
	const editor = useRef( null );
	const last = useRef( null );
	const [ mathOpen, setMathOpen ] = useState( false );

	if ( last.current === null ) {
		last.current = cleanHtml( value );
	}

	useEffect( () => {
		field.current.innerHTML = last.current;
	}, [] );

	const changed = () => {
		const html = cleanHtml(
			editor.current
				? editor.current.getContent()
				: field.current.innerHTML
		);

		if ( html !== last.current ) {
			last.current = html;
			onChange( html );
		}
	};

	const handlers = useRef();

	handlers.current = { changed, onEnter };

	useEffect( () => {
		if ( ! live ) {
			return;
		}

		const element = field.current;
		let instance;
		let caret = -1;

		const stop = whenReady( () =>
			window.tinymce.init( {
				target: element,
				inline: true,
				theme: 'modern',
				skin: 'lightgray',
				language:
					window.wp?.editor?.getDefaultSettings?.()?.tinymce
						?.language || 'en',
				menubar: false,
				plugins: 'lists,link,paste,textcolor',
				toolbar: [
					'bold italic underline subscript superscript',
					'bullist numlist',
					'forecolor link',
					( boot.canUpload ? 'flashcards_image ' : '' ) +
						'flashcards_math',
					'removeformat',
				].join( ' | ' ),
				fixed_toolbar_container: `#${ id }-tools`,
				formats: { underline: { inline: 'u', exact: true } },
				// A short answer stays plain text, without a paragraph around it.
				forced_root_block: false,
				entity_encoding: 'raw',
				convert_urls: false,
				browser_spellcheck: true,
				link_title: false,
				target_list: false,
				paste_data_images: false,
				// Copies made inside the editor keep their colors.
				paste_preprocess: ( plugin, args ) => {
					args.content = cleanHtml( args.content, args.internal );
				},
				setup: ( created ) => {
					instance = created;
					// TinyMCE reacts to clicks before it knows its own field,
					// fails, and then never remembers the cursor again.
					created.bodyElement = element;

					created.addButton( 'flashcards_image', {
						icon: 'image',
						tooltip: __( 'Image', 'pressprimer-flashcards' ),
						onclick: () => chooseImage( created ),
					} );
					created.addButton( 'flashcards_math', {
						text: 'Σ',
						tooltip: __( 'Math', 'pressprimer-flashcards' ),
						onclick: () => setMathOpen( true ),
					} );
					created.on( 'BeforeSetContent', ( event ) => {
						if ( event.initial ) {
							caret = caretOffset( element );
						}
					} );
					// It is not ready yet, but someone may be typing already.
					created.on( 'SetContent', ( event ) => {
						if ( event.initial && caret >= 0 ) {
							placeCaret( element, caret );
						}
					} );
					created.on( 'init', () => {
						editor.current = created;
						caret = caretOffset( element );

						// Someone is already in the field. The focus event came
						// before TinyMCE listened.
						if ( element.ownerDocument.activeElement === element ) {
							created.fire( 'focusin' );

							if ( caret >= 0 ) {
								placeCaret( element, caret );
							}
						}

						// An editor that starts hides the toolbar of the one in
						// use, such as the front when the back starts.
						setTimeout( () =>
							window.tinymce.focusedEditor?.fire( 'activate' )
						);
					} );
					created.on( 'keydown', ( event ) => {
						if ( event.keyCode !== 13 || event.isComposing ) {
							return;
						}

						// TinyMCE would start a paragraph.
						if ( event.shiftKey ) {
							event.preventDefault();
							created.execCommand( 'InsertLineBreak' );
							return;
						}

						if ( ! handlers.current.onEnter ) {
							return;
						}

						// In a list, Enter adds an item.
						if (
							! event.ctrlKey &&
							! event.metaKey &&
							created.dom.getParent(
								created.selection.getNode(),
								'li',
								element
							)
						) {
							return;
						}

						event.preventDefault();
						handlers.current.onEnter();
					} );
					created.on(
						'input change keyup undo redo ExecCommand',
						() => editor.current && handlers.current.changed()
					);
				},
			} )
		);

		return () => {
			stop();
			editor.current = null;

			if ( instance ) {
				instance.remove();
				// Without the marks the editor adds for itself.
				element.innerHTML = last.current;
				element.contentEditable = 'true';
			}
		};
	}, [ live, id ] );

	const onKeyDown = ( event ) => {
		// Until TinyMCE is ready.
		if (
			! editor.current &&
			event.key === 'Enter' &&
			! event.shiftKey &&
			! event.nativeEvent.isComposing &&
			onEnter
		) {
			event.preventDefault();
			onEnter();
		}
	};

	return (
		<div className="pressprimer-flashcards-field">
			<div className="pressprimer-flashcards-field-head">
				<span>{ label }</span>
				{ help && <Help about={ label } text={ help } /> }
				<div
					id={ `${ id }-tools` }
					className="pressprimer-flashcards-tools"
				/>
			</div>
			<div
				ref={ field }
				id={ id }
				className="pressprimer-flashcards-text"
				contentEditable
				suppressContentEditableWarning
				role="textbox"
				aria-multiline="true"
				aria-label={ name || label }
				tabIndex={ 0 }
				onInput={ () => ! editor.current && changed() }
				onKeyDown={ onKeyDown }
			/>
			{ mathOpen && (
				<MathModal
					onClose={ () => setMathOpen( false ) }
					onInsert={ ( math ) => {
						setMathOpen( false );
						setTimeout( () => {
							editor.current.focus();
							editor.current.insertContent( math );
						}, 50 );
					} }
				/>
			) }
		</div>
	);
}

// The browser owns the text, so a new value never needs a render.
export default memo(
	RichField,
	( before, after ) =>
		before.name === after.name &&
		before.id === after.id &&
		before.live === after.live
);
