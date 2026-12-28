import { createRoot, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Card from '../player/Card';
import Celebration from '../player/Celebration';
import Frame from '../player/Frame';
import { mountPoint } from '../player/mount';

const { cssUrl } = window.pressprimer_flashcards_player || {};

function Preview( { theme, accent, look, card, tint, celebration } ) {
	const [ flipped, setFlipped ] = useState( false );

	return (
		<Frame
			theme={ theme }
			accent={ accent }
			look={ look }
			data-tint={ tint }
		>
			<div className="study">
				<div className="stage" data-more="2">
					<Card
						card={ card }
						flipped={ flipped }
						position=""
						onFlip={ () => setFlipped( ! flipped ) }
					/>
					{ celebration && (
						<Celebration
							key={ celebration.plays }
							kind={ celebration.kind }
						/>
					) }
				</div>
				<div className="controls">
					<button
						type="button"
						className="primary wide"
						onClick={ () => setFlipped( ! flipped ) }
					>
						{ __( 'Flip', 'pressprimer-flashcards' ) }
					</button>
				</div>
			</div>
		</Frame>
	);
}

/**
 * The card as learners see it, drawn by the player's own components.
 *
 * @param {Object} props Theme, accent, look, card, tint, and the
 *                       celebration to play: its kind and how often it played.
 */
export default function CardPreview( props ) {
	const host = useRef();
	const root = useRef();

	useEffect( () => {
		// A shadow root can only be attached once, so each mount gets a new host.
		const element = document.createElement( 'div' );
		const current = createRoot( mountPoint( element, cssUrl ) );

		host.current.append( element );
		root.current = current;

		return () => {
			element.remove();
			setTimeout( () => current.unmount() );
		};
	}, [] );

	useEffect( () => {
		root.current.render( <Preview key={ props.card.key } { ...props } /> );
	} );

	return <div ref={ host } className="pressprimer-flashcards-preview" />;
}
