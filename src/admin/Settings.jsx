import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Alert, Button, InputNumber, Switch, message } from 'antd';
import {
	InfoCircleOutlined,
	SaveOutlined,
	SettingOutlined,
	ToolOutlined,
} from '@ant-design/icons';
import { api, boot } from './api';
import CardPreview from './CardPreview';
import PageHeader from './PageHeader';
import StatusTab from './StatusTab';
import ThemePicker from './ThemePicker';

/**
 * Settings screen, laid out like the other PressPrimer plugins.
 */
export default function Settings() {
	const [ settings, setSettings ] = useState( () =>
		JSON.parse( boot.settings )
	);
	const [ tab, setTab ] = useState( 'general' );
	const [ changed, setChanged ] = useState( false );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};

		if ( changed ) {
			window.addEventListener( 'beforeunload', warn );
		}

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ changed ] );

	const change = ( values ) => {
		setSettings( { ...settings, ...values } );
		setChanged( true );
	};

	const save = async () => {
		setSaving( true );

		try {
			setSettings( await api( '/settings', 'POST', settings ) );
			setChanged( false );
			message.success(
				__( 'Settings saved.', 'pressprimer-flashcards' )
			);
		} catch ( error ) {
			message.error( error.message );
		}

		setSaving( false );
	};

	const tabs = [
		[
			'general',
			__( 'General', 'pressprimer-flashcards' ),
			<SettingOutlined key="i" aria-hidden="true" />,
		],
		[
			'status',
			__( 'Status', 'pressprimer-flashcards' ),
			<InfoCircleOutlined key="i" aria-hidden="true" />,
		],
		[
			'advanced',
			__( 'Advanced', 'pressprimer-flashcards' ),
			<ToolOutlined key="i" aria-hidden="true" />,
		],
	];

	return (
		<>
			<PageHeader
				title={ __( 'Flashcards Settings', 'pressprimer-flashcards' ) }
				text={ __(
					'Set the defaults for every deck and choose what happens to your data.',
					'pressprimer-flashcards'
				) }
				image="construction-mascot.png"
			/>
			<div className="pressprimer-flashcards-settings">
				<nav>
					{ tabs.map( ( [ id, label, icon ] ) => (
						<button
							key={ id }
							type="button"
							aria-current={ tab === id || undefined }
							onClick={ () => setTab( id ) }
						>
							{ icon }
							{ label }
						</button>
					) ) }
				</nav>
				<div>
					{ tab === 'general' && (
						<>
							<h3>
								{ __( 'New Cards', 'pressprimer-flashcards' ) }
							</h3>
							<label htmlFor="pressprimer-flashcards-new-cards">
								{ __(
									'New cards in each review session',
									'pressprimer-flashcards'
								) }
							</label>
							<InputNumber
								id="pressprimer-flashcards-new-cards"
								min={ 1 }
								max={ 200 }
								precision={ 0 }
								value={ settings.new_cards_per_session }
								onChange={ ( value ) =>
									change( {
										new_cards_per_session: value || 20,
									} )
								}
							/>
							<p>
								{ __(
									'Cards that are due always appear. This limits how many unseen cards join them.',
									'pressprimer-flashcards'
								) }
							</p>
							<h3>
								{ __(
									'Default Theme',
									'pressprimer-flashcards'
								) }
							</h3>
							<p>
								{ __(
									'Used by decks that don’t choose their own theme, and by the My Decks block.',
									'pressprimer-flashcards'
								) }
							</p>
							<div className="pressprimer-flashcards-default-theme">
								<ThemePicker
									value={ settings.default_theme }
									onChange={ ( theme ) =>
										change( { default_theme: theme } )
									}
								/>
								<CardPreview
									theme={ settings.default_theme }
									card={ {
										key: 'sample',
										front: __(
											'Question',
											'pressprimer-flashcards'
										),
										back: __(
											'Answer',
											'pressprimer-flashcards'
										),
									} }
									tint={ 0 }
								/>
							</div>
						</>
					) }
					{ tab === 'status' && <StatusTab /> }
					{ tab === 'advanced' && (
						<>
							<h3>
								{ __(
									'Danger Zone',
									'pressprimer-flashcards'
								) }
							</h3>
							<div className="pressprimer-flashcards-inline">
								<Switch
									id="pressprimer-flashcards-remove-data"
									checked={
										settings.remove_data_on_uninstall
									}
									onChange={ ( value ) =>
										change( {
											remove_data_on_uninstall: value,
										} )
									}
								/>
								<label htmlFor="pressprimer-flashcards-remove-data">
									{ __(
										'Delete all data when the plugin is deleted',
										'pressprimer-flashcards'
									) }
								</label>
							</div>
							<p>
								{ __(
									'Leave this off to keep your decks if you delete and reinstall the plugin.',
									'pressprimer-flashcards'
								) }
							</p>
							{ settings.remove_data_on_uninstall && (
								<Alert
									type="warning"
									showIcon
									message={ __(
										'Deleting the plugin will remove every deck, card, learner’s progress and setting. You can’t undo this.',
										'pressprimer-flashcards'
									) }
								/>
							) }
						</>
					) }
					{ tab !== 'status' && (
						<footer>
							<Button
								type="primary"
								size="large"
								icon={ <SaveOutlined aria-hidden="true" /> }
								disabled={ ! changed }
								loading={ saving }
								onClick={ save }
							>
								{ __(
									'Save Settings',
									'pressprimer-flashcards'
								) }
							</Button>
						</footer>
					) }
				</div>
			</div>
		</>
	);
}
