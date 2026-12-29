<?php

namespace GoogleAnalyticsIntegration\Tests;

use WC_Abstract_Google_Analytics_JS;
use WC_Google_Gtag_JS;
use WP_UnitTestCase;

/**
 * Unit tests for the inline gtag setup snippet produced by
 * WC_Google_Gtag_JS::register_scripts().
 *
 * The measurement id baked into the GTM URL and the re-registration on
 * rehydration are already covered in WCGoogleGtagJS. These tests focus on the
 * inline config snippet, which is what actually boots gtag with the property id,
 * the consent defaults, and the tracker function name. If that snippet is wrong,
 * no events are recorded even though the script handles register fine.
 *
 * @package GoogleAnalyticsIntegration\Tests
 */
class RegisterScripts extends WP_UnitTestCase {

	use ResetsGtagInstance;

	/**
	 * Start each test from a clean script registry and singleton so the
	 * constructor re-runs register_scripts() against a known state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->reset_gtag_instance();
		wp_deregister_script( 'google-tag-manager' );
		wp_deregister_script( 'woocommerce-google-analytics-integration-gtag' );
		wp_deregister_script( 'woocommerce-google-analytics-integration' );
	}

	/**
	 * Clear the singleton installed by the constructors above so it does not
	 * leak into test classes that run after this one.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->reset_gtag_instance();
		parent::tear_down();
	}

	/**
	 * The setup script should carry an inline snippet that boots the dataLayer,
	 * defines the tracker function, and configures the property with the
	 * measurement id from settings.
	 *
	 * @return void
	 */
	public function test_inline_snippet_configures_the_measurement_id() {
		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		$this->assertStringContainsString( 'window.dataLayer = window.dataLayer', $snippet, 'Snippet should initialize the dataLayer' );
		$this->assertStringContainsString( 'function gtag(', $snippet, 'Snippet should define the default gtag function' );
		$this->assertStringContainsString( 'gtag("config", "G-TEST123"', $snippet, 'Snippet should configure the property with the measurement id' );
	}

	/**
	 * A quote in the measurement id stays inside the snippet's string.
	 *
	 * @return void
	 */
	public function test_inline_snippet_escapes_the_measurement_id() {
		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-A"B' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		$this->assertStringContainsString( 'gtag("config", "G-A&quot;B"', $snippet );
	}

	/**
	 * The plugin identifies itself to Google through a developer id, which must be
	 * present in the snippet.
	 *
	 * @return void
	 */
	public function test_inline_snippet_sets_the_developer_id() {
		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		$this->assertStringContainsString(
			'developer_id.' . WC_Abstract_Google_Analytics_JS::DEVELOPER_ID,
			$snippet,
			'Snippet should register the plugin developer id'
		);
	}

	/**
	 * Consent Mode defaults must be emitted so the EEA region is denied until the
	 * visitor updates consent.
	 *
	 * @return void
	 */
	public function test_inline_snippet_includes_consent_defaults() {
		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		$this->assertStringContainsString( '"consent", "default"', $snippet, 'Snippet should set default consent state' );
		$this->assertStringContainsString( 'analytics_storage', $snippet, 'Consent defaults should reference analytics_storage' );
	}

	/**
	 * The stored choice is read from the cookies the WP Consent API writes, whose
	 * prefix is filterable.
	 *
	 * @return void
	 */
	public function test_inline_snippet_reads_the_filtered_consent_cookie_prefix() {
		require_once dirname( __DIR__ ) . '/wp-consent-api-stub.php';

		$callback = function () {
			return 'my_consent';
		};
		add_filter( 'wp_consent_cookie_prefix', $callback );

		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		remove_filter( 'wp_consent_cookie_prefix', $callback );

		$this->assertStringContainsString( 'consentCookiePrefix = "my_consent"', $snippet );
	}

	/**
	 * The tracker function name is filterable, and register_scripts() must honor
	 * the override so the config call and the function definition stay in sync.
	 *
	 * @return void
	 */
	public function test_inline_snippet_uses_custom_tracker_function_name() {
		$callback = function () {
			return 'customGtag';
		};
		add_filter( 'woocommerce_gtag_tracker_variable', $callback );

		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		remove_filter( 'woocommerce_gtag_tracker_variable', $callback );

		$this->assertStringContainsString( 'function customGtag(', $snippet, 'Snippet should define the filtered tracker function' );
		$this->assertStringContainsString( 'customGtag("config", "G-TEST123"', $snippet, 'Snippet should configure the property through the filtered function' );
	}

	/**
	 * The woocommerce_gtag_snippet filter must be able to replace the snippet
	 * entirely so advanced integrations can supply their own bootstrap.
	 *
	 * @return void
	 */
	public function test_inline_snippet_can_be_replaced_by_filter() {
		$callback = function () {
			return '/* replaced snippet */';
		};
		add_filter( 'woocommerce_gtag_snippet', $callback );

		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );

		remove_filter( 'woocommerce_gtag_snippet', $callback );

