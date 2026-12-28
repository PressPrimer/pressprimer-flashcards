import { __, sprintf } from '@wordpress/i18n';
import { Tooltip } from 'antd';
import { QuestionCircleOutlined } from '@ant-design/icons';

/**
 * A question mark that explains the thing next to it, as in the other
 * PressPrimer plugins. Works with a mouse, a finger and the keyboard.
 *
 * @param {Object} props
 * @param {string} props.about What it explains, for screen readers.
 * @param {string} props.text  The explanation.
 */
export default function Help( { about, text } ) {
	return (
		<Tooltip title={ text } trigger={ [ 'hover', 'focus', 'click' ] }>
			<button
				type="button"
				className="pressprimer-flashcards-help"
				aria-label={ sprintf(
					/* translators: %s: name of a setting or column */
					__( 'Help: %s', 'pressprimer-flashcards' ),
					about
				) }
				// Inside a sortable column heading, a click would sort.
				onClick={ ( event ) => event.stopPropagation() }
			>
				<QuestionCircleOutlined aria-hidden="true" />
			</button>
		</Tooltip>
	);
}

/**
 * A label or heading with its explanation behind it.
 *
 * @param {Object}  props
 * @param {string}  props.text     Explanation.
 * @param {string}  props.about    What it explains, for screen readers.
 * @param {Element} props.children The label or heading.
 */
export function WithHelp( { text, about, children } ) {
	return (
		<div className="pressprimer-flashcards-with-help">
			{ children }
			<Help about={ about } text={ text } />
		</div>
	);
}
