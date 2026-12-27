/**
 * Pieces shared by the dashboard and reports.
 */
import { __ } from '@wordpress/i18n';
import { Progress } from 'antd';
import {
	CreditCardOutlined,
	FolderOpenOutlined,
	TeamOutlined,
	TrophyOutlined,
} from '@ant-design/icons';

export const number = ( value ) => Number( value ).toLocaleString();

export function Totals( { totals } ) {
	const cards = [
		[
			__( 'Published Decks', 'pressprimer-flashcards' ),
			totals && number( totals.decks ),
			<FolderOpenOutlined key="i" />,
		],
		[
			__( 'Cards', 'pressprimer-flashcards' ),
			totals && number( totals.cards ),
			<CreditCardOutlined key="i" />,
		],
		[
			__( 'Learners', 'pressprimer-flashcards' ),
			totals && number( totals.learners ),
			<TeamOutlined key="i" />,
		],
		[
			__( 'Average Mastery', 'pressprimer-flashcards' ),
			totals && `${ totals.mastery }%`,
			<TrophyOutlined key="i" />,
		],
	];

	return (
		<div className="pressprimer-flashcards-totals">
			{ cards.map( ( [ label, value, icon ] ) => (
				<div key={ label }>
					<i aria-hidden="true">{ icon }</i>
					<p>
						<strong>{ value || '-' }</strong>
						<span>{ label }</span>
					</p>
				</div>
			) ) }
		</div>
	);
}

export function Mastery( { deck } ) {
	return deck.learners ? (
		<Progress
			percent={ deck.mastery }
			size="small"
			strokeColor="#14b8a6"
			status="normal"
		/>
	) : (
		<span className="pressprimer-flashcards-muted">-</span>
	);
}

export function MasteryNote() {
	return (
		<p className="pressprimer-flashcards-muted">
			{ __(
				'A card counts as mastered when a learner remembers it well enough to wait three weeks or more for the next review. Visitors who study without logging in aren’t included, because their progress stays in their browser.',
				'pressprimer-flashcards'
			) }
		</p>
	);
}
