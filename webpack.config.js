const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		player: path.resolve( process.cwd(), 'src', 'player', 'index.js' ),
		admin: path.resolve( process.cwd(), 'src', 'admin', 'index.js' ),
		// Blocks are keyed 'blocks/<name>/index' so they emit into build/blocks/<name>/.
		'blocks/deck/index': path.resolve(
			process.cwd(),
			'blocks',
			'deck',
			'index.js'
		),
		'blocks/my-decks/index': path.resolve(
			process.cwd(),
			'blocks',
			'my-decks',
			'index.js'
		),
	},
	output: {
		path: path.resolve( process.cwd(), 'build' ),
		filename: '[name].js',
		// Async chunks use their webpackChunkName so code-split screens emit
		// with readable names instead of numeric ids.
		chunkFilename: '[name].js',
	},
};
