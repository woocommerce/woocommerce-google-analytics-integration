import {
	getProductForQuantity,
	getProductFromID,
	parseQuantity,
	roundQuantity,
} from '../utils';

const checkoutPaymentMethodSelector = 'input[name="payment_method"]';
const checkoutShippingMethodSelector =
	'input[name^="shipping_method"], select[name^="shipping_method"]';
const checkoutCartSelector = '#ga4w-checkout-cart';
const sentAddKey = 'ga4w-sent-add';
const classicCartItemSelector =
	'.woocommerce-cart-form .woocommerce-cart-form__cart-item, .woocommerce-cart-form .cart_item';

// A store with one shipping method renders it as a hidden input, not a radio.
export const getSelectedCheckoutOption = ( selector ) => {
	const elements = Array.from( document.querySelectorAll( selector ) );

	return (
		elements.find( ( { checked } ) => checked ) ??
		elements.find(
			( { tagName, type } ) => tagName === 'SELECT' || type === 'hidden'
		)
	);
};

// A hidden input has no `labels`, so look its <label for="..."> up by id.
const getLabel = ( element ) =>
	element.labels?.[ 0 ] ||
	element.closest( 'label' ) ||
	( element.id &&
		document.querySelector(
			`label[for="${ window.CSS.escape( element.id ) }"]`
		) );

// Return the user-facing label for a shipping or payment input. For radios,
// WooCommerce renders the human label as the text content of the associated
// <label for="..."> element. For selects we fall back to the selected option's
// text. The raw `value` (e.g. "free_shipping:1") is kept as a last resort so we
// never emit an empty `shipping_tier`/`payment_type`.
export const getCheckoutOptionLabel = ( element ) => {
	if ( ! element ) {
		return undefined;
	}

	if ( element.tagName === 'SELECT' ) {
		const selectedOption = element.options[ element.selectedIndex ];
		return selectedOption?.text?.trim() || element.value;
	}

	return getLabel( element )?.textContent?.trim() || element.value;
};

// Return the shipping tier name without the price suffix. WooCommerce renders
// shipping labels as "Flat rate: $4.00", with the cost wrapped in a
// `.woocommerce-Price-amount` element. GA4's `shipping_tier` is the tier name
// (e.g. "Flat rate"), not the price — and dropping the cost also keeps it
// consistent with the block checkout, which reports the Store API rate name.
export const getShippingTierLabel = ( element ) => {
	if ( ! element ) {
		return undefined;
	}

	const label = getLabel( element );

	if ( label ) {
		const clone = label.cloneNode( true );
		clone
			.querySelectorAll( '.woocommerce-Price-amount, .tax_label' )
			.forEach( ( node ) => node.remove() );

		// With the price removed we are left with "Flat rate:" — drop the
		// trailing separator and whitespace.
		const tier = clone.textContent.replace( /[\s:]+$/, '' ).trim();

		if ( tier ) {
			return tier;
		}
	}

	return getCheckoutOptionLabel( element );
};

/**
 * Read the quantity a classic cart row's input holds. It may be a decimal
 * (0.5 kg), and 0 is kept because it removes the line.
 *
 * @param {Element} row Classic cart item row.
 * @return {number} The quantity, or NaN when the row has no readable input.
 */
export const getCartRowQuantity = ( row ) =>
	parseFloat( row?.querySelector( 'input.qty' )?.value );

/**
 * Work out the event for a classic cart quantity change. Quantities may be
 * decimals (0.5 kg).
 *
 * @param {number|string} previousQuantity Quantity before the change.
 * @param {number|string} newQuantity      Quantity after the change.
 * @return {{ eventName: string, quantity: number }|null} The event and the units it covers, or null when nothing changed.
 */
export const getCartQuantityChange = ( previousQuantity, newQuantity ) => {
	const delta = roundQuantity(
		parseFloat( newQuantity ) - parseFloat( previousQuantity )
	);

	if ( ! Number.isFinite( delta ) || delta === 0 ) {
		return null;
	}

	return {
		eventName: delta > 0 ? 'add_to_cart' : 'remove_from_cart',
		quantity: Math.abs( delta ),
	};
};

