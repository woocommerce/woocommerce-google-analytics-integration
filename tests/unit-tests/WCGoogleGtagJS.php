<?php

namespace GoogleAnalyticsIntegration\Tests;

use WC_Google_Gtag_JS;
use WC_Helper_Product;

/**
 * Unit tests for `WC_Google_Gtag_JS` class.
 *
 * @since 1.8.1
 *
 * @package GoogleAnalyticsIntegration\Tests
 */
class WCGoogleGtagJS extends EventsDataTest {

	use ResetsGtagInstance;

	/**
	 * Test checkout cart data when checkout tracking is enabled.
	 *
	 * @return void
	 */
	public function test_checkout_cart_data_enabled(): void {
		$gtag = new WC_Google_Gtag_JS(
			array( 'ga_enhanced_checkout_process_enabled' => 'yes' )
		);

		ob_start();
		do_action( 'woocommerce_checkout_before_order_review' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'id="ga4w-checkout-cart"', $output );
		$this->assertStringContainsString( 'hidden', $output );
		$this->assertStringContainsString( 'data-cart="', $output );

		$processor = new \WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );
		$this->assertSame(
			json_decode( wp_json_encode( $gtag->get_formatted_cart() ), true ),
			json_decode( $processor->get_attribute( 'data-cart' ), true )
		);

		$fragments = array( '.existing' => '<div>Existing</div>' );
		$result    = apply_filters( 'woocommerce_update_order_review_fragments', $fragments );

