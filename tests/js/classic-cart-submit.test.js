/**
 * Unit tests for the quantity changes tracked when the classic cart form is submitted.
 */

const { test, beforeEach, afterEach } = require( 'node:test' );
const assert = require( 'node:assert' );
const loadSource = require( './helpers/load-source' );

const { classicTracking } = loadSource( 'integrations/classic.js' );

const line = {
	id: 11,
	key: 'line-key',
	quantity: 1,
	prices: { price: 1000, currency_minor_unit: 2 },
	totals: { line_total: 1000 },
};

let submitForm;

beforeEach( () => {
	const quantityInput = { name: 'cart[line-key][qty]', value: '4' };
	const row = {
		querySelector: ( selector ) =>
			selector === 'input.qty' ? quantityInput : null,
	};
	const form = {
		addEventListener: ( name, listener ) => {
			submitForm = listener;
		},
	};
	globalThis.window = {};
	globalThis.document = {
		body: { addEventListener() {} },
		activeElement: { matches: () => false },
		querySelector: ( selector ) =>
			( {
				'.woocommerce-cart-form': form,
				'.woocommerce-cart-form__contents': {},
			} )[ selector ] ?? null,
		querySelectorAll: ( selector ) =>
			selector.endsWith( '.cart_item' ) ? [ row ] : [],
	};
} );

afterEach( () => {
	delete globalThis.window;
	delete globalThis.document;
} );

/**
 * Type 4 over a cart quantity of 1, then submit the cart form.
 *
 * @param {string}  button      Name of the button that was clicked.
 * @param {boolean} [seen=true] Whether WooCommerce's cart script marked the button as clicked.
 * @return {Array[]} The events sent, as [ name, quantity ].
 */
const submitWith = ( button, seen = true ) => {
	const sent = [];
	classicTracking(
		( name ) =>
			( { product } ) =>
				sent.push( [ name, product.quantity ] ),
		{ cart: { items: [ line ] } }
	);
	submitForm( {
		submitter: {
			matches: ( selector ) =>
				seen && selector === `[name="${ button }"][clicked="true"]`,
		},
		target: { ownerDocument: document },
	} );
	return sent;
};

test( 'applying a coupon does not track a typed quantity, which stays unsaved', () => {
	assert.deepStrictEqual( submitWith( 'apply_coupon' ), [] );
	assert.deepStrictEqual( submitWith( 'update_cart' ), [
		[ 'add_to_cart', 3 ],
	] );
} );

test( 'pressing Enter in a text quantity field tracks the saved quantity', () => {
	document.activeElement.matches = ( selector ) => selector === 'input.qty';

	assert.deepStrictEqual( submitWith( 'apply_coupon' ), [
		[ 'add_to_cart', 3 ],
	] );
} );

test( 'applying a coupon tracks the quantity when the WooCommerce cart script did not see the click', () => {
	assert.deepStrictEqual( submitWith( 'apply_coupon', false ), [
		[ 'add_to_cart', 3 ],
	] );
} );

test( 'applying a coupon tracks the quantity when the theme has its own cart table', () => {
	const { querySelector } = document;
	document.querySelector = ( selector ) =>
		selector === '.woocommerce-cart-form__contents'
			? null
			: querySelector( selector );

	assert.deepStrictEqual( submitWith( 'apply_coupon' ), [
		[ 'add_to_cart', 3 ],
	] );
} );
