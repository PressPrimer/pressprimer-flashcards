import { memo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Popconfirm } from 'antd';
import { DeleteOutlined, HolderOutlined } from '@ant-design/icons';
import { parseTags } from './csv';
import RichField from './RichField';

export const fieldId = ( key, side ) =>
	`pressprimer-flashcards-${ key }-${ side }`;

/**
 * One card in the editor. It saves when focus leaves the row.
 *
 * @param {Object} props
 * @param {Object} props.card    Card being edited.
 * @param {number} props.number  Place in the deck, from 1.
 * @param {Object} props.actions Stable functions from the editor.
 */
function CardRow( { card, number, actions } ) {
	const [ tags, setTags ] = useState( card.tags.join( ', ' ) );
	const [ dropping, setDropping ] = useState( false );
	const row = useRef();
	const { key } = card;
	const blank = ! card.id && ! card.front && ! card.back;

	const onBlur = ( event ) => {
		if ( ! row.current.contains( event.relatedTarget ) ) {
			actions.save( key );
		}
	};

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
			data-dropping={ dropping || undefined }
			data-problem={ card.problem ? true : undefined }
			onFocus={ () => actions.focus( key ) }
			onBlur={ onBlur }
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
			<div className="pressprimer-flashcards-row-side">
				<span>{ number }</span>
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
			</div>
			<div className="pressprimer-flashcards-row-main">
				<RichField
					id={ fieldId( key, 'front' ) }
					label={ __( 'Front', 'pressprimer-flashcards' ) }
					name={ sprintf(
						/* translators: %d: card number */
						__( 'Front of card %d', 'pressprimer-flashcards' ),
						number
					) }
					value={ card.front }
					onChange={ ( front ) => actions.edit( key, { front } ) }
					onEnter={ () => actions.goTo( key, 'back' ) }
				/>
				<RichField
					id={ fieldId( key, 'back' ) }
					label={ __( 'Back', 'pressprimer-flashcards' ) }
					name={ sprintf(
						/* translators: %d: card number */
						__( 'Back of card %d', 'pressprimer-flashcards' ),
						number
					) }
					value={ card.back }
					onChange={ ( back ) => actions.edit( key, { back } ) }
					onEnter={ () => actions.goToNext( key ) }
				/>
				<input
					type="text"
					className="pressprimer-flashcards-tags"
					value={ tags }
					data-empty={ tags === '' || undefined }
					placeholder={ __(
						'Tags, separated by commas',
						'pressprimer-flashcards'
					) }
					aria-label={ sprintf(
						/* translators: %d: card number */
						__( 'Tags for card %d', 'pressprimer-flashcards' ),
						number
					) }
					onChange={ ( event ) => {
						setTags( event.target.value );
						actions.edit( key, {
							tags: parseTags( event.target.value ),
						} );
					} }
				/>
				{ card.problem && (
					<p className="pressprimer-flashcards-problem" role="alert">
						{ card.problem }{ ' ' }
						{ card.failed && (
							<Button
								size="small"
								onClick={ () => actions.save( key ) }
							>
								{ __( 'Try again', 'pressprimer-flashcards' ) }
							</Button>
						) }
					</p>
				) }
			</div>
			<div className="pressprimer-flashcards-row-side">
				{ ! blank && (
					<Popconfirm
						title={ __(
							'Delete this card?',
							'pressprimer-flashcards'
						) }
						description={
							card.id
								? __(
										'Learners’ progress on it is deleted too.',
										'pressprimer-flashcards'
								  )
								: undefined
						}
						okText={ __( 'Delete', 'pressprimer-flashcards' ) }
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
									'Delete card %d',
									'pressprimer-flashcards'
								),
								number
							) }
						/>
					</Popconfirm>
				) }
			</div>
		</li>
	);
}

export default memo( CardRow );