		$this->assertArrayHasKey( '#ga4w-checkout-cart', $result );
		$this->assertSame( $output, $result['#ga4w-checkout-cart'] );
		$this->assertSame( $fragments['.existing'], $result['.existing'] );
	}

	/**
	 * Test checkout cart JSON with existing HTML entities in product names.
	 *
	 * @return void
	 */
	public function test_checkout_cart_data_preserves_existing_html_entities(): void {
		$product = WC_Helper_Product::create_simple_product();
		$product->set_name( '27&quot; Monitor' );
		$product->save();

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id() );

		$gtag = new WC_Google_Gtag_JS(
			array( 'ga_enhanced_checkout_process_enabled' => 'yes' )
		);

		ob_start();
		do_action( 'woocommerce_checkout_before_order_review' );
		$output = ob_get_clean();

		$processor = new \WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'DIV' ) );

		$cart_data = json_decode( $processor->get_attribute( 'data-cart' ), true );

		$this->assertIsArray( $cart_data );
		$this->assertSame( '27&quot; Monitor', $cart_data['items'][0]['name'] );

		WC()->cart->empty_cart();
	}

	/**
	 * Test checkout cart data when checkout tracking is disabled.
	 *
	 * @return void
	 */
	public function test_checkout_cart_data_disabled(): void {
		$gtag = new WC_Google_Gtag_JS(
			array( 'ga_enhanced_checkout_process_enabled' => 'no' )
		);

		ob_start();
		do_action( 'woocommerce_checkout_before_order_review' );
		$output = ob_get_clean();

		$this->assertSame( '', $output );

		$fragments = array( '.existing' => '<div>Existing</div>' );

		$this->assertSame(
			$fragments,
			apply_filters( 'woocommerce_update_order_review_fragments', $fragments )
		);
	}

	/**
	 * Check that `WC_Google_Gtag_JS` registers and enqueues the `assets/js/build/main.js` script
	 *
	 * @return void
	 */
	public function test_scripts_are_registered() {
		$gtag = new WC_Google_Gtag_JS();

		// Mimic WC action.
		do_action( 'wp_enqueue_scripts' );

		// Assert the handle property.
		$this->assertEquals( 'woocommerce-google-analytics-integration', $gtag->script_handle, '`WC_Google_Gtag_JS->script_handle` is not equal `woocommerce-google-analytics-integration`' );

		$this->assertEquals( true, wp_script_is( $gtag->script_handle, 'enqueued' ), '`…-main` script was not enqueued' );
		$registered_url = wp_scripts()->registered[ $gtag->script_handle ]->src;
		$this->assertStringContainsString( 'assets/js/build/main.js', $registered_url, 'The script does not point to the correct URL' );
	}

	/**
	 * Test the get_product_identifier method to verify:
	 *
	 * 1. Product SKU is returned if the `ga_product_identifier` option is set to `product_sku`.
	 * 2. Prefixed (#) product ID is returned if the `ga_product_identifier` option is set to `product_sku` and the product SKU is empty.
	 * 3. Product ID is returned if the `ga_product_identifier` option is set to `product_id`.
	 * 4. The filter `woocommerce_ga_product_identifier` can be used to modify the value.
	 *
	 * @return void
	 */
	public function test_get_product_identifier() {
		$product = WC_Helper_Product::create_simple_product();
		$product->set_sku( 'TEST-SKU-123' );
		$product->save();

		$gtag_sku = new WC_Google_Gtag_JS( array( 'ga_product_identifier' => 'product_sku' ) );

		$this->assertEquals( $product->get_sku(), $gtag_sku->get_product_identifier_for_product( $product ) );

		$product->set_sku( '' );
		$product->save();
		$this->assertEquals( '#' . $product->get_id(), $gtag_sku->get_product_identifier_for_product( $product ) );

		$gtag_id = new WC_Google_Gtag_JS( array( 'ga_product_identifier' => 'product_id' ) );

		$this->assertEquals( $product->get_id(), $gtag_id->get_product_identifier_for_product( $product ) );

		$callback = function () {
			return 'filtered';
		};
		add_filter( 'woocommerce_ga_product_identifier', $callback );

		try {
			$this->assertEquals( 'filtered', $gtag_id->get_product_identifier_for_product( $product ) );
		} finally {
			remove_filter( 'woocommerce_ga_product_identifier', $callback );
		}
	}

	/**
	 * Test that the static product identifier wrapper still uses the current instance settings.
	 *
	 * @return void
	 */
	public function test_static_get_product_identifier_uses_current_instance_settings() {
		$product = WC_Helper_Product::create_simple_product();
		$product->set_sku( 'STATIC-SKU-123' );
		$product->save();

		new WC_Google_Gtag_JS( array( 'ga_product_identifier' => 'product_sku' ) );

		$this->assertEquals( 'STATIC-SKU-123', WC_Google_Gtag_JS::get_product_identifier( $product ) );
	}

	/**
	 * Test that events are correctly mapped to WooCommerce hooks and
	 * are added to the script data array when the action happens.
	 *
	 * Note: we are testing both actions and filters in the same way
	 * as we are only interested in them being triggered for this test.
	 *
	 * @return void
	 */
	public function test_map_hooks(): void {
		$gtag     = new WC_Google_Gtag_JS();
		$mappings = array(
			'begin_checkout'   => 'woocommerce_before_checkout_form',
			'purchase'         => 'woocommerce_thankyou',
			'view_item_list'   => 'woocommerce_loop_add_to_cart_link',
			'add_to_cart'      => 'woocommerce_add_to_cart',
			'remove_from_cart' => 'woocommerce_cart_item_removed',
			'view_item'        => 'woocommerce_after_single_product',
		);

		array_map( 'remove_all_actions', $mappings );

		$gtag->map_hooks();

		foreach ( $mappings as $event => $hook ) {
			do_action( $hook );

			$script_data = json_decode( $gtag->get_script_data(), true );

			$this->assertTrue( in_array( $event, $script_data['events'], true ) );

			// Reset event data
			$gtag->set_script_data( 'events', array() );
		}
	}

	/**
	 * Test that `view_cart` is marked only on the cart page with items in the cart.
	 *
	 * @return void
	 */
	public function test_view_cart_is_marked_on_cart_page_with_items(): void {
		if ( ! WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();

		$cart_page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_cart_page_id', $cart_page_id );
		$other_page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$cases = array(
			'empty cart on the cart page' => array( $cart_page_id, false, false ),
			'items on another page'       => array( $other_page_id, true, false ),
			'items on the cart page'      => array( $cart_page_id, true, true ),
		);

		try {
			foreach ( $cases as $name => list( $page_id, $add_item, $expected ) ) {
				if ( $add_item && WC()->cart->is_empty() ) {
					WC()->cart->add_to_cart( WC_Helper_Product::create_simple_product()->get_id() );
				}
				$this->go_to( get_permalink( $page_id ) );
				$this->reset_cart_page_cache();

				$gtag = new WC_Google_Gtag_JS();
				$this->assertNotFalse( has_action( 'wp_head', array( $gtag, 'maybe_append_view_cart_event' ) ) );
				$gtag->maybe_append_view_cart_event();
				$script_data = json_decode( $gtag->get_script_data(), true );

				$this->assertSame( $expected, in_array( 'view_cart', $script_data['events'] ?? array(), true ), $name );
			}
		} finally {
			WC()->cart->empty_cart();
			delete_option( 'woocommerce_cart_page_id' );
			$this->reset_cart_page_cache();
		}
	}

	/**
	 * Clear WooCommerce's per-request `is_cart()` result, which `go_to()` doesn't reset.
	 *
	 * @return void
	 */
	private function reset_cart_page_cache(): void {
		$class = \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::class;
		if ( ! class_exists( $class ) || ! property_exists( $class, 'is_cart_page' ) ) {
			return;
		}

		$property = new \ReflectionProperty( $class, 'is_cart_page' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, null );
	}

	/**
	 * Test that script data is correctly set
	 *
	 * @return void
	 */
	public function test_set_script_data(): void {
		$gtag         = new WC_Google_Gtag_JS();
		$example_data = array(
			'key' => 'value',
		);

		$gtag->set_script_data( 'test', $example_data );

		$script_data = json_decode( $gtag->get_script_data(), true );
		$this->assertEquals( $script_data['test'], $example_data );
	}

	/**
	 * Test script data can be appended
	 *
	 * @return void
	 */
	public function test_append_script_data(): void {
		$gtag = new WC_Google_Gtag_JS();

		$gtag->append_script_data( 'test', 'first' );
		$gtag->append_script_data( 'test', 'second' );

		$script_data = json_decode( $gtag->get_script_data(), true );

		$this->assertEquals( $script_data['test'], array( 'first', 'second' ) );
	}

	/**
	 * Test that product list data is capped to avoid oversized inline payloads.
	 *
	 * @return void
	 */
	public function test_product_list_data_is_limited(): void {
		remove_all_filters( 'woocommerce_loop_add_to_cart_link' );

		$gtag    = new WC_Google_Gtag_JS();
		$product = WC_Helper_Product::create_simple_product();

		for ( $i = 0; $i < 51; $i++ ) {
			apply_filters( 'woocommerce_loop_add_to_cart_link', '', $product );
		}

		$script_data = json_decode( $gtag->get_script_data(), true );

		$this->assertCount( 50, $script_data['products'] );
	}

	/**
	 * Test that the product list data cap can be customized.
	 *
	 * @return void
	 */
	public function test_product_list_data_limit_is_filterable(): void {
		remove_all_filters( 'woocommerce_loop_add_to_cart_link' );

		add_filter(
			'woocommerce_ga_max_product_list_items',
			function () {
				return 2;
			}
		);

		$gtag    = new WC_Google_Gtag_JS();
		$product = WC_Helper_Product::create_simple_product();

		for ( $i = 0; $i < 3; $i++ ) {
			apply_filters( 'woocommerce_loop_add_to_cart_link', '', $product );
		}

		remove_all_filters( 'woocommerce_ga_max_product_list_items' );

		$script_data = json_decode( $gtag->get_script_data(), true );

		$this->assertCount( 2, $script_data['products'] );
	}

	/**
	 * Test the tracker_var filter `woocommerce_gtag_tracker_variable`
	 *
	 * @return void
	 */
	public function test_tracker_var(): void {
		$gtag = new WC_Google_Gtag_JS();

		$this->assertEquals( $gtag->tracker_function_name(), 'gtag' );

		add_filter(
			'woocommerce_gtag_tracker_variable',
			function () {
				return 'filtered';
			}
		);
		$this->assertEquals( $gtag->tracker_function_name(), 'filtered' );
	}

	/**
	 * Test that the deprecated enquque_tracker() method delegates to enqueue_tracker()
	 * and triggers a deprecation notice.
	 *
	 * @expectedDeprecated WC_Google_Gtag_JS::enquque_tracker
	 *
	 * @return void
	 */
	public function test_enquque_tracker_deprecation(): void {
		$gtag = new WC_Google_Gtag_JS();

		$gtag->enquque_tracker();

		$this->assertTrue( wp_script_is( 'google-tag-manager', 'enqueued' ), 'google-tag-manager script should be enqueued by the deprecated method' );
		$this->assertTrue( wp_script_is( $gtag->script_handle, 'enqueued' ), 'Main script should be enqueued by the deprecated method' );
	}

	/**
	 * Test only events enabled in settings will be returned for config
	 *
	 * @return void
	 */
	public function test_get_enabled_events(): void {
		$settings = array(
			'ga_ecommerce_tracking_enabled'           => array( 'purchase' ),
			'ga_event_tracking_enabled'               => array( 'add_to_cart' ),
			'ga_enhanced_remove_from_cart_enabled'    => array( 'remove_from_cart' ),
			'ga_enhanced_view_cart_enabled'           => array( 'view_cart' ),
			'ga_enhanced_product_impression_enabled'  => array( 'view_item_list' ),
			'ga_enhanced_product_click_enabled'       => array( 'select_content' ),
			'ga_enhanced_product_detail_view_enabled' => array( 'view_item' ),
			'ga_enhanced_checkout_process_enabled'    => array( 'begin_checkout', 'add_shipping_info', 'add_payment_info' ),
		);

		foreach ( $settings as $option_name => $expected_events ) {
			$gtag = new WC_Google_Gtag_JS( array( $option_name => 'yes' ) );
			$this->assertEquals( $expected_events, $gtag->get_enabled_events_for_settings() );
		}
	}

	/**
	 * Test that the static enabled-events wrapper still uses the current instance settings.
	 *
	 * @return void
	 */
	public function test_static_get_enabled_events_uses_current_instance_settings(): void {
		new WC_Google_Gtag_JS( array( 'ga_event_tracking_enabled' => 'yes' ) );

		$this->assertEquals( array( 'add_to_cart' ), WC_Google_Gtag_JS::get_enabled_events() );
	}

	/**
	 * Test that a static compatibility wrapper does not bootstrap full tracking
	 * (register/enqueue scripts, install a live singleton) when no instance exists yet.
	 *
	 * @return void
	 */
	public function test_static_wrapper_does_not_bootstrap_tracking_without_instance(): void {
		$this->reset_gtag_instance();
		// Clear any registration left over from earlier tests.
		wp_deregister_script( 'google-tag-manager' );

		$product = WC_Helper_Product::create_simple_product();

		// Reading a setting through the static wrapper must work without side effects.
		$this->assertEquals( $product->get_id(), WC_Google_Gtag_JS::get_product_identifier( $product ) );

		// register_scripts() (run only by the constructor) would re-register this handle,
		// and the constructor would install the singleton — neither should happen here.
		$this->assertFalse( wp_script_is( 'google-tag-manager', 'registered' ), 'Static wrapper should not register the gtag script' );
		$this->assertNull( $this->get_gtag_instance(), 'Static wrapper should not install a live singleton' );
	}

	/**
	 * Test that rehydrating an existing instance with new settings re-registers the
	 * scripts so the baked-in `ga_id` reflects the updated settings.
	 *
	 * @return void
	 */
	public function test_get_instance_rehydration_reregisters_scripts(): void {
		$this->reset_gtag_instance();
		wp_deregister_script( 'google-tag-manager' );

		$this->go_to( '/?p=999999999' );
		$this->assertTrue( is_404() );

		// Bootstrap with 404 tracking enabled but without a measurement ID.
		$gtag = WC_Google_Gtag_JS::get_instance(
			array( 'ga_404_tracking_enabled' => 'yes' )
		);

		$this->assertStringNotContainsString(
			'id=G-',
			wp_scripts()->registered['google-tag-manager']->src
		);

		// Queue the 404 event before the instance is rehydrated.
		$gtag->enqueue_tracker();

		$inline_before = implode(
			"\\n",
			(array) wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' )
		);

		$this->assertStringContainsString( 'page_not_found', $inline_before );

		// Rehydration must restore the previously queued event.
		WC_Google_Gtag_JS::get_instance(
			array(
				'ga_id'                   => 'G-1234567890',
				'ga_404_tracking_enabled' => 'yes',
			)
		);

		$this->assertStringContainsString(
			'id=G-1234567890',
			wp_scripts()->registered['google-tag-manager']->src
		);

		$inline_after = implode(
			"\\n",
			(array) wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' )
		);

		$this->assertSame(
			1,
			substr_count( $inline_after, 'page_not_found' ),
			'Rehydration should preserve the 404 event exactly once.'
		);
	}

	/**
	 * Test 404 tracking when enabled.
	 */
	/**
	 * Test that rehydration enables 404 tracking after the tracker was enqueued.
	 *
	 * @return void
	 */
	public function test_rehydration_enables_404_tracking_after_enqueue(): void {
		$this->reset_gtag_instance();
		wp_deregister_script( 'google-tag-manager' );
		$this->go_to( '/?p=999999999' );
		$this->assertTrue( is_404() );

		$gtag = WC_Google_Gtag_JS::get_instance(
			array( 'ga_404_tracking_enabled' => 'no' )
		);

		$gtag->enqueue_tracker();

		$inline_before = implode(
			"\n",
			(array) wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' )
		);

		$this->assertStringNotContainsString( 'page_not_found', $inline_before );

		WC_Google_Gtag_JS::get_instance(
			array( 'ga_404_tracking_enabled' => 'yes' )
		);

		$inline_after = implode(
			"\n",
			(array) wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' )
		);

		$this->assertSame(
			1,
			substr_count( $inline_after, 'page_not_found' )
		);
	}

	/**
	 * Test 404 tracking when enabled.
	 *
	 * @return void
	 */
	public function test_404_event_is_added_when_tracking_enabled(): void {
		$this->go_to( '/?p=999999999' );
		$this->assertTrue( is_404() );

		$gtag = new WC_Google_Gtag_JS(
			array( 'ga_404_tracking_enabled' => 'yes' )
		);
		$gtag->enqueue_tracker();

		$inline = wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' );

		$this->assertStringContainsString(
			'page_not_found',
			implode( "\n", (array) $inline )
		);

		$this->assertStringContainsString(
			'"event_category": "error"',
			implode( "\n", (array) $inline )
		);
	}

	/**
	 * Test 404 tracking when disabled.
	 */
	public function test_404_event_is_not_added_when_tracking_disabled(): void {
		$this->go_to( '/?p=999999999' );
		$this->assertTrue( is_404() );

		$gtag = new WC_Google_Gtag_JS(
			array( 'ga_404_tracking_enabled' => 'no' )
		);
		$gtag->enqueue_tracker();

		$inline = wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' );

		$this->assertStringNotContainsString(
			'page_not_found',
			implode( "\n", (array) $inline )
		);
	}

	/**
	 * Test that normal pages do not send 404 events.
	 */
	public function test_404_event_is_not_added_on_normal_page(): void {
		$this->go_to( '/' );
		$this->assertFalse( is_404() );

		$gtag = new WC_Google_Gtag_JS(
			array( 'ga_404_tracking_enabled' => 'yes' )
		);
		$gtag->enqueue_tracker();

		$inline = wp_scripts()->get_data( $gtag->gtag_script_handle, 'after' );

		$this->assertStringNotContainsString(
			'page_not_found',
			implode( "\n", (array) $inline )
		);
	}

	/**
	 * The page settings carry the currency code that events are sent with, also
	 * when a multi-currency plugin changes it.
	 *
	 * @return void
	 */
	public function test_inline_settings_include_the_active_currency_code(): void {
		add_filter(
			'woocommerce_currency',
			function () {
				return 'RON';
			}
		);

		$gtag = new WC_Google_Gtag_JS();
		$gtag->inline_script_data();

		$this->assertStringContainsString(
			'"currency":{"code":"RON"',
			implode( '', wp_scripts()->registered[ $gtag->data_script_handle ]->extra['after'] )
		);
	}

	/**
	 * Read the shared tracking singleton.
	 *
	 * @return \WC_Abstract_Google_Analytics_JS|null
	 */
	private function get_gtag_instance() {
		$property = new \ReflectionProperty( \WC_Abstract_Google_Analytics_JS::class, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		return $property->getValue();
	}
}
