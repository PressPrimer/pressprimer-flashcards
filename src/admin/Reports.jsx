import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Alert, Button, Input, Spin, Table, Tag } from 'antd';
import Activity from './Activity';
import { api, deckUrl } from './api';
import PageHeader from './PageHeader';
import { Mastery, MasteryNote, Totals, number } from './results';
import { statuses } from './statuses';

const PER_PAGE = 20;

/**
 * The cards learners forget most in one deck.
 *
 * @param {Object} props
 * @param {number} props.deckId Deck id.
 */
function HardCards( { deckId } ) {
	const [ cards, setCards ] = useState( null );
	const [ failed, setFailed ] = useState( '' );

	useEffect( () => {
		api( `/reports/decks/${ deckId }/cards` ).then( setCards, ( error ) =>
			setFailed( error.message )
		);
	}, [ deckId ] );

	if ( failed ) {
		return <Alert type="error" showIcon message={ failed } />;
	}

	if ( ! cards ) {
		return <Spin />;
	}

	if ( ! cards.length ) {
		return (
			<p className="pressprimer-flashcards-muted">
				{ __(
					'No learner has forgotten a card in this deck yet.',
					'pressprimer-flashcards'
				) }
			</p>
		);
	}

	return (
		<Table
			rowKey="id"
			size="small"
			pagination={ false }
			dataSource={ cards }
			columns={ [
				{
					title: __( 'Hardest Cards', 'pressprimer-flashcards' ),
					dataIndex: 'front',
				},
				{
					title: __( 'Times Forgotten', 'pressprimer-flashcards' ),
					dataIndex: 'forgotten',
					align: 'end',
					render: number,
				},
				{
					title: __(
						'Learners Who Forgot It',
						'pressprimer-flashcards'
					),
					dataIndex: 'learners',
					align: 'end',
					render: number,
				},
			] }
		/>
	);
}

/**
 * Results for every deck, added up across learners.
 */
export default function Reports() {
	const [ typed, setTyped ] = useState( '' );
	const [ query, setQuery ] = useState( {
		search: '',
		orderby: 'learners',
		order: 'desc',
		page: 1,
	} );
	const [ data, setData ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ failed, setFailed ] = useState( '' );
	const latest = useRef( 0 );

	useEffect( () => {
		const request = ++latest.current;
		// A slower, older request must not replace newer results.
		const isLatest = () => request === latest.current;

		setLoading( true );
		api( `/reports/decks?${ new URLSearchParams( query ) }` )
			.then(
				( result ) => {
					if ( isLatest() ) {
						setData( result );
						setFailed( '' );
					}
				},
				( error ) => isLatest() && setFailed( error.message )
			)
			.then( () => isLatest() && setLoading( false ) );
	}, [ query ] );

	useEffect( () => {
		const timer = setTimeout(
			() =>
				setQuery( ( now ) =>
					now.search === typed.trim()
						? now
						: { ...now, search: typed.trim(), page: 1 }
				),
			300
		);

		return () => clearTimeout( timer );
	}, [ typed ] );

	const column = ( key, title, extra ) => ( {
		key,
		title,
		sorter: true,
		sortDirections: [ 'descend', 'ascend' ],
		sortOrder: query.orderby === key ? `${ query.order }end` : null,
		...extra,
	} );
	const count = { align: 'end' };

	return (
		<>
			<PageHeader
				title={ __( 'Reports', 'pressprimer-flashcards' ) }
				text={ __(
					'See how much learners study, how well they remember each deck, and which cards need work.',
					'pressprimer-flashcards'
				) }
				image="reports-mascot.png"
			/>
			<div className="pressprimer-flashcards-reports-totals">
				<Totals totals={ data?.totals } />
			</div>
			<Activity />
			<div className="pressprimer-flashcards-panel">
				<div className="pressprimer-flashcards-panel-head">
					<h3>{ __( 'Deck Results', 'pressprimer-flashcards' ) }</h3>
					<Input.Search
						allowClear
						value={ typed }
						onChange={ ( event ) => setTyped( event.target.value ) }
						placeholder={ __(
							'Search decks',
							'pressprimer-flashcards'
						) }
						aria-label={ __(
							'Search decks',
							'pressprimer-flashcards'
						) }
					/>
				</div>
				<MasteryNote />
				{ failed ? (
					<Alert
						type="error"
						showIcon
						message={ failed }
						action={
							<Button
								size="small"
								onClick={ () => setQuery( { ...query } ) }
							>
								{ __( 'Try again', 'pressprimer-flashcards' ) }
							</Button>
						}
					/>
				) : (
					<Table
						rowKey="id"
						loading={ loading }
						dataSource={ data?.items || [] }
						scroll={ { x: 'max-content' } }
						locale={ {
							emptyText: loading
								? ' '
								: __(
										'No decks found.',
										'pressprimer-flashcards'
								  ),
						} }
						expandable={ {
							rowExpandable: ( deck ) => deck.learners > 0,
							expandedRowRender: ( deck ) => (
								<HardCards deckId={ deck.id } />
							),
						} }
						onChange={ ( pages, filters, sort, { action } ) => {
							if ( action === 'sort' ) {
								setQuery( {
									...query,
									page: 1,
									orderby: sort.columnKey,
									order:
										sort.order === 'ascend'
											? 'asc'
											: 'desc',
								} );
							} else {
								setQuery( { ...query, page: pages.current } );
							}
						} }
						pagination={ {
							current: query.page,
							pageSize: PER_PAGE,
							total: data?.total || 0,
							hideOnSinglePage: true,
							showSizeChanger: false,
						} }
						columns={ [
							column(
								'title',
								__( 'Deck', 'pressprimer-flashcards' ),
								{
									render: ( deck ) => (
										<>
											<a href={ deckUrl( deck.id ) }>
												{ deck.title }
											</a>{ ' ' }
											{ deck.status !== 'published' && (
												<Tag>
													{
														statuses().find(
															( { value } ) =>
																value ===
																deck.status
														)?.label
													}
												</Tag>
											) }
										</>
									),
								}
							),
							column(
								'cards',
								__( 'Cards', 'pressprimer-flashcards' ),
								{
									...count,
									render: ( deck ) => number( deck.cards ),
								}
							),
							column(
								'learners',
								__( 'Learners', 'pressprimer-flashcards' ),
								{
									...count,
									render: ( deck ) => number( deck.learners ),
								}
							),
							column(
								'mastery',
								__(
									'Average Mastery',
									'pressprimer-flashcards'
								),
								{
									width: 200,
									render: ( deck ) => (
										<Mastery deck={ deck } />
									),
								}
							),
							column(
								'forgotten',
								__(
									'Times Forgotten',
									'pressprimer-flashcards'
								),
								{
									...count,
									render: ( deck ) =>
										number( deck.forgotten ),
								}
							),
						] }
					/>
				) }
			</div>
		</>
	);
}
