import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import config from './api';
import { themeStylesheet } from './artwork';
import { textOn } from './color';

/**
 * Outer element that carries the theme, the deck's accent color and the look
 * chosen in the settings.
 *
 * @param {Object}  props
 * @param {string}  props.theme    Theme id.
 * @param {string}  props.accent   Accent color set on the deck.
 * @param {Object}  props.look     Site-wide accent, font and text size.
 * @param {boolean} props.full     Cover the whole window.
 * @param {Element} props.children Content.
 */
export default function Frame( {
	theme,
	accent: deckAccent,
	look = config.look || {},
	full,
	children,
	...props
} ) {
	const accent = deckAccent || look.accent;
	const ref = useRef();
	const stylesheet = themeStylesheet( theme );
	const [ loaded, setLoaded ] = useState( '' );

	// The top layer puts the player above everything on the page, even inside
	// a container that would trap a fixed element. Older browsers fall back
	// to a fixed element.
	useLayoutEffect( () => {
		if ( ! full ) {
			return;
		}

		const element = ref.current;
		const page = element.ownerDocument.documentElement;
		const overflow = page.style.overflow;

		page.style.overflow = 'hidden';

		if ( element.showPopover ) {
			element.setAttribute( 'popover', 'manual' );
			element.showPopover();
		}

		return () => {
			page.style.overflow = overflow;

			if ( element.showPopover ) {
				element.removeAttribute( 'popover' );
			}
		};
	}, [ full ] );

	const keepFocusInside = ( event ) => {
		if ( props.onKeyDown ) {
			props.onKeyDown( event );
		}

		if ( ! full || event.key !== 'Tab' ) {
			return;
		}

		const stops = [
			...ref.current.querySelectorAll( 'button:not(:disabled), a[href]' ),
		].filter( ( item ) => ! item.closest( '[inert]' ) );
		const edge = event.shiftKey ? stops[ 0 ] : stops[ stops.length - 1 ];

		if ( event.target === edge ) {
			event.preventDefault();
			( event.shiftKey ? stops[ stops.length - 1 ] : stops[ 0 ] ).focus();
		}
	};

	return (
		<div
			{ ...props }
			ref={ ref }
			className="app"
			data-theme={ theme || 'clean' }
			data-full={ full || undefined }
			role={ full ? 'dialog' : props.role }
			aria-modal={ full || undefined }
			style={ {
				...( accent && {
					'--accent': accent,
					'--on-accent': textOn( accent ),
					'--deck-accent': accent,
					'--deck-on-accent': textOn( accent ),
				} ),
				...( look.font && {
					fontFamily: look.font,
					'--card-font': look.font,
				} ),
				...( Number( look.size ) && {
					'--scale': Number( look.size ) / 16,
				} ),
			} }
			onKeyDown={ keepFocusInside }
		>
			{ stylesheet && (
				<link
					rel="stylesheet"
					href={ stylesheet }
					onLoad={ () => setLoaded( stylesheet ) }
					onError={ () => setLoaded( stylesheet ) }
				/>
			) }
			<div
				className="surface"
				data-waiting={ stylesheet !== loaded || undefined }
			>
				{ children }
			</div>
		</div>
	);
}
