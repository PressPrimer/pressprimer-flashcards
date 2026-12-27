import { useEffect } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Modal, message } from 'antd';
import { api } from './api';
import { downloadCsv } from './csv';

/**
 * Adds CSV export and delete confirmations to the deck list PHP prints.
 */
export default function DeckListActions() {
	const [ modal, holder ] = Modal.useModal();

	useEffect( () => {
		const form = document.getElementById( 'pressprimer-flashcards-decks' );
		let confirmed = false;

		const confirm = ( title, onOk ) =>
			modal.confirm( {
				title,
				content: __(
					'This also deletes the cards and learners’ progress on them. You can’t undo this.',
					'pressprimer-flashcards'
				),
				okText: __( 'Delete', 'pressprimer-flashcards' ),
				cancelText: __( 'Cancel', 'pressprimer-flashcards' ),
				okButtonProps: { danger: true },
				onOk,
			} );

		const onClick = async ( event ) => {
			const link = event.target.closest( '[data-delete-deck]' );
			const exporter = event.target.closest( '[data-export-deck]' );

			if ( link ) {
				event.preventDefault();
				confirm(
					sprintf(
						/* translators: %s: deck title */
						__( 'Delete “%s”?', 'pressprimer-flashcards' ),
						link.dataset.deleteDeck
					),
					() => window.location.assign( link.href )
				);
			} else if ( exporter ) {
				try {
					downloadCsv(
						await api( `/decks/${ exporter.dataset.exportDeck }` )
					);
				} catch ( error ) {
					message.error( error.message );
				}
			}
		};

		const onSubmit = ( event ) => {
			const data = new window.FormData( form );
			const deleting =
				data.get( 'action' ) === 'delete' ||
				data.get( 'action2' ) === 'delete';
			const count = data.getAll( 'decks[]' ).length;

			if (
				confirmed ||
				! deleting ||
				event.submitter?.name === 'filter_action'
			) {
				return;
			}

			event.preventDefault();

			if ( ! count ) {
				message.info(
					__(
						'Select the decks to delete.',
						'pressprimer-flashcards'
					)
				);
				return;
			}

			confirm(
				sprintf(
					/* translators: %d: number of decks */
					_n(
						'Delete %d deck?',
						'Delete %d decks?',
						count,
						'pressprimer-flashcards'
					),
					count
				),
				() => {
					confirmed = true;
					form.submit();
				}
			);
		};

		form.addEventListener( 'click', onClick );
		form.addEventListener( 'submit', onSubmit );

		return () => {
			form.removeEventListener( 'click', onClick );
			form.removeEventListener( 'submit', onSubmit );
		};
	}, [ modal ] );

	return holder;
}
