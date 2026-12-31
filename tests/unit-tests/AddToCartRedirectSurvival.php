<?php

namespace GoogleAnalyticsIntegration\Tests;

use WC_Google_Gtag_JS;
use WC_Helper_Product;

/**
 * Unit tests for the redirect-survival of the add_to_cart event.
 *
 * Covers STORMA-42 / #427: when "Redirect to the cart page after successful addition"
 * is enabled, in-memory script data is lost before render. The fix persists the
 * formatted product through the WC session and restores it on the next request.
 *
 * Tests exercise the named handler methods directly rather than firing
 * `do_action()`, to avoid coupling assertions to global-state side-effects from
 * other tests' gtag instances.
 *
 * @package GoogleAnalyticsIntegration\Tests
 */
class AddToCartRedirectSurvival extends EventsDataTest {

	/** @var WC_Google_Gtag_JS */
	private $gtag;

	/** @var string */
	private $cart_redirect_after_add;

	/**
	 * Set up the gtag instance and ensure a clean WC session for each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->gtag                    = new WC_Google_Gtag_JS( [ 'ga_product_identifier' => 'product_id' ] );
		$this->cart_redirect_after_add = get_option( 'woocommerce_cart_redirect_after_add', 'no' );

		if ( WC()->session === null && class_exists( 'WC_Session_Handler' ) ) {
			WC()->initialize_session();
		}
		if ( WC()->session ) {
			WC()->session->__unset( '_ga_pending_added_to_cart' );
		}
	}

	/**
	 * Drop any pending session entry so it doesn't leak into the next test.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( WC()->session ) {
			WC()->session->__unset( '_ga_pending_added_to_cart' );
		}
		update_option( 'woocommerce_cart_redirect_after_add', $this->cart_redirect_after_add );
		parent::tear_down();
	}

	/**
	 * Helper: decode the gtag instance's current script_data JSON.
	 *
	 * @return array
	 */
	private function script_data(): array {
		return json_decode( $this->gtag->get_script_data(), true );
	}

	/**
	 * The redirect filter stashes the formatted product into WC session,
	 * so the next request can restore it after the redirect.
	 *
	 * @return void
	 */
	public function test_redirect_filter_persists_added_to_cart_to_session() {
		$product = WC_Helper_Product::create_simple_product();
		$this->gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$this->gtag->persist_added_to_cart_for_redirect( 'http://example.test/cart', $product );

		$pending = WC()->session->get( '_ga_pending_added_to_cart' );
		$this->assertIsArray( $pending );
		$this->assertSame( $product->get_id(), $pending['id'] );
		$this->assertSame( $product->get_title(), $pending['name'] );
	}

	/**
	 * If WC applies the redirect filter but does not actually redirect, nothing
	 * is persisted to session — otherwise the same page load would over-fire
	 * add_to_cart.
	 *
	 * @return void
	 */
	public function test_redirect_filter_does_not_persist_without_redirect_destination_or_option() {
		update_option( 'woocommerce_cart_redirect_after_add', 'no' );

		$product = WC_Helper_Product::create_simple_product();
		$this->gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$this->gtag->append_script_data( 'events', 'add_to_cart' );
		$this->gtag->persist_added_to_cart_for_redirect( false, $product );
		$this->gtag->restore_added_to_cart_from_session();

		$data = $this->script_data();

		$this->assertEmpty( WC()->session->get( '_ga_pending_added_to_cart' ) );
		$this->assertEquals( [ 'add_to_cart' ], $data['events'] );
	}

	/**
	 * When WC redirects via the global cart redirect option, the redirect filter
	 * receives an empty URL before WC checks the option. The pending product
	 * still needs to survive to the redirected cart page.
	 *
	 * @return void
	 */
	public function test_redirect_filter_persists_when_wc_redirect_option_enabled() {
		update_option( 'woocommerce_cart_redirect_after_add', 'yes' );

		$product = WC_Helper_Product::create_simple_product();
		$this->gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$this->gtag->persist_added_to_cart_for_redirect( false, $product );

		$pending = WC()->session->get( '_ga_pending_added_to_cart' );
		$this->assertIsArray( $pending );
		$this->assertSame( $product->get_id(), $pending['id'] );
	}

	/**
	 * WooCommerce applies the redirect filter with no product to build `wc_add_to_cart_params.cart_url`.
	 *
	 * @return void
	 */
	public function test_redirect_filter_without_product_does_not_persist() {
		update_option( 'woocommerce_cart_redirect_after_add', 'yes' );

		$product = WC_Helper_Product::create_simple_product();
		$this->gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$this->gtag->persist_added_to_cart_for_redirect( wc_get_cart_url(), null );

		$this->assertEmpty( WC()->session->get( '_ga_pending_added_to_cart' ) );
	}

	/**
	 * AJAX adds with WC's redirect-after-add option enabled redirect in
	 * WooCommerce's frontend JS before the `added_to_cart` event fires, so they
	 * need the same one-shot session handoff.
	 *
	 * @return void
	 */
	public function test_ajax_redirect_persists_when_wc_redirect_option_enabled() {
		update_option( 'woocommerce_cart_redirect_after_add', 'yes' );

		$product = WC_Helper_Product::create_simple_product();
		$this->gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$this->gtag->persist_added_to_cart_for_ajax_redirect();

		$pending = WC()->session->get( '_ga_pending_added_to_cart' );
		$this->assertIsArray( $pending );
		$this->assertSame( $product->get_id(), $pending['id'] );
	}

