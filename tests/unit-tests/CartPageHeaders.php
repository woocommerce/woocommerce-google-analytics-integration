<?php

namespace GoogleAnalyticsIntegration\Tests;

use WC_Google_Gtag_JS;

/**
 * Unit tests for the caching header of pages that print cart data.
 *
 * @package GoogleAnalyticsIntegration\Tests
 */
class CartPageHeaders extends EventsDataTest {

	use ResetsGtagInstance;

	/** @var string */
	private const NOT_CACHED = 'Cache-Control: no-cache, must-revalidate, max-age=0, private, no-store';

	/** @var WC_Google_Gtag_JS */
	private $gtag;

	/**
	 * Start each test with an empty cart and no product waiting in the session.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->gtag = new WC_Google_Gtag_JS( [ 'ga_product_identifier' => 'product_id' ] );
		WC()->cart->empty_cart();
		WC()->session->__unset( '_ga_pending_added_to_cart' );
	}

	/**
	 * Leave no cart or session data for the next test.
	 *
	 * @return void
	 */
	public function tear_down() {
		WC()->cart->empty_cart();
		WC()->session->__unset( '_ga_pending_added_to_cart' );
		$this->reset_gtag_instance();
		parent::tear_down();
	}

	/**
	 * Without cart data there is nothing that can go out of date, so no header is sent.
	 *
	 * @return void
	 */
	public function test_page_without_cart_data_stays_cacheable() {
		$this->assertSame( '', $this->gtag->get_cart_page_cache_header( [ 'Cache-Control: public, max-age=600' ] ) );
	}

	/**
	 * A page with items in the cart is kept out of page caches, and the browser's
	 * Back button loads it again.
	 *
	 * @return void
	 */
	public function test_page_with_cart_items_is_not_cached() {
		WC()->cart->add_to_cart( $this->get_product()->get_id() );

		$this->assertSame( self::NOT_CACHED, $this->gtag->get_cart_page_cache_header( [ 'Cache-Control: public, max-age=600' ] ) );

		$this->gtag->prevent_cart_page_caching();
		$this->assertTrue( DONOTCACHEPAGE );
	}

	/**
	 * The cart and checkout pages only get `no-store` when it was already there, such
	 * as for logged-in shoppers.
	 *
	 * @testWith ["woocommerce_is_cart"]
	 *           ["woocommerce_is_checkout"]
	 *
	 * @param string $page_filter Filter that marks the page as the cart or checkout page.
	 *
	 * @return void
	 */
	public function test_cart_and_checkout_pages_only_keep_an_existing_no_store( string $page_filter ) {
		WC()->cart->add_to_cart( $this->get_product()->get_id() );
		add_filter( $page_filter, '__return_true' );

		$this->assertSame(
			'Cache-Control: no-cache, must-revalidate, max-age=0, private',
			$this->gtag->get_cart_page_cache_header( [ 'Cache-Control: no-cache, private' ] )
		);
		$this->assertSame(
			self::NOT_CACHED,
			$this->gtag->get_cart_page_cache_header( [ 'cache-control: private, no-store', 'Cache-Control: max-age=600' ] )
		);
	}

	/**
	 * Coupon codes are printed with the cart data, also while the cart has no items.
	 *
	 * @return void
	 */
	public function test_page_with_a_coupon_and_no_items_is_not_cached() {
		WC()->cart->set_applied_coupons( [ 'save10' ] );

		$this->assertSame( self::NOT_CACHED, $this->gtag->get_cart_page_cache_header( [] ) );
	}

	/**
	 * The product added before a redirect is printed on the next page, even when
	 * the cart is empty again by then.
	 *
	 * @return void
	 */
	public function test_page_with_a_product_waiting_in_the_session_is_not_cached() {
		WC()->session->set( '_ga_pending_added_to_cart', [ 'id' => 1 ] );

		$this->assertSame( self::NOT_CACHED, $this->gtag->get_cart_page_cache_header( [] ) );
	}

	/**
	 * A plugin can fill the cart on `template_redirect`, after the first check.
	 *
	 * @return void
	 */
	public function test_page_with_a_cart_filled_late_is_not_cached() {
		$check = [ $this->gtag, 'prevent_cart_page_caching' ];
		$this->assertSame( PHP_INT_MAX, has_action( 'wp', $check ) );
		$this->assertSame( PHP_INT_MAX, has_action( 'template_redirect', $check ) );

		$this->assertSame( '', $this->gtag->get_cart_page_cache_header( [] ) );
		WC()->cart->add_to_cart( $this->get_product()->get_id() );
		$this->assertSame( self::NOT_CACHED, $this->gtag->get_cart_page_cache_header( [] ) );
	}
}
