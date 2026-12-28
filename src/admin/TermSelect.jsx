import { useMemo, useState } from '@wordpress/element';
import { Select } from 'antd';
import Help from './Help';

/**
 * Choose categories or tags, or type new ones.
 *
 * The real menu only starts when someone uses it, because a deck can have a
 * thousand cards with two of these each.
 *
 * @param {Object}   props
 * @param {string}   props.id          Element id.
 * @param {string}   props.label       Visible label.
 * @param {string}   props.help        Explanation behind the label; optional.
 * @param {string}   props.name        Label for screen readers.
 * @param {string}   props.placeholder Shown while empty.
 * @param {Array}    props.value       Ids or new names for categories; names for tags.
 * @param {Object[]} props.options     Choices: { value, label }.
 * @param {Function} props.onChange    Called with the new list.
 */
export default function TermSelect( {
	id,
	label,
	help,
	name,
	placeholder,
	value,
	options,
	onChange,
} ) {
	const [ used, setUsed ] = useState( false );
	const labels = useMemo(
		() => new Map( options.map( ( item ) => [ item.value, item.label ] ) ),
		[ options ]
	);
	const chosen = value.map( ( item ) => labels.get( item ) || item );

	return (
		<div className="pressprimer-flashcards-terms">
			<div className="pressprimer-flashcards-with-help">
				<span aria-hidden="true">{ label }</span>
				{ help && <Help about={ label } text={ help } /> }
			</div>
			{ used ? (
				<Select
					id={ id }
					mode="tags"
					// Focus was already on this field; keep it there.
					// eslint-disable-next-line jsx-a11y/no-autofocus
					autoFocus
					defaultOpen
					value={ value }
					options={ options }
					optionFilterProp="label"
					tokenSeparators={ [ ',' ] }
					placeholder={ placeholder }
					aria-label={ name || label }
					onChange={ onChange }
				/>
			) : (
				<div
					id={ id }
					role="combobox"
					aria-expanded="false"
					aria-controls={ id }
					aria-haspopup="listbox"
					aria-label={ `${ name || label }${
						chosen.length ? ': ' + chosen.join( ', ' ) : ''
					}` }
					tabIndex={ 0 }
					className="pressprimer-flashcards-terms-idle"
					onFocus={ () => setUsed( true ) }
				>
					{ chosen.length
						? chosen.map( ( item ) => (
								<span key={ item }>{ item }</span>
						  ) )
						: placeholder }
				</div>
			) }
		</div>
	);
}
