import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Input } from 'antd';
import { CheckCircleOutlined } from '@ant-design/icons';
import { api } from './api';

/**
 * The one email signup form. The address is never filled in for the user,
 * and nothing is sent until they submit it.
 *
 * @param {Object} props
 * @param {string} props.source Which form this is.
 */
export default function EmailAsk( { source } ) {
	const [ email, setEmail ] = useState( '' );
	const [ state, setState ] = useState( '' );
	const [ problem, setProblem ] = useState( '' );

	const send = async () => {
		setState( 'sending' );
		setProblem( '' );

		try {
			await api( '/email-optin', 'POST', {
				decision: 'opt_in',
				source,
				email,
			} );
			setState( 'done' );
		} catch ( error ) {
			setProblem( error.message );
			setState( '' );
		}
	};

	if ( state === 'done' ) {
		return (
			<p className="pressprimer-flashcards-email-done" role="status">
				<CheckCircleOutlined aria-hidden="true" />{ ' ' }
				{ __(
					'You’re in! Your first email is on its way.',
					'pressprimer-flashcards'
				) }
			</p>
		);
	}

	return (
		<div className="pressprimer-flashcards-email">
			<h3>
				{ __(
					'Get more out of your flashcards',
					'pressprimer-flashcards'
				) }
			</h3>
			<p>
				{ __(
					'Sign up and we’ll send you a free email course on making flashcards that stick, followed by occasional tips and product updates. Unsubscribe anytime.',
					'pressprimer-flashcards'
				) }
			</p>
			<div className="pressprimer-flashcards-inline">
				<Input
					type="email"
					value={ email }
					placeholder={ __(
						'you@example.com',
						'pressprimer-flashcards'
					) }
					aria-label={ __(
						'Email address',
						'pressprimer-flashcards'
					) }
					onChange={ ( event ) => setEmail( event.target.value ) }
					onPressEnter={ send }
				/>
				<Button
					type="primary"
					loading={ state === 'sending' }
					onClick={ send }
				>
					{ __( 'Sign me up!', 'pressprimer-flashcards' ) }
				</Button>
			</div>
			{ problem && (
				<p className="pressprimer-flashcards-problem" role="alert">
					{ problem }
				</p>
			) }
			<p className="pressprimer-flashcards-muted">
				{ __(
					'We only collect your email address.',
					'pressprimer-flashcards'
				) }{ ' ' }
				<a
					href="https://pressprimer.com/privacy-policy/"
					target="_blank"
					rel="noopener noreferrer"
				>
					{ __( 'Privacy policy', 'pressprimer-flashcards' ) }
				</a>
			</p>
		</div>
	);
}
