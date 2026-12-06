/**
 * Extiende la config de @wordpress/scripts: React, react/jsx-runtime y @wordpress/* salen de
 * WordPress (no se empaquetan) y los paquetes de WooCommerce Blocks se cargan desde WooCommerce.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const DependencyExtractionWebpackPlugin = require( '@wordpress/dependency-extraction-webpack-plugin' );

const WOO = {
	'@woocommerce/blocks-checkout': [ [ 'wc', 'blocksCheckout' ], 'wc-blocks-checkout' ],
	'@woocommerce/block-data': [ [ 'wc', 'wcBlocksData' ], 'wc-blocks-data-store' ],
};

module.exports = {
	...defaultConfig,
	entry: {
		'checkout-block': './src/checkout-block/index.js',
		'checkout-block-editor': './src/checkout-block/editor.js',
	},
	plugins: [
		...defaultConfig.plugins.filter(
			( plugin ) => plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
		),
		new DependencyExtractionWebpackPlugin( {
			requestToExternal: ( request ) => WOO[ request ]?.[ 0 ],
			requestToHandle: ( request ) => WOO[ request ]?.[ 1 ],
		} ),
	],
};
