import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import LessonBox from './LessonBox';

const path = ( id ) => `/pressprimer-flashcards/v1/lessons/${ id }`;

/**
 * The lesson being edited. Tutor gives added content no props, but the
 * window around it has the id in its own.
 *
 * @param {Element} element Something inside the lesson window.
 * @return {string} Lesson id; not a number for a lesson that isn't saved yet.
 */
function findLessonId( element ) {
	const key = Object.keys( element ).find( ( name ) =>
		name.startsWith( '__reactFiber' )
	);

	for ( let node = element[ key ]; node; node = node.return ) {
		if ( node.memoizedProps?.lessonId ) {
			return String( node.memoizedProps.lessonId );
		}
	}

	return '';
}

/**
 * The deck setting in Tutor LMS's lesson window. It saves right away,
 * because Tutor saves only its own fields.
 */
export default function TutorBox() {
	const box = useRef();
	const [ lessonId, setLessonId ] = useState( null );
	const [ setting, setSetting ] = useState( null );
	const [ status, setStatus ] = useState( '' );
	const saves = useRef( { last: Promise.resolve(), count: 0 } );

	// Tutor may use the same box again for another lesson, so on every render.
	// eslint-disable-next-line react-hooks/exhaustive-deps
	useEffect( () => {
		const id = findLessonId( box.current );

		if ( id !== lessonId ) {
			setLessonId( id );
		}
	} );

	useEffect( () => {
		let current = true;

		setSetting( null );
		setStatus( '' );

		if ( /^\d+$/.test( lessonId ) ) {
			apiFetch( { path: path( lessonId ) } ).then(
				( data ) => current && setSetting( data ),
				( error ) => current && setStatus( error.message )
			);
		}

		return () => {
			current = false;
		};
	}, [ lessonId ] );

	// One at a time, or an earlier choice could be stored over a later one.
	const save = ( { deck, completion } ) => {
		const number = ++saves.current.count;

		setStatus( __( 'Saving…', 'pressprimer-flashcards' ) );
		saves.current.last = saves.current.last
			.then( () =>
				apiFetch( {
					path: path( lessonId ),
					method: 'PUT',
					data: { deck, completion },
				} )
			)
			.then(
				() =>
					number === saves.current.count &&
					setStatus( __( 'Saved.', 'pressprimer-flashcards' ) ),
				( error ) => setStatus( error.message )
			);
	};

	return (
		<div
			ref={ box }
			style={ {
				padding: 16,
				border: '1px solid #cdcfd5',
				borderRadius: 8,
				background: '#fff',
			} }
		>
			<p style={ { margin: '0 0 12px', fontWeight: 600 } }>
				{ __( 'PressPrimer Flashcards', 'pressprimer-flashcards' ) }
			</p>
			{ setting && (
				<LessonBox
					key={ lessonId }
					setting={ setting }
					onChange={ save }
				/>
			) }
			{ lessonId !== null && ! /^\d+$/.test( lessonId ) && (
				<p style={ { margin: 0 } }>
					{ __(
						'Save this lesson, then open it again to add a deck.',
						'pressprimer-flashcards'
					) }
				</p>
			) }
			<p role="status" style={ { margin: 0 } }>
				{ status }
			</p>
		</div>
	);
}
