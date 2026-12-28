import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Modal, message } from 'antd';
import { api, getTerms } from './api';
import ExportModal from './ExportModal';
import { downloadDeck } from './files';
import { renderMath } from '../shared/math';

const kinds = {
	decks: {
		content: () =>
			__(
				'The cards stay in your card library. You can’t undo this.',
				'pressprimer-flashcards'
			),
		none: () =>
			__( 'Select the decks to delete.', 'pressprimer-flashcards' ),
		title: ( count ) =>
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
	},
	cards: {
		content: () =>
			__(
				'This removes them from every deck and deletes learners’ progress on them. You can’t undo this.',
				'pressprimer-flashcards'
			),
		none: () =>
			__( 'Select the cards to delete.', 'pressprimer-flashcards' ),
		title: ( count ) =>
			sprintf(
				/* translators: %d: number of cards */
				_n(
					'Delete %d card?',
					'Delete %d cards?',
					count,
					'pressprimer-flashcards'
				),
				count
			),
	},
};

/**
 * Adds export, math and delete confirmations to a list PHP prints.
 *
 * @param {Object} props
 * @param {string} props.kind decks or cards.
 */
export default function ListActions( { kind } ) {
	const [ modal, holder ] = Modal.useModal();
	const [ exporting, setExporting ] = useState( 0 );

	const exportDeck = async ( format ) => {
		try {
			const [ deck, { categories } ] = await Promise.all( [
				api( `/decks/${ exporting }` ),
				getTerms(),
			] );

			downloadDeck( deck, categories, format );
		} catch ( error ) {
			message.error( error.message );
		}
	};

	useEffect( () => {
		const text = kinds[ kind ];
		const form = document.getElementById(
			`pressprimer-flashcards-${ kind }`
		);
		let confirmed = false;

		form.querySelectorAll( '[data-math]' ).forEach( renderMath );

		const confirm = ( title, onOk ) =>
			modal.confirm( {
				title,
				content: text.content(),
				okText: __( 'Delete', 'pressprimer-flashcards' ),
				cancelText: __( 'Cancel', 'pressprimer-flashcards' ),
				okButtonProps: { danger: true },
				onOk,
			} );

		const onClick = ( event ) => {
			const link = event.target.closest(
				'[data-delete-deck], [data-delete-card]'
			);
			const exporter = event.target.closest( '[data-export-deck]' );

			if ( link ) {
				event.preventDefault();
				confirm(
					sprintf(
						/* translators: %s: deck title or card front */
						__( 'Delete “%s”?', 'pressprimer-flashcards' ),
						link.dataset.deleteDeck || link.dataset.deleteCard
					),
					// Without this, the server asks again.
					() => window.location.assign( `${ link.href }&confirmed=1` )
				);
			} else if ( exporter ) {
				setExporting( Number( exporter.dataset.exportDeck ) );
			}
		};

		const onSubmit = ( event ) => {
			const data = new window.FormData( form );
			const deleting =
				data.get( 'action' ) === 'delete' ||
				data.get( 'action2' ) === 'delete';
			const count = data.getAll( `${ kind }[]` ).length;

			if (
				confirmed ||
				! deleting ||
				event.submitter?.name === 'filter_action'
			) {
				return;
			}

			event.preventDefault();

			if ( ! count ) {
				message.info( text.none() );
				return;
			}

			confirm( text.title( count ), () => {
				const input = document.createElement( 'input' );

				input.type = 'hidden';
				input.name = 'confirmed';
				input.value = '1';
				form.append( input );
				confirmed = true;
				form.submit();
			} );
		};

		form.addEventListener( 'click', onClick );
		form.addEventListener( 'submit', onSubmit );

		return () => {
			form.removeEventListener( 'click', onClick );
			form.removeEventListener( 'submit', onSubmit );
		};
	}, [ kind, modal ] );

	return (
		<>
			{ holder }
			{ exporting > 0 && (
				<ExportModal
					onExport={ exportDeck }
					onClose={ () => setExporting( 0 ) }
				/>
			) }
		</>
	);
}
