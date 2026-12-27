/**
 * Admin app: deck list, deck editor and settings.
 */
import { createRoot, useEffect, useState } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import { ConfigProvider, message } from 'antd';
import DeckEditor from './DeckEditor';
import DeckList from './DeckList';
import Settings from './Settings';
import './admin.css';

const { screen } = window.pressprimer_flashcards_admin || {};

message.config( { top: 50, duration: 5, maxCount: 3 } );

const deckInUrl = () =>
	Number( new URLSearchParams( window.location.search ).get( 'deck' ) ) || 0;

function Decks() {
	const [ deckId, setDeckId ] = useState( deckInUrl );

	useEffect( () => {
		const sync = () => setDeckId( deckInUrl() );

		window.addEventListener( 'popstate', sync );

		return () => window.removeEventListener( 'popstate', sync );
	}, [] );

	const open = ( id ) => {
		const url = new URL( window.location.href );

		if ( id ) {
			url.searchParams.set( 'deck', id );
		} else {
			url.searchParams.delete( 'deck' );
		}

		window.history.pushState( {}, '', url );
		window.scrollTo( 0, 0 );
		setDeckId( id );
	};

	return deckId ? (
		<DeckEditor
			key={ deckId }
			deckId={ deckId }
			onBack={ () => open( 0 ) }
		/>
	) : (
		<DeckList onOpen={ open } />
	);
}

const root = document.getElementById( 'pressprimer-flashcards-admin' );

if ( root ) {
	createRoot( root ).render(
		<ConfigProvider
			direction={ isRTL() ? 'rtl' : 'ltr' }
			theme={ {
				token: { colorPrimary: '#2271b1', colorLink: '#2271b1' },
			} }
			popupMatchSelectWidth={ false }
		>
			{ screen === 'settings' ? <Settings /> : <Decks /> }
		</ConfigProvider>
	);
}
