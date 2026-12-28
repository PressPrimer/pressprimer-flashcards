import { useEffect, useRef } from '@wordpress/element';
import { cleanHtml } from './text';
import { renderMath } from '../shared/math';

/**
 * One side of a card in a list, with its math drawn.
 *
 * @param {Object} props
 * @param {string} props.html Card side.
 */
export default function Side( { html } ) {
	const element = useRef();

	useEffect( () => {
		// Set here and not by React, because drawing math changes it.
		element.current.innerHTML = cleanHtml( html );
		renderMath( element.current );
	}, [ html ] );

	return <div ref={ element } />;
}