/**
 * Find the added products in the AJAX add-to-cart response.
 *
 * @param {Object} fragments The fragments of the `added_to_cart` event.
 * @param {number} productID Product ID of the clicked button, or `NaN` without a button.
 * @return {Object[]} The product of the button, or every product without a button.
 */
export const getProductsFromFragments = ( fragments, productID ) => {
	let addedProducts;

	try {
		addedProducts = JSON.parse( fragments[ '#ga4w-added-to-cart' ] );
	} catch {
		// Another extension fired the event with its own fragments, or with none.
		return [];
	}

	if ( ! Array.isArray( addedProducts ) ) {
		return [];
	}

	// The button of a variation has the ID of the variation, but the product
	// data has the ID of its parent.
	if ( Number.isNaN( productID ) || addedProducts.length === 1 ) {
		return addedProducts;
	}

	return addedProducts.filter( ( { id } ) => id === productID ).slice( 0, 1 );
};

/**
 * Remember the last add sent from this page. With the redirect to the cart on,
 * the server saves that add for the next page too.
 *
 * @param {Object[]} addedProducts The sent products. They only have an ID with that redirect on.
 */
const rememberSentAdd = ( addedProducts ) => {
	const addIds = addedProducts.map( ( { add_id: addId } ) => addId );

	if ( ! addIds[ 0 ] ) {
		return;
	}

	try {
		window.localStorage.setItem( sentAddKey, addIds.join() );
	} catch {
		// Storage is blocked, so the next page sends the add again.
	}
};

const wasAddSent = ( { add_id: addId } ) => {
	try {
		return (
			!! addId &&
			!! window.localStorage.getItem( sentAddKey )?.includes( addId )
		);
	} catch {
		return false;
	}
};

/**
 * The Google Analytics integration for classic WooCommerce pages
 * triggers events using three different methods.
 *
 * 1. Instantly handle events listed in the `events` object.
 * 2. Listen for custom events from WooCommerce core.
 * 3. Listen for various actions (i.e clicks) on specific elements.
 *
 * To be executed once data set is complete, and `document` is ready.
 *
 * It also handles some Block events that are not fired reliably for `woocommerce/all-products` block.
 *
 * @param {Function} getEventHandler
 * @param {Object}   data               - The tracking data from the current page load, containing the following properties:
 * @param {Object}   data.events        - An object containing the events to be instantly tracked.
 * @param {Object}   data.cart          - The cart object.
 * @param {Object[]} data.products      - An array of all product from the current page.
 * @param {Object}   data.product       - The single product object.
 * @param {Object}   data.added_to_cart - The product added to cart.
 * @param {Object}   data.order         - The order object.
 * @param {string}   data.list_name     - The name of the product list for the current page context.
 */
