import {
	Suspense,
	lazy,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Alert, Button, Empty, Segmented, Select, Spin, Table } from 'antd';
import { api } from './api';
import { number } from './results';

// Without the chart the totals and the table still work.
const ActivityLine = lazy( () =>
	import( /* webpackChunkName: "admin-chart" */ './ActivityLine' ).catch(
		() => ( { default: () => null } )
	)
);

// Dates are calendar days, so they are read as local midnight.
const format = ( options ) => ( date ) =>
	new Date( `${ date }T00:00:00` ).toLocaleDateString( undefined, options );
const shortDate = format( { month: 'short', day: 'numeric' } );
const longDate = format( {
	weekday: 'short',
	month: 'short',
	day: 'numeric',
	year: 'numeric',
} );

/**
 * Study activity day by day: cards reviewed, or people studying.
 */
export default function Activity() {
	const [ range, setRange ] = useState( 30 );
	const [ measure, setMeasure ] = useState( 'cards' );
	const [ asTable, setAsTable ] = useState( false );
	const [ days, setDays ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ failed, setFailed ] = useState( '' );
	const latest = useRef( 0 );

	useEffect( () => {
		const request = ++latest.current;
		// A slower, older request must not replace newer results.
		const isLatest = () => request === latest.current;

		setLoading( true );
		setFailed( '' );
		api( `/reports/activity?days=${ range }` )
			.then(
				( result ) => isLatest() && setDays( result ),
				( error ) => isLatest() && setFailed( error.message )
			)
			.then( () => isLatest() && setLoading( false ) );
	}, [ range ] );

	const names = {
		cards: __( 'Cards Reviewed', 'pressprimer-flashcards' ),
		learners: __( 'Active Learners', 'pressprimer-flashcards' ),
	};
	const studied = ( days || [] ).filter( ( { cards } ) => cards > 0 );
	const total = studied.reduce( ( sum, { cards } ) => sum + cards, 0 );
	const spinner = (
		<div className="pressprimer-flashcards-chart-empty">
			<Spin />
		</div>
	);

	const content = () => {
		if ( failed ) {
			return <Alert type="error" showIcon message={ failed } />;
		}

		if ( ! days ) {
			return spinner;
		}

		if ( ! studied.length ) {
			return (
				<Empty
					className="pressprimer-flashcards-chart-empty"
					image={ Empty.PRESENTED_IMAGE_SIMPLE }
					description={ __(
						'No one studied in this period.',
						'pressprimer-flashcards'
					) }
				/>
			);
		}

		if ( asTable ) {
			return (
				<Table
					rowKey="date"
					size="small"
					dataSource={ [ ...studied ].reverse() }
					pagination={ {
						pageSize: 10,
						hideOnSinglePage: true,
						showSizeChanger: false,
					} }
					columns={ [
						{
							title: __( 'Date', 'pressprimer-flashcards' ),
							dataIndex: 'date',
							render: longDate,
						},
						...[ 'cards', 'learners' ].map( ( key ) => ( {
							title: names[ key ],
							dataIndex: key,
							align: 'end',
							render: number,
						} ) ),
					] }
				/>
			);
		}

		return (
			<Suspense fallback={ spinner }>
				<div className="pressprimer-flashcards-chart" dir="ltr">
					<ActivityLine
						days={ days }
						measure={ measure }
						name={ names[ measure ] }
						shortDate={ shortDate }
						longDate={ longDate }
						number={ number }
					/>
				</div>
			</Suspense>
		);
	};

	return (
		<div className="pressprimer-flashcards-panel pressprimer-flashcards-activity">
			<div className="pressprimer-flashcards-panel-head">
				<h3>{ __( 'Study Activity', 'pressprimer-flashcards' ) }</h3>
				<div className="pressprimer-flashcards-activity-tools">
					{ ! asTable && (
						<Segmented
							value={ measure }
							onChange={ setMeasure }
							options={ Object.entries( names ).map(
								( [ value, label ] ) => ( { value, label } )
							) }
						/>
					) }
					<Select
						value={ range }
						onChange={ setRange }
						aria-label={ __( 'Period', 'pressprimer-flashcards' ) }
						options={ [
							[
								7,
								__( 'Last 7 days', 'pressprimer-flashcards' ),
							],
							[
								30,
								__( 'Last 30 days', 'pressprimer-flashcards' ),
							],
							[
								90,
								__( 'Last 90 days', 'pressprimer-flashcards' ),
							],
							[
								365,
								__( 'Last year', 'pressprimer-flashcards' ),
							],
						].map( ( [ value, label ] ) => ( { value, label } ) ) }
					/>
				</div>
			</div>
			<Spin spinning={ loading && Boolean( days ) }>{ content() }</Spin>
			{ ! failed && studied.length > 0 && (
				<div className="pressprimer-flashcards-activity-foot">
					<span>
						{ sprintf(
							/* translators: %s: number of cards */
							_n(
								'%s card reviewed in this period',
								'%s cards reviewed in this period',
								total,
								'pressprimer-flashcards'
							),
							number( total )
						) }
					</span>
					<Button
						type="link"
						size="small"
						onClick={ () => setAsTable( ! asTable ) }
					>
						{ asTable
							? __( 'Show as chart', 'pressprimer-flashcards' )
							: __( 'Show as table', 'pressprimer-flashcards' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
