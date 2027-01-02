import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Alert,
	Button,
	Input,
	InputNumber,
	Popconfirm,
	Progress,
	Radio,
	Select,
	Spin,
	Switch,
	Table,
	message,
} from 'antd';
import {
	CheckCircleOutlined,
	DeleteOutlined,
	LockOutlined,
	ReloadOutlined,
	WarningOutlined,
} from '@ant-design/icons';
import { api } from './api';
import Help, { WithHelp } from './Help';
import LmsStatus from './LmsStatus';

const KEY_PAGES = {
	openai: 'https://platform.openai.com/api-keys',
	anthropic: 'https://platform.claude.com/settings/keys',
};

/**
 * The key of one provider: add, replace or remove it. Keys are saved at once,
 * apart from the other settings, and never come back to the browser whole.
 *
 * @param {Object}   props
 * @param {Object}   props.provider Provider from the server.
 * @param {Function} props.onChange Told the new state after a change.
 */
function ApiKey( { provider, onChange } ) {
	const [ value, setValue ] = useState( '' );
	const [ working, setWorking ] = useState( false );
	const [ problem, setProblem ] = useState( '' );
	const configured = provider.key !== '';

	const run = async ( method, data, done ) => {
		setWorking( true );
		setProblem( '' );

		try {
			const state = await api( '/ai/key', method, {
				provider: provider.id,
				...data,
			} );

			setValue( '' );
			setProblem( state.problem || '' );
			onChange( state );
			message.success( done );
		} catch ( error ) {
			setProblem( error.message );
		}

		setWorking( false );
	};
	const save = () =>
		run(
			'POST',
			{ key: value },
			__( 'API key saved.', 'pressprimer-flashcards' )
		);

	return (
		<>
			<div
				className="pressprimer-flashcards-key"
				data-configured={ configured || undefined }
			>
				{ configured ? (
					<>
						<CheckCircleOutlined aria-hidden="true" />
						<span>
							{ __( 'API key added:', 'pressprimer-flashcards' ) }{ ' ' }
							<code>{ provider.key }</code>
						</span>
						<Popconfirm
							title={ __(
								'Remove this API key?',
								'pressprimer-flashcards'
							) }
							okText={ __( 'Remove', 'pressprimer-flashcards' ) }
							cancelText={ __(
								'Cancel',
								'pressprimer-flashcards'
							) }
							onConfirm={ () =>
								run(
									'DELETE',
									{},
									__(
										'API key removed.',
										'pressprimer-flashcards'
									)
								)
							}
						>
							<Button
								size="small"
								danger
								icon={ <DeleteOutlined aria-hidden="true" /> }
							>
								{ __( 'Remove', 'pressprimer-flashcards' ) }
							</Button>
						</Popconfirm>
					</>
				) : (
					<>
						<WarningOutlined aria-hidden="true" />
						<span>
							{ provider.lost
								? __(
										'The saved API key can’t be read any more, because this site’s security keys changed. Enter it again.',
										'pressprimer-flashcards'
								  )
								: __(
										'No API key added',
										'pressprimer-flashcards'
								  ) }
						</span>
					</>
				) }
			</div>
			<WithHelp
				about={ __( 'API key', 'pressprimer-flashcards' ) }
				text={ __(
					'A private code from your account with the AI company. It lets this site send requests that your account pays for. It is encrypted before it is saved.',
					'pressprimer-flashcards'
				) }
			>
				<label htmlFor="pressprimer-flashcards-api-key">
					{ configured
						? __( 'Replace API key', 'pressprimer-flashcards' )
						: __( 'API key', 'pressprimer-flashcards' ) }
				</label>
			</WithHelp>
			<div className="pressprimer-flashcards-key-field">
				<Input.Password
					id="pressprimer-flashcards-api-key"
					autoComplete="new-password"
					value={ value }
					onChange={ ( event ) => setValue( event.target.value ) }
					onPressEnter={ () => value.trim() && save() }
				/>
				<Button
					type="primary"
					loading={ working }
					disabled={ ! value.trim() }
					onClick={ save }
				>
					{ __( 'Save Key', 'pressprimer-flashcards' ) }
				</Button>
			</div>
			{ problem && <Alert type="error" showIcon message={ problem } /> }
			<p>
				<a
					href={ KEY_PAGES[ provider.id ] }
					target="_blank"
					rel="noopener noreferrer"
				>
					{ sprintf(
						/* translators: %s: company name, such as OpenAI */
						__(
							'Get an API key from %s',
							'pressprimer-flashcards'
						),
						provider.label
					) }
				</a>
				{ '. ' }
				{ sprintf(
					/* translators: %s: company name, such as OpenAI */
					__(
						'%s bills your account for what you use.',
						'pressprimer-flashcards'
					),
					provider.label
				) }
			</p>
		</>
	);
}

/**
 * WordPress's own AI client, which keeps the key itself.
 *
 * @param {Object} props
 * @param {Object} props.provider Provider from the server.
 */