	/**
	 * Without a redirecting path (e.g. Store API add), nothing is persisted to
	 * session — otherwise a subsequent unrelated page load would over-fire
	 * add_to_cart.
	 *
	 * @return void
	 */
	public function test_no_session_stash_when_redirect_filter_does_not_fire() {
		$product = WC_Helper_Product::create_simple_product();
		$this->gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		// Intentionally skip persist_added_to_cart_for_redirect().

		$pending = WC()->session->get( '_ga_pending_added_to_cart' );
		$this->assertEmpty( $pending, 'No session entry should be created when WC does not redirect.' );
	}

	/**
	 * On the redirected page, the restore method restores the formatted product
	 * as `added_to_cart` script data, appends `add_to_cart` to the events list,
	 * and clears the session key so it only fires once.
	 *
	 * @return void
	 */
	public function test_restore_from_session_populates_script_data_and_clears() {
		$fake_product = [
			'id'         => 999,
			'name'       => 'Test Product',
			'categories' => [],
			'prices'     => [
				'price'               => 1999,
				'currency_minor_unit' => 2,
			],
			'extensions' => [],
			'quantity'   => 1,
		];
		WC()->session->set( '_ga_pending_added_to_cart', $fake_product );

		$this->gtag->restore_added_to_cart_from_session();

		$data = $this->script_data();

		$this->assertArrayHasKey( 'added_to_cart', $data );
		$this->assertEquals( $fake_product, $data['added_to_cart'] );

		$this->assertArrayHasKey( 'events', $data );
		$this->assertContains( 'add_to_cart', $data['events'] );

		$this->assertEmpty(
			WC()->session->get( '_ga_pending_added_to_cart' ),
			'Session key should be cleared after consumption (one-shot).'
		);
	}

	/**
	 * If no session entry exists, the restore method is a no-op.
	 *
	 * @return void
	 */
	public function test_restore_is_noop_without_session_entry() {
		$this->gtag->restore_added_to_cart_from_session();

		$data = $this->script_data();

		$this->assertArrayNotHasKey( 'added_to_cart', $data );
		$events = $data['events'] ?? [];
		$this->assertNotContains( 'add_to_cart', $events );
	}

	/**
	 * The AJAX add-to-cart response carries the product that was added, so the
	 * browser can report products the page has no data for.
	 *
	 * @return void
	 */
	public function test_ajax_fragments_carry_the_added_product() {
		$gtag    = new WC_Google_Gtag_JS(
			[
				'ga_product_identifier'     => 'product_id',
				'ga_event_tracking_enabled' => 'yes',
			]
		);
		$product = WC_Helper_Product::create_simple_product();

		$this->assertSame( [ 'a' => 'b' ], apply_filters( 'woocommerce_add_to_cart_fragments', [ 'a' => 'b' ] ), 'A refresh without an add should not change' );

		$gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 3, 0, [] );
		$fragments = apply_filters( 'woocommerce_add_to_cart_fragments', [ 'a' => 'b' ] );
		$added     = json_decode( $fragments['#ga4w-added-to-cart'], true );

		$this->assertSame( 'b', $fragments['a'] );
		$this->assertCount( 1, $added );
		$this->assertSame( $product->get_id(), $added[0]['id'] );
		$this->assertSame( 3, $added[0]['quantity'] );
		$this->assertSame( get_woocommerce_currency(), $added[0]['prices']['currency_code'], 'The page can show another currency' );
		$this->assertArrayNotHasKey( 'add_id', $added[0], 'Only the redirect to the cart needs an ID' );
	}

	/**
	 * The response and the next page carry the same ID for an add, so the browser
	 * can tell that it already sent the event. Every add has its own ID.
	 *
	 * @return void
	 */
	public function test_an_add_has_the_same_id_in_the_response_and_on_the_next_page() {
		update_option( 'woocommerce_cart_redirect_after_add', 'yes' );

		$gtag    = new WC_Google_Gtag_JS(
			[
				'ga_product_identifier'     => 'product_id',
				'ga_event_tracking_enabled' => 'yes',
			]
		);
		$product = WC_Helper_Product::create_simple_product();

		$gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 1, 0, [] );
		$gtag->persist_added_to_cart_for_ajax_redirect();
		$fragments = $gtag->add_added_to_cart_fragment( [] );
		$this->gtag->restore_added_to_cart_from_session();

		$sent_ids = array_column( json_decode( $fragments['#ga4w-added-to-cart'], true ), 'add_id' );

		$this->assertCount( 2, array_unique( $sent_ids ) );
		$this->assertSame( $sent_ids, array_column( $this->script_data()['added_to_cart'], 'add_id' ) );
	}

	/**
	 * With add to cart events turned off, the response stays as it is.
	 *
	 * @return void
	 */
	public function test_ajax_fragments_stay_unchanged_when_the_event_is_disabled() {
		$gtag    = new WC_Google_Gtag_JS(
			[
				'ga_product_identifier'     => 'product_id',
				'ga_event_tracking_enabled' => 'no',
			]
		);
		$product = WC_Helper_Product::create_simple_product();

		$gtag->capture_added_to_cart( 'mock-key', $product->get_id(), 3, 0, [] );

		$this->assertSame( [ 'a' => 'b' ], apply_filters( 'woocommerce_add_to_cart_fragments', [ 'a' => 'b' ] ) );
	}
}
