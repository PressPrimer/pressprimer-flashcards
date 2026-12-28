import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Alert, Button, Empty, Table } from 'antd';
import {
	BarChartOutlined,
	CloseOutlined,
	PlayCircleOutlined,
	PlusOutlined,
	SettingOutlined,
	UnorderedListOutlined,
} from '@ant-design/icons';
import { api, boot, cardUrl, deckUrl } from './api';
import Activity from './Activity';
import EmailAsk from './EmailAsk';
import {
	Mastery,
	Totals,
	heading,
	learnersHelp,
	masteryHelp,
	missedHelp,
	number,
} from './results';

/**
 * Dashboard, laid out like the other PressPrimer plugins.
 *
 * @param {Object}   props
 * @param {string}   props.tourStep Where the user is in the setup tour.
 * @param {Function} props.onTour   Go to a step of the tour.
 */
export default function Dashboard( { tourStep, onTour } ) {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ askEmail, setAskEmail ] = useState(
		Boolean( boot.askEmail[ 'dashboard-card' ] )
	);

	useEffect( () => {
		api( '/dashboard' ).then( setData, ( error ) =>
			setFailed( error.message )
		);
	}, [] );

	const closeEmail = () => {
		setAskEmail( false );
		// Closing always works on screen; saving it can fail quietly.
		api( '/email-optin', 'POST', {
			decision: 'dismiss',
			source: 'dashboard-card',
		} ).catch( () => {} );
	};

	const inTour = ! [ 'welcome', 'done' ].includes( tourStep );
	const actions = [
		[
			__( 'Create a Deck', 'pressprimer-flashcards' ),
			<PlusOutlined key="i" aria-hidden="true" />,
			boot.urls.newDeck,
		],
		[
			__( 'View Decks', 'pressprimer-flashcards' ),
			<UnorderedListOutlined key="i" aria-hidden="true" />,
			boot.urls.decks,
		],
		[
			__( 'View Reports', 'pressprimer-flashcards' ),
			<BarChartOutlined key="i" aria-hidden="true" />,
			boot.urls.reports,
		],
		boot.settings && [
			__( 'Open Settings', 'pressprimer-flashcards' ),
			<SettingOutlined key="i" aria-hidden="true" />,
			boot.urls.settings,
		],
	].filter( Boolean );

	return (
		<>
			<div className="pressprimer-flashcards-header pressprimer-flashcards-header--brand">
				<img
					src={ `${ boot.images }PressPrimer-Logo-White.svg` }
					alt="PressPrimer"
				/>
				<p>
					{ __(
						'Welcome to PressPrimer Flashcards! Here’s an overview of your decks.',
						'pressprimer-flashcards'
					) }
				</p>
			</div>

			{ failed && (
				<Alert
					type="error"
					showIcon
					message={ failed }
					style={ { marginBottom: 24 } }
				/>
			) }

			<div className="pressprimer-flashcards-columns pressprimer-flashcards-columns--top">
				<Totals totals={ data?.totals } />
				<div className="pressprimer-flashcards-panel">
					<h3>{ __( 'Quick Actions', 'pressprimer-flashcards' ) }</h3>
					<div className="pressprimer-flashcards-quick">
						{ actions.map( ( [ label, icon, url ], index ) => (
							<Button
								key={ label }
								type={ index ? 'default' : 'primary' }
								icon={ icon }
								href={ url }
							>
								{ label }
							</Button>
						) ) }
						<Button
							icon={ <PlayCircleOutlined aria-hidden="true" /> }
							onClick={ () => onTour( 'welcome' ) }
						>
							{ inTour
								? __(
										'Restart Onboarding Tour',
										'pressprimer-flashcards'
								  )
								: __(
										'Watch Onboarding Tour',
										'pressprimer-flashcards'
								  ) }
						</Button>
					</div>
				</div>
			</div>

			<Activity />

			<div className="pressprimer-flashcards-columns">
				<div className="pressprimer-flashcards-panel">
					<h3>{ __( 'Deck Results', 'pressprimer-flashcards' ) }</h3>
					<Table
						rowKey="id"
						size="middle"
						loading={ ! data && ! failed }
						dataSource={ data?.decks || [] }
						pagination={ false }
						scroll={ { x: 'max-content' } }
						locale={ {
							emptyText: data ? (
								<Empty
									image={ Empty.PRESENTED_IMAGE_SIMPLE }
									description={ __(
										'No decks yet.',
										'pressprimer-flashcards'
									) }
								/>
							) : (
								' '
							),
						} }
						columns={ [
							{
								title: __( 'Deck', 'pressprimer-flashcards' ),
								key: 'title',
								render: ( deck ) => (
									<a href={ deckUrl( deck.id ) }>
										{ deck.title }
									</a>
								),
							},
							{
								title: heading(
									__( 'Learners', 'pressprimer-flashcards' ),
									learnersHelp()
								),
								dataIndex: 'learners',
								align: 'end',
								render: number,
							},
							{
								title: heading(
									__(
										'Average Mastery',
										'pressprimer-flashcards'
									),
									masteryHelp()
								),
								key: 'mastery',
								width: 180,
								render: ( deck ) => <Mastery deck={ deck } />,
							},
						] }
					/>
				</div>
				<div>
					<div className="pressprimer-flashcards-panel">
						<h3>
							{ heading(
								__( 'Hardest Cards', 'pressprimer-flashcards' ),
								missedHelp()
							) }
						</h3>
						{ data?.cards.length ? (
							<ol className="pressprimer-flashcards-hard">
								{ data.cards.map( ( card ) => (
									<li key={ card.id }>
										<a href={ cardUrl( card.id ) }>
											{ card.front }
										</a>
										<span>
											{ sprintf(
												/* translators: 1: deck titles, 2: number of times */
												_n(
													'%1$s, missed %2$s time',
													'%1$s, missed %2$s times',
													card.forgotten,
													'pressprimer-flashcards'
												),
												card.decks.join( ', ' ),
												number( card.forgotten )
											) }
										</span>
									</li>
								) ) }
							</ol>
						) : (
							<p className="pressprimer-flashcards-muted">
								{ __(
									'Cards that learners miss will show here.',
									'pressprimer-flashcards'
								) }
							</p>
						) }
					</div>
					{ askEmail && (
						<div className="pressprimer-flashcards-panel pressprimer-flashcards-email-card">
							<Button
								type="text"
								size="small"
								icon={ <CloseOutlined aria-hidden="true" /> }
								aria-label={ __(
									'Dismiss',
									'pressprimer-flashcards'
								) }
								onClick={ closeEmail }
							/>
							<EmailAsk source="dashboard-card" />
						</div>
					) }
				</div>
			</div>
		</>
	);
}
