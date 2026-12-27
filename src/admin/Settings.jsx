import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Alert,
	Button,
	ColorPicker,
	InputNumber,
	Select,
	Switch,
	message,
} from 'antd';
import {
	ApiOutlined,
	BgColorsOutlined,
	InfoCircleOutlined,
	SaveOutlined,
	SettingOutlined,
	ToolOutlined,
} from '@ant-design/icons';
import { api, boot } from './api';
import CardPreview from './CardPreview';
import IntegrationsTab from './IntegrationsTab';
import PageHeader from './PageHeader';
import StatusTab from './StatusTab';
import ThemePicker from './ThemePicker';

const NORMAL_SIZE = 16;

/**
 * Settings screen, laid out like the other PressPrimer plugins.
 */
export default function Settings() {
	const [ settings, setSettings ] = useState( () =>
		JSON.parse( boot.settings )
	);
	const [ tab, setTab ] = useState(
		// Other screens link to a tab.
		new URLSearchParams( window.location.search ).get( 'tab' ) ===
			'integrations'
			? 'integrations'
			: 'general'
	);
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

	const fonts = Object.entries( JSON.parse( boot.fonts ) );
	const tabs = [
		[
			'general',
			__( 'General', 'pressprimer-flashcards' ),
			<SettingOutlined key="i" aria-hidden="true" />,
		],
		[
			'appearance',
			__( 'Appearance', 'pressprimer-flashcards' ),
			<BgColorsOutlined key="i" aria-hidden="true" />,
		],
		[
			'integrations',
			__( 'Integrations', 'pressprimer-flashcards' ),
			<ApiOutlined key="i" aria-hidden="true" />,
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
						</>
					) }
					{ tab === 'appearance' && (
						<>
							<h3>
								{ __(
									'Card Design',
									'pressprimer-flashcards'
								) }
							</h3>
							<p>
								{ __(
									'Used by every deck and the My Decks block. A deck can still choose its own theme and accent color.',
									'pressprimer-flashcards'
								) }
							</p>
							<div className="pressprimer-flashcards-default-theme">
								<div>
									<ThemePicker
										value={ settings.default_theme }
										onChange={ ( theme ) =>
											change( { default_theme: theme } )
										}
									/>
									<span className="pressprimer-flashcards-label">
										{ __(
											'Accent color',
											'pressprimer-flashcards'
										) }
									</span>
									<div className="pressprimer-flashcards-inline">
										<ColorPicker
											disabledAlpha
											value={ settings.accent || null }
											onChangeComplete={ ( color ) =>
												change( {
													accent: color
														.toHexString()
														.slice( 0, 7 ),
												} )
											}
										/>
										{ settings.accent ? (
											<Button
												type="link"
												onClick={ () =>
													change( { accent: '' } )
												}
											>
												{ __(
													'Reset to Default',
													'pressprimer-flashcards'
												) }
											</Button>
										) : (
											<span className="pressprimer-flashcards-muted">
												{ __(
													'From the theme',
													'pressprimer-flashcards'
												) }
											</span>
										) }
									</div>
									<label htmlFor="pressprimer-flashcards-font">
										{ __(
											'Font',
											'pressprimer-flashcards'
										) }
									</label>
									<Select
										id="pressprimer-flashcards-font"
										value={ settings.font }
										options={ [
											{
												value: '',
												label: __(
													'From the theme',
													'pressprimer-flashcards'
												),
											},
											...fonts.map(
												( [
													value,
													{ label, family },
												] ) => ( {
													value,
													label: (
														<span
															style={ {
																fontFamily:
																	family,
															} }
														>
															{ label }
														</span>
													),
												} )
											),
										] }
										onChange={ ( font ) =>
											change( { font } )
										}
									/>
									<label htmlFor="pressprimer-flashcards-font-size">
										{ __(
											'Text size',
											'pressprimer-flashcards'
										) }
									</label>
									<Select
										id="pressprimer-flashcards-font-size"
										value={
											settings.font_size || NORMAL_SIZE
										}
										options={ [
											14, 15, 16, 17, 18, 20,
										].map( ( size ) => ( {
											value: size,
											label:
												size === NORMAL_SIZE
													? sprintf(
															/* translators: %d: number of pixels */
															__(
																'%d px (default)',
																'pressprimer-flashcards'
															),
															size
													  )
													: sprintf(
															/* translators: %d: number of pixels */
															__(
																'%d px',
																'pressprimer-flashcards'
															),
															size
													  ),
										} ) ) }
										onChange={ ( size ) =>
											change( {
												font_size:
													size === NORMAL_SIZE
														? 0
														: size,
											} )
										}
									/>
									<p>
										{ __(
											'Short questions are always shown larger. Everything grows or shrinks together.',
											'pressprimer-flashcards'
										) }
									</p>
								</div>
								<CardPreview
									theme={ settings.default_theme }
									look={ {
										accent: settings.accent,
										font: JSON.parse( boot.fonts )[
											settings.font
										]?.family,
										size: settings.font_size,
									} }
									card={ {
										key: 'sample',
										front: __(
											'What does a cell use to make energy?',
											'pressprimer-flashcards'
										),
										back: __(
											'Mitochondria',
											'pressprimer-flashcards'
										),
										explanation: __(
											'They turn sugar and oxygen into energy the cell can use.',
											'pressprimer-flashcards'
										),
									} }
									tint={ 0 }
								/>
							</div>
						</>
					) }
					{ tab === 'integrations' && (
						<IntegrationsTab
							settings={ settings }
							onChange={ change }
							onSaved={ ( values ) =>
								setSettings( { ...settings, ...values } )
							}
						/>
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
