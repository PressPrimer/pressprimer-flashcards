import { boot } from './api';

/**
 * Dark page header used across PressPrimer screens.
 *
 * @param {Object} props
 * @param {string} props.title Page title.
 * @param {string} props.text  One line about the page.
 * @param {string} props.image Image file in assets/images.
 */
export default function PageHeader( { title, text, image } ) {
	return (
		<div className="pressprimer-flashcards-header">
			<div>
				<h2>{ title }</h2>
				<p>{ text }</p>
			</div>
			<img src={ boot.images + image } alt="" />
		</div>
	);
}
