/**
 * Prepare a host element: a shadow root keeps the site theme's styles out.
 * Content stays hidden until the stylesheet has loaded.
 *
 * @param {Element} host   Host element.
 * @param {string}  cssUrl Player stylesheet.
 * @return {Element} Element to render into.
 */
export function mountPoint( host, cssUrl ) {
	const root = host.attachShadow( { mode: 'open' } );
	const link = host.ownerDocument.createElement( 'link' );
	const mount = host.ownerDocument.createElement( 'div' );

	mount.hidden = true;
	link.rel = 'stylesheet';
	link.href = cssUrl;
	link.onload = link.onerror = () => {
		mount.hidden = false;
	};
	root.append( link, mount );

	return mount;
}
