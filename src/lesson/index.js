/**
 * The deck setting of an LMS lesson: a meta box in the lesson editor, and a
 * box in Tutor LMS's course builder.
 */
import { createRoot } from '@wordpress/element';
import LessonBox from './LessonBox';
import TutorBox from './TutorBox';

const data = window.pressprimer_flashcards_lesson || {};

function startMetaBox() {
	const box = document.getElementById( 'pressprimer-flashcards-lesson-box' );

	if ( ! box ) {
		return;
	}

	const input = ( name ) =>
		box.parentNode.querySelector(
			`[name="pressprimer_flashcards_${ name }"]`
		);

	createRoot( box ).render(
		<LessonBox
			setting={ data.setting }
			onChange={ ( { deck, completion } ) => {
				input( 'deck' ).value = deck;
				input( 'completion' ).value = completion;
			} }
		/>
	);
}

/**
 * Tutor's course builder is an app of its own that starts later.
 *
 * @param {number} tries Times left to look for it.
 */
function startTutor( tries = 100 ) {
	const lesson = window.Tutor?.CourseBuilder?.Curriculum?.Lesson;

	if ( lesson?.registerContent ) {
		lesson.registerContent( 'bottom_of_sidebar', {
			name: 'pressprimer_flashcards_deck',
			priority: 19,
			component: <TutorBox />,
		} );
	} else if ( tries ) {
		setTimeout( () => startTutor( tries - 1 ), 100 );
	}
}

if ( data.builder === 'tutor' ) {
	startTutor();
} else if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', startMetaBox );
} else {
	startMetaBox();
}
