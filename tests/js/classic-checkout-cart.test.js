/**
 * Unit tests for the cart the classic checkout events use after a refresh.
 */

const { test, beforeEach, afterEach } = require( 'node:test' );
const assert = require( 'node:assert' );
const loadSource = require( './helpers/load-source' );

const { classicTracking } = loadSource( 'integrations/classic.js' );

const cartWith = ( quantity ) => ( { items: [ { id: 11, quantity } ] } );
const fragmentWith = ( quantity ) => ( {
	fragments: {
		'#ga4w-checkout-cart': JSON.stringify( cartWith( quantity ) ),
	},
} );

let bodyListeners;
let jQueryListeners;
let checkoutElement;

beforeEach( () => {
	bodyListeners = {};
	jQueryListeners = {};
	checkoutElement = null;
	globalThis.document = {
		body: {
			addEventListener: ( name, listener ) => {
				bodyListeners[ name ] = listener;
			},
		},
		querySelector: ( selector ) =>
			selector === '#ga4w-checkout-cart' ? checkoutElement : null,
		querySelectorAll: () => [],
	};
	globalThis.window = {
		jQuery: () => ( {
			on: ( name, listener ) => {
				jQueryListeners[ name ] = listener;
			},
		} ),
		// Stands in for the browser's parser: the fragments here are the bare JSON.
		DOMParser: class {
			parseFromString( html ) {
				return { querySelector: () => ( { dataset: { cart: html } } ) };
			}
		},
	};
} );

afterEach( () => {
	delete globalThis.document;
	delete globalThis.window;
} );

/**
 * Start tracking a checkout that was loaded with two units.
 *
 * @return {Function} Chooses a payment method and returns the quantity reported.
 */
const startCheckout = () => {
	const sent = [];
	classicTracking( ( name ) => ( data ) => sent.push( { name, data } ), {
		cart: cartWith( 2 ),
	} );

	return () => {
		bodyListeners.change( {
			target: {
				closest: ( selector ) => selector === 'form.checkout' || null,
				matches: ( selector ) => selector.includes( 'payment_method' ),
				value: 'cod',
			},
		} );
		const { name, data } = sent.at( -1 );
		assert.strictEqual( name, 'add_payment_info' );
		return data.storeCart.items[ 0 ].quantity;
	};
};

test( 'uses the refreshed cart when the checkout has no cart element', () => {
	const choosePayment = startCheckout();
	assert.strictEqual( choosePayment(), 2 );

	jQueryListeners.updated_checkout?.( {}, fragmentWith( 1 ) );
	assert.strictEqual( choosePayment(), 1 );

	jQueryListeners.updated_checkout?.( {}, fragmentWith( 3 ) );
	assert.strictEqual( choosePayment(), 3 );
} );

test( 'keeps the last cart when a refresh brings no cart data', () => {
	const choosePayment = startCheckout();
	jQueryListeners.updated_checkout?.( {}, fragmentWith( 1 ) );

	jQueryListeners.updated_checkout?.( {} );
	assert.strictEqual( choosePayment(), 1 );

	jQueryListeners.updated_checkout?.(
		{},
		{ fragments: { '#ga4w-checkout-cart': '{broken' } }
	);
	assert.strictEqual( choosePayment(), 1 );
} );

test( 'reads the cart element when the checkout has one', () => {
	const choosePayment = startCheckout();
	checkoutElement = { dataset: { cart: JSON.stringify( cartWith( 5 ) ) } };

	assert.strictEqual( choosePayment(), 5 );
} );
