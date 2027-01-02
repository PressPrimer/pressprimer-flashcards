import { memo, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { boot } from './api';
import Help from './Help';
import MathModal from './MathModal';
import { cleanHtml, isBlank } from './text';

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
 * Where the cursor is, in a way that survives setting the same HTML again.
 * Counting letters would not tell the end of a line from the next one.
 *
 * @param {Element} element Field.
 * @return {number[]|null} Steps down from the field, then the offset; null when
 *                         the cursor is elsewhere.
 */
function getCaret( element ) {
	const { defaultView: view, activeElement } = element.ownerDocument;
	const selection = view.getSelection();

	if (
		activeElement !== element ||
		! selection.rangeCount ||
		! element.contains( selection.focusNode )
	) {
		return null;
	}

	// HTML has no split or empty texts. The cursor stays where it is.
	element.normalize();

	const path = [ selection.focusOffset ];

	for (
		let node = selection.focusNode;
		node !== element;
		node = node.parentNode
	) {
		path.unshift( [ ...node.parentNode.childNodes ].indexOf( node ) );
	}

	return path;
}

function placeCaret( element, path ) {
	const steps = path.slice( 0, -1 );
	const node = steps.reduce(
		( parent, step ) => parent?.childNodes[ step ],
		element
	);
	const selection = element.ownerDocument.defaultView.getSelection();

	if ( node ) {
		const { length } = node.nodeType === 3 ? node : node.childNodes;

		selection.collapse( node, Math.min( path[ steps.length ], length ) );
	} else {
		selection.selectAllChildren( element );
		selection.collapseToEnd();
	}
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
 * @param {Function} props.onNext   Move to the next field, with Ctrl+Enter or
 *                                  Command+Enter.
 */
function RichField( { id, label, help, name, value, live, onChange, onNext } ) {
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

	handlers.current = { changed, onNext };

	useEffect( () => {
		if ( ! live ) {
			return;
		}

		const element = field.current;
		let instance;
		let caret = null;
		let typed = '';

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
							caret = getCaret( element );
							typed = element.innerHTML;
						}
					} );
					// It is not ready yet, but someone may be typing already.
					// TinyMCE drops a space or new line at the end, which would
					// join the last word to the next one.
					created.on( 'SetContent', ( event ) => {
						if ( event.initial && caret ) {
							if ( ! isBlank( typed ) ) {
								element.innerHTML = typed;
							}
							placeCaret( element, caret );
						}
					} );
					created.on( 'init', () => {
						editor.current = created;
						caret = getCaret( element );

						// Someone is already in the field. The focus event came
						// before TinyMCE listened.
						if ( element.ownerDocument.activeElement === element ) {
							created.fire( 'focusin' );

							if ( caret ) {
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

						if ( event.ctrlKey || event.metaKey ) {
							event.preventDefault();
							handlers.current.onNext?.();
						} else if ( event.shiftKey ) {
							// TinyMCE would start a paragraph.
							event.preventDefault();
							created.execCommand( 'InsertLineBreak' );
						}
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
			editor.current ||
			event.key !== 'Enter' ||
			event.nativeEvent.isComposing
		) {
			return;
		}

		if ( event.ctrlKey || event.metaKey ) {
			event.preventDefault();
			onNext?.();
		} else if (
			// Browsers would start a paragraph.
			event.target.ownerDocument.execCommand( 'insertLineBreak' )
		) {
			event.preventDefault();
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
