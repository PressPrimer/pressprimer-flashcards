import { forwardRef } from '@wordpress/element';
import { textOn } from './color';

/**
 * Outer element that carries the theme and the deck's accent color.
 */
const Frame = forwardRef( ( { theme, accent, children, ...props }, ref ) => (
	<div
		ref={ ref }
		className="app"
		data-theme={ theme || 'clean' }
		style={
			accent
				? { '--accent': accent, '--on-accent': textOn( accent ) }
				: undefined
		}
		{ ...props }
	>
		<div className="surface">{ children }</div>
	</div>
) );

export default Frame;
