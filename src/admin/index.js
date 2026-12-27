/**
 * Admin app: dashboard, deck list actions, deck editor, reports and settings.
 */
import { createRoot, useState } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import { ConfigProvider, message } from 'antd';
import Dashboard from './Dashboard';
import DeckEditor from './DeckEditor';
import DeckListActions from './DeckListActions';
import NewDeck from './NewDeck';
import Prompt from './Prompt';
import Reports from './Reports';
import Settings from './Settings';
import Tour from './Tour';
import { boot, deckUrl } from './api';
import './admin.css';

message.config( { top: 50, duration: 5, maxCount: 3 } );

const deckInUrl = () =>
	Number( new URLSearchParams( window.location.search ).get( 'deck' ) ) || 0;

function App() {
	const [ deckId, setDeckId ] = useState( deckInUrl );
	const [ deck, setDeck ] = useState( null );
	const [ tourStep, setTourStep ] = useState( boot.tourStep );

	const screens = {
		dashboard: () => (
			<Dashboard tourStep={ tourStep } onTour={ setTourStep } />
		),
		decks: () => <DeckListActions />,
		editor: () =>
			deckId ? (
				<DeckEditor deckId={ deckId } onState={ setDeck } />
			) : (
				<NewDeck
					onCreated={ ( id ) => {
						window.history.replaceState( {}, '', deckUrl( id ) );
						setDeckId( id );
					} }
				/>
			),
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
