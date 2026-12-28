import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, ColorPicker, InputNumber, Select, message } from 'antd';
import {
	ApiOutlined,
	BgColorsOutlined,
	InfoCircleOutlined,
	PlayCircleOutlined,
	SaveOutlined,
	SettingOutlined,
	ToolOutlined,
} from '@ant-design/icons';
import AdvancedTab from './AdvancedTab';
import { api, boot } from './api';
import CardPreview from './CardPreview';
import ButtonLabels from './ButtonLabels';
import { Choices } from './ExportModal';
import { WithHelp } from './Help';
import IntegrationsTab from './IntegrationsTab';
import PageHeader from './PageHeader';
import StatusTab from './StatusTab';
import { studyModes } from './studyModes';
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
	const [ plays, setPlays ] = useState( 0 );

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
								{ __( 'Study Mode', 'pressprimer-flashcards' ) }
							</h3>
							<p>
								{ __(
									'What learners do after they see an answer. A deck can choose its own mode.',
									'pressprimer-flashcards'
								) }
							</p>
							<Choices
								label={ __(
									'Study Mode',
									'pressprimer-flashcards'
								) }
								value={ settings.study_mode }
								options={ studyModes() }
								onChange={ ( mode ) =>
									change( { study_mode: mode } )
								}
							/>
							<h3>
								{ __(
									'Answer Buttons',
									'pressprimer-flashcards'
								) }
							</h3>
							<p>
								{ __(
									'A deck can have its own text for these. Cards only has no answer buttons.',
									'pressprimer-flashcards'
								) }
							</p>
							{ [
								[
									'check',
									__(
										'Right or wrong',
										'pressprimer-flashcards'
									),
								],
								[
									'spaced',
									__(
										'Spaced practice',
										'pressprimer-flashcards'
									),
								],
							].map( ( [ mode, label ] ) => (
								<ButtonLabels
									key={ mode }
									mode={ mode }
									label={ label }
									value={ settings.button_labels }
									onChange={ ( labels ) =>
										change( { button_labels: labels } )
									}
								/>
							) ) }
							<h3 className="pressprimer-flashcards-next">
								{ __(
									'Spaced Practice',
									'pressprimer-flashcards'
								) }
							</h3>
							<WithHelp
								about={ __(
									'New cards in each review session',
									'pressprimer-flashcards'
								) }
								text={ __(
									'A lower number keeps daily reviews short, because every new card comes back several times in its first weeks. 20 suits most learners.',
									'pressprimer-flashcards'
								) }
							>
								<label htmlFor="pressprimer-flashcards-new-cards">
									{ __(
										'New cards in each review session',
										'pressprimer-flashcards'
									) }
								</label>
							</WithHelp>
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
									'Cards that are due always appear. This limits how many unseen cards join them. Decks in other study modes always show every card.',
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
									<WithHelp
										about={ __(
											'Accent color',
											'pressprimer-flashcards'
										) }
										text={ __(
											'Used for buttons and highlights. Choose one that stands out from the theme’s background.',
											'pressprimer-flashcards'
										) }
									>
										<span className="pressprimer-flashcards-label">
											{ __(
												'Accent color',
												'pressprimer-flashcards'
											) }
										</span>
									</WithHelp>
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
									<WithHelp
										about={ __(
											'Font',
											'pressprimer-flashcards'
										) }
										text={ __(
											'These fonts are already on your visitors’ devices, so pages don’t get slower. From the theme keeps the font each card theme was designed with.',
											'pressprimer-flashcards'
										) }
									>
										<label htmlFor="pressprimer-flashcards-font">
											{ __(
												'Font',
												'pressprimer-flashcards'
											) }
										</label>
									</WithHelp>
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
									<WithHelp
										about={ __(
											'Text size',
											'pressprimer-flashcards'
										) }
										text={ __(
											'Larger text helps on phones and for younger learners. Images and long text get smaller to fit the card, and very long answers scroll.',
											'pressprimer-flashcards'
										) }
									>
										<label htmlFor="pressprimer-flashcards-font-size">
											{ __(
												'Text size',
												'pressprimer-flashcards'
											) }
										</label>
									</WithHelp>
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
									<WithHelp
										about={ __(
											'End-of-deck animation',
											'pressprimer-flashcards'
										) }
										text={ __(
											'Plays once when a learner finishes a deck or a review session. People whose device is set to reduce motion never see it.',
											'pressprimer-flashcards'
										) }
									>
										<label htmlFor="pressprimer-flashcards-celebration">
											{ __(
												'End-of-deck animation',
												'pressprimer-flashcards'
											) }
										</label>
									</WithHelp>
									<Select
										id="pressprimer-flashcards-celebration"
										value={ settings.celebration }
										options={ [
											{
												value: 'confetti',
												label: __(
													'Confetti',
													'pressprimer-flashcards'
												),
											},
											{
												value: 'balloons',
												label: __(
													'Balloons',
													'pressprimer-flashcards'
												),
											},
											{
												value: 'fireworks',
												label: __(
													'Fireworks',
													'pressprimer-flashcards'
												),
											},
											{
												value: 'none',
												label: __(
													'None',
													'pressprimer-flashcards'
												),
											},
										] }
										onChange={ ( celebration ) => {
											change( { celebration } );
											setPlays( plays + 1 );
										} }
									/>
									{ settings.celebration !== 'none' && (
										<Button
											icon={
												<PlayCircleOutlined aria-hidden="true" />
											}
											onClick={ () =>
												setPlays( plays + 1 )
											}
										>
											{ __(
												'Play Animation',
												'pressprimer-flashcards'
											) }
										</Button>
									) }
								</div>
								<CardPreview
									theme={ settings.default_theme }
									celebration={
										plays > 0 && {
											kind: settings.celebration,
											plays,
										}
									}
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
						<AdvancedTab
							settings={ settings }
							onChange={ change }
						/>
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
