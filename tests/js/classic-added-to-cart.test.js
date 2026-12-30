/**
 * Unit tests for the product and quantity the classic `added_to_cart` handler reports.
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
	const stored = {};
	globalThis.window = {
		localStorage: {
			getItem: ( key ) => stored[ key ] ?? null,
			setItem: ( key, value ) => {
				stored[ key ] = value;
			},
		},
	};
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
 * @param {Object} data        Tracking data of the page.
 * @param {Object} dataset     The button's data attributes.
 * @param {Object} [fragments] The fragments of the AJAX response.
 * @return {Object|undefined} The GA4 item.
 */
const addToCart = ( data, dataset, fragments = {} ) => {
	const sent = [];
	classicTracking(
		( name ) => ( payload ) => sent.push( { name, payload } ),
		data
	);
	listeners.added_to_cart( {
		detail: [ fragments, 'hash', [ { dataset } ] ],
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

test( 'reports a product the page has no data for from the AJAX response', () => {
	const item = addToCart(
		{ products: [ { ...listProduct, id: 99 } ] },
		{ product_id: '12', quantity: '2' },
		{
			'#ga4w-added-to-cart': JSON.stringify( [
				{ ...listProduct, id: 7, name: 'Bundled item', quantity: 1 },
				{ ...listProduct, quantity: 2 },
			] ),
		}
	);

	assert.equal( item.item_name, 'Mug' );
	assert.equal( item.quantity, 2 );
	assert.equal( Number( item.price ), 10 );
} );

test( 'reports a variation, whose button has another ID than the product data', () => {
	const item = addToCart(
		{ products: [] },
		{ product_id: '34' },
		{
			'#ga4w-added-to-cart': JSON.stringify( [
				{ ...listProduct, quantity: 1, variation: 'size: L' },
			] ),
		}
	);

	assert.equal( item.item_id, 12 );
	assert.equal( item.item_variant, 'size: L' );
} );

/**
 * Load a page that has products saved from an earlier add to cart request.
 *
 * @param {Object[]} products The saved products.
 * @return {string[]} The `add_id` of each product sent to GA4.
 */
const openNextPage = ( products ) => {
	const sent = [];
	classicTracking(
		() =>
			( { product } ) =>
				sent.push( product.add_id ),
		{ events: [ 'add_to_cart' ], added_to_cart: products }
	);
	return sent;
};

const savedProducts = [
	{ ...listProduct, quantity: 1, add_id: 'first' },
	{ ...listProduct, id: 7, name: 'Gift', quantity: 1, add_id: 'second' },
];
const savedFragments = {
	'#ga4w-added-to-cart': JSON.stringify( savedProducts ),
};

test( 'the next page skips a sent product, and sends the rest', () => {
	assert.ok(
		addToCart(
			{ products: [ listProduct ] },
			{ product_id: '12' },
			savedFragments
		)
	);
	assert.deepEqual( openNextPage( savedProducts ), [ 'second' ] );
} );

test( 'reports the quantity that was added when the button has another one', () => {
	const item = addToCart(
		{ products: [ listProduct ] },
		{ product_id: '12', quantity: '1' },
		{
			'#ga4w-added-to-cart': JSON.stringify( [
				{ ...listProduct, quantity: 2 },
			] ),
		}
	);

	assert.equal( item.quantity, 2 );
	assert.equal( Number( item.price ), 10 );
} );

test( 'sends the added product, not the one of the page, when there is no button', () => {
	const sent = [];
	const [ addedProduct ] = savedProducts;
	classicTracking(
		() =>
			( { product } ) =>
				sent.push( product.name ),
		{ product: { ...listProduct, id: 99, name: 'Page product' } }
	);
	listeners.added_to_cart( {
		detail: [
			{ '#ga4w-added-to-cart': JSON.stringify( [ addedProduct ] ) },
			'hash',
		],
	} );

	assert.deepEqual( sent, [ 'Mug' ] );
	assert.deepEqual( openNextPage( [ addedProduct ] ), [] );
} );

test( 'sends the events when the browser blocks storage', () => {
	Object.defineProperty( window, 'localStorage', {
		get() {
			throw new Error( 'SecurityError' );
		},
	} );

	assert.ok(
		addToCart(
			{ products: [ listProduct ] },
			{ product_id: '12' },
			savedFragments
		)
	);
	assert.deepEqual( openNextPage( savedProducts ), [ 'first', 'second' ] );
} );

test( 'sends nothing for an unknown product when the response has no data', () => {
	assert.equal(
		addToCart( { products: [] }, { product_id: '12' } ),
		undefined
	);
} );