		$this->assertStringContainsString( '/* replaced snippet */', $snippet );
		$this->assertStringNotContainsString( 'gtag("config"', $snippet, 'The default snippet should be replaced, not appended' );
		$this->assertStringContainsString(
			'window.wcGoogleAnalyticsIntegration.redactGtagConfig',
			$this->get_inline_snippet( $gtag->gtag_script_handle, 'before' ),
			'The redaction helper stays available to a replacement snippet'
		);
	}

	/**
	 * The config call must go through the redaction helper, and the helper must be
	 * installed with the lists PHP resolved.
	 *
	 * @return void
	 */
	public function test_inline_snippet_redacts_the_page_url_before_configuring_the_property() {
		$gtag    = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$snippet = $this->get_inline_snippet( $gtag->gtag_script_handle );
		$helper  = $this->get_inline_snippet( $gtag->gtag_script_handle, 'before' );

		$this->assertStringContainsString(
			'window.wcGoogleAnalyticsIntegration.redactGtagConfig',
			$helper,
			'The redaction helper should be installed before the snippet runs'
		);
		$this->assertStringContainsString(
			'redactGtagConfig || function ( config ) { return config; } )( {',
			$snippet,
			'The config call should pass its config through the helper'
		);
		$this->assertStringContainsString(
			wp_json_encode( $gtag->get_url_redaction_config(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ),
			$helper,
			'The helper should receive the redaction lists as JSON'
		);
	}

	/**
	 * The lists are filterable and the filtered values must reach the helper.
	 *
	 * @return void
	 */
	public function test_inline_snippet_embeds_filtered_redaction_lists() {
		$deny  = function () {
			return [ 'key', 'token' ];
		};
		$allow = function ( $params ) {
			$params[] = 'ref';
			return $params;
		};
		add_filter( 'woocommerce_ga_redacted_url_params', $deny );
		add_filter( 'woocommerce_ga_order_page_allowed_url_params', $allow );

		$gtag   = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$helper = $this->get_inline_snippet( $gtag->gtag_script_handle, 'before' );

		remove_filter( 'woocommerce_ga_redacted_url_params', $deny );
		remove_filter( 'woocommerce_ga_order_page_allowed_url_params', $allow );

		$this->assertStringContainsString( '"params":["key","token"]', $helper );
		$this->assertStringNotContainsString( '"login"', $helper, 'Replaced denylist entries should be gone' );
		$this->assertStringContainsString( ',"ref"]', $helper, 'Appended allowlist entries should be embedded' );
	}

	/**
	 * Disabling redaction must leave the helper without lists, which makes it
	 * return the config untouched.
	 *
	 * @return void
	 */
	public function test_inline_snippet_carries_no_redaction_lists_when_disabled() {
		add_filter( 'woocommerce_ga_url_redaction_enabled', '__return_false' );

		$gtag   = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$helper = $this->get_inline_snippet( $gtag->gtag_script_handle, 'before' );

		remove_filter( 'woocommerce_ga_url_redaction_enabled', '__return_false' );

		$this->assertStringNotContainsString( '"order_endpoints"', $helper );
		$this->assertStringContainsString( '})( [] );', $helper, 'An empty configuration should be passed to the helper' );
	}

	/**
	 * Filter-supplied names are printed inside a script tag, so markup must be escaped.
	 *
	 * @return void
	 */
	public function test_inline_snippet_escapes_markup_in_redaction_lists() {
		$callback = function () {
			return [ 'key', '</script><script>alert(1)</script>' ];
		};
		add_filter( 'woocommerce_ga_redacted_url_params', $callback );

		$gtag   = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );
		$helper = $this->get_inline_snippet( $gtag->gtag_script_handle, 'before' );

		remove_filter( 'woocommerce_ga_redacted_url_params', $callback );

		$this->assertStringNotContainsString( '</script>', $helper );
		$this->assertStringContainsString( '\u003C/script\u003E', $helper, 'JSON_HEX_TAG should encode the angle brackets' );
	}

	/**
	 * The main bundle must not depend on the async gtag library. The tracker calls
	 * the function defined by the inline snippet, and a dependent without a loading
	 * strategy makes WordPress print gtag.js as a blocking script.
	 *
	 * @return void
	 */
	public function test_main_script_does_not_block_google_tag_manager() {
		$gtag = new WC_Google_Gtag_JS( [ 'ga_id' => 'G-TEST123' ] );

		$this->assertSame( 'async', wp_scripts()->get_data( 'google-tag-manager', 'strategy' ), 'The gtag library should stay registered as async' );

		$registered = wp_scripts()->query( $gtag->script_handle );
		$this->assertNotFalse( $registered, 'The main script should be registered' );
		$this->assertNotContains( 'google-tag-manager', $registered->deps, 'The main script must not make the async gtag library blocking' );
	}

	/**
	 * Read the concatenated inline "after" data attached to a script handle.
	 *
	 * @param string $handle   The registered script handle.
	 * @param string $position  Which inline scripts to read, `before` or `after`.
	 *
	 * @return string
	 */
	private function get_inline_snippet( $handle, $position = 'after' ) {
		// query() returns false for an unregistered handle instead of raising an
		// undefined-array-key warning like a direct registered[] access would.
		$registered = wp_scripts()->query( $handle );
		$this->assertNotFalse( $registered, "Script handle '{$handle}' should be registered" );

		$scripts = $registered->extra[ $position ] ?? [];
		return implode( "\n", array_filter( (array) $scripts, 'is_string' ) );
	}
}
