import { __ } from '@wordpress/i18n';
import { Button, Space } from 'antd';
import { CloseOutlined, SaveOutlined } from '@ant-design/icons';

/**
 * Cancel and save, as on the other PressPrimer editors.
 *
 * @param {Object}   props
 * @param {string}   props.label    Text of the save button.
 * @param {boolean}  props.saving   Whether it is saving.
 * @param {Function} props.onSave   Save.
 * @param {Function} props.onCancel Leave.
 */
export function EditorButtons( { label, saving, onSave, onCancel } ) {
	return (
		<Space>
			<Button
				icon={ <CloseOutlined aria-hidden="true" /> }
				onClick={ onCancel }
			>
				{ __( 'Cancel', 'pressprimer-flashcards' ) }
			</Button>
			<Button
				type="primary"
				icon={ <SaveOutlined aria-hidden="true" /> }
				loading={ saving }
				onClick={ onSave }
			>
				{ label }
			</Button>
		</Space>
	);
}

/**
 * Title of an editor with its buttons.
 *
 * @param {Object} props
 * @param {string} props.title Title; the rest goes to EditorButtons.
 */
export default function EditorHeader( { title, ...buttons } ) {
	return (
		<header className="pressprimer-flashcards-editor-header">
			<h1>{ title }</h1>
			<EditorButtons { ...buttons } />
		</header>
	);
}
