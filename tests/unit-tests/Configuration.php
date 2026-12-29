<?php

namespace GoogleAnalyticsIntegration\Tests;

use WC_Google_Gtag_JS;
use WC_Google_Analytics;

/**
 * Unit tests for configuration methods on WC_Google_Gtag_JS and WC_Google_Analytics.
 *
 * @package GoogleAnalyticsIntegration\Tests
 */
class Configuration extends EventsDataTest {

	/**
	 * Test that default config contains expected keys and values.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_default_values() {
		$gtag   = new WC_Google_Gtag_JS();
		$config = $gtag->get_site_tag_config();

		$this->assertFalse( $config['track_404'], 'track_404 should be false when setting is unset' );
		$this->assertFalse( $config['allow_google_signals'], 'allow_google_signals should be false when setting is unset' );
		$this->assertFalse( $config['logged_in'], 'logged_in should be false in test context' );
		$this->assertIsArray( $config['linker'] );
		$this->assertEquals( [], $config['linker']['domains'] );
		$this->assertFalse( $config['linker']['allow_incoming'] );
		$this->assertEquals( 'logged_in', $config['custom_map']['dimension1'] );
	}

	/**
	 * Test that track_404 reflects the ga_404_tracking_enabled setting.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_track_404_reflects_setting() {
		$gtag   = new WC_Google_Gtag_JS( [ 'ga_404_tracking_enabled' => 'yes' ] );
		$config = $gtag->get_site_tag_config();
		$this->assertTrue( $config['track_404'] );

		$gtag   = new WC_Google_Gtag_JS( [ 'ga_404_tracking_enabled' => 'no' ] );
		$config = $gtag->get_site_tag_config();
		$this->assertFalse( $config['track_404'] );
	}

	/**
	 * Test that allow_google_signals reflects the display advertising setting.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_allow_google_signals_reflects_setting() {
		$gtag   = new WC_Google_Gtag_JS( [ 'ga_support_display_advertising' => 'yes' ] );
		$config = $gtag->get_site_tag_config();
		$this->assertTrue( $config['allow_google_signals'] );

		$gtag   = new WC_Google_Gtag_JS( [ 'ga_support_display_advertising' => 'no' ] );
		$config = $gtag->get_site_tag_config();
		$this->assertFalse( $config['allow_google_signals'] );
	}

	/**
	 * Test that logged_in reflects the current user state.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_logged_in_reflects_user_state() {
		$gtag = new WC_Google_Gtag_JS();

		$config = $gtag->get_site_tag_config();
		$this->assertFalse( $config['logged_in'] );

		wp_set_current_user( 1 );
		$config = $gtag->get_site_tag_config();
		$this->assertTrue( $config['logged_in'] );

		wp_set_current_user( 0 );
	}

	/**
	 * Test that linker domains are parsed from comma-separated setting.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_linker_domains_parses_comma_separated() {
		$gtag   = new WC_Google_Gtag_JS( [ 'ga_linker_cross_domains' => 'example.com,example.net' ] );
		$config = $gtag->get_site_tag_config();

		$this->assertEquals( [ 'example.com', 'example.net' ], $config['linker']['domains'] );
	}

	/**
	 * The snippet reads the domains with the settings service, whose test covers each rule.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_linker_domains_use_the_settings_service() {
		$gtag   = new WC_Google_Gtag_JS( [ 'ga_linker_cross_domains' => ' EXAMPLE.com, bad domain' ] );
		$config = $gtag->get_site_tag_config();

		$this->assertSame( [ 'example.com' ], $config['linker']['domains'] );
	}

	/**
	 * Test that linker domains is empty when setting is empty.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_linker_domains_empty_when_setting_empty() {
		$gtag   = new WC_Google_Gtag_JS( [ 'ga_linker_cross_domains' => '' ] );
		$config = $gtag->get_site_tag_config();

		$this->assertEquals( [], $config['linker']['domains'] );
	}

	/**
	 * Test that linker allow_incoming reflects the setting.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_linker_allow_incoming_reflects_setting() {
		$gtag   = new WC_Google_Gtag_JS( [ 'ga_linker_allow_incoming_enabled' => 'yes' ] );
		$config = $gtag->get_site_tag_config();
		$this->assertTrue( $config['linker']['allow_incoming'] );

		$gtag   = new WC_Google_Gtag_JS( [ 'ga_linker_allow_incoming_enabled' => 'no' ] );
		$config = $gtag->get_site_tag_config();
		$this->assertFalse( $config['linker']['allow_incoming'] );
	}

	/**
	 * Test that the woocommerce_ga_gtag_config filter can modify config.
	 *
	 * @return void
	 */
	public function test_get_site_tag_config_filter_can_modify() {
		$gtag     = new WC_Google_Gtag_JS();
		$callback = function ( $config ) {
			$config['custom_key'] = 'custom_value';
			return $config;
		};

		add_filter( 'woocommerce_ga_gtag_config', $callback );

		$config = $gtag->get_site_tag_config();
		$this->assertEquals( 'custom_value', $config['custom_key'] );

		remove_filter( 'woocommerce_ga_gtag_config', $callback );
	}

