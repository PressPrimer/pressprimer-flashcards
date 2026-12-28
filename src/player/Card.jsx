import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { renderMath } from '../shared/math';
import { fitCard } from './fit';

const SWIPE_DISTANCE = 90;

/**
 * Roughly how much a side holds, to size its text.
 *
 * @param {string} html Side content.
 * @return {string} short, medium or long.
 */
function sizeOf( html ) {
	const text = html
		.replace( /<[^>]*>/g, ' ' )
		// Notation is much longer than the math it draws.
		.replace( /\\\(.*?\\\)|\\\[.*?\\\]|\$\$.*?\$\$/gs, ( math ) =>
			'x'.repeat( Math.ceil( math.length / 3 ) )
		)
		.trim().length;

	if ( text > 160 || /<(ul|ol|pre|blockquote)/.test( html ) ) {
		return 'long';
	}

	return text > 45 || html.includes( '<img' ) ? 'medium' : 'short';
}

/**
 * Links leave the card open: they go to a new tab, and say so to screen
 * readers.
 *
 * @param {Element} element Card text.
 */
function openLinksInNewTab( element ) {
	element.querySelectorAll( 'a[href]' ).forEach( ( link ) => {
		link.target = '_blank';
		link.rel = 'noopener';

		if ( ! link.querySelector( '.unseen' ) ) {
			const note = link.ownerDocument.createElement( 'span' );

			note.className = 'unseen';
			note.textContent = ` ${ __(
				'(opens in a new tab)',
				'pressprimer-flashcards'
			) }`;
			link.append( note );
		}
	} );
}

/**
 * Formatted text with its math drawn.
 *
 * @param {Object} props
 * @param {string} props.html      Sanitized with wp_kses() when the card was saved.
 * @param {string} props.className Class name.
 */
function Html( { html, className } ) {
	const element = useRef();

	useLayoutEffect( () => {
		openLinksInNewTab( element.current );

		return renderMath( element.current );
	}, [ html ] );

	return (
		<div
			ref={ element }
			className={ className }
			dangerouslySetInnerHTML={ { __html: html } }
		/>
	);
}

/**
 * What a side holds, sized to fit the card. When it is still longer, the
 * keyboard has to be able to reach it to scroll; not every browser does that by
 * itself.
 *
 * @param {Object} props
 * @param {string} props.label    Name for screen readers.
 * @param {string} props.content  Its HTML, to notice changes.
 * @param {Object} props.children Content.
 */
function Scroll( { label, content, children } ) {
	const element = useRef();
	const [ scrolls, setScrolls ] = useState( false );

	useLayoutEffect( () => {
		const box = element.current;
		const { defaultView: view } = box.ownerDocument;
		const fit = () => setScrolls( ! fitCard( box ) );
		let frame;
		// Images, fonts and math can arrive later, and the card can change size.
		const observer = new view.ResizeObserver( () => {
			view.cancelAnimationFrame( frame );
			frame = view.requestAnimationFrame( fit );
		} );

		fit();
		[ box, ...box.children ].forEach( ( item ) =>
			observer.observe( item )
		);

		return () => {
			view.cancelAnimationFrame( frame );
			observer.disconnect();
		};
	}, [ content ] );

	return (
		<div
			ref={ element }
			className="scroll"
			{ ...( scrolls && {
				role: 'group',
				tabIndex: 0,
				'aria-label': label,
			} ) }
		>
			{ children }
		</div>
	);
}

/**
 * One card. Tap or click flips it; a horizontal drag calls onSwipe.
 *
 * @param {Object}   props
 * @param {Object}   props.card       Card with front, back and explanation.
 * @param {boolean}  props.flipped    Whether the back shows.
 * @param {string}   props.position   "Card 3 of 12", for screen readers.
 * @param {string}   props.leaving    left or right while the card exits.
 * @param {boolean}  props.takeFocus  Focus the visible side when it changes.
 * @param {Function} props.onFlip     Flip the card.
 * @param {Function} props.onSwipe    Called with left or right; omit to disable.
 * @param {string[]} props.swipeHints Labels for a left and a right swipe.
 */