function Connector( { provider } ) {
	return (
		<>
			<div
				className="pressprimer-flashcards-key"
				data-configured={ provider.connected || undefined }
			>
				{ provider.connected ? (
					<CheckCircleOutlined aria-hidden="true" />
				) : (
					<WarningOutlined aria-hidden="true" />
				) }
				<span>
					{ provider.connected
						? __(
								'An AI provider is connected to WordPress',
								'pressprimer-flashcards'
						  )
						: __(
								'No AI provider is connected to WordPress',
								'pressprimer-flashcards'
						  ) }
				</span>
			</div>
			<p>
				{ __(
					'Uses the AI provider set up for your whole site in WordPress 7.0 or later. WordPress keeps the key and chooses the model. The provider bills your account for what you use.',
					'pressprimer-flashcards'
				) }
			</p>
			{ provider.url ? (
				<p>
					<a href={ provider.url }>
						{ __(
							'Open Settings > Connectors',
							'pressprimer-flashcards'
						) }
					</a>
				</p>
			) : (
				! provider.connected && (
					<p>
						{ __(
							'An administrator can connect one under Settings > Connectors.',
							'pressprimer-flashcards'
						) }
					</p>
				)
			) }
		</>
	);
}

/**
 * The model to use. The list comes from the provider, for this account.
 *
 * @param {Object}   props
 * @param {Object}   props.provider Provider from the server.
 * @param {string}   props.value    Model id; empty for the recommended one.
 * @param {Function} props.onChange Change it.
 */
function Model( { provider, value, onChange } ) {
	const [ models, setModels ] = useState( null );
	const [ problem, setProblem ] = useState( '' );

	const load = useCallback( () => {
		setModels( null );
		setProblem( '' );

		return api( `/ai/models?provider=${ provider.id }` ).then(
			( found ) => {
				setModels( found );
				return true;
			},
			( error ) => {
				setModels( [] );
				setProblem( error.message );
			}
		);
	}, [ provider.id ] );

	useEffect( () => {
		load();
	}, [ load, provider.key ] );

	const list = ( models || [] ).map( ( { id, label } ) => ( {
		value: id,
		label,
	} ) );

	const isGone = value && ! list.some( ( model ) => model.value === value );

	// Keep showing a choice that is no longer in the list.
	if ( isGone ) {
		list.push( { value, label: value } );
	}

	return (
		<>
			<WithHelp
				about={ __( 'Model', 'pressprimer-flashcards' ) }
				text={ __(
					'Larger models can write better cards but cost more and take longer. You can change this at any time.',
					'pressprimer-flashcards'
				) }
			>
				<label htmlFor="pressprimer-flashcards-model">
					{ __( 'Model', 'pressprimer-flashcards' ) }
				</label>
			</WithHelp>
			<div className="pressprimer-flashcards-inline">
				<Select
					id="pressprimer-flashcards-model"
					className="pressprimer-flashcards-model"
					showSearch
					optionFilterProp="label"
					loading={ ! models }
					value={ value }
					options={ [
						{
							value: '',
							label: sprintf(
								/* translators: %s: name of an AI model */
								__(
									'Recommended (%s)',
									'pressprimer-flashcards'
								),
								provider.default.label
							),
						},
						...list,
					] }
					onChange={ onChange }
				/>
				<Button
					icon={ <ReloadOutlined aria-hidden="true" /> }
					loading={ ! models }
					onClick={ async () => {
						if ( await load() ) {
							message.success(
								__(
									'Model list updated.',
									'pressprimer-flashcards'
								)
							);
						}
					} }
				>
					{ __( 'Refresh', 'pressprimer-flashcards' ) }
				</Button>
			</div>
			<p>
				{ __(
					'Recommended is a good balance of quality and cost, and moves to a newer model with plugin updates. The list comes from your AI account each time you open these settings.',
					'pressprimer-flashcards'
				) }
			</p>
			{ isGone && models?.length > 0 && (
				<Alert
					type="warning"
					showIcon
					message={ sprintf(
						/* translators: %s: name of an AI model */
						__(
							'%s is no longer offered to your account. Choose another model, or Recommended, and save.',
							'pressprimer-flashcards'
						),
						value
					) }
				/>
			) }
			{ problem && (
				<Alert
					type="warning"
					showIcon
					message={ sprintf(
						/* translators: %s: reason */
						__(
							'The list of models couldn’t be loaded. %s',
							'pressprimer-flashcards'
						),
						problem
					) }
				/>
			) }
		</>
	);
}

/**
 * AI settings, laid out like PressPrimer Quiz's.
 *
 * @param {Object}   props
 * @param {Object}   props.settings Settings.
 * @param {Function} props.onChange Change settings, to be saved later.
 * @param {Function} props.onSaved  Take over settings the server changed.
 */
