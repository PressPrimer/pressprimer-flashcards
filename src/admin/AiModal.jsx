import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Alert,
	Button,
	Checkbox,
	Input,
	InputNumber,
	Modal,
	Spin,
	Tabs,
} from 'antd';
import { ThunderboltOutlined } from '@ant-design/icons';
import { api } from './api';
import { cleanHtml, toPlain } from './text';
import { renderMath } from '../shared/math';

const id = ( name ) => `pressprimer-flashcards-ai-${ name }`;

/**
 * One side of a draft, with its math drawn.
 *
 * @param {Object} props
 * @param {string} props.html Card side.
 */
function Side( { html } ) {
	const element = useRef();

	useEffect( () => {
		// Set here and not by React, because drawing math changes it.
		element.current.innerHTML = cleanHtml( html );
		renderMath( element.current );
	}, [ html ] );

	return <div ref={ element } />;
}

/**
 * Draft cards with AI, then choose which ones to put in the deck. Nothing
 * goes in the deck until someone adds it, or is saved until they save it.
 *
 * @param {Object}   props
 * @param {Object}   props.ai          Provider and limits.
 * @param {string}   props.title       The deck's title.
 * @param {Object[]} props.existing    Cards already in the deck.
 * @param {Function} props.onAllowance Told what is left of a monthly limit.
 * @param {Function} props.onAdd       Puts cards in the deck.
 * @param {Function} props.onClose     Close the window.
 */
