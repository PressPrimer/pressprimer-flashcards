/**
 * Admin app: dashboard, lists, editors, reports and settings.
 */
import { createRoot, useState } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import { ConfigProvider, message } from 'antd';
import CardEditor from './CardEditor';
import Dashboard from './Dashboard';
import DeckEditor from './DeckEditor';
import ListActions from './ListActions';
import Prompt from './Prompt';
import Reports from './Reports';
import Settings from './Settings';
import Tour from './Tour';
import { boot } from './api';
import './admin.css';

message.config( { top: 50, duration: 5, maxCount: 3 } );

const idInUrl = ( name ) =>
	Number( new URLSearchParams( window.location.search ).get( name ) ) || 0;

function App() {
	const [ deck, setDeck ] = useState( null );
	// Saving something new changes the address, which must not reload it.
	const [ ids ] = useState( () => ( {
		deck: idInUrl( 'deck' ),
		card: idInUrl( 'card' ),
	} ) );
	const [ tourStep, setTourStep ] = useState( boot.tourStep );

	const screens = {
		dashboard: () => (
			<Dashboard tourStep={ tourStep } onTour={ setTourStep } />
		),
		decks: () => <ListActions kind="decks" />,
		cards: () => <ListActions kind="cards" />,
		card: () => <CardEditor id={ ids.card } />,
		editor: () => <DeckEditor deckId={ ids.deck } onState={ setDeck } />,
		reports: () => <Reports />,
		settings: () => <Settings />,
	};

	return (
		<>
			{ screens[ boot.screen ]() }
			{ tourStep === 'done' && <Prompt /> }
			{ tourStep !== 'done' && (
				<Tour step={ tourStep } onStep={ setTourStep } deck={ deck } />
			) }
		</>
	);
}

const root = document.getElementById( 'pressprimer-flashcards-admin' );

if ( root ) {
	createRoot( root ).render(
		<ConfigProvider
			direction={ isRTL() ? 'rtl' : 'ltr' }
			popupMatchSelectWidth={ false }
		>
			<App />
		</ConfigProvider>
	);
}