function AiSettings( { settings, onChange, onSaved } ) {
	const [ state, setState ] = useState( null );
	const [ failed, setFailed ] = useState( '' );

	useEffect( () => {
		api( '/ai' ).then( setState, ( error ) => setFailed( error.message ) );
	}, [] );

	if ( failed ) {
		return <Alert type="error" showIcon message={ failed } />;
	}

	if ( ! state ) {
		return <Spin />;
	}

	const provider = state.providers.find(
		( { id } ) => id === settings.ai_provider
	);
	const model = `ai_model_${ provider.id }`;
	const changeKey = ( next ) => {
		setState( next );

		// Adding a key also starts using that provider.
		if ( next.in_use === provider.id ) {
			onSaved( { ai_provider: provider.id } );
		}
	};

	return (
		<>
			<h3>{ __( 'AI Provider', 'pressprimer-flashcards' ) }</h3>
			<p>
				{ __(
					'Once AI is set up, authors can draft cards from a text or topic in the deck editor. Until then, they don’t see the feature.',
					'pressprimer-flashcards'
				) }
			</p>
			<Radio.Group
				optionType="button"
				buttonStyle="solid"
				aria-label={ __( 'AI Provider', 'pressprimer-flashcards' ) }
				value={ provider.id }
				options={ state.providers.map( ( { id, label } ) => ( {
					value: id,
					label,
				} ) ) }
				onChange={ ( event ) =>
					onChange( { ai_provider: event.target.value } )
				}
			/>
			{ provider.uses_key ? (
				<ApiKey
					key={ provider.id }
					provider={ provider }
					onChange={ changeKey }
				/>
			) : (
				<Connector provider={ provider } />
			) }
			{ provider.uses_key && provider.key !== '' && (
				<Model
					key={ `model-${ provider.id }` }
					provider={ provider }
					value={ settings[ model ] }
					onChange={ ( value ) => onChange( { [ model ]: value } ) }
				/>
			) }

			<h3>
				{ __( 'AI Limits', 'pressprimer-flashcards' ) }
				<Help
					about={ __( 'AI Limits', 'pressprimer-flashcards' ) }
					text={ __(
						'Keeps costs predictable. The whole site can send 100 requests an hour, and you can also limit each author’s cards per month.',
						'pressprimer-flashcards'
					) }
				/>
			</h3>
			<div className="pressprimer-flashcards-inline">
				<Switch
					id="pressprimer-flashcards-ai-limited"
					checked={ settings.ai_user_limit_enabled }
					onChange={ ( value ) =>
						onChange( { ai_user_limit_enabled: value } )
					}
				/>
				<label htmlFor="pressprimer-flashcards-ai-limited">
					{ __(
						'Limit how many cards each author can draft',
						'pressprimer-flashcards'
					) }
				</label>
			</div>
			{ settings.ai_user_limit_enabled && (
				<InputNumber
					min={ 1 }
					max={ 10000 }
					precision={ 0 }
					value={ settings.ai_user_limit }
					aria-label={ __(
						'Cards per month',
						'pressprimer-flashcards'
					) }
					addonAfter={ __(
						'cards per month',
						'pressprimer-flashcards'
					) }
					onChange={ ( value ) =>
						onChange( { ai_user_limit: value || 1 } )
					}
				/>
			) }
			<p>
				{ __(
					'Administrators aren’t limited.',
					'pressprimer-flashcards'
				) }
			</p>
			<div className="pressprimer-flashcards-ai-usage">
				<span className="pressprimer-flashcards-label">
					{ __( 'Requests this hour', 'pressprimer-flashcards' ) }
				</span>
				<Progress
					percent={ ( state.hour / state.per_hour ) * 100 }
					format={ () =>
						sprintf(
							/* translators: 1: number so far, 2: total number */
							__( '%1$d of %2$d', 'pressprimer-flashcards' ),
							state.hour,
							state.per_hour
						)
					}
				/>
				<Table
					size="small"
					rowKey="id"
					dataSource={ state.users }
					pagination={ { pageSize: 10, hideOnSinglePage: true } }
					locale={ {
						emptyText: __(
							'No one has drafted cards this month.',
							'pressprimer-flashcards'
						),
					} }
					columns={ [
						{
							title: __( 'Author', 'pressprimer-flashcards' ),
							dataIndex: 'name',
						},
						{
							title: __(
								'Cards drafted this month',
								'pressprimer-flashcards'
							),
							dataIndex: 'cards',
						},
					] }
				/>
			</div>
			<Alert
				type="info"
				showIcon
				icon={ <LockOutlined aria-hidden="true" /> }
				message={ __(
					'Your data, your account',
					'pressprimer-flashcards'
				) }
				description={ __(
					'API keys you add here are encrypted on your site. What authors enter goes only to the provider you choose, and only when they ask for cards. PressPrimer never receives your key or content.',
					'pressprimer-flashcards'
				) }
			/>
		</>
	);
}

/**
 * Everything the plugin can connect to.
 *
 * @param {Object} props The same as for the AI settings.
 */
export default function IntegrationsTab( props ) {
	return (
		<>
			<AiSettings { ...props } />
			<LmsStatus />
		</>
	);
}
