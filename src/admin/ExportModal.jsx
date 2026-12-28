import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Modal, Radio } from 'antd';

const formats = () => [
	{
		value: 'json',
		label: 'JSON',
		help: __(
			'The whole deck: cards with formatting, title, description and design. Best for a backup or for moving a deck to another site.',
			'pressprimer-flashcards'
		),
	},
	{
		value: 'xml',
		label: 'XML',
		help: __(
			'The same as JSON, for tools that need XML.',
			'pressprimer-flashcards'
		),
	},
	{
		value: 'csv',
		label: 'CSV',
		help: __(
			'Only the cards, to edit in a spreadsheet. Formatting shows as HTML code there.',
			'pressprimer-flashcards'
		),
	},
];

/**
 * Choose a format and save a deck as a file.
 *
 * @param {Object}   props
 * @param {Function} props.onExport Called with the format; may return a promise.
 * @param {Function} props.onClose  Close the window.
 */
export default function ExportModal( { onExport, onClose } ) {
	const [ format, setFormat ] = useState( 'json' );
	const [ working, setWorking ] = useState( false );

	return (
		<Modal
			open
			title={ __( 'Export Deck', 'pressprimer-flashcards' ) }
			okText={ __( 'Export', 'pressprimer-flashcards' ) }
			cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
			confirmLoading={ working }
			onOk={ async () => {
				setWorking( true );
				await onExport( format );
				onClose();
			} }
			onCancel={ onClose }
		>
			<Choices
				label={ __( 'Format', 'pressprimer-flashcards' ) }
				value={ format }
				options={ formats() }
				onChange={ setFormat }
			/>
			<p className="pressprimer-flashcards-muted">
				{ __(
					'Images aren’t in the file. It has links to the ones on this site.',
					'pressprimer-flashcards'
				) }
			</p>
		</Modal>
	);
}

/**
 * Radio buttons that each have an explanation.
 *
 * @param {Object}   props
 * @param {string}   props.label    What is chosen, for screen readers.
 * @param {string}   props.value    Chosen value.
 * @param {Object[]} props.options  { value, label, help }
 * @param {Function} props.onChange Called with the new value.
 */
export function Choices( { label, value, options, onChange } ) {
	return (
		<Radio.Group
			className="pressprimer-flashcards-choices"
			aria-label={ label }
			value={ value }
			onChange={ ( event ) => onChange( event.target.value ) }
		>
			{ options.map( ( option ) => (
				<Radio key={ option.value } value={ option.value }>
					<strong>{ option.label }</strong>
					<span>{ option.help }</span>
				</Radio>
			) ) }
		</Radio.Group>
	);
}
