import { __, sprintf } from '@wordpress/i18n';
import { Input } from 'antd';
import { BUTTONS, buttonTexts } from '../shared/buttons';
import { WithHelp } from './Help';

/**
 * Texts for the answer buttons of a study mode. An empty field keeps the
 * usual text.
 *
 * @param {Object}   props
 * @param {string}   props.mode     Study mode.
 * @param {Object}   props.value    Own texts by button.
 * @param {Object}   props.fallback The site's texts, when this is for a deck.
 * @param {string}   props.label    Heading.
 * @param {Function} props.onChange Called with all the texts.
 */
export default function ButtonLabels( {
	mode,
	value,
	fallback = {},
	label,
	onChange,
} ) {
	const usual = buttonTexts();

	return (
		<>
			<WithHelp
				about={ label }
				text={ __(
					'Write your own text, or leave a field empty to keep the text shown in gray. The buttons keep their order, color and meaning.',
					'pressprimer-flashcards'
				) }
			>
				<span className="pressprimer-flashcards-label">{ label }</span>
			</WithHelp>
			<div className="pressprimer-flashcards-buttontexts">
				{ BUTTONS[ mode ].map( ( key ) => (
					<Input
						key={ key }
						value={ value[ key ] }
						maxLength={ 20 }
						placeholder={ fallback[ key ] || usual[ key ] }
						aria-label={ sprintf(
							/* translators: %s: usual text of a button, such as Again */
							__( 'Text for “%s”', 'pressprimer-flashcards' ),
							usual[ key ]
						) }
						onChange={ ( event ) =>
							onChange( {
								...value,
								[ key ]: event.target.value,
							} )
						}
					/>
				) ) }
			</div>
		</>
	);
}