	/**
	 * Default denylist for the page URL / referrer redaction.
	 *
	 * @return void
	 */
	public function test_get_redacted_url_params_defaults() {
		$gtag = new WC_Google_Gtag_JS();

		$this->assertEquals(
			[ 'key', 'login', 'session', 'email', 'uid', '_wpnonce', '_wp_http_referer', 'woo-share', 'moderation-hash', 'unapproved', 'email_link_action_key', 'consumer_key', 'consumer_secret', 'redirect', 'redirect_to' ],
			$gtag->get_redacted_url_params()
		);
	}

	/**
	 * The denylist filter output is lower-cased, de-duplicated and cleaned of non-strings.
	 *
	 * @return void
	 */
	public function test_get_redacted_url_params_filter_output_is_normalized() {
		$callback = function () {
			return [ 'KEY', 'Token', 'token', '', 123, null, [ 'nested' ] ];
		};
		add_filter( 'woocommerce_ga_redacted_url_params', $callback );

		try {
			$gtag = new WC_Google_Gtag_JS();
			$this->assertEquals( [ 'key', 'token' ], $gtag->get_redacted_url_params() );
		} finally {
			remove_filter( 'woocommerce_ga_redacted_url_params', $callback );
		}
	}

	/**
	 * Endpoint slugs come from WooCommerce's query vars, so renamed endpoints are honoured.
	 *
	 * @return void
	 */
	public function test_get_order_page_endpoints_follow_woocommerce_query_vars() {
		$gtag = new WC_Google_Gtag_JS();
		$this->assertEquals( [ 'order-received', 'order-pay' ], $gtag->get_order_page_endpoints() );

		$callback = function ( $vars ) {
			$vars['order-received'] = 'Thank-You';
			return $vars;
		};
		add_filter( 'woocommerce_get_query_vars', $callback );

		try {
			$this->assertEquals( [ 'thank-you', 'order-pay' ], $gtag->get_order_page_endpoints(), 'Custom slugs are read and lower-cased' );
			$this->assertContains( 'thank-you', $gtag->get_order_page_allowed_url_params(), 'The custom slug is kept on order pages' );
		} finally {
			remove_filter( 'woocommerce_get_query_vars', $callback );
		}
	}

	/**
	 * Without WC()->query the stock slugs are used.
	 *
	 * @return void
	 */
	public function test_get_order_page_endpoints_fall_back_to_stock_slugs_without_wc_query() {
		$gtag       = new WC_Google_Gtag_JS();
		$query      = WC()->query;
		WC()->query = null;

		try {
			$this->assertEquals( [ 'order-received', 'order-pay' ], $gtag->get_order_page_endpoints() );
		} finally {
			WC()->query = $query;
		}
	}

