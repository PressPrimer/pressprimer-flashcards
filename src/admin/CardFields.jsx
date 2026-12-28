import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from 'antd';
import { PlusOutlined } from '@ant-design/icons';
import RichField from './RichField';
import TermSelect from './TermSelect';

// The keys that move to the next field.
export const nextKeys = () =>
	/Mac|iPhone|iPad/.test( window.navigator.platform )
		? '⌘ + Enter'
		: 'Ctrl + Enter';

export const fieldId = ( key, side ) =>
	`pressprimer-flashcards-${ key }-${ side }`;

/**
 * Everything someone writes on a card.
 *
 * @param {Object}   props
 * @param {Object}   props.card    Card being edited, with its key.
 * @param {number}   props.number  Place in the deck; 0 for a card on its own.
 * @param {boolean}  props.live    Whether to start the text editors.
 * @param {Object}   props.terms   Categories and tags to choose from.
 * @param {Function} props.onEdit  Called with changed fields.
 * @param {Function} props.onFront Ctrl+Enter on the front.
 * @param {Function} props.onBack  Ctrl+Enter on the back.
 */
export default function CardFields( {
	card,
	number,
	live,
	terms,
	onEdit,
	onFront,
	onBack,
} ) {
	const [ explaining, setExplaining ] = useState(
		! number || Boolean( card.explanation )
	);
	const { key } = card;
	const categories = useMemo(
		() =>
			terms.categories.map( ( { id, path } ) => ( {
				value: id,
				label: path,
			} ) ),
		[ terms ]
	);
	const tags = useMemo(
		() =>
			terms.tags.map( ( { name } ) => ( { value: name, label: name } ) ),
		[ terms ]
	);
	// Once is enough in a deck.
	const help = ( text ) => ( number < 2 ? text : '' );
	// On its own, the visible labels say enough.
	const name = ( text ) => ( number ? sprintf( text, number ) : '' );

	return (
		<div className="pressprimer-flashcards-row-main">
			<RichField
				id={ fieldId( key, 'front' ) }
				label={ __( 'Front', 'pressprimer-flashcards' ) }
				help={ help(
					__(
						'What learners see first: a question, a word or a picture. Short fronts are easier to learn. Click in the field for formatting, images and math.',
						'pressprimer-flashcards'
					)
				) }
				name={ name(
					/* translators: %d: card number */
					__( 'Front of card %d', 'pressprimer-flashcards' )
				) }
				value={ card.front }
				live={ live }
				onChange={ ( front ) => onEdit( { front } ) }
				onNext={ onFront }
			/>
			<RichField
				id={ fieldId( key, 'back' ) }
				label={ __( 'Back', 'pressprimer-flashcards' ) }
				help={ help(
					__(
						'The answer. Keep it to one fact, so learners can tell whether they knew it.',
						'pressprimer-flashcards'
					)
				) }
				name={ name(
					/* translators: %d: card number */
					__( 'Back of card %d', 'pressprimer-flashcards' )
				) }
				value={ card.back }
				live={ live }
				onChange={ ( back ) => onEdit( { back } ) }
				onNext={ onBack }
			/>
			{ explaining ? (
				<div className="pressprimer-flashcards-wide">
					<RichField
						id={ fieldId( key, 'explanation' ) }
						label={ __(
							'Explanation (optional, shown under the answer)',
							'pressprimer-flashcards'
						) }
						help={ help(
							__(
								'Feedback after the answer: why it is right, an example or a memory aid.',
								'pressprimer-flashcards'
							)
						) }
						name={ name(
							/* translators: %d: card number */
							__(
								'Explanation for card %d',
								'pressprimer-flashcards'
							)
						) }
						value={ card.explanation }
						live={ live }
						onChange={ ( explanation ) =>
							onEdit( { explanation } )
						}
					/>
				</div>
			) : (
				<div className="pressprimer-flashcards-wide">
					<Button
						type="link"
						size="small"
						icon={ <PlusOutlined aria-hidden="true" /> }
						aria-label={ name(
							/* translators: %d: card number */
							__(
								'Add explanation to card %d',
								'pressprimer-flashcards'
							)
						) }
						onClick={ () => {
							setExplaining( true );
							window.requestAnimationFrame( () =>
								document
									.getElementById(
										fieldId( key, 'explanation' )
									)
									?.focus()
							);
						} }
					>
						{ __( 'Add explanation', 'pressprimer-flashcards' ) }
					</Button>
				</div>
			) }
			<TermSelect
				id={ fieldId( key, 'categories' ) }
				label={ __( 'Categories', 'pressprimer-flashcards' ) }
				help={ help(
					__(
						'Group cards by subject. Reports show results for each category, and you can find cards by it in the library.',
						'pressprimer-flashcards'
					)
				) }
				name={ name(
					/* translators: %d: card number */
					__( 'Categories for card %d', 'pressprimer-flashcards' )
				) }
				placeholder={ __(
					'Choose or type a category',
					'pressprimer-flashcards'
				) }
				value={ card.categories }
				options={ categories }
				onChange={ ( list ) => onEdit( { categories: list } ) }
			/>
			<TermSelect
				id={ fieldId( key, 'tags' ) }
				label={ __( 'Tags', 'pressprimer-flashcards' ) }
				help={ help(
					__(
						'Loose labels across subjects, such as exam or week 3. Reports show results for each tag.',
						'pressprimer-flashcards'
					)
				) }
				name={ name(
					/* translators: %d: card number */
					__( 'Tags for card %d', 'pressprimer-flashcards' )
				) }
				placeholder={ __(
					'Choose or type a tag',
					'pressprimer-flashcards'
				) }
				value={ card.tags }
				options={ tags }
				onChange={ ( list ) => onEdit( { tags: list } ) }
			/>
		</div>
	);
}
