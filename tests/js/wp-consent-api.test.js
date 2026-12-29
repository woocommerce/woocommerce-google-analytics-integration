/**
 * Unit tests for the consent state sent to Google from the WP Consent API.
 */

const { test, beforeEach, afterEach } = require( 'node:test' );
const assert = require( 'node:assert' );
const loadSource = require( './helpers/load-source' );

const { setCurrentConsentState } = loadSource(
	'integrations/wp-consent-api.js'
);

let cookies;
let sent;

beforeEach( () => {
	cookies = {};
	sent = [];
	globalThis.window = {
		consent_api: { cookie_prefix: 'wp_consent' },
		wp_fallback_consent_type: '',
		gtag: ( ...args ) => sent.push( args ),
	};
	globalThis.consent_api_get_cookie = ( name ) => cookies[ name ] ?? '';
	// The same rules as the WP Consent API's own function.
	globalThis.wp_has_consent = ( category ) => {
		const type = window.wp_consent_type ?? window.wp_fallback_consent_type;
		const cookie = cookies[ `wp_consent_${ category }` ] ?? '';

		return (
			! type ||
			( type.includes( 'optout' ) && cookie === '' ) ||
			cookie === 'allow'
		);
	};
} );

afterEach( () => {
	delete globalThis.window;
	delete globalThis.consent_api_get_cookie;
	delete globalThis.wp_has_consent;
} );

test( 'a site without a consent type keeps it undeclared for other plugins', () => {
	setCurrentConsentState( { tracker_function_name: 'gtag' } );

	assert.strictEqual( window.wp_consent_type, undefined );
	assert.strictEqual( globalThis.wp_has_consent( 'statistics' ), true );
	assert.deepStrictEqual( sent, [] );
} );

test( 'a stored choice is sent to Google when no consent type is declared', () => {
	cookies = {
		wp_consent_statistics: 'allow',
		wp_consent_marketing: 'deny',
	};

	setCurrentConsentState( { tracker_function_name: 'gtag' } );

	assert.deepStrictEqual( sent, [
		[
			'consent',
			'update',
			{
				analytics_storage: 'granted',
				ad_storage: 'denied',
				ad_user_data: 'denied',
				ad_personalization: 'denied',
			},
		],
	] );
} );
