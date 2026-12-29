<?php

namespace GoogleAnalyticsIntegration\Tests;

use WC_Google_Gtag_JS;

/**
 * Unit tests for the caching headers of pages that print cart data.
 *
 * @package GoogleAnalyticsIntegration\Tests
 */
class CartPageHeaders extends EventsDataTest {

	use ResetsGtagInstance;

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
		wp_set_current_user( 0 );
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
	 * Without cart data there is nothing that can go out of date, so the headers stay as they are.
	 *
	 * @return void
	 */
	public function test_page_without_cart_data_stays_cacheable() {
		$headers = [ 'Cache-Control' => 'public, max-age=600' ];

		$this->assertSame( $headers, $this->gtag->prevent_cart_page_caching( $headers ) );
	}

	/**
	 * The headers are changed through WordPress's own filter.
	 *
	 * @return void
	 */
	public function test_wp_headers_filter_applies_the_cart_page_headers() {
		WC()->cart->add_to_cart( $this->get_product()->get_id() );

		$headers = apply_filters( 'wp_headers', [ 'Cache-Control' => 'public, max-age=600' ] );

		$this->assertStringContainsString( 'no-cache', $headers['Cache-Control'] );
		$this->assertStringNotContainsString( 'public', $headers['Cache-Control'] );
	}

	/**
	 * A `no-store` that was already there, such as on password protected posts, is kept.
	 *
	 * @return void
	 */
	public function test_existing_no_store_is_kept() {
		WC()->cart->add_to_cart( $this->get_product()->get_id() );

		$headers = $this->gtag->prevent_cart_page_caching( [ 'Cache-Control' => 'no-cache, no-store, private' ] );

		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	/**
	 * Logged-in shoppers get WordPress's full set of directives.
	 *
	 * @return void
	 */
	public function test_logged_in_shopper_gets_no_store() {
		wp_set_current_user( $this->get_customer()->get_id() );
		WC()->cart->add_to_cart( $this->get_product()->get_id() );

		$headers = $this->gtag->prevent_cart_page_caching( [] );

		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	/**
	 * A page with items in the cart is kept out of page caches, without blocking
	 * the browser's back/forward cache for guests.
	 *
	 * @return void
	 */
	public function test_page_with_cart_items_is_not_cached() {
		WC()->cart->add_to_cart( $this->get_product()->get_id() );

		$headers = $this->gtag->prevent_cart_page_caching( [ 'Cache-Control' => 'public, max-age=600' ] );

		$this->assertSame( 'no-cache, must-revalidate, max-age=0, private', $headers['Cache-Control'] );
		$this->assertTrue( DONOTCACHEPAGE );
	}

	/**
	 * Coupon codes are printed with the cart data, also while the cart has no items.
	 *
	 * @return void
	 */
	public function test_page_with_a_coupon_and_no_items_is_not_cached() {
		WC()->cart->set_applied_coupons( [ 'save10' ] );

		$headers = $this->gtag->prevent_cart_page_caching( [] );

		$this->assertSame( 'no-cache, must-revalidate, max-age=0, private', $headers['Cache-Control'] );
	}

	/**
	 * The product added before a redirect is printed on the next page, even when
	 * the cart is empty again by then.
	 *
	 * @return void
	 */
	public function test_page_with_a_product_waiting_in_the_session_is_not_cached() {
		WC()->session->set( '_ga_pending_added_to_cart', [ 'id' => 1 ] );

		$headers = $this->gtag->prevent_cart_page_caching( [] );

		$this->assertSame( 'no-cache, must-revalidate, max-age=0, private', $headers['Cache-Control'] );
	}
}
