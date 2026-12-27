/**
 * The line itself, in its own file so that only screens with a chart load
 * the chart library. Text comes from the parent, where it can be translated.
 */
import { isRTL } from '@wordpress/i18n';
import {
	CartesianGrid,
	Line,
	LineChart,
	ResponsiveContainer,
	Tooltip,
	XAxis,
	YAxis,
} from 'recharts';

const axis = {
	tick: { fontSize: 12, fill: '#5c636b' },
	axisLine: { stroke: '#d9dce0' },
	tickLine: false,
};

function Tip( { active, payload, label, name, longDate, number } ) {
	return active && payload?.length ? (
		<div className="pressprimer-flashcards-chart-tip">
			<strong>{ number( payload[ 0 ].value ) }</strong> { name }
			<div>{ longDate( label ) }</div>
		</div>
	) : null;
}

export default function ActivityLine( {
	days,
	measure,
	name,
	shortDate,
	longDate,
	number,
} ) {
	const rtl = isRTL();

	return (
		<ResponsiveContainer width="100%" height={ 225 }>
			<LineChart
				data={ days }
				margin={ { top: 10, right: 12, left: 12, bottom: 0 } }
			>
				<CartesianGrid vertical={ false } stroke="#eceef0" />
				<XAxis
					{ ...axis }
					dataKey="date"
					tickFormatter={ shortDate }
					minTickGap={ 48 }
					reversed={ rtl }
				/>
				<YAxis
					{ ...axis }
					axisLine={ false }
					allowDecimals={ false }
					tickFormatter={ number }
					width={ 40 }
					orientation={ rtl ? 'right' : 'left' }
				/>
				<Tooltip
					cursor={ { stroke: '#a7aaad' } }
					content={
						<Tip
							name={ name }
							longDate={ longDate }
							number={ number }
						/>
					}
				/>
				<Line
					type="linear"
					dataKey={ measure }
					stroke="#1890ff"
					strokeWidth={ 2 }
					strokeLinejoin="round"
					strokeLinecap="round"
					dot={ false }
					activeDot={ { r: 5, stroke: '#fff', strokeWidth: 2 } }
					isAnimationActive={ false }
				/>
			</LineChart>
		</ResponsiveContainer>
	);
}
