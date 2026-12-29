/**
 * Unit tests for the order of the consent commands: the choice a visitor stored
 * through the WP Consent API has to reach gtag before `config`.
 *
 * The snippet ships as JavaScript in a PHP string, so the test reads it straight
 * out of the source file and fills in the sprintf placeholders.
 * Run with `pnpm run test:js`.
 */

/**
 * External dependencies
 */
const { test, afterEach } = require( 'node:test' );
const assert = require( 'node:assert' );
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * Internal dependencies
 */
const loadSource = require( './helpers/load-source' );

const { setCurrentConsentState } = loadSource(
	'integrations/wp-consent-api.js'
);

const SOURCE = path.join(
	__dirname,
	'..',
	'..',
	'includes',
	'class-wc-google-gtag-js.php'
);
const SNIPPET_START = '/* Google Analytics for WooCommerce (gtag.js) */';
const SNIPPET_END = "',\n";

const php = fs.readFileSync( SOURCE, 'utf8' );
const start = php.indexOf( SNIPPET_START );
const end = php.indexOf( SNIPPET_END, start );

if ( start === -1 || end === -1 ) {
	throw new Error(
		`Could not find the gtag snippet in ${ SOURCE }. If it was changed, update SNIPPET_START/SNIPPET_END here.`
	);
}

const DENIED = {
	analytics_storage: 'denied',
	ad_storage: 'denied',
	ad_user_data: 'denied',
	ad_personalization: 'denied',
};

const cleanUp = () => {
	delete global.window;
	delete global.document;
	delete global.consent_api_get_cookie;
	delete global.wp_has_consent;
};

/**
 * Run the snippet, then the tracker's consent setup, as a page load does.
 *
 * @param {Object}   options               Test options.
 * @param {string}   options.cookie        The page's cookies.
 * @param {?string}  [options.prefix]      The cookie prefix PHP prints, null without the WP Consent API.
 * @param {string}   [options.consentType] The consent type the WP Consent API localizes.
 * @param {Object[]} [options.modes]       The default consent modes PHP prints.
 * @return {Array[]} The consent and config commands, in order, as [ command, action, state ].
 */
const loadPage = ( {
	cookie,
	prefix = 'wp_consent',
	consentType = '',
	modes = [],
} ) => {
	cleanUp();

	const window = { wp_fallback_consent_type: consentType };
	global.window = window;
	global.document = { cookie };

	const values = {
		1: 'G-TEST123',
		2: 'gtag',
		3: 'dev',
		4: JSON.stringify( modes ),
		5: '{}',
		6: JSON.stringify( prefix ),
	};
	const snippet = php
		.slice( start, end )
		.replace( /%(\d)\$s/g, ( match, index ) => values[ index ] );

	// `dataLayer` is a global in the browser, as it is a property of `window`.
	window.dataLayer = [];
	window.gtag = new Function(
		'window',
		'document',
		'dataLayer',
		`${ snippet }; return gtag;`
	)( window, global.document, window.dataLayer );

	if ( prefix !== null ) {
		const getCookie = ( name ) =>
			cookie
				.split( '; ' )
				.find( ( pair ) => pair.startsWith( `${ name }=` ) )
				?.slice( name.length + 1 ) ?? '';

		window.consent_api = { cookie_prefix: prefix };
		global.consent_api_get_cookie = getCookie;
		global.wp_has_consent = ( category ) =>
			getCookie( `${ prefix }_${ category }` ) === 'allow';
	}

	setCurrentConsentState( { tracker_function_name: 'gtag' } );

	return window.dataLayer
		.map( ( entry ) => Array.from( entry ) )
		.filter( ( [ command ] ) =>
			[ 'consent', 'config' ].includes( command )
		)
		.map( ( [ command, action, state ] ) =>
			command === 'config' ? [ command ] : [ command, action, state ]
		);
};

afterEach( cleanUp );

test( 'A stored refusal is sent before config, and only once', () => {
	assert.deepStrictEqual(
		loadPage( {
			cookie: 'a=b; wp_consent_statistics=deny; wp_consent_marketing=deny',
		} ),
		[ [ 'consent', 'update', DENIED ], [ 'config' ] ]
	);
} );

test( 'A stored consent is sent after the defaults and before config', () => {
	const commands = loadPage( {
		cookie: 'wp_consent_statistics=allow; wp_consent_marketing=allow',
		consentType: 'optin',
		modes: [ DENIED ],
	} );

	assert.deepStrictEqual( commands, [
		[ 'consent', 'default', { wait_for_update: 500, ...DENIED } ],
		[
			'consent',
			'update',
			{
				analytics_storage: 'granted',
				ad_storage: 'granted',
				ad_user_data: 'granted',
				ad_personalization: 'granted',
			},
		],
		[ 'config' ],
	] );
} );

test( 'Under opt-in, the category without a choice is still denied by the tracker', () => {
	assert.deepStrictEqual(
		loadPage( {
			cookie: 'wp_consent_statistics=allow',
			consentType: 'optin',
		} ),
		[
			[ 'consent', 'update', { analytics_storage: 'granted' } ],
			[ 'config' ],
			[
				'consent',
				'update',
				{
					ad_storage: 'denied',
					ad_user_data: 'denied',
					ad_personalization: 'denied',
				},
			],
		]
	);
} );

test( 'A filtered cookie prefix is used', () => {
	assert.deepStrictEqual(
		loadPage( {
			cookie: 'wp_consent_statistics=allow; mine_statistics=deny',
			prefix: 'mine',
		} ),
		[
			[ 'consent', 'update', { analytics_storage: 'denied' } ],
			[ 'config' ],
		]
	);
} );

test( 'An empty cookie prefix is a prefix too', () => {
	assert.deepStrictEqual(
		loadPage( { cookie: '_statistics=deny', prefix: '' } ),
		[
			[ 'consent', 'update', { analytics_storage: 'denied' } ],
			[ 'config' ],
		]
	);
} );

test( 'Nothing is sent without a stored choice or without the WP Consent API', () => {
	assert.deepStrictEqual( loadPage( { cookie: 'a=b' } ), [ [ 'config' ] ] );
	assert.deepStrictEqual(
		loadPage( { cookie: 'wp_consent_statistics=deny', prefix: null } ),
		[ [ 'config' ] ]
	);
} );
