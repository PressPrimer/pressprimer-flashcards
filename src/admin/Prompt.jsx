import { createPortal, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button } from 'antd';
import { CloseOutlined } from '@ant-design/icons';
import { api, boot } from './api';
import EmailAsk from './EmailAsk';
import { number } from './results';

const REVIEW_URL =
	'https://wordpress.org/support/plugin/pressprimer-flashcards/reviews/#new-post';
const FEEDBACK_URL = 'https://pressprimer.com/contact/';

/**
 * The milestone email offer or the review request, above the screen. The
 * server decides which one is due.
 */
export default function Prompt() {
	const [ open, setOpen ] = useState( true );
	const { type, count } = boot.prompt || {};
	const place = document.getElementById( 'pressprimer-flashcards-prompt' );

	if ( ! open || ! type || ! place ) {
		return null;
	}

	const isReview = type === 'review';

	// Answering always works on screen; saving it can fail quietly.
	const answer = ( value ) => {
		setOpen( false );
		( isReview
			? api( '/review-request', 'POST', { answer: value } )
			: api( '/email-optin', 'POST', {
					decision: 'dismiss',
					source: 'milestone',
			  } )
		).catch( () => {} );
	};

	const title = isReview
		? sprintf(
				/* translators: %s: number of cards */
				_n(
					'Congratulations! Your learners have reviewed %s card with PressPrimer Flashcards!',
					'Congratulations! Your learners have reviewed %s cards with PressPrimer Flashcards!',
					count,
					'pressprimer-flashcards'
				),
				number( count )
		  )
		: sprintf(
				/* translators: %s: number of cards */
				_n(
					'Your learners have reviewed %s card!',
					'Your learners have reviewed %s cards!',
					count,
					'pressprimer-flashcards'
				),
				number( count )
		  );

	return createPortal(
		<section
			className="pressprimer-flashcards-panel pressprimer-flashcards-prompt"
			aria-label={ title }
		>
			<Button
				type="text"
				size="small"
				className="pressprimer-flashcards-prompt-close"
				icon={ <CloseOutlined aria-hidden="true" /> }
				aria-label={ __(
					'Dismiss this notice',
					'pressprimer-flashcards'
				) }
				onClick={ () => answer( 'dismiss' ) }
			/>
			<span
				className="pressprimer-flashcards-prompt-icon"
				aria-hidden="true"
			>
				🎉
			</span>
			<div>
				<h2>{ title }</h2>
				{ isReview ? (
					<>
						<p>
							{ __(
								'We’d love to hear your feedback. Are you enjoying the plugin?',
								'pressprimer-flashcards'
							) }
						</p>
						<div className="pressprimer-flashcards-prompt-actions">
							<Button
								type="primary"
								href={ REVIEW_URL }
								target="_blank"
								rel="noopener noreferrer"
								onClick={ () => answer( 'review' ) }
							>
								{ __(
									'Yes, I love it!',
									'pressprimer-flashcards'
								) }
							</Button>
							<Button
								href={ FEEDBACK_URL }
								target="_blank"
								rel="noopener noreferrer"
								onClick={ () => answer( 'feedback' ) }
							>
								{ __(
									'It could be better',
									'pressprimer-flashcards'
								) }
							</Button>
							<Button
								type="link"
								onClick={ () => answer( 'later' ) }
							>
								{ __(
									'Remind me later',
									'pressprimer-flashcards'
								) }
							</Button>
						</div>
					</>
				) : (
					<EmailAsk source="milestone" />
				) }
			</div>
		</section>,
		place
	);
}
