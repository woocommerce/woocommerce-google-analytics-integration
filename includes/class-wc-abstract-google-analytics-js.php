<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\StoreApi\Schemas\V1\ProductSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;

/**
 * WC_Abstract_Google_Analytics_JS class
 *
 * Abstract JS for recording Google Analytics/Gtag info
 */
abstract class WC_Abstract_Google_Analytics_JS {

	/** @var WC_Abstract_Google_Analytics_JS $instance Class Instance */
	protected static $instance;

	/** @var array $settings Inherited Analytics settings */
	protected $settings = array();

	/** @var string Developer ID */
	public const DEVELOPER_ID = 'dOGY3NW';

	/** @var string WC session key used to carry add_to_cart event data across an add-to-cart redirect. */
	protected const PENDING_ADDED_TO_CART_SESSION_KEY = '_ga_pending_added_to_cart';

	/** @var array|null Formatted product data captured during the current request's woocommerce_add_to_cart action. */
	protected $pending_added_to_cart = null;

	/**
	 * Constructor
	 * To be called from child classes to setup event data
	 *
	 * @return void
	 */
	public function __construct() {
		$this->attach_event_data();

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => ProductSchema::IDENTIFIER,
					'namespace'       => 'woocommerce_google_analytics_integration',
					'data_callback'   => array( $this, 'data_callback' ),
					'schema_callback' => array( $this, 'schema_callback' ),
					'schema_type'     => ARRAY_A,
				)
			);

			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => CartItemSchema::IDENTIFIER,
					'namespace'       => 'woocommerce_google_analytics_integration',
					'data_callback'   => array( $this, 'data_callback' ),
					'schema_callback' => array( $this, 'schema_callback' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
	}

	/**
	 * Hook into various parts of WooCommerce and set the relevant
	 * script data that the frontend tracking script will use.
	 *
	 * @return void
	 */
	public function attach_event_data(): void {
		// Twice, because on `template_redirect` plugins can print their own page, fill the cart or change headers.
		add_action( 'wp', array( $this, 'prevent_cart_page_caching' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( $this, 'prevent_cart_page_caching' ), PHP_INT_MAX );

		add_action(
			'wp_head',
			function () {
				$this->set_script_data( 'cart', $this->get_formatted_cart() );
			}
		);

		add_action(
			'woocommerce_before_single_product',
			function () {
				global $product;
				if ( $product instanceof WC_Product ) {
					$this->set_script_data( 'product', $this->get_formatted_product( $product ) );
				}
			}
		);

		add_action( 'woocommerce_add_to_cart', array( $this, 'capture_added_to_cart' ), 10, 5 );

		// When WC redirects after a successful add-to-cart, in-memory script data is lost before render.
		// Stash the formatted product in the WC session so the next request can re-emit it. Issue #427 / STORMA-42.
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'persist_added_to_cart_for_redirect' ), 10, 2 );
		add_action( 'woocommerce_ajax_added_to_cart', array( $this, 'persist_added_to_cart_for_ajax_redirect' ) );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'add_added_to_cart_fragment' ) );

		// On the redirected page, restore the captured event data and mark add_to_cart for firing.
		add_action( 'wp_head', array( $this, 'restore_added_to_cart_from_session' ), 1 );

		add_action(
			'wp_head',
			function () {
				$this->set_script_data( 'list_name', $this->get_list_name() );
			}
		);

		$product_list_items     = 0;
		$max_product_list_items = absint( apply_filters( 'woocommerce_ga_max_product_list_items', 50 ) );

		add_filter(
			'woocommerce_loop_add_to_cart_link',
			function ( $button, $product ) use ( &$product_list_items, $max_product_list_items ) {
				if ( $product instanceof WC_Product && $product_list_items < $max_product_list_items ) {
					$this->append_script_data( 'products', $this->get_formatted_product( $product ) );
					++$product_list_items;
				}

				return $button;
			},
			10,
			2
		);

		add_action(
			'woocommerce_thankyou',
			function ( $order_id ) {
				if ( 'yes' === $this->get_setting( 'ga_ecommerce_tracking_enabled' ) ) {
					$order = wc_get_order( $order_id );
					if (
						$order &&
						! $order->has_status( array( 'failed', 'cancelled' ) ) &&
						$order->get_meta( '_ga_tracked' ) !== '1'
					) {
						// Check order key.
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
						$order_key = empty( $_GET['key'] ) ? '' : wc_clean( wp_unslash( $_GET['key'] ) );
						if ( $order->key_is_valid( $order_key ) ) {
							// Mark the order as tracked.
							$order->update_meta_data( '_ga_tracked', 1 );
							$order->save();

							$this->set_script_data( 'order', $this->get_formatted_order( $order ) );
						}
					}
				}
			}
		);
	}

	/**
	 * Keep pages that print cart data out of page caches.
	 *
	 * @since x.x.x
	 *
	 * @return void
	 */
	public function prevent_cart_page_caching(): void {
		$header = $this->get_cart_page_cache_header( headers_list() );

		if ( ! $header ) {
			return;
		}

		WC_Cache_Helper::set_nocache_constants();

		if ( ! headers_sent() ) {
			header( $header );
		}
	}

	/**
	 * Get the caching header for a page that prints cart data.
	 *
	 * @internal
	 *
	 * @since x.x.x
	 *
	 * @param string[] $headers Headers set so far.
	 *
	 * @return string Empty when the page prints no cart data.
	 */
	public function get_cart_page_cache_header( array $headers ): string {
		if ( ! $this->has_cart_data() ) {
			return '';
		}

		// Without `no-store`, Back can show an old cart. WooCommerce leaves it out for guests on the cart and checkout pages.
		$no_store = ( ! is_cart() && ! is_checkout() ) || preg_grep( '/^Cache-Control:.*no-store/i', $headers );

		return 'Cache-Control: no-cache, must-revalidate, max-age=0, private' . ( $no_store ? ', no-store' : '' );
	}

	/**
	 * Whether the page will print cart data.
	 *
	 * @return bool
	 */
	private function has_cart_data(): bool {
		$cart = WC()->cart;

		if ( $cart && ( ! $cart->is_empty() || $cart->get_applied_coupons() ) ) {
			return true;
		}

		return WC()->session && WC()->session->get( self::PENDING_ADDED_TO_CART_SESSION_KEY );
	}

	/**
	 * Returns the product list name for the current page context.
	 * Used to populate item_list_name in view_item_list GA4 events for classic pages.
	 *
	 * @return string
	 */
	public function get_list_name(): string {
		if ( is_shop() ) {
			return __( 'Shop', 'woocommerce-google-analytics-integration' );
		}

		if ( is_product_category() ) {
			return sprintf(
				/* translators: %s: Product category name */
				__( 'Category: %s', 'woocommerce-google-analytics-integration' ),
				single_term_title( '', false )
			);
		}

		if ( is_product_tag() ) {
			return sprintf(
				/* translators: %s: Product tag name */
				__( 'Tag: %s', 'woocommerce-google-analytics-integration' ),
				single_term_title( '', false )
			);
		}

		if ( is_search() ) {
			return __( 'Search Results', 'woocommerce-google-analytics-integration' );
		}

		return __( 'Product List', 'woocommerce-google-analytics-integration' );
	}

	/**
	 * Return one of our settings.
	 *
	 * @param string $setting Key/name for the setting.
	 *
	 * @return mixed|null Value of the setting or null if not found.
	 */
	protected function get_setting( string $setting ) {
		return $this->settings[ $setting ] ?? null;
	}

	/**
	 * Generic GA snippet for opt out.
	 *
	 * @return void
	 */
	public function load_opt_out_script(): void {
		$code = "
			var gaProperty = '" . esc_js( $this->get_setting( 'ga_id' ) ) . "';
			var disableStr = 'ga-disable-' + gaProperty;
			if ( document.cookie.indexOf( disableStr + '=true' ) > -1 ) {
				window[disableStr] = true;
			}
			function gaOptout() {
				document.cookie = disableStr + '=true; expires=Thu, 31 Dec 2099 23:59:59 UTC; path=/';
				window[disableStr] = true;
			}";

		wp_register_script( 'google-analytics-opt-out', '', array(), null, false );
		wp_add_inline_script( 'google-analytics-opt-out', $code );
		wp_enqueue_script( 'google-analytics-opt-out' );
	}

	/**
	 * Compatibility wrapper for the formerly static opt-out loader.
	 *
	 * @return void
	 */
	public static function load_opt_out(): void {
		static::get_compatibility_instance()->load_opt_out_script();
	}

	/**
	 * Get item identifier from product data.
	 *
	 * @param WC_Product $product WC_Product Object.
	 *
	 * @return string
	 */
	public function get_product_identifier_for_product( WC_Product $product ): string {
		$identifier = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();

		if ( 'product_sku' === $this->get_setting( 'ga_product_identifier' ) ) {
			if ( ! empty( $product->get_sku() ) ) {
				$identifier = $product->get_sku();
			} else {
				$identifier = '#' . ( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id() );
			}
		}

		return apply_filters( 'woocommerce_ga_product_identifier', $identifier, $product );
	}

	/**
	 * Compatibility wrapper for the formerly static product identifier formatter.
	 *
	 * @param WC_Product $product WC_Product Object.
	 *
	 * @return string
	 */
	public static function get_product_identifier( WC_Product $product ): string {
		return static::get_compatibility_instance()->get_product_identifier_for_product( $product );
	}

	/**
	 * Returns an array of cart data in the required format
	 *
	 * Items and coupons follow the Store API cart shape: `totals.line_total`
	 * covers the whole quantity, `prices.price` is the unit price (after coupons,
	 * unlike the Store API), and coupons are a list of `code` records.
	 *
	 * @return array
	 */
	public function get_formatted_cart(): array {
		$cart = WC()->cart;

		if ( is_null( $cart ) ) {
			return array();
		}

		$items = array();
		foreach ( $cart->get_cart() as $cart_item_key => $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			// Quantities may be decimal (woocommerce_stock_amount filter). A zero-quantity line has a zero total.
			$quantity     = (float) $item['quantity'];
			$unit_divisor = $quantity > 0 ? $quantity : 1;

			$items[] = array_merge(
				$this->get_formatted_product_data( $product ),
				array(
					'key'      => $cart_item_key,
					'quantity' => $item['quantity'],
					'prices'   => array(
						'price'               => $this->get_formatted_price( (float) $item['line_total'] / $unit_divisor ),
						'currency_minor_unit' => wc_get_price_decimals(),
					),
					'totals'   => array(
						'line_total' => $this->get_formatted_price( $item['line_total'] ),
					),
				)
			);
		}

		return array(
			'items'   => $items,
			'coupons' => array_map(
				function ( $code ) {
					return array( 'code' => $code );
				},
				array_values( $cart->get_applied_coupons() )
			),
			'totals'  => array(
				'currency_code'       => get_woocommerce_currency(),
				'total_price'         => $this->get_formatted_price( $cart->get_total( 'edit' ) ),
				'currency_minor_unit' => wc_get_price_decimals(),
			),
		);
	}

	/**
	 * Returns an array of product data in the required format
	 *
	 * Returns an empty array when the product cannot be resolved. Several
	 * callers pass a value that is not guaranteed to be a WC_Product (e.g. a
	 * deleted product, or a product whose type class is not registered). The
	 * argument is intentionally untyped so that such values degrade gracefully
	 * instead of fataling the front-end render with a TypeError on PHP 8.
	 *
	 * @param WC_Product|false|null $product   The product to format.
	 * @param int                   $variation_id Variation product ID.
	 * @param array|bool            $variation An array containing product variation attributes to include in the product data.
	 *                              For the "variation" type products, we'll use product->get_attributes.
	 * @param bool|int|float|string $quantity  Quantity to include in the formatted product object
	 *
	 * @return array
	 */
	public function get_formatted_product( $product, $variation_id = 0, $variation = false, $quantity = false ): array {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}

		$price = $product->get_price();

		// Get product price from chosen variation if set.
		if ( $variation_id ) {
			$variation_product = wc_get_product( $variation_id );
			if ( $variation_product ) {
				$price = $variation_product->get_price();
			}
		}

		$formatted           = $this->get_formatted_product_data( $product, $variation );
		$formatted['prices'] = array(
			'price'               => $this->get_formatted_price( $this->get_catalog_price( $product, $price ) ),
			'currency_minor_unit' => wc_get_price_decimals(),
		);

		if ( $quantity && is_numeric( $quantity ) ) {
			// Follows the store's woocommerce_stock_amount filter: an int by default, a float when an extension allows decimal quantities.
			$formatted['quantity'] = wc_stock_amount( (float) $quantity );
		}

		return $formatted;
	}

	/**
	 * Returns the product fields that do not depend on a price.
	 *
	 * Cart and order items use this instead of get_formatted_product() because they report
	 * their own line prices. Skipping the catalog price matters for Composite Products: when
	 * its stored price data is out of date, calculating the price can take seconds.
	 *
	 * @param WC_Product $product   The product to format.
	 * @param array|bool $variation Variation attributes to include. For "variation" type products,
	 *                              the product's own attributes are used instead.
	 *
	 * @return array
	 */
	private function get_formatted_product_data( WC_Product $product, $variation = false ): array {
		$product_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();

		$formatted = array(
			'id'         => $product_id,
			'name'       => $product->get_title(),
			'categories' => $this->get_formatted_product_categories( $product_id ),
			'extensions' => array(
				'woocommerce_google_analytics_integration' => array(
					'identifier' => $this->get_product_identifier_for_product( $product ),
				),
			),
		);

		if ( $product->is_type( 'variation' ) ) {
			$variation = $product->get_attributes();
		}

		if ( is_array( $variation ) ) {
			$formatted['variation'] = implode(
				', ',
				array_map(
					function ( $attribute, $value ) {
						return sprintf(
							'%s: %s',
							str_replace( 'attribute_', '', $attribute ),
							$value
						);
					},
					array_keys( $variation ),
					array_values( $variation )
				)
			);
		}

		return $formatted;
	}

	/**
	 * Returns the catalog price of a product.
	 *
	 * For simple, variable and grouped products, `get_price()` is already the lowest price
	 * the product sells for. Product Bundles and Composite Products keep only the container's
	 * base price in `get_price()`, which is often 0 when the items inside are priced individually.
	 *
	 * @param WC_Product $product The product.
	 * @param mixed      $price   The price from `get_price()`, or from the chosen variation.
	 *
	 * @return mixed
	 */
	private function get_catalog_price( WC_Product $product, $price ) {
		$extension_price = '';

		if ( $product->is_type( 'bundle' ) && is_callable( [ $product, 'get_bundle_price' ] ) ) {
			$extension_price = $product->get_bundle_price( 'min' );
		} elseif ( $product->is_type( 'composite' ) && is_callable( [ $product, 'get_composite_price' ] ) ) {
			// This follows the composite's "Catalog Price" setting. With the default setting,
			// 'min' is the price of the default configuration, not the lowest possible price.
			$extension_price = $product->get_composite_price( 'min' );
		}

		// Both extensions return '' when they have no price. For composites, this also
		// happens when the catalog price is hidden or not calculated yet.
		return '' !== $extension_price ? $extension_price : $price;
	}

	/**
	 * Return product categories with assigned terms expanded into parent-first hierarchy order.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return array
	 */
	private function get_formatted_product_categories( int $product_id ): array {
		$assigned_terms = wc_get_product_terms(
			$product_id,
			'product_cat',
			array(
				'orderby' => 'name',
				'order'   => 'ASC',
			)
		);

		if ( ! is_array( $assigned_terms ) ) {
			return array();
		}

		$category_paths = array_map(
			function ( $term ) {
				$ancestors = array_reverse( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
				$path      = array();

				foreach ( $ancestors as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, 'product_cat' );

					if ( $ancestor && ! is_wp_error( $ancestor ) ) {
						$path[] = $ancestor;
					}
				}

				$path[] = $term;

				// GA4 supports at most 5 category levels. When the path is deeper, keep the
				// most specific terms (including the assigned leaf) instead of the topmost ancestors.
				return array_slice( $path, -5 );
			},
			$assigned_terms
		);

		usort(
			$category_paths,
			function ( $left, $right ) {
				return strnatcasecmp(
					implode( '/', wp_list_pluck( $left, 'name' ) ),
					implode( '/', wp_list_pluck( $right, 'name' ) )
				);
			}
		);

		$categories = array();
		$seen_terms = array();

		foreach ( $category_paths as $path ) {
			foreach ( $path as $category ) {
				if ( isset( $seen_terms[ $category->term_id ] ) ) {
					continue;
				}

				$categories[]                     = array( 'name' => $category->name );
				$seen_terms[ $category->term_id ] = true;

				if ( 5 === count( $categories ) ) {
					break 2;
				}
			}
		}

		return $categories;
	}

	/**
	 * Capture the product added to the cart so it can either be rendered now
	 * (no redirect) or persisted into the WC session (if WC will redirect).
	 *
	 * @param string           $cart_item_key Cart item key.
	 * @param int              $product_id    Product ID being added.
	 * @param int|float|string $quantity      Quantity added (a float when the store allows decimal quantities).
	 * @param int              $variation_id  Variation ID (0 if not a variation).
	 * @param array            $variation     Variation attributes.
	 *
	 * @return void
	 */
	public function capture_added_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation ): void {
		$cart_item = null;
		if ( WC()->cart && isset( WC()->cart->cart_contents[ $cart_item_key ] ) ) {
			$cart_item = WC()->cart->cart_contents[ $cart_item_key ];
		}

		$product = $cart_item['data'] ?? wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$formatted = $this->get_formatted_product( $product, $variation_id, $variation, $quantity );

		// The page that sends the event can be cached in another currency.
		$formatted['prices']['currency_code'] = get_woocommerce_currency();

		if ( 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
			// Lets the next page skip an add the browser already sent.
			$formatted['add_id'] = wp_generate_uuid4();
		}

		if ( null === $this->pending_added_to_cart ) {
			$this->set_script_data( 'added_to_cart', $formatted );
			$this->pending_added_to_cart = $formatted;
			return;
		}

		$is_grouped_capture = isset( $this->pending_added_to_cart[0] ) && is_array( $this->pending_added_to_cart[0] );
		$products           = $is_grouped_capture
			? $this->pending_added_to_cart
			: array( $this->pending_added_to_cart );
		$products[]         = $formatted;

		$this->set_script_data( 'added_to_cart', $products );
		$this->pending_added_to_cart = $products;
	}

	/**
	 * Persist the captured `added_to_cart` payload into the WC session when a
	 * classic add-to-cart request is going to redirect. The next page request
	 * will pick it up via `restore_added_to_cart_from_session()` and fire the
	 * event.
	 *
	 * @param string|false    $url     Redirect URL (returned unchanged).
	 * @param WC_Product|null $product Product being added. `null` when WooCommerce only builds the cart link.
	 *
	 * @return string|false
	 */
	public function persist_added_to_cart_for_redirect( $url, $product = null ) {
		if ( ! $product instanceof WC_Product ) {
			return $url;
		}

		if ( $url || 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
			$this->persist_pending_added_to_cart();
		}
		return $url;
	}

	/**
	 * Persist the captured `added_to_cart` payload when WooCommerce's legacy
	 * AJAX add-to-cart handler will redirect the browser before it fires the
	 * `added_to_cart` JavaScript event.
	 *
	 * @return void
	 */
	public function persist_added_to_cart_for_ajax_redirect(): void {
		if ( 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
			$this->persist_pending_added_to_cart();
		}
	}

	/**
	 * Send the products added in this request along with the AJAX add-to-cart response.
	 *
	 * The page only has data for the first products of a list, up to `woocommerce_ga_max_product_list_items`,
	 * and none for products a filter or infinite scroll loaded later. No element matches the key, so
	 * WooCommerce does not put the value on the page. The tracker script reads it from the
	 * `added_to_cart` event.
	 *
	 * @since x.x.x
	 * @param array $fragments Cart fragments, keyed by selector.
	 * @return array
	 */
	public function add_added_to_cart_fragment( $fragments ): array {
		$fragments = is_array( $fragments ) ? $fragments : array();

		if ( ! $this->pending_added_to_cart || 'yes' !== $this->get_setting( 'ga_event_tracking_enabled' ) ) {
			return $fragments;
		}

		$products = isset( $this->pending_added_to_cart[0] ) ? $this->pending_added_to_cart : array( $this->pending_added_to_cart );

		$fragments['#ga4w-added-to-cart'] = wp_json_encode( $products, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES );

		return $fragments;
	}

	/**
	 * Persist the pending add-to-cart payload into the WC session.
	 *
	 * @return void
	 */
	private function persist_pending_added_to_cart(): void {
		if ( $this->pending_added_to_cart && WC()->session ) {
			WC()->session->set( self::PENDING_ADDED_TO_CART_SESSION_KEY, $this->pending_added_to_cart );
		}
	}

	/**
	 * Restore an `added_to_cart` payload that was stashed before a redirect,
	 * append `add_to_cart` to the events array, and consume the session key
	 * so the event only fires once.
	 *
	 * @return void
	 */
	public function restore_added_to_cart_from_session(): void {
		if ( ! WC()->session ) {
			return;
		}
		$pending = WC()->session->get( self::PENDING_ADDED_TO_CART_SESSION_KEY );
		if ( ! $pending ) {
			return;
		}
		$this->set_script_data( 'added_to_cart', $pending );
		$this->append_script_data( 'events', 'add_to_cart' );
		WC()->session->__unset( self::PENDING_ADDED_TO_CART_SESSION_KEY );
	}

	/**
	 * Returns an array of order data in the required format
	 *
	 * @param WC_Abstract_Order $order An instance of the WooCommerce Order object.
	 *
	 * @return array
	 */
	public function get_formatted_order( $order ): array {
		/**
		 * Filter the order identifier sent to Google Analytics as `transaction_id`.
		 *
		 * Defaults to `WC_Abstract_Order::get_order_number()`, which honors sequential
		 * and custom order number plugins via the `woocommerce_order_number` filter.
		 *
		 * @param string            $order_id Order identifier sent to GA.
		 * @param WC_Abstract_Order $order    Order being formatted.
		 */
		$order_id = apply_filters( 'woocommerce_ga_order_id', $order->get_order_number(), $order );

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			// Both amounts are per-unit and tax-exclusive so the client-side
			// discount calculation compares values on the same basis. The
			// catalog price from get_formatted_product() is not suitable here:
			// it includes tax when the store enters prices inclusive of tax.
			// Quantities may be decimal (woocommerce_stock_amount filter), so do not
			// cast to int. A zero-quantity line has a zero total, so dividing by 1 keeps it at 0.
			$quantity      = (float) $item->get_quantity();
			$unit_divisor  = $quantity > 0 ? $quantity : 1;
			$line_subtotal = (float) $item->get_subtotal();
			$line_total    = (float) $item->get_total();

			$items[] = array_merge(
				$this->get_formatted_product_data( $product ),
				array(
					'quantity'                    => $item->get_quantity(),
					'prices'                      => array(
						'price'               => $this->get_formatted_price( $line_subtotal / $unit_divisor ),
						'currency_minor_unit' => wc_get_price_decimals(),
					),
					'price_after_coupon_discount' => $this->get_formatted_price( $line_total / $unit_divisor ),
					'totals'                      => [
						'line_total' => $this->get_formatted_price( $line_total ),
					],
				)
			);
		}

		return array(
			'id'          => $order_id,
			'affiliation' => get_bloginfo( 'name' ),
			'coupons'     => array_map(
				function ( $code ) {
					return [ 'code' => $code ];
				},
				array_values( $order->get_coupon_codes() )
			),
			'totals'      => array(
				'currency_code'       => $order->get_currency(),
				'currency_minor_unit' => wc_get_price_decimals(),
				'tax_total'           => $this->get_formatted_price( $order->get_total_tax() ),
				'shipping_total'      => $this->get_formatted_price( $order->get_total_shipping() ),
				'total_price'         => $this->get_formatted_price( $order->get_total() ),
			),
			'items'       => $items,
		);
	}

	/**
	 * Formats a price the same way WooCommerce Blocks does
	 *
	 * @param mixed $value The price value for format
	 *
	 * @return int
	 */
	public function get_formatted_price( $value ): int {
		return intval(
			round(
				wc_add_number_precision( (float) wc_format_decimal( $value ), false ),
				0
			)
		);
	}

	/**
	 * Add product identifier to StoreAPI
	 *
	 * @param WC_Product|array $product Either an instance of WC_Product or a cart item array depending on the endpoint
	 *
	 * @return array
	 */
	public function data_callback( $product ): array {
		$product = is_a( $product, 'WC_Product' ) ? $product : $product['data'];

		return array(
			'identifier' => (string) $this->get_product_identifier_for_product( $product ),
		);
	}

	/**
	 * Return an instance for the static compatibility wrappers to read settings from.
	 *
	 * If a tracking instance has already been bootstrapped, reuse it. Otherwise build a
	 * lightweight, settings-only instance without invoking the constructor, so reading a
	 * setting never registers scripts/hooks, enqueues anything, or installs a live
	 * singleton. This mirrors the pre-refactor static helpers, which read settings with
	 * no side effects even when the integration skipped get_tracking_instance() (e.g.
	 * `ga_id` is unset).
	 *
	 * @return WC_Abstract_Google_Analytics_JS
	 */
	protected static function get_compatibility_instance(): WC_Abstract_Google_Analytics_JS {
		if ( static::$instance ) {
			return static::$instance;
		}

		return ( new \ReflectionClass( static::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * Schema for the extended StoreAPI data
	 *
	 * @return array
	 */
	public function schema_callback(): array {
		return array(
			'identifier' => array(
				'description' => __( 'The formatted product identifier to use in Google Analytics events.', 'woocommerce-google-analytics-integration' ),
				'type'        => 'string',
				'readonly'    => true,
			),
		);
	}

	/**
	 * Returns the tracker variable this integration should use
	 *
	 * @return string
	 */
	abstract public static function tracker_function_name(): string;

	/**
	 * Add an event to the script data
	 *
	 * @param string       $type The type of event this data is related to.
	 * @param string|array $data The event data to add.
	 *
	 * @return void
	 */
	abstract public function set_script_data( string $type, $data ): void;

	/**
	 * Append data to an existing script data array
	 *
	 * @param string       $type The type of event this data is related to.
	 * @param string|array $data The event data to add.
	 *
	 * @return void
	 */
	abstract public function append_script_data( string $type, $data ): void;

	/**
	 * Get the class instance
	 *
	 * @param  array $settings Settings
	 * @return WC_Abstract_Google_Analytics_JS
	 */
	abstract public static function get_instance( $settings = array() ): WC_Abstract_Google_Analytics_JS;
}
