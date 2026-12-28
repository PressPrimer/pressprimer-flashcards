import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Alert, Checkbox, Modal, Select, Spin } from 'antd';
import { api } from './api';
import Side from './Side';
import { toPlain } from './text';

const SHOWN = 100;

/**
 * Copy the questions of a PressPrimer Quiz bank into a deck.
 *
 * @param {Object}   props
 * @param {Object[]} props.existing Cards already in the deck.
 * @param {Function} props.onAdd    Called with the cards and the bank's name.
 * @param {Function} props.onClose  Close the window.
 */
export default function QuizBankModal( { existing, onAdd, onClose } ) {
	const [ banks, setBanks ] = useState( null );
	const [ bank, setBank ] = useState( null );
	const [ cards, setCards ] = useState( null );
	const [ skipped, setSkipped ] = useState( [] );
	const [ withChoices, setWithChoices ] = useState( false );
	const [ failed, setFailed ] = useState( '' );
	const latest = useRef( 0 );

	useEffect( () => {
		api( '/quiz-banks' ).then( setBanks, ( error ) =>
			setFailed( error.message )
		);
	}, [] );

	const choose = async ( id ) => {
		const request = ++latest.current;
		const known = new Set(
			existing.map( ( { front } ) => toPlain( front ) || front )
		);
		const list = [];

		setBank( banks.find( ( item ) => item.id === id ) );
		setCards( null );
		setFailed( '' );

		try {
			for ( let page = 1, more = true; more; page++ ) {
				const result = await api(
					`/quiz-banks/${ id }/cards?page=${ page }`
				);

				// Another bank was chosen in the meantime.
				if ( request !== latest.current ) {
					return;
				}

				list.push( ...result.cards );
				more = result.more;
			}

			// Off to begin with, but still possible to add.
			setSkipped(
				list.filter( ( { front } ) =>
					known.has( toPlain( front ) || front )
				)
			);
			setCards( list );
		} catch ( error ) {
			if ( request === latest.current ) {
				setFailed( error.message );
			}
		}
	};

	const chosen = ( cards || [] ).filter(
		( card ) => ! skipped.includes( card )
	);
	const frontOf = ( { front, choices } ) =>
		withChoices ? front + choices : front;
	const left = bank && cards ? bank.questions - cards.length : 0;

	const add = () => {
		onAdd(
			chosen.map( ( { choices, ...card } ) => ( {
				...card,
				front: frontOf( { ...card, choices } ),
			} ) ),
			bank.name
		);
		onClose();
	};

	return (
		<Modal
			open
			width={ 760 }
			title={ __( 'Add from Quiz Bank', 'pressprimer-flashcards' ) }
			okText={
				chosen.length
					? sprintf(
							/* translators: %d: number of cards */
							_n(
								'Add %d card',
								'Add %d cards',
								chosen.length,
								'pressprimer-flashcards'
							),
							chosen.length
					  )
					: __( 'Add cards', 'pressprimer-flashcards' )
			}
			cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
			okButtonProps={ { disabled: ! chosen.length } }
			maskClosable={ false }
			onOk={ add }
			onCancel={ onClose }
		>
			<p>
				{ __(
					'Each question becomes a card with the correct answer on the back and its feedback as the explanation. The cards are copies, so later changes in PressPrimer Quiz don’t change them.',
					'pressprimer-flashcards'
				) }
			</p>
			<div className="pressprimer-flashcards-form">
				<label htmlFor="pressprimer-flashcards-bank">
					{ __( 'Question bank', 'pressprimer-flashcards' ) }
				</label>
				<Select
					id="pressprimer-flashcards-bank"
					showSearch
					optionFilterProp="label"
					loading={ ! banks && ! failed }
					value={ bank?.id }
					placeholder={ __(
						'Choose a question bank',
						'pressprimer-flashcards'
					) }
					notFoundContent={
						banks
							? __(
									'No question banks found.',
									'pressprimer-flashcards'
							  )
							: ' '
					}
					options={ ( banks || [] ).map(
						( { id, name, questions } ) => ( {
							value: id,
							label: `${ name } (${ questions })`,
						} )
					) }
					onChange={ choose }
				/>
			</div>
			{ failed && <Alert type="error" showIcon message={ failed } /> }
			{ bank && ! cards && ! failed && <Spin /> }
			{ cards && ! cards.length && (
				<p>
					{ __(
						'This bank has no questions that can become cards.',
						'pressprimer-flashcards'
					) }
				</p>
			) }
			{ cards && cards.length > 0 && (
				<>
					<p>
						<Checkbox
							checked={ withChoices }
							onChange={ ( event ) =>
								setWithChoices( event.target.checked )
							}
						>
							{ __(
								'Show the answer choices on the front',
								'pressprimer-flashcards'
							) }
						</Checkbox>
						<br />
						<span className="pressprimer-flashcards-muted">
							{ __(
								'Learners remember more without them, but questions such as “Which of these…” need them.',
								'pressprimer-flashcards'
							) }
						</span>
					</p>
					{ left > 0 && (
						<p className="pressprimer-flashcards-muted">
							{ sprintf(
								/* translators: %d: number of questions */
								_n(
									'%d question was left out because it has no text or correct answer.',
									'%d questions were left out because they have no text or correct answer.',
									left,
									'pressprimer-flashcards'
								),
								left
							) }
						</p>
					) }
					<Checkbox
						checked={ ! skipped.length }
						indeterminate={
							skipped.length > 0 && chosen.length > 0
						}
						onChange={ ( event ) =>
							setSkipped( event.target.checked ? [] : cards )
						}
					>
						{ __( 'Select all', 'pressprimer-flashcards' ) }
					</Checkbox>
					<ul className="pressprimer-flashcards-drafts">
						{ cards.slice( 0, SHOWN ).map( ( card, index ) => (
							<li key={ index }>
								<Checkbox
									checked={ ! skipped.includes( card ) }
									onChange={ ( event ) =>
										setSkipped(
											event.target.checked
												? skipped.filter(
														( other ) =>
															other !== card
												  )
												: [ ...skipped, card ]
										)
									}
								>
									<strong>
										<Side html={ frontOf( card ) } />
									</strong>
									<Side html={ card.back } />
									{ card.explanation && (
										<small>
											<Side html={ card.explanation } />
										</small>
									) }
								</Checkbox>
							</li>
						) ) }
					</ul>
					{ cards.length > SHOWN && (
						<p className="pressprimer-flashcards-muted">
							{ sprintf(
								/* translators: %d: number of cards */
								_n(
									'And %d more card, which is selected too.',
									'And %d more cards, which are selected too.',
									cards.length - SHOWN,
									'pressprimer-flashcards'
								),
								cards.length - SHOWN
							) }
						</p>
					) }
				</>
			) }
		</Modal>
	);
}
