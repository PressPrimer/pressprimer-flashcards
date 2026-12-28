import { __, sprintf } from '@wordpress/i18n';
import { themes } from '../shared/themes';

/**
 * Pick a card theme from swatches.
 *
 * @param {Object}   props
 * @param {string}   props.value    Theme id; empty means the site default.
 * @param {string}   props.fallback Site default theme id; omit to hide that choice.
 * @param {Function} props.onChange Called with the new id.
 */
export default function ThemePicker( { value, fallback, onChange } ) {
	const list = themes();
	const usual = list.find( ( theme ) => theme.value === fallback );
	const options = usual
		? [
				{
					value: '',
					swatch: fallback,
					label: sprintf(
						/* translators: %s: theme name */
						__( 'Site default (%s)', 'pressprimer-flashcards' ),
						usual.label
					),
				},
				...list,
		  ]
		: list;

	return (
		<fieldset className="pressprimer-flashcards-themes">
			<legend>
				{ usual
					? __( 'Theme', 'pressprimer-flashcards' )
					: __( 'Default Theme', 'pressprimer-flashcards' ) }
			</legend>
			{ options.map( ( theme ) => (
				<label
					key={ theme.value }
					htmlFor={ `pressprimer-flashcards-theme-${ theme.value }` }
				>
					<input
						type="radio"
						id={ `pressprimer-flashcards-theme-${ theme.value }` }
						name="pressprimer-flashcards-theme"
						checked={ value === theme.value }
						onChange={ () => onChange( theme.value ) }
					/>
					<i data-swatch={ theme.swatch || theme.value } />
					<span>{ theme.label }</span>
				</label>
			) ) }
		</fieldset>
	);
}
