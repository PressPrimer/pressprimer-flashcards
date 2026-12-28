/**
 * Mounts a player in every container on the page.
 */
import { createRoot } from '@wordpress/element';
import { mountPoint } from './mount';
import config from './api';
import Player from './Player';
import MyDecks from './MyDecks';
import './player.css';

function start() {
	document
		.querySelectorAll( '.pressprimer-flashcards-player' )
		.forEach( ( host ) => {
			if ( host.shadowRoot ) {
				return;
			}

			const { view, deck, decks, theme, lesson, course } = host.dataset;

			createRoot( mountPoint( host, config.cssUrl ) ).render(
				view === 'my-decks' ? (
					<MyDecks
						theme={ theme }
						chosen={ JSON.parse( decks || '[]' ) }
					/>
				) : (
					<Player
						deckId={ Number( deck ) }
						theme={ theme }
						lessonId={ Number( lesson ) }
						courseId={ Number( course ) }
					/>
				)
			);
		} );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