export default function AiModal( {
	ai,
	title,
	existing,
	onAllowance,
	onAdd,
	onClose,
} ) {
	const { allowance } = ai;
	const most = Math.min( ai.maxCards, allowance ? allowance.left : Infinity );
	const [ source, setSource ] = useState( 'text' );
	const [ text, setText ] = useState( '' );
	const [ topic, setTopic ] = useState( title );
	const [ notes, setNotes ] = useState( '' );
	const [ count, setCount ] = useState( 10 );
	const [ explanations, setExplanations ] = useState( true );
	const [ waiting, setWaiting ] = useState( false );
	const [ problem, setProblem ] = useState( '' );
	const [ drafts, setDrafts ] = useState( null );
	const [ skipped, setSkipped ] = useState( [] );
	const heading = useRef();

	const content = ( source === 'text' ? text : topic ).trim();
	const wanted = Math.min( count, most );
	const chosen = ( drafts || [] ).filter(
		( card, index ) => ! skipped.includes( index )
	);

	useEffect( () => {
		if ( drafts ) {
			heading.current?.focus();
		}
	}, [ drafts ] );

	const draft = async () => {
		setWaiting( true );
		setProblem( '' );

		try {
			const result = await api( '/ai/draft', 'POST', {
				source,
				content,
				notes,
				count: wanted,
				explanations,
				known: existing
					.slice( -ai.maxKnown )
					.map( ( { front } ) => toPlain( front ) )
					.filter( Boolean ),
			} );

			setSkipped( [] );
			setDrafts( result.cards );
			onAllowance( result.allowance );
		} catch ( error ) {
			setProblem(
				// Some hosts answer with a page of their own when PHP takes long.
				error.code === 'invalid_json'
					? __(
							'Your server stopped waiting for the AI. Try fewer cards or a shorter text.',
							'pressprimer-flashcards'
					  )
					: error.message
			);
		}

		setWaiting( false );
	};

	const add = () => {
		onAdd( chosen );
		onClose();
	};

	const footer = drafts
		? [
				<Button key="cancel" onClick={ onClose }>
					{ __( 'Cancel', 'pressprimer-flashcards' ) }
				</Button>,
				<Button key="back" onClick={ () => setDrafts( null ) }>
					{ __( 'Back', 'pressprimer-flashcards' ) }
				</Button>,
				<Button
					key="add"
					type="primary"
					disabled={ ! chosen.length }
					onClick={ add }
				>
					{ chosen.length
						? sprintf(
								/* translators: %d: number of cards */
								_n(
									'Add %d card',
									'Add %d cards',
									chosen.length,
									'pressprimer-flashcards'
								),
								chosen.length
						  )
						: __( 'Add cards', 'pressprimer-flashcards' ) }
				</Button>,
		  ]
		: [
				<Button key="cancel" onClick={ onClose }>
					{ __( 'Cancel', 'pressprimer-flashcards' ) }
				</Button>,
				<Button
					key="draft"
					type="primary"
					icon={ <ThunderboltOutlined aria-hidden="true" /> }
					loading={ waiting }
					disabled={ ! content || most < 1 }
					onClick={ draft }
				>
					{ __( 'Draft Cards', 'pressprimer-flashcards' ) }
				</Button>,
		  ];

	return (
		<Modal
			open
			width={ 760 }
			title={ __( 'Draft with AI', 'pressprimer-flashcards' ) }
			footer={ footer }
			// A stray click or key must not throw work away.
			maskClosable={ false }
			keyboard={ ! drafts && ! waiting && ! text }
			onCancel={ onClose }
			afterOpenChange={ () =>
				document.getElementById( id( 'text' ) )?.focus()
			}
		>
			{ drafts ? (
				<>
					<h3
						ref={ heading }
						tabIndex={ -1 }
						className="pressprimer-flashcards-drafts-title"
					>
						{ sprintf(
							/* translators: %d: number of cards */
							_n(
								'%d draft to check',
								'%d drafts to check',
								drafts.length,
								'pressprimer-flashcards'
							),
							drafts.length
						) }
					</h3>
					<p>
						{ __(
							'AI makes mistakes, so read each card. Clear the ones you don’t want. You can edit the rest once they are in the deck.',
							'pressprimer-flashcards'
						) }
					</p>
					{ drafts.length < wanted && (
						<p className="pressprimer-flashcards-muted">
							{ __(
								'You got fewer cards than you asked for, because the AI found no more to ask about or repeated a card you have.',
								'pressprimer-flashcards'
							) }
						</p>
					) }
					<Checkbox
						checked={ ! skipped.length }
						indeterminate={
							skipped.length > 0 && chosen.length > 0
						}
						onChange={ ( event ) =>
							setSkipped(
								event.target.checked
									? []
									: drafts.map( ( card, index ) => index )
							)
						}
					>
						{ __( 'Select all', 'pressprimer-flashcards' ) }
					</Checkbox>
					<ul className="pressprimer-flashcards-drafts">
						{ drafts.map( ( card, index ) => (
							<li key={ index }>
								<Checkbox
									checked={ ! skipped.includes( index ) }
									onChange={ ( event ) =>
										setSkipped(
											event.target.checked
												? skipped.filter(
														( other ) =>
															other !== index
												  )
												: [ ...skipped, index ]
										)
									}
								>
									<strong>
										<Side html={ card.front } />
									</strong>
									<Side html={ card.back } />
									{ card.explanation && (
										<small>
											<Side html={ card.explanation } />
										</small>
									) }
								</Checkbox>
							</li>
						) ) }
					</ul>
				</>
			) : (
				<Spin
					spinning={ waiting }
					tip={ __(
						'Writing cards. This may take a few minutes for long texts.',
						'pressprimer-flashcards'
					) }
				>
					<div className="pressprimer-flashcards-form">
						<Tabs
							activeKey={ source }
							onChange={ setSource }
							items={ [
								{
									key: 'text',
									label: __(
										'From text',
										'pressprimer-flashcards'
									),
									children: (
										<>
											<label htmlFor={ id( 'text' ) }>
												{ __(
													'Paste a lesson, article or notes',
													'pressprimer-flashcards'
												) }
											</label>
											<Input.TextArea
												id={ id( 'text' ) }
												rows={ 8 }
												showCount
												maxLength={ ai.maxText }
												value={ text }
												onChange={ ( event ) =>
													setText(
														event.target.value
													)
												}
											/>
										</>
									),
								},
								{
									key: 'topic',
									label: __(
										'From a topic',
										'pressprimer-flashcards'
									),
									children: (
										<>
											<label htmlFor={ id( 'topic' ) }>
												{ __(
													'Topic',
													'pressprimer-flashcards'
												) }
											</label>
											<Input
												id={ id( 'topic' ) }
												maxLength={ ai.maxTopic }
												value={ topic }
												placeholder={ __(
													'Causes of the First World War',
													'pressprimer-flashcards'
												) }
												onChange={ ( event ) =>
													setTopic(
														event.target.value
													)
												}
											/>
										</>
									),
								},
							] }
						/>
						<label htmlFor={ id( 'notes' ) }>
							{ __(
								'Anything else? (optional)',
								'pressprimer-flashcards'
							) }
						</label>
						<Input
							id={ id( 'notes' ) }
							maxLength={ ai.maxTopic }
							value={ notes }
							placeholder={ __(
								'For beginners, with a focus on dates',
								'pressprimer-flashcards'
							) }
							onChange={ ( event ) =>
								setNotes( event.target.value )
							}
						/>
						<label htmlFor={ id( 'count' ) }>
							{ __(
								'Number of cards',
								'pressprimer-flashcards'
							) }
						</label>
						<div className="pressprimer-flashcards-draft-count">
							<InputNumber
								id={ id( 'count' ) }
								min={ 1 }
								max={ Math.max( 1, most ) }
								precision={ 0 }
								value={ Math.max( 1, wanted ) }
								onChange={ ( value ) => setCount( value || 1 ) }
							/>
							<Checkbox
								checked={ explanations }
								onChange={ ( event ) =>
									setExplanations( event.target.checked )
								}
							>
								{ __(
									'Write explanations too',
									'pressprimer-flashcards'
								) }
							</Checkbox>
						</div>
					</div>
					<p className="pressprimer-flashcards-muted">
						{ sprintf(
							/* translators: %s: company name, such as OpenAI */
							__(
								'What you enter here and the fronts of the cards in this deck are sent to %s.',
								'pressprimer-flashcards'
							),
							ai.provider
						) }{ ' ' }
						{ allowance &&
							allowance.left > 0 &&
							sprintf(
								/* translators: 1: number of cards, 2: date */
								_n(
									'You can draft %1$d more card this month. Your limit resets on %2$s.',
									'You can draft %1$d more cards this month. Your limit resets on %2$s.',
									allowance.left,
									'pressprimer-flashcards'
								),
								allowance.left,
								allowance.resets_on
							) }
					</p>
					{ allowance && allowance.left < 1 && (
						<Alert
							type="warning"
							showIcon
							message={ sprintf(
								/* translators: %s: date */
								__(
									'You have used all your AI cards for this month. Your limit resets on %s.',
									'pressprimer-flashcards'
								),
								allowance.resets_on
							) }
						/>
					) }
					{ problem && (
						<Alert type="error" showIcon message={ problem } />
					) }
				</Spin>
			) }
		</Modal>
	);
}