export function classicTracking(
	getEventHandler,
	{
		events,
		cart,
		products,
		product,
		added_to_cart: addedToCart,
		order,
		list_name: listName,
	}
) {
	let shippingInfoTracked = false;
	let paymentInfoTracked = false;
	let cartSnapshot = cart;
	const cartQuantityTrackedForms = new WeakSet();

	let refreshedCheckoutCart;

	const readCheckoutCart = ( root ) => {
		try {
			const latestCart = JSON.parse(
				root.querySelector( checkoutCartSelector ).dataset.cart
			);

			return Array.isArray( latestCart?.items ) ? latestCart : undefined;
		} catch {
			return undefined;
		}
	};

	const getCheckoutCart = () =>
		readCheckoutCart( document ) ?? refreshedCheckoutCart ?? cart;

	// A custom checkout layout can leave out the element WooCommerce would
	// refresh, so keep the cart that comes with the response.
	window
		.jQuery?.( document.body )
		?.on( 'updated_checkout', ( event, response ) => {
			const fragment = response?.fragments?.[ checkoutCartSelector ];

			if ( fragment ) {
				refreshedCheckoutCart =
					readCheckoutCart(
						new window.DOMParser().parseFromString(
							fragment,
							'text/html'
						)
					) ?? refreshedCheckoutCart;
			}
		} );

	const trackShippingInfo = ( shippingTier ) => {
		shippingInfoTracked = true;
		getEventHandler( 'add_shipping_info' )( {
			storeCart: getCheckoutCart(),
			shippingTier,
		} );
	};

	const trackPaymentInfo = ( paymentType ) => {
		paymentInfoTracked = true;
		getEventHandler( 'add_payment_info' )( {
			storeCart: getCheckoutCart(),
			paymentType,
		} );
	};

	// Instantly track the events listed in the `events` object.
	Object.values( events ?? {} ).forEach( ( eventName ) => {
		if ( eventName === 'add_to_cart' ) {
			const addedProducts = Array.isArray( addedToCart )
				? addedToCart
				: [ addedToCart ];

			addedProducts.filter( Boolean ).forEach( ( productToHandle ) => {
				if ( ! wasAddSent( productToHandle ) ) {
					getEventHandler( eventName )( {
						product: productToHandle,
					} );
				}
			} );
		} else {
			getEventHandler( eventName )( {
				storeCart: cart,
				products,
				product,
				order,
				listName,
			} );
		}
	} );

	document.body.addEventListener( 'change', ( event ) => {
		if ( ! cart?.items?.length ) {
			return;
		}

		// Only react to changes inside the classic checkout form. The cart page
		// shipping calculator uses the same `shipping_method[*]` input names, so
		// without this scope a shipping change on the cart page would emit a
		// spurious add_shipping_info event. This mirrors the submit handler,
		// which also only operates on `form.checkout`.
		if ( ! event.target.closest?.( 'form.checkout' ) ) {
			return;
		}

		if ( event.target.matches( checkoutShippingMethodSelector ) ) {
			trackShippingInfo( getShippingTierLabel( event.target ) );
		}

		if ( event.target.matches( checkoutPaymentMethodSelector ) ) {
			trackPaymentInfo( getCheckoutOptionLabel( event.target ) );
		}
	} );

	document
		.querySelector( 'form.checkout' )
		?.addEventListener( 'submit', () => {
			if ( ! cart?.items?.length ) {
				return;
			}

			if ( ! shippingInfoTracked ) {
				const shippingElement = getSelectedCheckoutOption(
					checkoutShippingMethodSelector
				);

				if ( shippingElement ) {
					trackShippingInfo(
						getShippingTierLabel( shippingElement )
					);
				}
			}

			if ( ! paymentInfoTracked ) {
				// A free order has no payment methods to choose from.
				const paymentElement = getSelectedCheckoutOption(
					checkoutPaymentMethodSelector
				);

				if ( paymentElement ) {
					trackPaymentInfo(
						getCheckoutOptionLabel( paymentElement )
					);
				}
			}
		} );

	/**
	 * Track the custom add to cart event dispatched by WooCommerce Core
	 *
	 * @param {Event}         e         - The event object
	 * @param {Object}        fragments - An object containing fragments of the updated cart.
	 * @param {string}        cartHash  - A string representing the hash of the cart after the update.
	 * @param {HTMLElement[]} button    - An array of HTML elements representing the add to cart button.
	 */
	function handleAddedToCart( e, fragments, cartHash, button ) {
		const buttonElement = button?.[ 0 ] ?? button;

		// Get product ID from data attribute (archive pages) or value (single product pages).
		const productID = parseInt(
			buttonElement?.dataset.product_id || buttonElement?.value
		);

		// Only the response knows the quantity and variation that were added.
		const responseProducts = getProductsFromFragments(
			fragments,
			productID
		);

		if ( responseProducts.length ) {
			responseProducts.forEach( ( addedProduct ) => {
				getEventHandler( 'add_to_cart' )( { product: addedProduct } );
			} );
			rememberSentAdd( responseProducts );
			return;
		}

		if ( Number.isNaN( productID ) ) {
			const fallback = addedToCart ?? product;

			if ( fallback ) {
				const addedProducts = Array.isArray( fallback )
					? fallback
					: [ fallback ];

				addedProducts.filter( Boolean ).forEach( ( item ) => {
					getEventHandler( 'add_to_cart' )( {
						product: item,
					} );
				} );
				return;
			}

			// eslint-disable-next-line no-console
			console.error(
				'Google Analytics for WooCommerce: Could not read product ID from the button given in `added_to_cart` event. Check whether WooCommerce Core events or elements are malformed by other extensions.'
			);
			return;
		}

		// If the current product doesn't match search by ID.
		const productToHandle =
			product?.id === productID
				? product
				: getProductFromID( productID, products, cart );

		if ( ! productToHandle ) {
			return;
		}

		// The product can be a cart line, whose quantity includes units that
		// were in the cart before, so take the quantity from the button.
		getEventHandler( 'add_to_cart' )( {
			product: getProductForQuantity(
				productToHandle,
				parseQuantity( buttonElement?.dataset?.quantity, 1 )
			),
		} );
	}

	// Behavior change vs. older versions: we no longer assign `document.body.onadded_to_cart`
	// because that override pattern stomps on any handler set by another plugin (and is
	// stomped by anything that runs after us). Sites that previously hooked in via
	// `document.body.onadded_to_cart = ...` should migrate to `addEventListener` or jQuery
	// `.on('added_to_cart', ...)` to coexist with this plugin.
	document.body.addEventListener( 'added_to_cart', ( event ) => {
		const detail = Array.isArray( event.detail )
			? event.detail
			: [
					event.detail?.fragments,
					event.detail?.cartHash,
					event.detail?.button,
				];

		handleAddedToCart( event, ...detail );
	} );
	window.jQuery?.( document.body )?.on( 'added_to_cart', handleAddedToCart );

	/**
	 * Attaches click event listeners to all remove from cart links
	 */
	const removeFromCartListener = () => {
		document
			.querySelectorAll(
				'.woocommerce-cart-form .woocommerce-cart-form__cart-item .remove[data-product_id]'
			)
			.forEach( ( item ) =>
				item.addEventListener( 'click', removeFromCartHandler )
			);
	};

	/**
	 * Handle remove from cart events
	 *
	 * @param {HTMLElement|Object} element - The HTML element clicked on to trigger this event
	 */
	function removeFromCartHandler( element ) {
		const productID = parseInt( element.target?.dataset.product_id );

		if ( Number.isNaN( productID ) ) {
			// eslint-disable-next-line no-console
			console.error(
				'Google Analytics for WooCommerce: Could not read product ID from the target element given to remove from cart event. Check whether WooCommerce Core events or elements are malformed by other extensions.'
			);
			return;
		}
		const row = element.target?.closest?.( classicCartItemSelector );
		const cartItemKey = element.target?.dataset?.cart_item_key;

		let removedProduct;

		if ( row ) {
			removedProduct = getProductFromCartItemRow( row, productID );
		} else if ( cartItemKey ) {
			removedProduct = cartSnapshot?.items?.find(
				( { key } ) => key === cartItemKey
			);

			if ( ! removedProduct ) {
				const hasMatchingCartLine = cartSnapshot?.items?.some(
					( { id } ) => String( id ) === String( productID )
				);

				if ( ! hasMatchingCartLine ) {
					removedProduct = getProductFromID(
						productID,
						products,
						cartSnapshot
					);
				}
			}
		} else {
			removedProduct = getProductFromID(
				productID,
				products,
				cartSnapshot
			);
		}

		if ( ! removedProduct ) {
			return;
		}

		getEventHandler( 'remove_from_cart' )( { product: removedProduct } );
	}

	function getCartItemKeyFromRow( item ) {
		const inputName =
			item.querySelector( 'input.qty' )?.name ??
			item.querySelector( 'input[name^="cart["][name$="][qty]"]' )?.name;
		return inputName?.match( /^cart\[([^\]]+)\]\[qty]$/ )?.[ 1 ];
	}

	function getProductFromCartItemRow( item, productID ) {
		const cartItemKey = getCartItemKeyFromRow( item );
		const cartItems = cartSnapshot?.items ?? [];

		if ( cartItemKey ) {
			const matchedCartItem = cartItems.find(
				( { key } ) => key === cartItemKey
			);

			if ( matchedCartItem ) {
				return matchedCartItem;
			}
		}

		if ( Number.isNaN( productID ) ) {
			return undefined;
		}

		// Variations of the same parent share the parent's `id`, so when more
		// than one cart line maps to this `productID` we can't tell them apart
		// by ID alone. Bail out rather than risk attributing the change to the
		// wrong variation's price and attributes.
		const matchingItems = cartItems.filter(
			( { id } ) => String( id ) === String( productID )
		);

		if ( matchingItems.length > 1 ) {
			return undefined;
		}

		return getProductFromID( productID, cartItems, { items: products } );
	}

	function syncCartSnapshotFromCartRows() {
		if ( ! cartSnapshot?.items?.length ) {
			return;
		}

		// The classic cart rows only exist on the cart page. On other pages
		// (e.g. after a mini-cart AJAX update on the shop) `updated_wc_div`
		// still fires but there are no rows to read, so leave the existing
		// snapshot untouched instead of wiping it to an empty array.
		if ( ! document.querySelector( '.woocommerce-cart-form' ) ) {
			return;
		}

		const syncedItems = [];

		document
			.querySelectorAll( classicCartItemSelector )
			.forEach( ( item ) => {
				const newQuantity = getCartRowQuantity( item );
				const productID = parseInt(
					item.querySelector( '.remove[data-product_id]' )?.dataset
						.product_id,
					10
				);
				const matchedProduct = getProductFromCartItemRow(
					item,
					productID
				);

				if ( matchedProduct && Number.isFinite( newQuantity ) ) {
					syncedItems.push(
						getProductForQuantity( matchedProduct, newQuantity )
					);
				}
			} );

		cartSnapshot = {
			...cartSnapshot,
			items: syncedItems,
		};
	}

	function handleCartQuantitySubmit( { submitter, target } ) {
		if ( ! cartSnapshot?.items?.length ) {
			return;
		}

		// Here WooCommerce's cart script applies the coupon alone and drops typed
		// quantities. It marks the button as clicked, but not for a click on markup inside it.
		if (
			submitter?.matches( '[name="apply_coupon"][clicked="true"]' ) &&
			document.querySelector( '.woocommerce-cart-form__contents' ) &&
			! target.ownerDocument.activeElement?.matches( 'input.qty' )
		) {
			return;
		}

		document
			.querySelectorAll( classicCartItemSelector )
			.forEach( ( item ) => {
				const newQuantity = getCartRowQuantity( item );

				if ( ! Number.isFinite( newQuantity ) ) {
					return;
				}

				const productID = parseInt(
					item.querySelector( '.remove[data-product_id]' )?.dataset
						.product_id,
					10
				);
				const matchedProduct = getProductFromCartItemRow(
					item,
					productID
				);
				const change = matchedProduct
					? getCartQuantityChange(
							matchedProduct.quantity,
							newQuantity
						)
					: null;

				if ( ! change ) {
					return;
				}

				const { eventName, quantity } = change;

				getEventHandler( eventName )( {
					product: getProductForQuantity( matchedProduct, quantity ),
				} );
			} );
	}

	function attachCartQuantityChangeListener() {
		const form = document.querySelector( '.woocommerce-cart-form' );

		if ( ! form || cartQuantityTrackedForms.has( form ) ) {
			return;
		}

		cartQuantityTrackedForms.add( form );
		form.addEventListener( 'submit', handleCartQuantitySubmit );
	}

	// Attach event listeners on initial page load and when the cart div is updated
	removeFromCartListener();
	attachCartQuantityChangeListener();
	const oldOnupdatedWcDiv = document.body.onupdated_wc_div;
	document.body.onupdated_wc_div = function () {
		if ( typeof oldOnupdatedWcDiv === 'function' ) {
			oldOnupdatedWcDiv.apply( this, arguments );
		}
		syncCartSnapshotFromCartRows();
		removeFromCartListener();
		attachCartQuantityChangeListener();
	};

	// Trigger the handler when an item is removed from the mini-cart and WooCommerce dispatches the `removed_from_cart` event.
	const oldOnRemovedFromCart = document.body.onremoved_from_cart;
	/**
	 * Track the custom removed from cart event dispatched by WooCommerce Core
	 *
	 * @param {Event}         e         - The event object
	 * @param {Object}        fragments - An object containing fragments of the updated cart.
	 * @param {string}        cartHash  - A string representing the hash of the cart after the update.
	 * @param {HTMLElement[]} button    - An array of HTML elements representing the remove from cart button.
	 */
	document.body.onremoved_from_cart = function (
		e,
		fragments,
		cartHash,
		button
	) {
		if ( typeof oldOnRemovedFromCart === 'function' ) {
			oldOnRemovedFromCart.apply( this, arguments );
		}
		removeFromCartHandler( { target: button?.[ 0 ] } );
	};

	// Handle product selection events.
	// Attach click event listeners to non-block product listings
	// to send a `select_content` event if the target link takes the user to the product page.
	document
		.querySelectorAll( '.products .product:not(.wp-block-post)' )
		?.forEach( ( productCard ) => {
			// Get the Product ID from a child node containing the relevant attribute
			const productId = productCard
				.querySelector( 'a[data-product_id]' )
				?.getAttribute( 'data-product_id' );

			if ( ! productId ) {
				return;
			}

			productCard.addEventListener( 'click', ( event ) => {
				// Return early if the user has clicked on an
				// "Add to cart" button or anything other than a product link
				const targetLink = event.target.closest(
					'.woocommerce-loop-product__link'
				);

				const isProductButton =
					event.target.classList.contains( 'button' ) &&
					event.target.hasAttribute( 'data-product_id' );

				const isAddToCartButton =
					event.target.classList.contains( 'add_to_cart_button' ) &&
					! event.target.classList.contains(
						'product_type_variable'
					);

				if (
					! targetLink &&
					( ! isProductButton || isAddToCartButton )
				) {
					return;
				}

				getEventHandler( 'select_content' )( {
					product: getProductFromID(
						parseInt( productId ),
						products,
						cart
					),
				} );
			} );
		} );

	// Handle select_content in Products (Beta) block. Product Collection
	// select_content is tracked through the stable wc-blocks_viewed_product DOM
	// event. add_to_cart from these cards is tracked by the Store API
	// interceptor in blocks.js once the add succeeds.
	// Attach click event listeners to a whole product card, as some links may not have the product_id data attribute.
	document
		.querySelectorAll(
			'.products-block-post-template .product, .wc-block-product-template .product, .wc-block-grid__product'
		)
		?.forEach( ( productCard ) => {
			// Get the Product ID from a child node containing the relevant attribute
			const productId = productCard
				.querySelector( '[data-product_id]' )
				?.getAttribute( 'data-product_id' );

			if ( ! productId ) {
				return;
			}

			productCard.addEventListener( 'click', ( event ) => {
				const target = event.target;

				// Catch the enclosing product button.
				const button = target.closest(
					'.wc-block-components-product-button [data-product_id]'
				);

				const isAddToCartButton =
					button &&
					button.classList.contains( 'add_to_cart_button' ) &&
					! button.classList.contains( 'product_type_variable' );

				if ( isAddToCartButton ) {
					// Tracked by the Store API interceptor; tracking it here too
					// sent add_to_cart twice for one click.
					return;
				}

				// `product-view-link` has no serilized HTML identifier/selector, so we look for the parent block element.
				const viewLink = target.closest(
					'.wc-block-components-product-image a, .wc-block-grid__product-link'
				);

				// Catch name click
				const nameLink = target.closest( '.wp-block-post-title a' );

				if (
					! productCard.closest( '.wc-block-product-template' ) &&
					( viewLink || button || nameLink )
				) {
					// Product image or add-to-cart-like button.
					getEventHandler( 'select_content' )( {
						product: getProductFromID(
							parseInt( productId ),
							products,
							cart
						),
					} );
				}
			} );
		} );
}
