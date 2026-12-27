/**
 * Unit tests for the quantity the classic `added_to_cart` handler reports.
 * Run with `pnpm run test:js`.
 */

/**
 * External dependencies
 */
const { test, beforeEach } = require( 'node:test' );
const assert = require( 'node:assert' );

/**
 * Internal dependencies
 */
const loadSource = require( './helpers/load-source' );

const { classicTracking } = loadSource( 'integrations/classic.js' );
const { add_to_cart: formatAddToCart } = loadSource(
	'tracker/data-formatting.js'
);

const listProduct = {
	id: 12,
	name: 'Mug',
	prices: { price: 1000, currency_minor_unit: 2 },
};
const cartLine = {
	...listProduct,
	quantity: 4,
	totals: { line_total: 4000 },
};

let listeners;

beforeEach( () => {
	listeners = {};
	globalThis.window = {};
	globalThis.document = {
		body: {
			addEventListener: ( name, listener ) => {
				listeners[ name ] = listener;
			},
		},
		addEventListener() {},
		querySelector: () => null,
		querySelectorAll: () => [],
	};
} );

/**
 * Fire `added_to_cart` for a button and return the item sent to GA4.
 *
 * @param {Object} data    Tracking data of the page.
 * @param {Object} dataset The button's data attributes.
 * @return {Object|undefined} The GA4 item.
 */
const addToCart = ( data, dataset ) => {
	const sent = [];
	classicTracking(
		( name ) => ( payload ) => sent.push( { name, payload } ),
		data
	);
	listeners.added_to_cart( {
		detail: [ {}, 'hash', [ { dataset } ] ],
	} );

	assert.ok( sent.length <= 1 );
	return sent[ 0 ] && formatAddToCart( sent[ 0 ].payload ).items[ 0 ];
};

test( 'reports the quantity of the button', () => {
	const item = addToCart(
		{ products: [ listProduct ] },
		{ product_id: '12', quantity: '3' }
	);

	assert.equal( item.quantity, 3 );
	assert.equal( Number( item.price ), 10 );
} );

test( 'keeps a decimal quantity', () => {
	const item = addToCart(
		{ products: [ listProduct ] },
		{ product_id: '12', quantity: '0.5' }
	);

	assert.equal( item.quantity, 0.5 );
} );

test( 'reports one unit when the button has no quantity', () => {
	const item = addToCart(
		{ products: [ listProduct ] },
		{ product_id: '12' }
	);

	assert.equal( item.quantity, 1 );
} );

test( 'does not report the units that were in the cart before', () => {
	const item = addToCart(
		{ products: [], cart: { items: [ cartLine ] } },
		{ product_id: '12', quantity: '1' }
	);

	assert.equal( item.quantity, 1 );
	assert.equal( Number( item.price ), 10 );
} );
