/*
 * Unit tests stay on Jest through `wp-scripts test-unit-jest` (the supported
 * legacy path since @wordpress/scripts 36 moved test-unit-js to Vitest).
 */
const defaultConfig = {
	preset: '@wordpress/jest-preset-default',
	testPathIgnorePatterns: [ '/node_modules/', '<rootDir>/vendor/' ],
	transform: {
		'\\.[jt]sx?$': [
			'babel-jest',
			{ presets: [ '@wordpress/babel-preset-default' ] },
		],
	},
};

module.exports = {
	...defaultConfig,
	modulePathIgnorePatterns: [
		'<rootDir>/.worktrees/',
		'<rootDir>/.wp-env-home/',
	],
	testPathIgnorePatterns: [
		'/node_modules/',
		'<rootDir>/.worktrees/',
		'<rootDir>/.wp-env-home/',
	],
};
