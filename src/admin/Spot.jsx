import {
	createPortal,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, isRTL } from '@wordpress/i18n';
import { CloseOutlined } from '@ant-design/icons';

const EDGE = 12;
const GAP = 16;
const LIT = 6;

const find = ( selectors ) =>
	selectors
		.map( ( selector ) => document.querySelector( selector ) )
		.filter( Boolean );

/**
 * Where the box goes: next to the first target, and always inside the window,
 * however tall that target is or grows.
 *
 * @param {Object} target Place of the target in the window.
 * @param {Object} box    Width and height of the box.
 * @param {string} side   start or end: the side of the target to be on.
 * @return {Object} Position, and whether the box is docked at the bottom
 *                  because there is no room at that side.
 */
export function placeBox( target, box, side ) {
	const width = document.documentElement.clientWidth;
	const height = window.innerHeight;
	const bar = document.getElementById( 'wpadminbar' );
	const top = Math.max( 0, bar?.getBoundingClientRect().bottom || 0 ) + EDGE;
	const bottom = Math.max( top, height - box.height - EDGE );
	const left =
		( side === 'end' ) === isRTL()
			? target.left - GAP - box.width
			: target.right + GAP;

	if ( left < EDGE || left + box.width > width - EDGE / 2 ) {
		return {
			docked: true,
			left: Math.max( EDGE, ( width - box.width ) / 2 ),
			top: bottom,
		};
	}

	return {
		docked: false,
		left,
		top: Math.min( Math.max( target.top, top ), bottom ),
	};
}

/**
 * Lights up part of the screen, dims the rest, and explains it in a box.
 * Everything stays clickable.
 *
 * @param {Object}   props
 * @param {string[]} props.targets  Selectors to light up; the box goes next to the first.
 * @param {string}   props.side     start or end: the side of that target.
 * @param {string}   props.title    Title.
 * @param {string}   props.text     Explanation.
 * @param {Object}   props.children Buttons.
 * @param {Function} props.onClose  Close the tour.
 */
export default function Spot( {
	targets,
	side,
	title,
	text,
	children,
	onClose,
} ) {
	const box = useRef();
	const [ view, setView ] = useState( null );
	const selectors = targets.join();

	useEffect( () => {
		const [ first, ...others ] = find( selectors.split( ',' ) );
		const lead = others[ others.length - 1 ] || first;

		lead.scrollIntoView( {
			block:
				lead.offsetHeight > window.innerHeight / 2 ? 'start' : 'center',
		} );
	}, [ selectors ] );

	useLayoutEffect( () => {
		const elements = find( selectors.split( ',' ) );
		const measure = () => {
			const rects = elements.map( ( element ) =>
				element.getBoundingClientRect()
			);

			setView( {
				rects,
				width: window.innerWidth,
				height: window.innerHeight,
				...placeBox(
					rects[ 0 ],
					{
						width: box.current.offsetWidth,
						height: box.current.offsetHeight,
					},
					side
				),
			} );
		};
		// The page grows while someone types.
		const observer = new window.ResizeObserver( measure );

		measure();
		[ ...elements, box.current, document.body ].forEach( ( element ) =>
			observer.observe( element )
		);
		window.addEventListener( 'resize', measure );
		window.addEventListener( 'scroll', measure, true );

		return () => {
			observer.disconnect();
			window.removeEventListener( 'resize', measure );
			window.removeEventListener( 'scroll', measure, true );
		};
	}, [ selectors, side ] );

	// On a small screen the box is at the bottom, so leave room to scroll the
	// fields above it.
	const room = view?.docked ? box.current.offsetHeight + 2 * EDGE : 0;

	useEffect( () => {
		const page = document.documentElement;

		page.style.scrollPaddingBottom = room ? `${ room }px` : '';
		document.body.style.paddingBottom = room ? `${ room }px` : '';

		return () => {
			page.style.scrollPaddingBottom = '';
			document.body.style.paddingBottom = '';
		};
	}, [ room ] );

	const lit = ( view?.rects || [] ).map( ( rect ) => ( {
		x: rect.left - LIT,
		y: rect.top - LIT,
		width: rect.width + 2 * LIT,
		height: rect.height + 2 * LIT,
		rx: 14,
	} ) );

	return createPortal(
		<>
			<svg className="pressprimer-flashcards-spot-dim" aria-hidden="true">
				<mask id="pressprimer-flashcards-spot-mask">
					<rect width="100%" height="100%" fill="#fff" />
					{ lit.map( ( rect, index ) => (
						<rect key={ index } { ...rect } fill="#000" />
					) ) }
				</mask>
				<rect
					width="100%"
					height="100%"
					mask="url(#pressprimer-flashcards-spot-mask)"
				/>
				{ lit.map( ( rect, index ) => (
					<rect key={ index } { ...rect } className="ring" />
				) ) }
			</svg>
			<div
				ref={ box }
				className="pressprimer-flashcards-spot"
				role="dialog"
				aria-labelledby="pressprimer-flashcards-spot-title"
				style={ view && { top: view.top, left: view.left, opacity: 1 } }
			>
				<button
					type="button"
					className="pressprimer-flashcards-spot-close"
					aria-label={ __( 'Close tour', 'pressprimer-flashcards' ) }
					onClick={ onClose }
				>
					<CloseOutlined aria-hidden="true" />
				</button>
				<p className="pressprimer-flashcards-spot-brand">
					{ __( 'PressPrimer Flashcards', 'pressprimer-flashcards' ) }
				</p>
				<div aria-live="polite">
					<h2 id="pressprimer-flashcards-spot-title">{ title }</h2>
					<p>{ text }</p>
				</div>
				<footer>{ children }</footer>
			</div>
		</>,
		document.body
	);
}
