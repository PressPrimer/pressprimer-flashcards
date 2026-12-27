/**
 * Dark page header used across PressPrimer screens.
 *
 * @param {Object}  props
 * @param {string}  props.title    Page title.
 * @param {string}  props.text     One line about the page.
 * @param {Element} props.children Actions.
 */
export default function PageHeader( { title, text, children } ) {
	return (
		<div className="pressprimer-flashcards-header">
			<div>
				<h2>{ title }</h2>
				<p>{ text }</p>
				{ children }
			</div>
			<img
				src={ window.pressprimer_flashcards_admin.mascot }
				alt=""
				height="130"
			/>
		</div>
	);
}
