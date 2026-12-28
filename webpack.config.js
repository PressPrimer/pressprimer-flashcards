const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		player: path.resolve( process.cwd(), 'src', 'player', 'index.js' ),
		admin: path.resolve( process.cwd(), 'src', 'admin', 'index.js' ),
		lesson: path.resolve( process.cwd(), 'src', 'lesson', 'index.js' ),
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
	optimization: {
		...defaultConfig.optimization,
		splitChunks: {
			...defaultConfig.optimization.splitChunks,
			cacheGroups: {
				...defaultConfig.optimization.splitChunks.cacheGroups,
				// Keep the chart library in the named chart chunk.
				default: false,
				defaultVendors: false,
			},
		},
	},
	output: {
		path: path.resolve( process.cwd(), 'build' ),
		filename: '[name].js',
		// Async chunks use their webpackChunkName so code-split screens emit
		// with readable names instead of numeric ids.
		// The hash makes browsers fetch a new one after an update.
		chunkFilename: '[name].js?ver=[contenthash:8]',
	},
};