export default function Card( {
	card,
	flipped,
	position,
	leaving,
	takeFocus,
	onFlip,
	onSwipe,
	swipeHints,
} ) {
	const sides = [ useRef(), useRef() ];
	const start = useRef( null );
	const [ drag, setDrag ] = useState( 0 );

	useEffect( () => {
		if ( takeFocus ) {
			sides[ flipped ? 1 : 0 ].current.focus( { preventScroll: true } );
		}
		// Only when the card or its visible side changes.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ flipped ] );

	const onPointerDown = ( event ) => {
		if ( event.button === 0 && ! event.target.closest( 'a' ) ) {
			start.current = { x: event.clientX, y: event.clientY };
		}
	};

	const onPointerMove = ( event ) => {
		if ( ! start.current || ! onSwipe || event.pointerType === 'mouse' ) {
			return;
		}

		const distance = event.clientX - start.current.x;

		if ( drag || Math.abs( distance ) > 10 ) {
			setDrag( distance );
		}
	};

	const onPointerUp = ( event ) => {
		if ( ! start.current ) {
			return;
		}

		const moved = Math.hypot(
			event.clientX - start.current.x,
			event.clientY - start.current.y
		);
		const selection = event.target.ownerDocument.defaultView.getSelection();

		start.current = null;
		setDrag( 0 );

		if ( onSwipe && Math.abs( drag ) > SWIPE_DISTANCE ) {
			onSwipe( drag < 0 ? 'left' : 'right' );
		} else if ( moved < 8 && ! ( selection && String( selection ) ) ) {
			onFlip();
		}
	};

	const onPointerCancel = () => {
		start.current = null;
		setDrag( 0 );
	};

	const side = ( name, html, index, label, extra ) => {
		const visible = flipped === ( index === 1 );

		return (
			<div
				ref={ sides[ index ] }
				className={ `side ${ name }` }
				data-size={ sizeOf( html ) }
				role="group"
				tabIndex={ -1 }
				aria-label={ `${ label }. ${ position }` }
				aria-hidden={ ! visible }
				inert={ visible ? undefined : '' }
			>
				<span className="side-label" aria-hidden="true">
					{ label }
				</span>
				<Scroll label={ label } content={ html + extra }>
					<Html className="content" html={ html } />
					{ extra && (
						<div className="explanation">
							<strong>
								{ __(
									'Explanation',
									'pressprimer-flashcards'
								) }
							</strong>
							<Html html={ extra } />
						</div>
					) }
				</Scroll>
			</div>
		);
	};

	const hint = drag < 0 ? 0 : 1;

	return (
		// The keyboard equivalents are the buttons below the card.
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div
			className="card"
			data-leaving={ leaving || undefined }
			data-dragging={ drag !== 0 || undefined }
			style={ { '--drag': `${ drag }px`, '--turn': `${ drag / 24 }deg` } }
			onPointerDown={ onPointerDown }
			onPointerMove={ onPointerMove }
			onPointerUp={ onPointerUp }
			onPointerCancel={ onPointerCancel }
		>
			<div className="flipper" data-flipped={ flipped || undefined }>
				{ side(
					'front',
					card.front,
					0,
					__( 'Question', 'pressprimer-flashcards' )
				) }
				{ side(
					'back',
					card.back,
					1,
					__( 'Answer', 'pressprimer-flashcards' ),
					card.explanation
				) }
			</div>
			{ drag !== 0 && swipeHints && (
				<span
					className="swipe-hint"
					data-side={ hint ? 'right' : 'left' }
					data-ready={
						Math.abs( drag ) > SWIPE_DISTANCE || undefined
					}
					aria-hidden="true"
				>
					{ swipeHints[ hint ] }
				</span>
			) }
		</div>
	);
}
