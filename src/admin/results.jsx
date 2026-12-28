/**
 * Pieces shared by the dashboard and reports.
 */
import { __ } from '@wordpress/i18n';
import { Progress } from 'antd';
import Help from './Help';
import {
	CreditCardOutlined,
	FolderOpenOutlined,
	TeamOutlined,
	TrophyOutlined,
} from '@ant-design/icons';

export const number = ( value ) => Number( value ).toLocaleString();

export const learnersHelp = () =>
	__(
		'People who studied at least one card while logged in. Visitors who aren’t logged in keep their progress in their own browser, so they aren’t counted.',
		'pressprimer-flashcards'
	);

export const masteryHelp = () =>
	__(
		'How many of the cards learners have mastered. With right or wrong, that means their last answer was right. With spaced practice, the card can wait three weeks or more. Decks with cards only have no mastery.',
		'pressprimer-flashcards'
	);

export const missedHelp = () =>
	__(
		'With right or wrong, every Missed it. With spaced practice, every Again on a card the learner had known before.',
		'pressprimer-flashcards'
	);

/**
 * A column heading with an explanation.
 *
 * @param {string} title Heading.
 * @param {string} help  Explanation.
 * @return {Element} Heading.
 */
export const heading = ( title, help ) => (
	<>
		{ title }
		<Help about={ title } text={ help } />
	</>
);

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
			learnersHelp(),
		],
		[
			__( 'Average Mastery', 'pressprimer-flashcards' ),
			totals && `${ totals.mastery }%`,
			<TrophyOutlined key="i" />,
			masteryHelp(),
		],
	];

	return (
		<div className="pressprimer-flashcards-totals">
			{ cards.map( ( [ label, value, icon, help ] ) => (
				<div key={ label }>
					<i aria-hidden="true">{ icon }</i>
					<p>
						<strong>{ value || '-' }</strong>
						<span>
							{ label }
							{ help && <Help about={ label } text={ help } /> }
						</span>
					</p>
				</div>
			) ) }
		</div>
	);
}

export function Mastery( { deck } ) {
	return deck.learners && deck.mode !== 'cards' ? (
		<Progress
			percent={ deck.mastery }
			aria-label={ __( 'Average mastery', 'pressprimer-flashcards' ) }
			size="small"
			strokeColor="#14b8a6"
			status="normal"
		/>
	) : (
		<span className="pressprimer-flashcards-muted">-</span>
	);
}