	/**
	 * Default allowlist for order pages: the endpoint vars, pay_for_order, campaign and click ids, the linker param.
	 *
	 * @return void
	 */
	public function test_get_order_page_allowed_url_params_defaults() {
		$gtag = new WC_Google_Gtag_JS();

		$this->assertEquals(
			[ 'order-received', 'order-pay', 'pay_for_order', 'page_id', 'p', 'pagename', 'lang', 'currency', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'utm_source_platform', 'utm_creative_format', 'utm_marketing_tactic', 'utm_nooverride', 'srsltid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'fbclid', 'msclkid', '_gl' ],
			$gtag->get_order_page_allowed_url_params()
		);
	}

	/**
	 * The allowlist filter receives the endpoint slugs and its output is normalized.
	 *
	 * @return void
	 */
	public function test_get_order_page_allowed_url_params_filter_receives_endpoints() {
		$received = null;
		$callback = function ( $params, $endpoints ) use ( &$received ) {
			$received = $endpoints;
			$params[] = 'REF';
			return $params;
		};
		add_filter( 'woocommerce_ga_order_page_allowed_url_params', $callback, 10, 2 );

		try {
			$gtag   = new WC_Google_Gtag_JS();
			$params = $gtag->get_order_page_allowed_url_params();

			$this->assertEquals( [ 'order-received', 'order-pay' ], $received );
			$this->assertContains( 'ref', $params );
		} finally {
			remove_filter( 'woocommerce_ga_order_page_allowed_url_params', $callback );
		}
	}

	/**
	 * The snippet config carries the three lists, or nothing when disabled.
	 *
	 * @return void
	 */
	public function test_get_url_redaction_config_shape_and_off_switch() {
		$gtag   = new WC_Google_Gtag_JS();
		$config = $gtag->get_url_redaction_config();

		$this->assertEquals( [ 'params', 'order_endpoints', 'order_params' ], array_keys( $config ) );
		$this->assertEquals( $gtag->get_redacted_url_params(), $config['params'] );
		$this->assertEquals( $gtag->get_order_page_endpoints(), $config['order_endpoints'] );
		$this->assertEquals( $gtag->get_order_page_allowed_url_params(), $config['order_params'] );

		add_filter( 'woocommerce_ga_url_redaction_enabled', '__return_false' );
		try {
			$this->assertEquals( [], $gtag->get_url_redaction_config() );
		} finally {
			remove_filter( 'woocommerce_ga_url_redaction_enabled', '__return_false' );
		}
	}

	/**
	 * Test that get_consent_modes returns an array with one mode.
	 *
	 * @return void
	 */
	public function test_get_consent_modes_returns_array_with_one_mode() {
		$gtag  = new WC_Google_Gtag_JS();
		$modes = $this->call_protected_method( $gtag, 'get_consent_modes' );

		$this->assertIsArray( $modes );
		$this->assertCount( 1, $modes );
	}

	/**
	 * Test that all consent categories are denied by default.
	 *
	 * @return void
	 */
	public function test_get_consent_modes_all_categories_denied() {
		$gtag  = new WC_Google_Gtag_JS();
		$modes = $this->call_protected_method( $gtag, 'get_consent_modes' );
		$mode  = $modes[0];

		$this->assertEquals( 'denied', $mode['analytics_storage'] );
		$this->assertEquals( 'denied', $mode['ad_storage'] );
		$this->assertEquals( 'denied', $mode['ad_user_data'] );
		$this->assertEquals( 'denied', $mode['ad_personalization'] );
	}

	/**
	 * Test that the region list contains 32 countries (27 EU + 3 EEA + GB + CH).
	 *
	 * @return void
	 */
	public function test_get_consent_modes_region_list() {
		$gtag  = new WC_Google_Gtag_JS();
		$modes = $this->call_protected_method( $gtag, 'get_consent_modes' );
		$mode  = $modes[0];

		$this->assertCount( 32, $mode['region'] );
		$this->assertContains( 'GB', $mode['region'] );
		$this->assertContains( 'CH', $mode['region'] );
		$this->assertContains( 'DE', $mode['region'] );
		$this->assertContains( 'FR', $mode['region'] );
		$this->assertContains( 'IS', $mode['region'] );
		$this->assertContains( 'LI', $mode['region'] );
		$this->assertContains( 'NO', $mode['region'] );

		$this->assertCount( count( $mode['region'] ), array_unique( $mode['region'] ) );
	}

	/**
	 * Test that the woocommerce_ga_gtag_consent_modes filter can modify modes.
	 *
	 * @return void
	 */
	public function test_get_consent_modes_filter_can_modify() {
		$gtag     = new WC_Google_Gtag_JS();
		$callback = function ( $modes ) {
			$modes[0]['analytics_storage'] = 'granted';
			return $modes;
		};

		add_filter( 'woocommerce_ga_gtag_consent_modes', $callback );

		$modes = $this->call_protected_method( $gtag, 'get_consent_modes' );
		$this->assertEquals( 'granted', $modes[0]['analytics_storage'] );

		remove_filter( 'woocommerce_ga_gtag_consent_modes', $callback );
	}

	/**
	 * A declared opt-in type denies consent in every region, and an opt-out one does not.
	 *
	 * @dataProvider provide_consent_types
	 *
	 * @param string $consent_type   The type an extension declares through the WP Consent API.
	 * @param int    $expected_modes The number of default consent modes.
	 *
	 * @return void
	 */
	public function test_get_consent_modes_follow_the_declared_consent_type( string $consent_type, int $expected_modes ) {
		require_once dirname( __DIR__ ) . '/wp-consent-api-stub.php';

		$callback = function () use ( $consent_type ) {
			return $consent_type;
		};
		add_filter( 'wp_get_consent_type', $callback );
		$modes = $this->call_protected_method( new WC_Google_Gtag_JS(), 'get_consent_modes' );
		remove_filter( 'wp_get_consent_type', $callback );

		$this->assertCount( $expected_modes, $modes );
		$this->assertArrayHasKey( 'region', $modes[0] );

		if ( 2 === $expected_modes ) {
			$this->assertSame(
				[
					'analytics_storage'  => 'denied',
					'ad_storage'         => 'denied',
					'ad_user_data'       => 'denied',
					'ad_personalization' => 'denied',
				],
				$modes[1],
				'The opt-in default should have no region, so it applies everywhere'
			);
		}
	}

	/**
	 * The opt-in default is left out when the banner decides the type in the browser.
	 *
	 * @return void
	 */
	public function test_get_consent_modes_leave_a_browser_decided_type_to_the_tracker() {
		require_once dirname( __DIR__ ) . '/wp-consent-api-stub.php';

		$callback = function () {
			return 'optin';
		};
		add_filter( 'wp_get_consent_type', $callback );
		add_filter( 'wp_consent_api_waitfor_consent_hook', '__return_true' );
		$modes = $this->call_protected_method( new WC_Google_Gtag_JS(), 'get_consent_modes' );
		remove_filter( 'wp_consent_api_waitfor_consent_hook', '__return_true' );
		remove_filter( 'wp_get_consent_type', $callback );

		$this->assertCount( 1, $modes );
	}

	/**
	 * Consent types and the number of default modes they give.
	 *
	 * @return array[]
	 */
	public function provide_consent_types(): array {
		return [
			'none declared'   => [ '', 1 ],
			'opt-in'          => [ 'optin', 2 ],
			'opt-in variant'  => [ 'optinstats', 2 ],
			'opt-out'         => [ 'optout', 1 ],
			'opt-out variant' => [ 'optoutstats', 1 ],
		];
	}

	/**
	 * Test that utm_nooverride adds the parameter to a URL.
	 *
	 * @return void
	 */
	public function test_utm_nooverride_adds_parameter() {
		$ga  = $this->create_ga_instance();
		$url = $ga->utm_nooverride( 'https://example.com/checkout/' );

		$this->assertStringContainsString( 'utm_nooverride=1', $url );
	}

	/**
	 * Test that utm_nooverride replaces an existing value without duplicates.
	 *
	 * @return void
	 */
	public function test_utm_nooverride_replaces_existing_value() {
		$ga  = $this->create_ga_instance();
		$url = $ga->utm_nooverride( 'https://example.com/checkout/?utm_nooverride=0' );

		$this->assertStringContainsString( 'utm_nooverride=1', $url );
		$this->assertEquals( 1, substr_count( $url, 'utm_nooverride' ) );
	}

	/**
	 * Test that utm_nooverride preserves existing query parameters.
	 *
	 * @return void
	 */
	public function test_utm_nooverride_preserves_existing_query_params() {
		$ga  = $this->create_ga_instance();
		$url = $ga->utm_nooverride( 'https://example.com/checkout/?foo=bar&baz=qux' );

		$this->assertStringContainsString( 'utm_nooverride=1', $url );
		$this->assertStringContainsString( 'foo=bar', $url );
		$this->assertStringContainsString( 'baz=qux', $url );
	}

	/**
	 * Test that utm_nooverride escapes dangerous characters.
	 *
	 * @return void
	 */
	public function test_utm_nooverride_escapes_dangerous_characters() {
		$ga  = $this->create_ga_instance();
		$url = $ga->utm_nooverride( 'https://example.com/checkout/?key=val&x=<script>' );

		$this->assertStringNotContainsString( '<script>', $url );
		$this->assertStringContainsString( 'utm_nooverride=1', $url );
	}

	/**
	 * Test that track_settings returns all expected fields.
	 *
	 * @return void
	 */
	public function test_track_settings_returns_all_fields() {
		$ga      = $this->create_ga_instance(
			[
				'ga_id'                            => 'G-TEST123',
				'ga_support_display_advertising'   => 'yes',
				'ga_404_tracking_enabled'          => 'yes',
				'ga_ecommerce_tracking_enabled'    => 'yes',
				'ga_event_tracking_enabled'        => 'no',
				'ga_linker_allow_incoming_enabled' => 'no',
				'ga_linker_cross_domains'          => 'example.com',
			]
		);
		$data    = $ga->track_settings( [] );
		$ga_data = $data['wc-google-analytics'];

		$this->assertEquals( 'yes', $ga_data['support_display_advertising'] );
		$this->assertEquals( 'yes', $ga_data['ga_404_tracking_enabled'] );
		$this->assertEquals( 'yes', $ga_data['ecommerce_tracking_enabled'] );
		$this->assertEquals( 'no', $ga_data['event_tracking_enabled'] );
		$this->assertEquals( WC_GOOGLE_ANALYTICS_INTEGRATION_VERSION, $ga_data['plugin_version'] );
		$this->assertEquals( 'example.com', $ga_data['linker_cross_domains'] );
		$this->assertEquals( 'G', $ga_data['ga_id'] );
	}

	/**
	 * The usage tracking data reports the same ID prefix as the settings service,
	 * whose test covers each ID format.
	 *
	 * @return void
	 */
	public function test_track_settings_reports_the_measurement_id_prefix() {
		$cases = [
			'g-abc'    => 'G',
			'NOHYPHEN' => '',
		];

		foreach ( $cases as $ga_id => $expected_prefix ) {
			$ga   = $this->create_ga_instance(
				[
					'ga_id'                            => $ga_id,
					'ga_support_display_advertising'   => 'yes',
					'ga_404_tracking_enabled'          => 'yes',
					'ga_ecommerce_tracking_enabled'    => 'yes',
					'ga_event_tracking_enabled'        => 'yes',
					'ga_linker_allow_incoming_enabled' => 'no',
					'ga_linker_cross_domains'          => '',
				]
			);
			$data = $ga->track_settings( [] );

			$this->assertSame( $expected_prefix, $data['wc-google-analytics']['ga_id'], $ga_id );
		}
	}

	/**
	 * Test that linker_allow_incoming is normalized to yes/no.
	 *
	 * @return void
	 */
	public function test_track_settings_linker_allow_incoming_normalization() {
		$ga   = $this->create_ga_instance(
			[
				'ga_id'                            => 'G-TEST',
				'ga_support_display_advertising'   => 'yes',
				'ga_404_tracking_enabled'          => 'yes',
				'ga_ecommerce_tracking_enabled'    => 'yes',
				'ga_event_tracking_enabled'        => 'yes',
				'ga_linker_allow_incoming_enabled' => 'yes',
				'ga_linker_cross_domains'          => '',
			]
		);
		$data = $ga->track_settings( [] );
		$this->assertEquals( 'yes', $data['wc-google-analytics']['linker_allow_incoming_enabled'] );

		$ga   = $this->create_ga_instance(
			[
				'ga_id'                            => 'G-TEST',
				'ga_support_display_advertising'   => 'yes',
				'ga_404_tracking_enabled'          => 'yes',
				'ga_ecommerce_tracking_enabled'    => 'yes',
				'ga_event_tracking_enabled'        => 'yes',
				'ga_linker_allow_incoming_enabled' => '',
				'ga_linker_cross_domains'          => '',
			]
		);
		$data = $ga->track_settings( [] );
		$this->assertEquals( 'no', $data['wc-google-analytics']['linker_allow_incoming_enabled'] );
	}

	/**
	 * Test that $this->settings is fully populated when the database contains only the partial
	 * defaults written by maybe_set_defaults() on a fresh activation.
	 *
	 * @return void
	 */
	public function test_settings_are_complete_after_partial_activation_defaults() {
		// Simulate what maybe_set_defaults() writes on a fresh install.
		update_option( 'woocommerce_google_analytics_settings', [ 'ga_product_identifier' => 'product_id' ] );

		$ga = new WC_Google_Analytics();

		$settings = $ga->settings;

		$expected_keys = [
			'ga_product_identifier',
			'ga_id',
			'ga_support_display_advertising',
			'ga_404_tracking_enabled',
			'ga_linker_allow_incoming_enabled',
			'ga_ecommerce_tracking_enabled',
			'ga_event_tracking_enabled',
			'ga_enhanced_remove_from_cart_enabled',
			'ga_enhanced_view_cart_enabled',
			'ga_enhanced_product_impression_enabled',
			'ga_enhanced_product_click_enabled',
			'ga_enhanced_product_detail_view_enabled',
			'ga_enhanced_checkout_process_enabled',
			'ga_linker_cross_domains',
		];

		foreach ( $expected_keys as $key ) {
			$this->assertArrayHasKey( $key, $settings, "Expected '{$key}' to be present in settings after construction with partial defaults." );
		}

		$this->assertEquals( 'yes', $settings['ga_enhanced_view_cart_enabled'] );

		// The value set by maybe_set_defaults() should be preserved, not overwritten.
		$this->assertEquals( 'product_id', $settings['ga_product_identifier'] );

		delete_option( 'woocommerce_google_analytics_settings' );
	}

	/**
	 * Call a protected or private method via reflection.
	 *
	 * @param mixed  $instance    The object instance to call the method on.
	 * @param string $method_name The method name to call.
	 * @param array  $args        Arguments to pass to the method.
	 *
	 * @return mixed The method return value.
	 */
	private function call_protected_method( $instance, $method_name, $args = [] ) {
		$reflection = new \ReflectionMethod( get_class( $instance ), $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}
		return $reflection->invokeArgs( $instance, $args );
	}

	/**
	 * Create a WC_Google_Analytics instance with test settings using a mock
	 * to avoid the full constructor side effects.
	 *
	 * @param array $settings Settings to inject.
	 *
	 * @return WC_Google_Analytics The mock instance.
	 */
	private function create_ga_instance( $settings = [] ) {
		$ga = $this->getMockBuilder( WC_Google_Analytics::class )
					->disableOriginalConstructor()
					->onlyMethods( [] )
					->getMock();

		$ga->settings = $settings;

		return $ga;
	}
}
