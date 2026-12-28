import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Alert, Button, Input, Segmented, Spin, Table, Tag } from 'antd';
import Activity from './Activity';
import { api, cardUrl, deckUrl } from './api';
import PageHeader from './PageHeader';
import {
	Mastery,
	Totals,
	heading,
	learnersHelp,
	masteryHelp,
	missedHelp,
	number,
} from './results';
import { statuses } from './statuses';

const PER_PAGE = 20;

/**
 * The cards learners miss most in one deck, category or tag.
 *
 * @param {Object} props
 * @param {string} props.path Where to get them.
 */
function HardCards( { path } ) {
	const [ cards, setCards ] = useState( null );
	const [ failed, setFailed ] = useState( '' );

	useEffect( () => {
		api( path ).then( setCards, ( error ) => setFailed( error.message ) );
	}, [ path ] );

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
					'No learner has missed one of these cards yet.',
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
					key: 'front',
					render: ( card ) => (
						<a href={ cardUrl( card.id ) }>{ card.front }</a>
					),
				},
				{
					title: __( 'Times Missed', 'pressprimer-flashcards' ),
					dataIndex: 'forgotten',
					align: 'end',
					render: number,
				},
				{
					title: __(
						'Learners Who Missed It',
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

const deckColumn = ( deck ) => (
	<>
		<a href={ deckUrl( deck.id ) }>{ deck.title }</a>{ ' ' }
		{ deck.status !== 'published' && (
			<Tag>
				{
					statuses().find( ( { value } ) => value === deck.status )
						?.label
				}
			</Tag>
		) }
	</>
);

const groups = () => ( {
	decks: {
		label: __( 'Decks', 'pressprimer-flashcards' ),
		search: __( 'Search decks', 'pressprimer-flashcards' ),
		empty: __( 'No decks found.', 'pressprimer-flashcards' ),
		path: '/reports/decks',
		column: [
			'title',
			__( 'Deck', 'pressprimer-flashcards' ),
			{ render: deckColumn },
		],
	},
	category: {
		label: __( 'Categories', 'pressprimer-flashcards' ),
		search: __( 'Search categories', 'pressprimer-flashcards' ),
		empty: __( 'No categories found.', 'pressprimer-flashcards' ),
		path: '/reports/terms',
		column: [
			'name',
			__( 'Category', 'pressprimer-flashcards' ),
			{ render: ( term ) => term.name },
		],
	},
	tag: {
		label: __( 'Tags', 'pressprimer-flashcards' ),
		search: __( 'Search tags', 'pressprimer-flashcards' ),
		empty: __( 'No tags found.', 'pressprimer-flashcards' ),
		path: '/reports/terms',
		column: [
			'name',
			__( 'Tag', 'pressprimer-flashcards' ),
			{ render: ( term ) => term.name },
		],
	},
} );

/**
 * Results by deck, category or tag, added up across learners.
 */
export default function Reports() {
	const [ group, setGroup ] = useState( 'decks' );
	const [ totals, setTotals ] = useState( null );

	return (
		<>
			<PageHeader
				title={ __( 'Reports', 'pressprimer-flashcards' ) }
				text={ __(
					'See how much learners study, how well they remember each subject, and which cards need work.',
					'pressprimer-flashcards'
				) }
				image="reports-mascot.png"
			/>
			<div className="pressprimer-flashcards-reports-totals">
				<Totals totals={ totals } />
			</div>
			<Activity />
			<Results
				key={ group }
				group={ group }
				onGroup={ setGroup }
				onTotals={ setTotals }
			/>
		</>
	);
}

/**
 * Sortable results for one kind of group.
 *
 * @param {Object}   props
 * @param {string}   props.group    decks, category or tag.
 * @param {Function} props.onGroup  Show another kind.
 * @param {Function} props.onTotals Called with the site totals.
 */
function Results( { group, onGroup, onTotals } ) {
	const { search, empty, path, column: first } = groups()[ group ];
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
		api(
			`${ path }?${ new URLSearchParams( {
				...query,
				...( group !== 'decks' && { taxonomy: group } ),
			} ) }`
		)
			.then(
				( result ) => {
					if ( isLatest() ) {
						setData( result );
						setFailed( '' );

						if ( result.totals ) {
							onTotals( result.totals );
						}
					}
				},
				( error ) => isLatest() && setFailed( error.message )
			)
			.then( () => isLatest() && setLoading( false ) );
	}, [ query, group, path, onTotals ] );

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
		<div className="pressprimer-flashcards-panel pressprimer-flashcards-table-panel">
			<div className="pressprimer-flashcards-panel-head">
				<div className="pressprimer-flashcards-inline">
					<h3>{ __( 'Results by', 'pressprimer-flashcards' ) }</h3>
					<Segmented
						value={ group }
						aria-label={ __(
							'Results by',
							'pressprimer-flashcards'
						) }
						options={ Object.entries( groups() ).map(
							( [ value, { label } ] ) => ( { value, label } )
						) }
						onChange={ onGroup }
					/>
				</div>
				<Input.Search
					allowClear
					value={ typed }
					onChange={ ( event ) => setTyped( event.target.value ) }
					placeholder={ search }
					aria-label={ search }
				/>
			</div>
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
					size="middle"
					loading={ loading }
					dataSource={ data?.items || [] }
					scroll={ { x: 'max-content' } }
					locale={ {
						emptyText: loading ? ' ' : empty,
					} }
					expandable={ {
						rowExpandable: ( item ) => item.learners > 0,
						expandedRowRender: ( item ) => (
							<HardCards
								path={ `${ path }/${ item.id }/cards` }
							/>
						),
					} }
					onChange={ ( pages, filters, sort, { action } ) => {
						if ( action === 'sort' ) {
							setQuery( {
								...query,
								page: 1,
								orderby: sort.columnKey,
								order: sort.order === 'ascend' ? 'asc' : 'desc',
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
						column( ...first ),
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
							heading(
								__( 'Learners', 'pressprimer-flashcards' ),
								learnersHelp()
							),
							{
								...count,
								render: ( deck ) => number( deck.learners ),
							}
						),
						column(
							'mastery',
							heading(
								__(
									'Average Mastery',
									'pressprimer-flashcards'
								),
								masteryHelp()
							),
							{
								width: 200,
								render: ( deck ) => <Mastery deck={ deck } />,
							}
						),
						column(
							'forgotten',
							heading(
								__( 'Times Missed', 'pressprimer-flashcards' ),
								missedHelp()
							),
							{
								...count,
								render: ( deck ) => number( deck.forgotten ),
							}
						),
					] }
				/>
			) }
		</div>
	);
}
