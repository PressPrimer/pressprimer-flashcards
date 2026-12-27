import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Modal } from 'antd';

/**
 * Warn before someone leaves with changes they haven't saved.
 *
 * @param {boolean} dirty Whether there are any.
 * @return {Array} A function that goes to an address after asking, and the
 *                 element its question needs.
 */
export function useUnsaved( dirty ) {
	const [ modal, holder ] = Modal.useModal();
	const leaving = useRef( false );

	useEffect( () => {
		const warn = ( event ) => {
			if ( ! leaving.current ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};

		if ( dirty ) {
			window.addEventListener( 'beforeunload', warn );
		}

		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const leave = ( url ) => {
		const go = () => {
			leaving.current = true;
			window.location.assign( url );
		};

		if ( ! dirty ) {
			go();
			return;
		}

		modal.confirm( {
			title: __( 'Leave without saving?', 'pressprimer-flashcards' ),
			content: __(
				'Your changes will be lost.',
				'pressprimer-flashcards'
			),
			okText: __( 'Leave', 'pressprimer-flashcards' ),
			cancelText: __( 'Keep Editing', 'pressprimer-flashcards' ),
			okButtonProps: { danger: true },
			onOk: go,
		} );
	};

	return [ leave, holder ];
}
