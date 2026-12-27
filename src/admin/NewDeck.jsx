import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Input, message } from 'antd';
import { ArrowLeftOutlined } from '@ant-design/icons';
import { api, boot } from './api';

/**
 * First step of a new deck: its title.
 *
 * @param {Object}   props
 * @param {Function} props.onCreated Called with the new deck's id.
 */
export default function NewDeck( { onCreated } ) {
	const [ title, setTitle ] = useState( '' );
	const [ creating, setCreating ] = useState( false );
	const input = useRef();

	useEffect( () => input.current.focus(), [] );

	const create = async () => {
		if ( ! title.trim() || creating ) {
			return;
		}

		setCreating( true );

		try {
			onCreated( ( await api( '/decks', 'POST', { title } ) ).id );
		} catch ( error ) {
			message.error( error.message );
			setCreating( false );
		}
	};

	return (
		<>
			<div className="pressprimer-flashcards-topbar">
				<Button
					icon={ <ArrowLeftOutlined aria-hidden="true" /> }
					href={ boot.urls.decks }
				>
					{ __( 'All Decks', 'pressprimer-flashcards' ) }
				</Button>
			</div>
			<div
				className="pressprimer-flashcards-panel"
				id="pressprimer-flashcards-new"
			>
				<h2>{ __( 'New Deck', 'pressprimer-flashcards' ) }</h2>
				<label htmlFor="pressprimer-flashcards-new-title">
					{ __(
						'What is this deck about?',
						'pressprimer-flashcards'
					) }
				</label>
				<div className="pressprimer-flashcards-inline">
					<Input
						ref={ input }
						id="pressprimer-flashcards-new-title"
						size="large"
						maxLength={ 200 }
						value={ title }
						placeholder={ __(
							'For example: Spanish food words',
							'pressprimer-flashcards'
						) }
						onChange={ ( event ) => setTitle( event.target.value ) }
						onPressEnter={ create }
					/>
					<Button
						type="primary"
						size="large"
						disabled={ ! title.trim() }
						loading={ creating }
						onClick={ create }
					>
						{ __( 'Create Deck', 'pressprimer-flashcards' ) }
					</Button>
				</div>
			</div>
		</>
	);
}
