import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Spin, message } from 'antd';
import { NO_TERMS, api, boot, cardUrl, deckUrl, getTerms } from './api';
import CardFields, { fieldId } from './CardFields';
import CardPreview from './CardPreview';
import EditorHeader, { EditorButtons } from './EditorHeader';
import { useUnsaved } from './unsaved';

const EMPTY = {
	key: 'card',
	front: '',
	back: '',
	explanation: '',
	categories: [],
	tags: [],
	in_decks: [],
};

/**
 * Write or change one card in the library.
 *
 * @param {Object} props
 * @param {number} props.id Card id; 0 for a new one.
 */
export default function CardEditor( { id: startId } ) {
	const [ id, setId ] = useState( startId );
	const [ card, setCard ] = useState( startId ? null : EMPTY );
	const [ terms, setTerms ] = useState( NO_TERMS );
	const [ failed, setFailed ] = useState( '' );
	const [ problem, setProblem ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );
	const [ leave, question ] = useUnsaved( dirty );

	useEffect( () => {
		getTerms().then( setTerms, () => {} );

		if ( startId ) {
			api( `/cards/${ startId }` ).then(
				( found ) => setCard( { ...found, key: 'card' } ),
				( error ) => setFailed( error.message )
			);
		}
	}, [ startId ] );

	if ( failed || ! card ) {
		return (
			<div className="pressprimer-flashcards-panel">
				{ failed ? (
					<div role="alert">
						<p>{ failed }</p>
						<Button href={ boot.urls.cards }>
							{ __( 'All Cards', 'pressprimer-flashcards' ) }
						</Button>
					</div>
				) : (
					<Spin />
				) }
			</div>
		);
	}

	const edit = ( values ) => {
		setCard( ( now ) => ( { ...now, ...values } ) );
		setDirty( true );
		setProblem( '' );
	};

	const save = async () => {
		const missing = [ 'front', 'back' ].find( ( side ) => ! card[ side ] );

		if ( missing ) {
			setProblem(
				__(
					'A card needs a front and a back.',
					'pressprimer-flashcards'
				)
			);
			document.getElementById( fieldId( 'card', missing ) ).focus();
			return;
		}

		setSaving( true );

		try {
			const { front, back, explanation, categories, tags } = card;
			const saved = await api(
				id ? `/cards/${ id }` : '/cards',
				id ? 'PUT' : 'POST',
				{ front, back, explanation, categories, tags }
			);

			setCard( ( now ) => ( {
				...now,
				id: saved.id,
				categories: saved.categories,
				tags: saved.tags,
			} ) );
			setDirty( false );

			if ( ! id ) {
				window.history.replaceState( {}, '', cardUrl( saved.id ) );
				setId( saved.id );
			}

			getTerms().then( setTerms, () => {} );
			message.success( __( 'Card saved.', 'pressprimer-flashcards' ) );
		} catch ( error ) {
			setProblem( error.message );
		}

		setSaving( false );
	};

	const buttons = {
		label: __( 'Save Card', 'pressprimer-flashcards' ),
		saving,
		onSave: save,
		onCancel: () => leave( boot.urls.cards ),
	};

	return (
		<div className="pressprimer-flashcards-editor">
			{ question }
			<EditorHeader
				title={
					id
						? __( 'Edit Card', 'pressprimer-flashcards' )
						: __( 'Create New Card', 'pressprimer-flashcards' )
				}
				{ ...buttons }
			/>
			<main>
				<div className="pressprimer-flashcards-panel">
					<CardFields
						card={ card }
						number={ 0 }
						live
						terms={ terms }
						onEdit={ edit }
					/>
					{ problem && (
						<p
							className="pressprimer-flashcards-problem"
							role="alert"
						>
							{ problem }
						</p>
					) }
				</div>
				<footer>
					<EditorButtons { ...buttons } />
				</footer>
			</main>
			<aside>
				<div className="pressprimer-flashcards-panel">
					<CardPreview
						theme={ boot.theme }
						card={ {
							...card,
							front:
								card.front ||
								__( 'Question', 'pressprimer-flashcards' ),
							back:
								card.back ||
								__( 'Answer', 'pressprimer-flashcards' ),
						} }
						tint={ 0 }
					/>
					<h3>{ __( 'Decks', 'pressprimer-flashcards' ) }</h3>
					{ card.in_decks.length ? (
						<>
							<ul>
								{ card.in_decks.map( ( deck ) => (
									<li key={ deck.id }>
										<a href={ deckUrl( deck.id ) }>
											{ deck.title }
										</a>
									</li>
								) ) }
							</ul>
							<p>
								{ __(
									'Changes show in each of these decks.',
									'pressprimer-flashcards'
								) }
							</p>
						</>
					) : (
						<p>
							{ __(
								'This card isn’t in a deck yet. Open a deck and choose Add from Library.',
								'pressprimer-flashcards'
							) }
						</p>
					) }
				</div>
			</aside>
		</div>
	);
}
