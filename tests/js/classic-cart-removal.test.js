/**
 * Regression tests for removing product variations
 * from the classic WooCommerce cart.
 */

const { test, beforeEach } = require( 'node:test' );
const assert = require( 'node:assert' );
const loadSource = require( './helpers/load-source' );

const { classicTracking } = loadSource( 'integrations/classic.js' );
beforeEach( () => {
	globalThis.window = {
		ga4w: { settings: {} },
	};

	globalThis.document = {
		body: {
			addEventListener() {},
			removeEventListener() {},
		},
		querySelector: () => null,
		querySelectorAll: () => [],
	};
} );

test( 'removing a variation tracks the correct cart item', () => {
	const sent = [];

	const red = {
		id: 17,
		key: 'red-key',
		name: 'Analytics Test T-Shirt',
		variation: 'color: Red',
		quantity: 1,
		prices: {
			price: 50000,
			currency_minor_unit: 2,
		},
		totals: { line_total: 50000 },
	};

	const blue = {
		...red,
		key: 'blue-key',
		variation: 'color: Blue',
		quantity: 2,
		prices: {
			price: 70000,
			currency_minor_unit: 2,
		},
		totals: { line_total: 140000 },
	};

	let clickHandler;

	const row = {
		querySelector: ( selector ) =>
			selector === 'input.qty'
				? { name: 'cart[blue-key][qty]', value: '2' }
				: null,
	};

	const button = {
		dataset: { product_id: '17' },
		closest: () => row,
		addEventListener: ( name, handler ) => {
			if ( name === 'click' ) {
				clickHandler = handler;
			}
		},
	};

	document.querySelectorAll = ( selector ) =>
		selector.includes( '.remove[data-product_id]' ) ? [ button ] : [];

	const getEventHandler = ( eventName ) => ( data ) => {
		if ( eventName === 'remove_from_cart' ) {
			sent.push( data.product );
		}
	};

	classicTracking( getEventHandler, {
		cart: { items: [ red, blue ] },
		products: [],
	} );

	clickHandler( {
		target: button,
		currentTarget: button,
	} );

	assert.deepStrictEqual( sent, [ blue ] );
} );

for ( const mode of [ 'classic cart', 'mini-cart' ] ) {
	test( `removing a simple product from the ${ mode } tracks the correct item`, () => {
		const sent = [];
		const product = {
			id: 20,
			key: 'simple-key',
			name: 'Simple Product',
			quantity: 2,
			prices: {
				price: 30000,
				currency_minor_unit: 2,
			},
			totals: { line_total: 60000 },
		};

		let clickHandler;

		const row = {
			querySelector: ( selector ) =>
				selector === 'input.qty'
					? { name: 'cart[simple-key][qty]', value: '2' }
					: null,
		};

		const button = {
			dataset: { product_id: '20' },
			closest: () => ( mode === 'classic cart' ? row : null ),
			addEventListener: ( name, handler ) => {
				if ( name === 'click' ) {
					clickHandler = handler;
				}
			},
		};

		document.querySelectorAll = ( selector ) =>
			selector.includes( '.remove[data-product_id]' ) ? [ button ] : [];

		const getEventHandler = ( eventName ) => ( data ) => {
			if ( eventName === 'remove_from_cart' ) {
				sent.push( data.product );
			}
		};

		classicTracking( getEventHandler, {
			cart: { items: [ product ] },
			products: [],
		} );

		if ( mode === 'classic cart' ) {
			clickHandler( {
				target: button,
				currentTarget: button,
			} );
		} else {
			document.body.onremoved_from_cart( null, {}, '', [ button ] );
		}

		assert.deepStrictEqual( sent, [ product ] );
	} );
}

test( 'removing a variation from the mini-cart tracks the correct item', () => {
	const sent = [];

	const red = {
		id: 17,
		key: 'red-key',
		name: 'Analytics Test T-Shirt',
		variation: 'color: Red',
		quantity: 1,
		prices: { price: 50000, currency_minor_unit: 2 },
		totals: { line_total: 50000 },
	};

	const blue = {
		...red,
		key: 'blue-key',
		variation: 'color: Blue',
		quantity: 2,
		prices: { price: 70000, currency_minor_unit: 2 },
		totals: { line_total: 140000 },
	};

	const button = {
		dataset: {
			product_id: '17',
			cart_item_key: 'blue-key',
		},
		closest: () => null,
	};

	const getEventHandler = ( eventName ) => ( data ) => {
		if ( eventName === 'remove_from_cart' ) {
			sent.push( data.product );
		}
	};

	classicTracking( getEventHandler, {
		cart: { items: [ red, blue ] },
		products: [],
	} );

	document.body.onremoved_from_cart( null, {}, '', [ button ] );

	assert.deepStrictEqual( sent, [ blue ] );
} );

test( 'removing a sold-individually variation tracks the correct item', () => {
	const sent = [];

	const red = {
		id: 17,
		key: 'red-key',
		name: 'Test T-Shirt',
		variation: 'color: Red',
		quantity: 1,
		prices: { price: 50000, currency_minor_unit: 2 },
		totals: { line_total: 50000 },
	};

	const blue = {
		...red,
		key: 'blue-key',
		variation: 'color: Blue',
		prices: { price: 70000, currency_minor_unit: 2 },
		totals: { line_total: 70000 },
	};

	let clickHandler;

	const row = {
		querySelector: ( selector ) =>
			selector === 'input[name^="cart["][name$="][qty]"]'
				? { name: 'cart[blue-key][qty]', type: 'hidden' }
				: null,
	};

	const button = {
		dataset: { product_id: '17' },
		closest: () => row,
		addEventListener: ( name, handler ) => {
			if ( name === 'click' ) {
				clickHandler = handler;
			}
		},
	};

	document.querySelectorAll = ( selector ) =>
		selector.includes( '.remove[data-product_id]' ) ? [ button ] : [];

	classicTracking(
		( eventName ) => ( data ) => {
			if ( eventName === 'remove_from_cart' ) {
				sent.push( data.product );
			}
		},
		{
			cart: { items: [ red, blue ] },
			products: [],
		}
	);

	clickHandler( { target: button, currentTarget: button } );

	assert.deepStrictEqual( sent, [ blue ] );
} );

test( 'removing an AJAX-added simple product from the mini-cart tracks the item', () => {
	const sent = [];

	const existingProduct = {
		id: 20,
		key: 'existing-key',
		name: 'Existing Product',
		quantity: 1,
		prices: { price: 30000, currency_minor_unit: 2 },
		totals: { line_total: 30000 },
	};

	const addedProduct = {
		id: 30,
		key: 'new-key',
		name: 'AJAX Added Product',
		quantity: 1,
		prices: { price: 40000, currency_minor_unit: 2 },
		totals: { line_total: 40000 },
	};

	const button = {
		dataset: {
			product_id: '30',
			cart_item_key: 'new-key',
		},
		closest: () => null,
	};

	const getEventHandler = ( eventName ) => ( data ) => {
		if ( eventName === 'remove_from_cart' ) {
			sent.push( data.product );
		}
	};

	classicTracking( getEventHandler, {
		cart: { items: [ existingProduct ] },
		products: [ addedProduct ],
	} );

	document.body.onremoved_from_cart( null, {}, '', [ button ] );

	assert.deepStrictEqual( sent, [ addedProduct ] );
} );
