import { memo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, Popconfirm } from 'antd';
import {
	DeleteOutlined,
	DownOutlined,
	HolderOutlined,
	RightOutlined,
} from '@ant-design/icons';
import CardFields, { fieldId } from './CardFields';
import { cleanHtml, toPlain } from './text';

const excerpt = ( html ) => {
	const text = toPlain( html ).replace( /\s+/g, ' ' );

	if ( ! text ) {
		return html ? __( '(image)', 'pressprimer-flashcards' ) : '';
	}

	return text.length > 90 ? `${ text.slice( 0, 90 ) }…` : text;
};

/**
 * Where else a card is used, because a change shows there too.
 *
 * @param {Object} props
 * @param {Object} props.card   Card.
 * @param {number} props.deckId This deck.
 */
function SharedNote( { card, deckId } ) {
	const count = card.decks - ( card.linked ? 1 : 0 );

	if ( count < 1 ) {
		return null;
	}

	const others = card.in_decks.filter( ( { id } ) => id !== deckId );

	return (
		<p className="pressprimer-flashcards-shared">
			{ others.length === count
				? sprintf(
						/* translators: %s: list of deck titles */
						__(
							'Also in: %s. Changes show there too.',
							'pressprimer-flashcards'
						),
						others.map( ( { title } ) => title ).join( ', ' )
				  )
				: sprintf(
						/* translators: %d: number of decks */
						_n(
							'Also in %d other deck. Changes show there too.',
							'Also in %d other decks. Changes show there too.',
							count,
							'pressprimer-flashcards'
						),
						count
				  ) }
		</p>
	);
}

/**
 * One card in the deck editor.
 *
 * @param {Object}  props
 * @param {Object}  props.card    Card being edited.
 * @param {number}  props.number  Place in the deck, from 1.
 * @param {boolean} props.live    Whether its text editors run.
 * @param {number}  props.deckId  This deck.
 * @param {Object}  props.terms   Categories and tags to choose from.
 * @param {Object}  props.actions Stable functions from the editor.
 */
function CardRow( { card, number, live, deckId, terms, actions } ) {
	const [ dropping, setDropping ] = useState( false );
	const row = useRef();
	const { key, open } = card;
	const blank = ! card.id && ! card.front && ! card.back;

	const onMoveKey = ( event ) => {
		const step = { ArrowUp: -1, ArrowDown: 1 }[ event.key ];

		if ( step ) {
			event.preventDefault();
			actions.moveBy( key, step );
		}
	};

	return (
		<li
			ref={ row }
			className="pressprimer-flashcards-row"
			data-open={ open || undefined }
			data-dropping={ dropping || undefined }
			data-problem={ card.problem ? true : undefined }
			onFocus={ () => actions.focus( key ) }
			onDragOver={ ( event ) => {
				if (
					event.dataTransfer.types.includes( 'text/x-flashcard' ) &&
					! blank
				) {
					event.preventDefault();
					setDropping( true );
				}
			} }
			onDragLeave={ () => setDropping( false ) }
			onDrop={ ( event ) => {
				const moved = event.dataTransfer.getData( 'text/x-flashcard' );

				setDropping( false );

				if ( moved && ! blank ) {
					event.preventDefault();
					actions.moveTo( moved, key );
				}
			} }
		>
			<div className="pressprimer-flashcards-row-head">
				{ ! blank && (
					<button
						type="button"
						id={ fieldId( key, 'move' ) }
						className="pressprimer-flashcards-handle"
						draggable
						title={ __(
							'Drag to move, or press the up and down arrow keys',
							'pressprimer-flashcards'
						) }
						aria-label={ sprintf(
							/* translators: %d: card number */
							__(
								'Move card %d with the up and down arrow keys',
								'pressprimer-flashcards'
							),
							number
						) }
						onKeyDown={ onMoveKey }
						onDragStart={ ( event ) => {
							event.dataTransfer.setData(
								'text/x-flashcard',
								key
							);
							event.dataTransfer.effectAllowed = 'move';
							event.dataTransfer.setDragImage(
								row.current,
								20,
								20
							);
						} }
					>
						<HolderOutlined aria-hidden="true" />
					</button>
				) }
				{ blank ? (
					<strong>
						{ __( 'New card', 'pressprimer-flashcards' ) }
					</strong>
				) : (
					<button
						type="button"
						className="pressprimer-flashcards-toggle"
						aria-expanded={ open }
						onClick={ () => actions.toggle( key ) }
					>
						{ open ? (
							<DownOutlined aria-hidden="true" />
						) : (
							<RightOutlined aria-hidden="true" />
						) }
						<strong>
							{ sprintf(
								/* translators: %d: card number */
								__( 'Card %d', 'pressprimer-flashcards' ),
								number
							) }
						</strong>
						{ ! open && (
							<>
								<span>{ excerpt( card.front ) }</span>
								<span>{ excerpt( card.back ) }</span>
							</>
						) }
					</button>
				) }
				{ ! blank && (
					<Popconfirm
						title={
							card.id
								? __(
										'Remove this card from the deck?',
										'pressprimer-flashcards'
								  )
								: __(
										'Delete this card?',
										'pressprimer-flashcards'
								  )
						}
						description={
							card.id
								? __(
										'It stays in your card library.',
										'pressprimer-flashcards'
								  )
								: undefined
						}
						okText={
							card.id
								? __( 'Remove', 'pressprimer-flashcards' )
								: __( 'Delete', 'pressprimer-flashcards' )
						}
						cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
						okButtonProps={ { danger: true } }
						placement="topRight"
						onConfirm={ () => actions.remove( key ) }
					>
						<Button
							type="text"
							danger
							icon={ <DeleteOutlined aria-hidden="true" /> }
							aria-label={ sprintf(
								/* translators: %d: card number */
								__(
									'Remove card %d',
									'pressprimer-flashcards'
								),
								number
							) }
						/>
					</Popconfirm>
				) }
			</div>
			{ open && card.editable && (
				<CardFields
					card={ card }
					number={ number }
					live={ live }
					terms={ terms }
					onEdit={ ( values ) => actions.edit( key, values ) }
					onFront={ () => actions.goTo( key, 'back' ) }
					onBack={ () => actions.goToNext( key ) }
				/>
			) }
			{ open && ! card.editable && (
				<div className="pressprimer-flashcards-row-main">
					{ [ 'front', 'back' ].map( ( side ) => (
						<div
							key={ side }
							className="pressprimer-flashcards-text"
							dangerouslySetInnerHTML={ {
								__html: cleanHtml( card[ side ] ),
							} }
						/>
					) ) }
					<p className="pressprimer-flashcards-shared">
						{ __(
							'Someone else wrote this card, so you can’t change it here.',
							'pressprimer-flashcards'
						) }
					</p>
				</div>
			) }
			{ open && card.editable && card.id && (
				<SharedNote card={ card } deckId={ deckId } />
			) }
			{ card.problem && (
				<p className="pressprimer-flashcards-problem" role="alert">
					{ card.problem }
				</p>
			) }
		</li>
	);
}

export default memo( CardRow );
