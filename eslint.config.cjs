const wordpressConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );
const jestPlugin = require( 'eslint-plugin-jest' );

/*
 * Unit tests run on Jest (`wp-scripts test-unit-jest`), so the default Vitest
 * unit-test rules are replaced with the Jest rules for the same files.
 */
const isVitestEntry = ( entry ) => {
	const rules = Object.keys( entry.rules || {} );
	return (
		Boolean( entry.plugins?.vitest ) ||
		( rules.length > 0 &&
			rules.every( ( rule ) => rule.startsWith( 'vitest/' ) ) )
	);
};

module.exports = [
	...wordpressConfig.filter( ( entry ) => ! isVitestEntry( entry ) ),
	{
		...jestPlugin.configs[ 'flat/recommended' ],
		files: [
			'**/@(test|__tests__)/**/*.{js,jsx,ts,tsx,mjs,cjs}',
			'**/*.test.{js,jsx,ts,tsx,mjs,cjs}',
		],
	},
];
